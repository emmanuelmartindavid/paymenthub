# Design patterns and engineering decisions

Patterns are selected to solve concrete problems, not to maximize the number of abstractions. The core through reconciliation and the initial operations API is merged; reliability and browser evidence remain subject to CI.

| Pattern / technique | Concrete implementation | Why |
|---|---|---|
| Value Object | `App\Domain\Payments\Money` | Immutable validated currency and minor-unit amount; avoid float rounding. |
| Command object | `CreatePayment` | Immutable input contract and deterministic request fingerprint, independent of HTTP. This is a command DTO, not a full GoF Command dispatcher. |
| Finite state machine | `PaymentStatus::canTransitionTo` | Centralize legal transitions and prevent terminal state regression. This enum-based FSM is not the polymorphic GoF State pattern. |
| Application Service | `PaymentService` | Coordinate persistence, transaction boundaries, state checks and audit records without moving business decisions into controllers. |
| Active Record | `App\Models\Payment` (Eloquent) | Use Laravel's existing persistence abstraction rather than add a pass-through repository. |
| Idempotent Receiver | unique merchant/key, canonical fingerprint and transactional upsert | Repeat identical requests safely; reject changed payloads without overwriting. |
| Optimistic concurrency control + row locking | expected version and compare-and-swap inside a transaction | Reject stale state changes and maintain a consistent audit trail. |
| Append-only transition history | unique payment/version audit records | Preserve state-change evidence atomically with the payment. This is not event sourcing or a tamper-proof ledger. |

## Provider adapters

- **Strategy:** `PaymentProvider` contract with selectable Atlas and Nova implementations.
- **Adapter:** `AtlasProvider` maps numeric codes; `NovaProvider` maps nested operation states. Both normalize to `ProviderOutcome`.
- **Dependency Injection:** Laravel container builds adapters with constructor-injected clients.
- **Registry:** `ProviderRegistry` explicitly registers allowed strategies, rejects unknown and duplicate names.
- Stable synthetic references for the same payment/provider; these pure simulators do not perform real network calls or persist external transactions. A stable reference alone is not proof of remote idempotency.

## Signed webhook inbox

- **Transactional Inbox / Idempotent Receiver:** validate HMAC over timestamp and raw bytes; persist a normalized event with unique provider/event identity and fingerprint. Identical replays return the original receipt; conflicting replays return 409. No raw body or signing secret is retained.
- A 300-second timestamp tolerance, provider-specific configured secrets, body size limit and route throttling are defensive controls, not substitutes for production network controls.
- Receipt never mutates payments. The separate inbox processor applies matching provider evidence, defers unmatched events, ignores redundant/older review events and records conflicting terminal outcomes without overwriting terminal states.

## Durable processing

- **Transactional Outbox:** create payment, transition to processing and persist one provider command in the same transaction.
- **Lease and fencing token:** claim due work atomically, recover expired claims and discard stale worker results. Provider calls happen outside transactions.
- **Bounded retry/backoff:** retry runtime failures after 5 and 10 seconds, then escalate to review; exhausted crash recovery never invokes the provider again. This is safe only for the deterministic sandbox adapters, not an exactly-once guarantee for external payment services.
- **Polling publisher/consumer:** the database-backed CLI worker `php artisan paymenthub:process --limit=100` is intentionally sufficient for this phase. Redis queues are not yet integrated with the outbox; later Redis notifications must remain optional wake-up hints, never the source of truth.
- Unmatched inbox events defer for 30 seconds. Retention and manual resolution of unmatched/exhausted records are future operational features.

## Reconciliation

- **Application Service + Value Objects:** `SettlementStatement`, `SettlementLine` and `ReconciliationService` validate a bounded synthetic snapshot and compare it to merchant/provider-scoped internal evidence. No payment is modified.
- **Idempotent batch import:** canonical sorted fingerprint, unique merchant/provider/batch identity and atomic findings. Replaying a batch returns the original evidence even after payments change; changed content conflicts.
- Findings classify matched, missing internal/external, status, currency and amount mismatches. Classification priority is status, currency, amount; no automatic corrections.
- Scope is a complete synthetic snapshot, maximum 1000 internal and 1000 external references, not a bank statement period, settlement ledger or accounting engine. Larger datasets and temporal cutoff semantics require a future design.

## Trade-offs

The current core uses Eloquent inside an application service. No generic repository layer, CQRS, microservices, event sourcing or distributed transactions without a demonstrated need. The payment state is authoritative in the database. Concurrency behavior must be verified against MySQL using independent connections before any throughput or concurrent correctness claim. SQLite is a fast regression environment, not evidence of MySQL locking behavior. Lowercase merchant and idempotency key identifiers keep uniqueness semantics consistent between database engines.

## Operations boundary

- Middleware guards merchant authentication and response security; controllers map transport requests into domain commands. Blade provides a read-only presentation layer. Browser tests verify session lifecycle and responsive overflow; this is not a formal accessibility or penetration-test certification.

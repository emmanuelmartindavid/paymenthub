# Design patterns and engineering decisions

Patterns are selected to solve concrete problems, not to maximize the number of abstractions. Status refers to implementation in the payment-domain branch, subject to CI.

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

## Provider adapters (implemented in provider-adapters branch; pending CI)

- **Strategy:** `PaymentProvider` contract with selectable Atlas and Nova implementations.
- **Adapter:** `AtlasProvider` maps numeric codes; `NovaProvider` maps nested operation states. Both normalize to `ProviderOutcome`.
- **Dependency Injection:** Laravel container builds adapters with constructor-injected clients.
- **Registry:** `ProviderRegistry` explicitly registers allowed strategies, rejects unknown and duplicate names.
- Stable synthetic references for the same payment/provider; these pure simulators do not perform real network calls or persist external transactions. A stable reference alone is not proof of remote idempotency.

## Signed webhook inbox (implemented in webhook-inbox branch; pending CI)

- **Transactional Inbox / Idempotent Receiver:** validate HMAC over timestamp and raw bytes; persist a normalized event with unique provider/event identity and fingerprint. Identical replays return the original receipt; conflicting replays return 409. No raw body or signing secret is retained.
- A 300-second timestamp tolerance, provider-specific configured secrets, body size limit and route throttling are defensive controls, not substitutes for production network controls.
- Events remain `received` until the processing phase adds durable provider association and safe application. No payment transitions occur during receipt; out-of-order handling is planned, not yet implemented.

## Planned patterns (not yet implemented)

- Transactional Outbox: persist outbound work atomically; workers tolerate redelivery.
- Retry with backoff and bounded attempts: recover transient errors while escalating uncertain outcomes.
- Reconciliation: deterministic matching and discrepancy classification.

## Trade-offs

The current core uses Eloquent inside an application service. No generic repository layer, CQRS, microservices, event sourcing or distributed transactions without a demonstrated need. The payment state is authoritative in the database. Concurrency behavior must be verified against MySQL using independent connections before any throughput or concurrent correctness claim. SQLite is a fast regression environment, not evidence of MySQL locking behavior. Lowercase merchant and idempotency key identifiers keep uniqueness semantics consistent between database engines.

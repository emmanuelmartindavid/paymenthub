# PaymentHub — architecture and invariants

PaymentHub is an independent sandbox for payment orchestration. All providers, merchants, transactions and settlement records are fictional. It must never accept card numbers, CVVs, bank credentials or real payment instructions.

## Boundaries
- HTTP API: authentication, validation, scoped idempotency keys, stable error contracts.
- Application services: transactional state transitions and provider-independent commands.
- Domain: integer minor-unit money and ISO currency codes; no floating-point arithmetic.
- Infrastructure: MySQL persistence, Redis queues, simulated provider adapters.
- Reconciliation: deterministic matching of internal payment records against synthetic settlement statements.
- Dashboard: read-only operational visibility by default; mutations require explicit authorization.

## Planned state machine
pending -> processing -> succeeded | failed
processing -> requires_review (uncertain provider outcome)
requires_review -> succeeded | failed (evidence-backed resolution)
succeeded -> refunded (future phase; separate refund records)

Terminal states cannot silently regress. Unique merchant/idempotency and provider/event identities are database-enforced. Same key + different request fingerprint is a conflict. External provider work must not occur under a database transaction or lock. Durable outbox/inbox records and retryable jobs bridge database and queue; Redis is not the source of truth. At-least-once delivery is assumed, not exactly-once external execution.

## Roadmap
1. Framework foundation, lockfiles, MySQL/Redis and CI.
2. Payment aggregate, validated commands, transactional state machine and idempotency.
3. Two deterministic simulated providers and provider boundary.
4. Signed, timestamped webhook inbox with replay and out-of-order protections.
5. Durable outbox, workers, retry/backoff, reconciliation of uncertain outcomes.
6. Settlement import, discrepancy classification and audit trail.
7. Authenticated operations dashboard, API contracts and demo fixtures.
8. Concurrency/fault injection, security checks, reproducible benchmark and documentation.
9. Verified v1.0.0 release and bilingual portfolio case study.

Each phase has a separate PR and must pass relevant regression tests before merge. No paid services or live financial infrastructure.

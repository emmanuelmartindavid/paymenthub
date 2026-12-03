# Reliability evidence

The CI MySQL/PHP 8.5 job runs a dedicated independent-process integration harness after the normal test suite. Four PHP processes concurrently submit 80 identical synthetic commands per process (320 submissions, 80 expected unique payments); four separate processes drain the durable outbox. A second concurrent submission wave replays the same commands.

The harness fails unless all 80 payments succeed once, exactly 80 outbox records exist, each has one attempt and unique provider reference, 240 audit records form complete ordered chains, and replays create no new work or evidence. Actual durations and counts are emitted to a CI artifact. These are acceptance targets, not measured results until a run succeeds.

The harness refuses to operate without explicit opt-in, APP_ENV=testing, MySQL and the exact paymenthub_test database. It uses a dedicated fixture merchant and requires its records to be absent before execution. Do not run on production or employer infrastructure. This is synthetic correctness evidence on a CI runner; elapsed time is not a production throughput or exactly-once external execution guarantee.

## Reproduce on disposable infrastructure

Configure a dedicated empty MySQL database named paymenthub_test, set APP_ENV=testing and the connection variables, install dependencies, migrate, then run:

    PAYMENTHUB_CONCURRENCY_TEST=1 python3 scripts/verify-concurrency.py

The report is written to evidence/mysql-concurrency.json. Use a fresh disposable database for another run.

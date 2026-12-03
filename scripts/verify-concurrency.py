"""Independent PHP processes against a dedicated, disposable MySQL database."""
import concurrent.futures
import json
import os
from pathlib import Path
import subprocess
import time


ROOT = Path(__file__).resolve().parents[1]
WORKERS = 4
EXPECTED = {
    "unique_payments": 80,
    "succeeded": 80,
    "outbox_records": 80,
    "completed_single_attempt": 80,
    "unique_provider_references": 80,
    "audit_records": 240,
    "complete_audit_chains": 80,
}


def worker(mode):
    result = subprocess.run(
        ["php", "scripts/concurrency-worker.php", mode],
        cwd=ROOT, capture_output=True, text=True, timeout=120,
    )
    if result.returncode:
        raise RuntimeError(f"{mode} failed: {result.stderr[-3000:]} {result.stdout[-3000:]}")
    try:
        return json.loads(result.stdout)
    except json.JSONDecodeError as exc:
        raise RuntimeError(f"{mode} returned invalid JSON: {result.stdout[-3000:]!r}; stderr: {result.stderr[-3000:]!r}") from exc


def parallel(mode):
    started = time.perf_counter()
    with concurrent.futures.ThreadPoolExecutor(max_workers=WORKERS) as pool:
        results = list(pool.map(worker, [mode] * WORKERS))
    return results, round(time.perf_counter() - started, 4)


def main():
    if os.environ.get("PAYMENTHUB_CONCURRENCY_TEST") != "1":
        raise SystemExit("Explicit concurrency test opt-in required")
    initial = worker("verify")
    if any(initial.values()):
        raise SystemExit("Dedicated fixture merchant must be empty")
    submitted, enqueue_seconds = parallel("enqueue")
    drained, drain_seconds = parallel("drain")
    evidence = worker("verify")
    replay, replay_seconds = parallel("enqueue")
    replay_drained, _ = parallel("drain")
    after_replay = worker("verify")
    report = {
        "scope": "synthetic MySQL integration, independent PHP processes",
        "workers_per_stage": WORKERS,
        "submitted_requests": sum(item["submissions"] for item in submitted),
        "processed_jobs": sum(item["processed"] for item in drained),
        "enqueue_seconds": enqueue_seconds,
        "drain_seconds": drain_seconds,
        "replayed_requests": sum(item["submissions"] for item in replay),
        "replay_seconds": replay_seconds,
        "replay_processed_jobs": sum(item["processed"] for item in replay_drained),
        "evidence": evidence,
        "after_replay": after_replay,
    }
    print(json.dumps(report, indent=2))
    target = ROOT / "evidence" / "mysql-concurrency.json"
    target.parent.mkdir(exist_ok=True)
    target.write_text(json.dumps(report, indent=2) + "\n")
    if (evidence != EXPECTED or after_replay != EXPECTED
            or report["submitted_requests"] != 320
            or report["processed_jobs"] != 80
            or report["replayed_requests"] != 320
            or report["replay_processed_jobs"] != 0):
        raise SystemExit("Concurrency invariants violated")


if __name__ == "__main__":
    main()

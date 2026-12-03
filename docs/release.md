# Release evidence

The first release is published automatically only after a successful PaymentHub CI **push to main** from this repository. The release workflow checks that the validated commit still equals main, downloads the two artifacts belonging to that exact run, checks required evidence fields, generates checksums and creates v1.0.0 pointing to the validated commit.

The release is intentionally one-time: existing v1.0.0 is not overwritten. Future versions require an explicit release policy change. The release job does not check out or execute code from artifacts. It does not run for pull requests, forks, or unsuccessful CI. Assets contain only synthetic demo evidence.

Expected attachments:

- mysql-concurrency.json: measured independent-process MySQL workload and replay invariants.
- browser.json: authenticated desktop/mobile browser assertions including reactive filtering.
- dashboard-desktop.png and dashboard-mobile.png: actual application screenshots.
- SHA256SUMS.txt: checksums for all four evidence files.

These are reproducible sandbox results, not a production certification. Use the release's linked CI run and commit for provenance.

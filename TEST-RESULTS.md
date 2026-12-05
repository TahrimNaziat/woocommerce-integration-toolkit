# Local verification

PHP 8.4.24; isolated CLI tests only. Full platform and browser integration tests are pending.

```text
No syntax errors detected in ingest.php
No syntax errors detected in tests/ingest.php
PASS: invalid signature rejected
PASS: invalid calendar date rejected
PASS: float total rejected
PASS: invalid ID rejected
PASS: 30 orders replayed: exactly 30 records
PASS: customer data not stored
PASS: newer version updates order
PASS: older version ignored
PASS: same timestamp divergent payload flagged
PASS: stale and conflicting events do not mutate state
PASS: corrupt store fails closed
PASS: corrupt store preserved for investigation
```

## Concurrent replay (2026-12-05)

PHP 8.4.24 CLI; four child processes; temporary local filesystem. Syntax check passed. Each of three independent runs produced:

```text
PASS: four concurrent workers: 120 deliveries, 30 unique orders, 90 duplicates
PASS: mixed-version concurrent replay retains exactly 30 records
PASS: newest version retained for every order
```

15 distinct local assertions pass (12 original plus three concurrency assertions). No production throughput or crash-durability claim.

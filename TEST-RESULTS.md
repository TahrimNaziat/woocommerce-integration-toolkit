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

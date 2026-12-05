# WooCommerce Integration Toolkit

Original AI-assisted PHP portfolio sample for reliable order webhook ingestion. The core authenticates raw WooCommerce webhook payloads and maintains a small local order projection without storing customer details. No live store, customer data or external CRM is used.

## Flow

Raw body + `X-WC-Webhook-Signature` → HMAC-SHA256 verification → strict field validation → order-version comparison → locked atomic JSON replacement.

One trusted shop/secret per state file. Order IDs are scoped by the caller's chosen file. Monetary totals remain decimal strings. A repeated version with the same projected fields is a duplicate; an older version is stale; a same-timestamp conflicting version requires reconciliation. Only a newer timestamp changes the projection.

## Run tests

PHP 8.1+ CLI; no dependencies or API keys. From the root:

```sh
php -l ingest.php
php tests/ingest.php
php tests/concurrency.php
```

The acceptance fixture ingests 30 synthetic orders twice and verifies exactly 30 records remain. Other tests cover bad signatures, invalid values, PII minimization, out-of-order events, conflicts and corrupted state. Tests create and remove a disposable private directory. The concurrency fixture launches four PHP processes against a shared local state file, verifies 120 initial deliveries retain exactly 30 orders, then checks mixed-version replay. All three assertions passed in each of three independent runs; this requires CLI process creation.

## Integrating safely

This is a library, not a deployable public HTTP endpoint. An adapter must use the exact raw request body and signature, obtain the shop-specific secret from secure configuration, call `decode_order` before `ingest`, keep the state directory private and outside the web root, and map errors to controlled responses without logging payloads. Configure a request size limit at the web server as well. Conflicts require an authoritative WooCommerce REST API lookup; never silently overwrite them. Authenticate the source before choosing its state file; never derive a filesystem path from webhook input.

## Limitations and production roadmap

File-backed state suits a small demonstration on a single local filesystem, not production-scale ingestion. Advisory locking and atomic rename are not crash-durability guarantees. No public endpoint, background queue, outbound synchronization, retries, deletion/refund handling, REST reconciliation, large-scale load test or real WooCommerce integration test is included. HMAC authenticates a payload but does not establish freshness; timestamps here prevent older versions from overwriting newer snapshots, not every possible replay. Production needs a transactional database, per-shop unique keys, an inbox/outbox, delivery retry/dead-letter policy, monitoring, secrets rotation and integration tests. A same-second version conflict may be legitimate. The projection is not a financial ledger.

This is a newly developed portfolio sample, not a previous client project.

License: GPL-2.0-or-later.

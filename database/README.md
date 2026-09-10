# PostgreSQL development

Requirements: Docker Compose, Python 3.10+, PHP 8.4 with pdo_pgsql, and installed Composer dependencies.

```sh
bin/db-dev up
bin/db-dev apply recordings/recording_charge_seconds
bin/db-dev check
bin/db-dev test recordings/quota
bin/db-dev watch recordings
bin/db-dev phpunit
bin/db-dev verify-release
bin/db-dev ci
bin/db-dev shell
bin/db-dev down
```

The dedicated PostgreSQL 16 container uses an in-memory database, a test-only login, and localhost port 55432. Stopping/removing it discards its data. Commands never use the application's DATABASE_URL. Setup and tests check a database marker before writing. Do not mark a database containing data you want to retain. Cloud tests require both that marker and explicit BRAINDUMP_TEST_DATABASE=1; ordinary preview databases may contain user data and are excluded. The cloud dependency updater refuses a merge when the test success marker is missing.

Edit one complete function in each SQL file; list dependencies first in manifest.json. Apply reloads the full ordered manifest in a transaction. Watch reports errors and retries on the next save. Schema changes need a migration and `up`; apply only reloads routine bodies. pgTAP fixtures run in rolled-back transactions. Notification and concurrency regressions use independent committed connections.

Example:

```sql
SELECT braindump.recording_charge_seconds(40001, 0); -- 2 seconds
```

Search and Messenger triggers fire through writes to recording and messenger_messages, respectively. Run `bin/db-dev test triggers` to exercise trigger behavior.

Release routine changes with `bin/db-dev freeze YYYYMMDDHHMMSS`. It creates a new migration containing only changed routine snapshots and updates `database/released.json`; review and commit them together. Historical migrations never read editable sources. Schema/signature changes require explicit migration edits. Rollback uses a forward corrective migration; freeze does not pretend irreversible data changes can be undone. Verify-release migrates a separate empty database, then compares installed definitions, signatures, owners and grants before and after loading editable sources. Missing snapshots fail verification.

Protected reads use `STABLE` functions and the private `read_actor`, `read_admin`, `read_recording_owner`, and `read_chat_owner` helpers. They validate the login and return data in the calling statement's snapshot without explicit row locks. Use the normal READ COMMITTED isolation level: the next statement observes a committed revocation, while an already-running read may finish. Mutations use the existing `require_actor`/resource helpers and retain their locks. Do not call those locking helpers from a read API. `quota_remaining_at` is private: a read supplies statement time, while upload acceptance evaluates its quota after obtaining the actor lock. Runtime callers cannot select an actor or quota timestamp.

`tests/Database/ReadIsolationTest.php` uses independent connections, an open writer transaction, and read-only reader transactions to check this boundary. `bin/db-benchmark` compares actual baseline and working-tree PHP code on separate disposable databases, including simultaneous clients sharing one account. See [the benchmark report](../docs/stored-procedures-benchmark.md) for measured results, scope, and reproduction instructions.

The benchmark defaults to `--index-state settled`, running `VACUUM ANALYZE` after seeding both versions. Use `--index-state fresh` to retain pending GIN entries after the same bulk load. Background autovacuum is disabled only on those disposable recording tables so it cannot change one variant during measurement. These are benchmark controls, not application tuning settings. `bin/search-diagnostics` clones the guarded local test database, captures actual nested plans with `auto_explain`, inspects the GIN pending list, and compares rolled-back writes with the search trigger enabled/disabled. It drops its clone afterward; run `bin/db-dev ci` first to install and validate current migrations.

The recording search index now uses `fastupdate=off`, so its new entries go directly into the main index. The search trigger remains responsible for weighted title/transcript vectors. This is an index-specific read/write tradeoff; it does not disable normal application autovacuum. With `--index-state fresh`, each version uses its own configured policy: the original baseline may accumulate pending entries while the updated index does not. Benchmark JSON records the actual pending-page counts. See [the search measurements](../docs/search-benchmark.md).

Only pgcrypto is needed on the hosted database. pgTAP and plpgsql_check are confined to the test image; package versions and the base image digest are pinned in docker/postgres-test/Dockerfile. The CI workflow runs the same commands and image as local development.


Managed endpoint defaults can grant EXECUTE even to read-only endpoints. The deploy hook runs `configure_runtime_grants()` to clear current/default broad grants and restore the explicit capability APIs, then verifies all runtime endpoints. When adding or changing a routine grant, update `configure_runtime_grants.sql` too; manifest validation checks the two declarations agree. The permission regression reproduces the managed-service defaults.

The release verifier also restores a database dump and authenticates through SQL with no application source involved. Raw benchmark samples are stored compressed (`gzip -dc benchmarks/results-simplified-final.json.gz`); the reports contain readable summaries.

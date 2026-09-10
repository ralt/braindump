# Preview cutover validation — 2026-09-10

Preview: `sp-cutover-2026-09-10`, created with Upsun CLI from `main` with a data copy. URL: https://sp-cutover-2026-09-10-n2hxmbq-wjav2k32azejk.eu-5.platformsh.site/

Deployed application revision: `dcd330d` (cutover `b39bbd8` plus the managed-endpoint permissions correction). Production code and database were not modified by these tests. No GitHub push was performed.

## Deployment findings

- Upsun rejected an explicit `pcntl` extension declaration. The preview runtime already provides `pcntl_alarm` and `pcntl_async_signals`; removing the declaration retained the worker timeout guard.
- The cutover migrations ran successfully on the copied database. The first deploy's permission check then correctly failed: managed endpoint defaults grant EXECUTE on newly created functions, even to read-only endpoints. Private session issuance was reachable through those grants.
- The corrective migration clears current/default execution grants and restores the explicit per-capability API. The next preview deploy passed migrations, all endpoint checks, and search reindexing. A regression reproduces the managed defaults; manifest validation checks that the deployment grant reset matches the routine contracts.
- Live web and worker endpoints cannot read/write recording tables or create schema/database objects. Web can resolve a login but cannot issue an unverified session; worker can do neither. The deployment checker also tests all five endpoints and cross-capability execution.

## Copied data

SQL computed row counts and aggregate content fingerprints before/after migration. No private recording/message content or credentials were printed or downloaded.

| Data | Before | After | Content fingerprint |
|---|---:|---:|---|
| Users | 1 | 1 | Password deliberately reset in preview |
| Recordings | 1 | 1 | Unchanged |
| Chats | 0 | 0 | No existing rows to migrate |
| Messages | 0 | 0 | No existing rows to migrate |
| Skills | 0 | 0 | No existing rows to migrate |

The audio mount contained 20 old unreferenced files. Reconciliation removed those orphans; the retained recording row and its transcript fingerprint remained unchanged. This copy contained no old chats/messages/skills, so their new API behavior was tested with synthetic fixtures rather than claiming a real-data migration of absent rows.

## Password and HTTP checks

On the copied account only, `app:reset-password --password-stdin` successfully set a generated password without putting it in process arguments. A real HTTPS client supplied the browser Origin header required by the existing stateless CSRF protection, signed in, and received a database session cookie.

Authenticated listing, settings, skills, recording details, status fragment and status API returned HTTP 200. `/admin` returned the expected HTTP 403 for the copied non-admin account. A second password reset revoked the live browser session; the next protected request redirected to login. Generated preview passwords were not printed or retained; reset the preview password again to review interactively.

An initial probe accepted redirects too broadly. Its results were discarded, and the successful probe explicitly required authenticated 200 responses and a valid session cookie.

## Recovery and domain APIs

A PostgreSQL audio-path advisory lock held by the app container blocked acquisition by the transcription container. After release, the worker acquired it. This verifies the cross-container exclusion missing from network filesystem `flock`.

Synthetic fixtures in one rolled-back transaction exercised recording acceptance and idempotent replay, transcription claim/completion, skill creation/selection, chat start/turn completion, ordered messages, and deletion retaining quota charges. No external AI provider calls were made. These SQL behavior checks used the migration connection; actual endpoint restrictions were verified separately through the five runtime connections.

Local verification: 84 pgTAP assertions, 36 PHP tests / 117 assertions, routine checks, fresh migration replay, and dump/restore with SQL-only authentication. The tests include read/write isolation, committed revocation visibility, audio recovery, and refusing destructive CI preparation on production or ordinary previews.

This validates the preview cutover and the tested paths. It does not constitute production deployment approval, an external identity-provider login test, an AI-provider availability test, or a production performance measurement. Earlier before/after performance results remain in the benchmark reports.

# Moving Braindump business rules into PostgreSQL

Discussion draft, 2026-09-09. Plan-only work until the plan is validated: no application, infrastructure configuration or database changes are to be made yet. None of the routines or development commands below has been implemented. Based on the current checkout, the primary sources linked throughout, and read-only production database checks described below.

## Recommended boundary

Make PostgreSQL own users, password hashing/verification, application login sessions, authorization and durable business decisions: whether an upload fits the quota, who can change a recording or chat session, which state transitions are legal, and which related records must change together. PHP handles HTTP, cookies, CSRF protection, OIDC verification, files, AI providers, rendering and delivery of external effects. Vault continues to perform production API-key encryption/decryption through the PHP adapter; PostgreSQL stores ciphertext and controls access to it.

Agreed direction: PostgreSQL everywhere, database-owned passwords/users/sessions, and Vault encryption. There is one production user (Florian, per the discussion); no backward-compatibility layer is required. Use a coordinated cutover, reset the password through the new database API and sign in again. The existing local/self-hosted libsodium adapter remains an external encryption adapter as well.

Use constraints for facts that must hold for every row; named routines for business operations; small triggers for automatic maintenance such as search indexing. Keeping rules in the database does not require expressing every rule procedurally. PostgreSQL specifically recommends UNIQUE and foreign keys for suitable cross-row rules rather than cross-row CHECK expressions. [PostgreSQL constraints](https://www.postgresql.org/docs/16/ddl-constraints.html)

Use PL/pgSQL (`LANGUAGE plpgsql`) for project-owned stored functions and trigger bodies. Keep constraints, joins, aggregates and bulk updates in SQL; PL/pgSQL handles orchestration and branching. Operations return typed results inside the caller's transaction. No proposed operation needs its own internal commits. [PostgreSQL PL/pgSQL](https://www.postgresql.org/docs/16/plpgsql-overview.html)

Adopt PostgreSQL 16 for application development and tests, matching `compose.yaml` and `.upsun/config.yaml`. Retaining a separate SQLite implementation of these rules would create two sources of truth. Dropping SQLite support is agreed and belongs in the implementation scope.

### Database service configuration

Verified on 2026-09-09 through `upsun ssh --project wjav2k32azejk --environment main --app app`, using the application's database relationship and a `BEGIN READ ONLY` transaction:

| Check | Live result |
| --- | --- |
| Server/database/role | PostgreSQL 16.14, database `main`, role `main` |
| PL/pgSQL | Already installed and marked trusted in `pg_language` |
| `pgcrypto` | Version 1.3 available, not installed at the time of the check |
| Application role | Not a superuser; no role/database creation privileges; database CREATE privilege granted |

PL/pgSQL needs no extra language extension configuration. After the plan is validated, enable `pgcrypto` under the PostgreSQL service's `configuration.extensions` in `.upsun/config.yaml`, as documented by Upsun. The following is proposed configuration only; the actual configuration file has not been changed. [Upsun PostgreSQL extensions](https://developer.upsun.com/docs/add-services/postgresql#extensions)

```yaml
services:
  db:
    type: postgresql:16
    configuration:
      extensions:
        - pgcrypto
```

After that configuration is deployed, confirm `pgcrypto` is installed before deploying routines that use it. Local/test provisioning should run `CREATE EXTENSION IF NOT EXISTS pgcrypto`. Keep test-only extensions out of production configuration. The live inspection performed no extension creation, role changes, application-data queries or production writes.

### PL/pgSQL execution conventions

Keep functions small and named after domain operations. Use schema-qualified static SQL with unambiguous parameter names; avoid dynamic SQL for these fixed-schema operations. Call pgcrypto directly for bcrypt and token primitives. Unexpected errors propagate; use scoped exception blocks only for failures the routine deliberately handles. Keep external effects in PHP adapters.

Retain the existing search-vector and Messenger notification trigger behavior, move their PL/pgSQL definitions into dedicated source files through new migrations, and test both. No language conversion is needed for those existing functions.

## What the code currently does

| Area | Current location | Finding relevant to the migration |
| --- | --- | --- |
| Upload quota | `src/Controller/RecordingController.php`, `src/Repository/RecordingRepository.php` | Checks a rolling total before inserting, without serializing concurrent uploads. Deleting a recording removes its charge. |
| Transcription | `src/MessageHandler/TranscribeRecordingHandler.php` | Unconditionally marks an existing recording transcribing; no attempt token prevents an old or duplicate job from changing newer state. |
| Retry | `RecordingController::retry()` | Checks failed status, changes state, then dispatches a separate message. |
| Chat | `src/Controller/AiSessionController.php` | Looks up or creates a session; the schema has no unique recording/user pair. Messages and placeholders are flushed separately. |
| Skills | `SkillController`, `AiSessionController` | Ownership filtering and replacing active skills happen in PHP. Name uniqueness is already enforced in SQL. |
| Accounts | `OidcUserProvider`, `UserSettingsController`, `CreateUserCommand`, admin controllers | Includes durable rules such as refusing automatic OIDC linking by email, alongside authentication and cryptography. |
| Login sessions | `config/packages/security.yaml` | Symfony owns login/logout and a 30-day remember-me cookie; database routines currently have no login-session contract. |
| API-key encryption | `VaultKmsApiKeyEncryptor`, `SecretBoxApiKeyEncryptor` | Production delegates to Vault Transit; local/self-hosted encryption uses libsodium. Both remain outside PostgreSQL. |
| Search | `migrations/Version20260410000002.php` | Already has a PostgreSQL function and trigger maintaining weighted full-text search. |
| Queue | `migrations/Version20260410000001.php` | Already has a trigger notifying Messenger; the durable table holds the messages. |
| Test setup | `tests/bootstrap.php`, `tests/DatabaseTestCase.php`, Doctrine test configuration | SQLite creates schema from ORM metadata; PostgreSQL uses migrations. Tests delete application data and use no database suffix. |
| Deployment tests | `.upsun/config.yaml` | PHPUnit runs for every non-production environment, not just the disposable CI branches created by `CiRunCommand`. |

These are source-level findings, not reproduced production incidents. The proposal should close the concurrency gaps with explicit tests.

## Data model and invariants

Keep existing user, recording, skill and message IDs. New lifecycle timestamps use `timestamptz`. The following structures define the routine contracts; migrations must implement their keys, constraints and deletion behavior before the corresponding API is introduced.

| Structure | Keys and important fields | Invariants and lifecycle |
| --- | --- | --- |
| `user` | Existing ID/email/password/roles; add `enabled`, `credential_revision`; identity keyed by verified issuer/subject | Email remains case-sensitive initially. Identity pair unique when present. Password/access changes and disablement revoke login sessions. Normal account operations do not delete users. |
| `auth_session` | ID PK; unique token digest; user FK; authentication method, credential revision, created/expires/revoked timestamps | Token identifies one user; expiry follows the agreed 30-day baseline. Rotation invalidates the old token. Account eligibility is checked on protected user requests. |
| `recording` | Existing ID PK, immutable owner FK and content; add attempt token, attempt deadline, next dispatch time | Status is pending/transcribing/completed/failed. Only transcribing has a current attempt. Claim, completion and failure compare-and-set that attempt. IDs and audio paths are never reassigned to another recording. |
| `recording_usage` | Accepted recording/request ID PK, user FK, accepted timestamp, charged seconds, creation-payload fingerprint | One accepted upload charge per ID, inserted with the recording. No FK requiring a recording to remain present. Charge and fingerprint remain after recording deletion; the rolling query stops counting them after 24 hours. Retain these small receipts initially to reject reuse of deleted IDs without copying audio/transcript content. |
| `ai_session` | Existing ID PK; recording FK with cascade delete; unique recording ID; next message sequence | One chat per recording under the owner-only model. Derive its owner through the immutable recording owner; migrate away the redundant session user column after auditing consistency. |
| `skill`, `ai_session_skill` | Skill ID PK and immutable user FK; unique user/name; join PK(session ID, skill ID), both FKs cascade | Only same-owner skills may be linked. Enforce via the session skill routines under locks and deny direct runtime join writes. Immutable ownership prevents later owner changes from breaking existing links. |
| `ai_turn` | ID PK; session FK cascade; request ID unique per session; state, completion-token digest, deadline, user message ID and nullable assistant message ID | States: running/completed/failed/cancelled/abandoned. A partial unique index permits one running turn per session. Messages belong to the same session, checked by composite FKs. New turns use new IDs. |
| `ai_message` | Existing ID PK; session FK cascade; add sequence unique per session and unique (ID, session ID) for composite references; role/content | Allocate sequence numbers while locking the session. Preserve a turn's user message on failure/abandonment; remove only its empty assistant placeholder. Clear the turn's assistant-message reference before deleting an empty placeholder in the same transaction. Completed content is never removed by abandoned-work cleanup. |
| `external_work` | ID PK; unique deduplication key; kind, target ID/path, due time, claim token/deadline, attempt count, last error | Only durable external effects: audio deletion and external search synchronization/removal. No cascading FK to a deletable recording. Acknowledge/delete after success; a crashed or failed effect remains due for retry. Payload contains only what remains necessary if the target disappears. |

The usage receipt preserves an independently meaningful fact: an upload consumed budget. The external-work row preserves an effect that cannot always be inferred after deletion. Pending transcription is already represented by the recording, so it does not get a second domain queue record. Messenger messages are delivery hints, not the source of truth about unfinished transcription.

Recording ownership is immutable, including in EasyAdmin. Remove owner editing when migrating recording administration; no transfer routine is planned. Skill ownership is also immutable. Audit existing duplicate chats and inconsistent ownership before adding constraints; do not automatically discard conversations to repair them.

For deletion, `delete_recording` first records required external cleanup, then deletes the recording and cascades to its chat, turns, messages and skill links. Skills themselves survive. Usage receipts and cleanup work survive. `clear_ai_session` deletes only that chat and its dependants, invalidating all its completion capabilities. Lock ordering is user (when needed), recording, chat session, then turn/message; related operations use the same order.

## Proposed routine catalogue

Names live under a dedicated `braindump` schema. Signatures below are API sketches: `auth_token` is an opaque application login-session token that PostgreSQL validates to derive the actor; it is never a caller-selected user UUID. `id` values are UUIDs. Chat session IDs are separate from authentication sessions. Public results should expose named fields, not an entire table row that changes whenever a column is added. SQLSTATE values and domain error identifiers should be documented beside each routine.

### Users and login sessions: establish identity before domain migrations

Introduce an `auth_session` table separate from `ai_session`, holding a session ID, unique token digest, user ID, authentication method, credential revision, creation time, expiry and revocation time. Store current account status and roles in PostgreSQL. Use `timestamptz` for new session timestamps. Do not store a serialized Symfony security token as the database identity contract.

| Routine | Inputs and result | Database responsibilities |
| --- | --- | --- |
| `authenticate_password` | login identifier, password → success/token/expiry or generic failure | Verify the password inside PostgreSQL, enforce account eligibility and login throttling, then issue a session atomically. No caller assertion that a password was verified, and no hash returned to PHP. |
| `establish_oidc_session` | verified issuer/subject, email, display name, proposed user ID → token, expiry | Authentication-adapter-only operation, called after PHP validates OIDC. Provision/update the identity under database account-linking rules and issue a session in one transaction. |
| `resolve_session` | auth token → user ID, current roles, expiry | Validate token, expiry, revocation and account status. Public output contains no token digest, password hash or encrypted provider key. Domain routines use the same private resolver internally. |
| `list_auth_sessions` | auth token → own session IDs and metadata | List the user's sessions without returning tokens or digests. |
| `revoke_auth_session` | auth token, target auth-session ID → revoked flag | Revoke an owned session. A repeated logout of the presented token itself may return a no-op after revocation, but that token cannot authorize any other operation. |
| `revoke_other_auth_sessions` | auth token → count | Revoke the user's other sessions while preserving the current one. |
| `replace_auth_session` | auth token → replacement token, expiry | Atomically invalidate the old token and issue a new one without extending the absolute lifetime. Define concurrent replacement as one success; other callers must reauthenticate. |
| `admin_set_user_access` | admin auth token, target user ID, roles/account status → result | Check current database admin authority, update access, and revoke the target user's sessions when access changes. A separate restricted provisioning role covers CLI bootstrap. |

Use `pgcrypto` bcrypt (`bf`) for passwords: hash with `crypt(password, gen_salt('bf', cost))` and verify with `crypt(candidate, stored_hash) = stored_hash`. Set an explicit database-owned cost, initially 12 and benchmarked on the target service. Enforce a maximum of 72 UTF-8 bytes with `octet_length`, rejecting overlong input rather than truncating; this is a byte limit, not a character count. Keep the existing minimum of eight bytes for new passwords. Do not trim or normalize passwords. No legacy hash reader, PHP verification fallback or hash-export routine is needed. [PostgreSQL pgcrypto](https://www.postgresql.org/docs/16/pgcrypto.html)

PostgreSQL should also generate opaque session tokens from 32 cryptographically random bytes, return them only on issuance/replacement, and store SHA-256 digests for lookup. Verify `pgcrypto` availability on the managed service before implementation. Vault remains responsible for API-key encryption; password and session-token hashing belong to PostgreSQL.

Password parameters reach PostgreSQL through bound calls over a protected connection. Exclude passwords and tokens from SQL parameter logs, traces and exception diagnostics. Hashes stay in private database storage. Use generic login failures and a same-cost dummy hash for an unknown account or an account without a password. Apply bounded database login throttling before expensive hashing, supplemented by HTTP request limiting. If a failed attempt updates throttle state, return a typed failure and commit it; raising an exception that rolls back the attempt would defeat the counter.

Keep cookie transport in Symfony with Secure (HTTPS), HttpOnly and an appropriate SameSite setting. Never place tokens in URLs, SQL literals, logs or traces; bind them as parameters and redact database parameter diagnostics too. Enforce expiry and revocation on the server, and replace tokens at authentication/privilege changes. [OWASP session management](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html)

Each protected user request validates its login token, derives the user and checks current ownership/roles inside the operation. Accepted provider completions use the separate bounded turn capability described below; worker operations use their own restricted grants. The ordinary web role may call `authenticate_password`, but cannot call the private session-issuance helper, mutate session tables, fetch credential hashes or enumerate other users' sessions. Only the restricted OIDC adapter may assert an externally verified identity. Serialize password authentication, password changes and account disablement against the same user row so a concurrent reset cannot leave a session authenticated with an obsolete password. Credential revisions remain database-owned.

PostgreSQL determines session lifetime from a documented policy rather than a caller-supplied expiry. Retain the agreed 30-day remembered-login baseline. Document the detailed timeout and rotation behavior when implementing that baseline. Expired rows can be purged later without affecting validity checks. Account disablement and password/access changes revoke sessions; a revoked token cannot start a subsequent protected operation. An operation already authorized may finish, so test and document ordering against concurrent revocation rather than promising cancellation of in-flight work.

Protected reads use `STABLE` PL/pgSQL routines without explicit row or advisory locks. Authorization, current roles, ownership, and returned data use the same statement snapshot. At the application's READ COMMITTED isolation level, revocation committed before the next statement is visible to that statement; an already-running read may finish. Session expiry is evaluated at statement time. Mutations keep their actor/resource locks and validate authority after obtaining them. Independent-connection tests must prove that reads proceed while a writer holds those locks, mutations still wait, and the next read observes committed revocation. [PostgreSQL function snapshots](https://www.postgresql.org/docs/16/xfunc-volatility.html), [READ COMMITTED](https://www.postgresql.org/docs/16/transaction-iso.html)

Listing and recording detail performance are cutover priorities. Keep ordinary pagination separate from the optional search query, with an index on `(owner_id, created_at DESC, id DESC)`. Count matching rows separately from fetching the bounded page of full recording data. Compare against the original PHP code with identical fixtures and independent concurrent clients; record medians, p95, and throughput. The user subsequently requested search investigation too: keep its predicate separate, parse the search expression once, and measure both freshly loaded and settled GIN indexes. Retain the existing write trigger that maintains weighted title/transcript vectors; it does not run during reads. See [measured results and limitations](stored-procedures-benchmark.md).

The local implementation uses `fastupdate=off` specifically on the recording full-text index to favor consistent search reads over batching index updates. A migration also cleans existing pending entries, because changing this option alone does not flush them. In the measured 2 KB transcript fixture, immediate maintenance added about 23 ms across 1,000 changed-transcript writes; this tradeoff remains part of the uncommitted code review. Normal autovacuum remains enabled in application configuration. See [search investigation](search-benchmark.md) and [PostgreSQL's GIN tradeoffs](https://www.postgresql.org/docs/16/gin-implementation.html).

Replace Symfony's remember-me authority with the database session contract at cutover. Symfony may retain transient form/flash/CSRF state, but a cached authenticated user or old remember-me cookie must not recreate a revoked database session. Invalidate old authentication state and require a fresh sign-in; do not import serialized sessions. No connection-global user variable may leak identity between pooled requests.

The OIDC adapter still forms a trust boundary: credentials able to establish sessions from verified claims can impersonate users, and compromised PHP can capture passwords/tokens it handles. Ordinary domain credentials alone must not permit minting sessions without password verification or selecting an actor. Verify the separation with actual runtime roles, not only owner-level tests.

OIDC discovery/signature validation and Vault calls remain outside database transactions. Password verification runs inside the authentication routine; PHP only passes the submitted credentials and handles the result. Remove Symfony password-hasher usage from login, settings, CLI user creation and EasyAdmin. Another client can authenticate with the same SQL API without reproducing password or session rules.

For the single-user cutover, clear the old password hash while preserving the user ID, recordings and other data. A restricted provisioning command prompts for the password without echo and calls the PostgreSQL reset routine to install a new bcrypt hash; the user can choose the same password again. Never embed the password in a migration, shell argument or committed fixture. This needs no old-hash conversion or dual-verification period.

### Recordings and quota: first domain migration

| Routine | Inputs and result | Database responsibilities |
| --- | --- | --- |
| `recording_charge_seconds` | reported duration, byte count → integer seconds | Normalize implausible duration; calculate `max(duration or 0, floor(bytes / 40000))`. Preserve today's rounding initially. |
| `recording_quota_remaining` | auth_token → remaining seconds | Calculate the rolling 24-hour total against 86,400 seconds, using the same charge definition as creation. This is advisory UI information. |
| `create_recording` | auth_token, recording ID, title, relative audio path, MIME type, bytes, reported duration → ID, status, remaining seconds | Validate metadata; lock the user's quota serialization row; recompute usage; reject excess; insert a pending recording and its independent usage receipt atomically; mark transcription dispatch due immediately. |
| `retry_recording` | auth_token, recording ID → status | Enforce ownership and failed → pending; clear the previous error; mark transcription dispatch due immediately in the same transaction. |
| `claim_transcription` | recording ID → claimed flag, attempt token, audio path | Worker-only operation; atomically claim pending work or replace an expired transcription attempt and issue a fresh token. Duplicate or ineligible delivery produces a documented no-op. |
| `complete_transcription` | recording ID, attempt token, transcript, suggested title → applied flag, resulting status | Accept only the current attempt; store the result; clear stale errors; fill a title only if still blank; record external work to perform. |
| `fail_transcription` | recording ID, attempt token, error → applied flag | Accept only the current attempt; set failed and retain audio. |
| `delete_recording` | auth_token, recording ID → deleted flag | Enforce ownership; retain cleanup intent before deleting related data; preserve the independent usage charge until it ages out of the rolling window. |

No generic `set_status()` entry point: that would leave transition rules in every caller. No HTTP response strings in SQL; PHP maps documented failures to HTTP responses and translated messages.

The upload operation should use a short transaction at READ COMMITTED: lock the user's row first, then run the aggregate as a subsequent statement, then insert. Every operation changing counted usage must follow the same lock convention. Use a consistent lock order, bounded lock waits, and transaction-level retries for deadlocks/serialization failures where appropriate. Row locks last until the transaction ends, which is why AI calls cannot sit inside these transactions. [PostgreSQL locking](https://www.postgresql.org/docs/16/explicit-locking.html)

Capture the quota evaluation time once after acquiring the lock. Use a private helper accepting a timestamp for deterministic boundary tests; the public upload API must not let callers choose their quota window. Preserve the existing inclusive lower boundary. Index the usage ledger by user and charge timestamp for the rolling-total query.

IDs can remain caller-generated UUIDs, preserving current UUIDv7 behavior without requiring a newer PostgreSQL server. Creation uses the independent usage receipt for duplicate-request detection: the same ID/payload with an existing recording returns that result without charging twice; conflicting reuse is rejected. If the recording was deleted, return a terminal deleted result instead of recreating it. PHP reuses the ID when retrying a transaction and never overwrites or deletes an already-accepted audio file during a duplicate request.

**Agreed quota policy:** accepted upload charges survive recording deletion until they age out of the rolling 24-hour window. Use a small usage ledger recording actor, timestamp and charged seconds independently of the recording's lifetime. Deleting a recording does not restore the abuse budget. This is an intentional behavior change.

**Attempt recovery:** use a bounded processing deadline and an expiring database attempt, with the attempt deadline longer than the enforced PHP/subprocess operation timeout by a safety margin. No heartbeat mechanism is required initially. On expiry, reconciliation makes the recording dispatchable again, and the next claim replaces its token. A late worker cannot complete or fail a replacement attempt. Lease and execution-timeout values are operational settings tested together; no database transaction remains open during processing.

### Chat and skills: second domain migration

| Routine | Inputs and result | Database responsibilities |
| --- | --- | --- |
| `start_ai_session` | auth_token, recording ID, requested skill IDs, proposed session ID → session ID, created flag | Verify ownership and stored key presence; atomically get/create the session; initialize skills only for a newly created session. |
| `set_session_skills` | auth_token, session ID, skill IDs → accepted skill IDs | Verify session ownership; deduplicate/filter the user's skills; atomically replace the selection. Preserve today's silent filtering initially. |
| `begin_ai_turn` | auth_token, session ID, request ID, content → turn ID, completion token, message IDs, ordered history and selected skill data | Validate nonblank content and ownership; prevent conflicting active turns; atomically record the user message and pending assistant reply. |
| `finish_ai_turn` | turn ID, completion token, content → applied flag | Provider-adapter-only command: save the matching running turn while its capability is valid, independently of login expiry/revocation; remove an empty response as today. |
| `fail_ai_turn` | turn ID, completion token → applied flag | Provider-adapter-only command: mark the matching running turn failed and remove its placeholder, preserving the user message. |
| `cancel_ai_turn` | auth_token, turn ID → cancelled flag | Verify current ownership, cancel the running turn and invalidate its completion token; preserve the user message. |
| `clear_ai_session` | auth_token, session ID → deleted flag | Delete the session and dependent rows; late completions cannot recreate it. |
| `create_skill`, `update_skill`, `delete_skill` | auth_token, skill ID, relevant content → ID/result | Enforce ownership, nonblank name/instructions, length and per-user uniqueness; maintain timestamps. |

Use the data model above: one chat per recording, immutable recording ownership, same-owner skill selection, and explicit per-session message sequences. Audit duplicates before adding the unique recording constraint. Allocate sequence numbers under the chat-session lock rather than relying on timestamp order.

Chat ownership is derived from the recording rather than duplicated in the chat row. Skill-selection routines lock and verify the relevant rows before changing links; private table writes are unavailable to runtime roles. Enforce message/turn session consistency with composite foreign keys and the single-running-turn rule with a partial unique index.

**Agreed chat policy:** enforce completed-recording eligibility in the routine and allow one active turn per chat session, with expiry/recovery and a stable request ID for duplicate HTTP submissions. The current UI only exposes chat on completed recordings, but `startChat()` does not enforce that status; these rules become database guarantees.

A duplicate turn request with the same content returns the existing turn status/result without starting another provider call or reissuing its secret completion token. Reject reuse of the request ID with different content. If the first caller disappears before handing off generation, deadline recovery abandons the turn and a deliberate retry uses a new request ID.

Capture the history and active skill data for a turn in its short start transaction. PHP composes the provider prompt and streams the response after committing. Changes to skills during streaming apply to the next turn. No database connection should remain in a transaction for the duration of a completion.

### Accounts, administration and queries: complete the boundary

| Candidate | Proposed treatment |
| --- | --- |
| Private OIDC provisioning helper | Called by `establish_oidc_session`; find/create by verified issuer and subject, update the existing identity's display name, and reject an email collision with a different account. Never auto-link by email. Backfill the existing subject-only identities using the configured issuer after checking it; do not infer an issuer from email. |
| `create_local_user(...)` | Shared internal logic for CLI and admin creation; receives the password and hashes it in PostgreSQL. Require an admin session for interactive creation or restricted provisioning credentials for CLI bootstrap. SQL owns password policy, uniqueness and stored-field validity. |
| `update_user_profile(auth_token, display_name)` | Owns nonblank and length rules and persistence. |
| `set_ai_credentials(auth_token, provider, ciphertext)` | Stores provider selection and ciphertext after verifying the session and ownership; supports explicit clearing. PHP invokes Vault in production or the existing local encryption adapter. No Vault token, encryption key or provider plaintext is stored in SQL routines. |
| `get_ai_credentials(auth_token)` | Return only the current user's provider/ciphertext to the restricted provider adapter. PHP asks Vault to decrypt it for the provider call; account/profile reads do not expose it. |
| `change_password(auth_token, current_password, new_password)` | Validate the session, verify the current password, validate/hash the new password, increment the credential revision and revoke sessions atomically in PostgreSQL. Require sign-in with the new password afterwards. |
| `admin_reset_password(admin_auth_token, user_id, new_password)` | Validate current database admin authority, validate/hash the new password and revoke the target user's sessions atomically. A separate provisioning-role entry point uses the same private reset logic for bootstrap and the single-user cutover. |
| Admin user/recording commands | Replace EasyAdmin's direct ORM writes with explicit privileged operations. Remove owner editing: recording ownership is immutable. Admin edits to allowed fields use explicit commands with current database admin authorization. |
| Search, listing and resource reads | Add `search_recordings(auth_token, query, limit, offset)`, `list_recordings(auth_token, ...)` and owned-resource reads when migrating each domain. Repositories wrap those calls; the ordinary web role must not retain unrestricted table SELECT as a session/ownership bypass. Preserve ranking in returned results; the current second ORM query has no explicit rank ordering. |

Keep current case-sensitive email comparison and uniqueness; no email-normalization migration is included. Preserve current whitespace and Unicode validation semantics with examples; PHP `trim()` and SQL trimming expressions must not be assumed identical.

Keep the existing PL/pgSQL search and Messenger notification functions, moving their maintained definitions into dedicated SQL source files through new migrations. Preserve their trigger behavior and keep queue notification maintenance separate from domain rules.

## External effects and ORM integration

The database owns desired state; PHP performs external effects. The existing supervised Messenger transcription worker handles recovery for all domains. It reconciles on startup, on notifications, and after a bounded wait (60 seconds while idle; while busy, at the next message boundary after a minute). A notification is a wake-up hint; missing one cannot lose work. Each pass uses bounded batches so a failing effect cannot prevent other work from progressing.

| Observable state | Reconciliation action |
| --- | --- |
| Pending recording, or expired transcription attempt, whose dispatch is due | Dispatch a Messenger hint carrying the recording ID. Persist the next dispatch time only after successful dispatch; a crash before that update may duplicate delivery. Revisit still-unclaimed work on the next due pass. The handler's atomic claim prevents duplicate active attempts. |
| Running AI turn past its processing deadline | Lock the turn, mark it abandoned, invalidate the completion token and remove its empty assistant placeholder. Preserve its user message. Do not automatically make another paid AI call; a fresh user request starts a new turn. |
| Due external work with no live claim | Atomically claim with an expiring token, perform the effect outside a transaction, and acknowledge using that token. Retry failures with bounded exponential backoff; an expired claim is reclaimable. Record/log errors while allowing unrelated work to continue. |
| Old unreferenced audio file | Remove only after the upload grace period and after excluding an active uploader, as described below. |
| Expired/revoked login session past cleanup retention | Delete the row; expiry checks already made it invalid, so cleanup timing has no authorization effect. |

The reconciler dispatches through the existing Messenger transport and performs short cleanup effects. Reconciliation and transcription share the existing worker process, so cleanup waits for an active transcription to finish; inline chat remains in the request process. Recovery is a single lifecycle mechanism, not separate cron jobs for every failure case. Worker-only database routines select/claim due work and finalize token-matched outcomes; HTTP endpoints never receive those permissions.

Creation persists the pending recording and usage receipt atomically; that row is enough to rediscover transcription even if the request dies before dispatch. Completion/deletion persists `external_work` in the same transaction as the domain change. Keep that small outbox mandatory for effects whose intent would otherwise disappear. Do not store a second transcription job state in it or put PHP/Messenger serialization in the domain contract.

Audio upload uses a unique path and holds an exclusive per-file lock from staging through the database creation outcome. The orphan pass only considers files older than the bounded upload/transaction deadline plus margin, takes the same lock non-blockingly, and rechecks that no recording references the path before deletion. Verify shared-storage lock behavior in the integration environment; do not run orphan cleanup until this exclusion is demonstrated. Never overwrite an accepted file on request replay. After an ambiguous commit result, resolve the request ID through the database before removing the file.

External search work stores the recording ID and serializes effects for that target. At execution it reads current state: index a current recording or remove an absent one. If state changes during the network call, leave/schedule another pass rather than acknowledging a newer change with an older claim. This prevents an old indexing task from undoing a later deletion. PostgreSQL's built-in search trigger needs no external work record.

Keep current audio retention semantics: completed with a nonblank transcript permits cleanup; failed or empty transcription retains the audio. Suggested title generation and its fallback remain PHP text-processing policy initially; SQL decides whether a suggestion may replace the stored title.

Introduce small DBAL adapters such as `AuthSessions`, `RecordingCommands` and `AiSessionCommands`, with parameterized calls and typed result mapping. Protected reads use token-validating SQL APIs and return DTOs or explicitly hydrated results, without unrestricted ORM lazy loading. During migration, refresh affected managed state or return fresh DTOs after SQL writes; calling `find()` again can return the same cached entity. Never subsequently flush stale managed values over the database result. [Doctrine identity map](https://www.doctrine-project.org/projects/doctrine-orm/en/3.6/reference/working-with-objects.html)

An accepted AI turn receives a random completion capability whose digest is stored on that turn and whose lifetime is bounded by the processing deadline, independently of the login session. Only the provider adapter can submit it, and only to complete/fail that exact turn; it cannot read another resource or start new work. Login expiry or logout blocks new user requests but does not discard an already-authorized result. Explicit turn cancellation or chat/recording deletion invalidates completion. Completion, cancellation and abandonment lock the same turn and use conditional state changes; retries of a successful identical completion are harmless, while different content or a terminal cancelled/deleted turn is rejected. Reading the saved result requires a current login.

Each domain cutover includes controllers, workers, CLI, EasyAdmin and protected reads. Remove its old ORM persistence/read paths and revoke obsolete direct table grants in that same slice. A slice is not complete while a bypass remains. The final stage audits these boundaries; it does not finish incomplete migrations.

## Dedicated files and repeatable releases

Proposed layout:

```text
database/
  routines/auth/resolve_session.sql
  routines/auth/authenticate_password.sql
  routines/users/change_password.sql
  routines/users/update_user_profile.sql
  routines/recordings/create_recording.sql
  routines/recordings/recording_charge_seconds.sql
  routines/chat/start_ai_session.sql
  routines/skills/set_session_skills.sql
  triggers/recording_search_update.sql
  triggers/notify_messenger_messages.sql
  manifest.json
  README.md
migrations/
  Version....php
  sql/<version>/up/create_recording.sql
  sql/<version>/down/create_recording.sql
tests/database/
  auth/sessions.sql
  auth/passwords.sql
  users/access.sql
  recordings/quota.sql
  recordings/transitions.sql
  chat/sessions.sql
  security/permissions.sql
tests/DatabaseConcurrency/
  RecordingQuotaTest.php
docker/postgres-test/Dockerfile
bin/db-dev
```

Each editable SQL file contains one complete PL/pgSQL function declaration and is the current source of truth. Include purpose, signature, permissions, error identifiers, locking convention and retry behavior in its comments. The manifest explicitly orders dependencies. No source-language generator is required.

Keep Doctrine Migrations as the release coordinator. A proposed freeze command copies changed definitions into immutable versioned SQL snapshots and generates migration references. Old migrations must never read current editable routine files: otherwise replaying an old release would execute future code. Down snapshots restore the prior routine where rollback is supported. CI compares replayed definitions/signatures/permissions with current sources and rejects drift.

Use `CREATE OR REPLACE` for body changes. PostgreSQL does not let it change argument types or the return type; explicitly replace affected signatures and dependencies through migrations when necessary. [CREATE FUNCTION](https://www.postgresql.org/docs/16/sql-createfunction.html)

Use a coordinated cutover of database routines and PHP callers, pausing old web/worker processes as needed. No overlapping API versions or multi-release compatibility choreography is required for the current single-user application. Still test fresh installation and migration from the preceding schema with representative data: dropping backward compatibility does not mean discarding recordings or compromising migration replay. Prefer a forward corrective migration for data changes that cannot honestly be reversed.

Test dump/restore into PostgreSQL with pgcrypto, without booting Symfony or mounting application source, then invoke a domain operation through SQL. A future client should need the documented database API, not the PHP entity lifecycle, to maintain valid data.

## The development loop

Build a dedicated PostgreSQL 16 test image with pgcrypto, pgTAP and `plpgsql_check`, with versions pinned in the development tooling. Only pgcrypto is an additional production extension dependency; pgTAP and the checker are test tools.

Proposed commands, not available yet:

```bash
bin/db-dev up
bin/db-dev apply recordings/create_recording
bin/db-dev check
bin/db-dev test recordings/quota
bin/db-dev watch recordings
bin/db-dev shell
bin/db-dev freeze
bin/db-dev verify-release
```

`up` builds the disposable test database from migrations. `apply` reloads edited SQL and dependencies in one transaction, stopping on the first error. `check` validates the manifest and runs the PL/pgSQL checker against installed routines. `test` executes a focused pgTAP file. `watch` reloads, checks and runs the selected suite on save without rebuilding the image or full schema. `shell` opens psql against that explicitly selected test database. Schema changes use migrations, not routine reloads.

Use pgTAP for SQL-level assertions: results, SQLSTATEs, row changes, constraints and permissions. Each ordinary SQL test file starts a transaction, creates minimal fixtures and rolls back. Use runtime roles when testing actual routine permissions, not only the migration owner. `pg_prove` provides focused file execution and readable failure output. Expected SQL errors use pgTAP exception assertions so the transaction remains usable. [pgTAP documentation](https://pgtap.org/documentation.html), [pg_prove](https://pgtap.org/pg_prove.html)

Run `plpgsql_check` against installed routines to catch SQL/type mistakes beyond basic creation-time validation. It complements runtime tests and does not prove correct locking or permissions. Exercise nullable inputs, UUIDs, timestamps, byte values and trigger behavior through the installed routines. [plpgsql_check project](https://github.com/okbob/plpgsql_check)

Proposed usability target: a focused warm edit/check/test cycle under two seconds on the development machine, measured during the first slice. No promise about cold container startup. Provide one copyable SQL call and one focused test invocation per routine. Use consistent SQL formatting and ordinary editor SQL support; no custom IDE dependency.

Test database selection must be explicit and fail closed. Use separate test credentials and a database marker checked before destructive setup; `APP_ENV=test` alone does not establish isolation. Support one database per parallel test worker. Consolidate the two PHPUnit configuration files and replace implicit SQLite schema creation as part of this workflow.

### Regression cases that matter

| Suite | Essential cases |
| --- | --- |
| Passwords | Creation/login/change/reset through SQL, wrong current password, unknown account and passwordless account, minimum length, exactly 72 bytes accepted and 73 rejected including multibyte input, distinct salts, no plaintext/hash exposure, failed-attempt throttle persistence, password-reset/login races and revocation. |
| Users and auth sessions | Valid/invalid/expired/revoked tokens, account disablement, current roles, session replacement races, cross-user revocation, credential revision checks, concurrent OIDC provisioning, email collisions, issuer separation, no ordinary-role unverified session issuance or hash access. |
| Quota | Null/implausible durations, byte-floor rounding, exact limit, exact 24-hour boundary, different users, duplicate requests, deletion does not restore quota, two uploads that individually fit but jointly exceed the limit. |
| Transcription | Legal/illegal transitions, duplicate delivery, expired attempt rediscovered after restart without a notification, stale completion, cleared errors, manual title preservation, failure and empty-text audio retention. |
| Chat | Concurrent starts yield one session, foreign skills excluded, stable ordering, duplicate turn submission, busy session, abandoned turn, clear/cancel during streaming, capability isolation, expiry/logout during generation, late completion. |
| Integrity/permissions | Direct invalid writes fail; ordinary roles cannot bypass routines; protected read APIs work without table SELECT; one user cannot operate on another's rows; owner changes are rejected; admin paths obey their explicit rules. |
| Integration | PHP maps errors correctly, refreshed reads show SQL changes, cookies/logout/remember-me use database validity, stale Symfony identity cannot restore access, pooled connections do not leak identity, accepted chat completion survives login expiry/logout, but cancellation/deletion blocks it, provider failure recovery, post-commit dispatch retries, filesystem cleanup retries, Vault ciphertext remains compatible. |
| Recovery | Missed notification, dispatcher crash before/after enqueue, expired cleanup claim, repeated file deletion, active upload excluded from orphan cleanup, ambiguous upload commit, stale search indexing after deletion, one failed effect does not starve others. |
| Release | Empty database migration, preceding-schema migration preserving user data, single-user password reset and fresh login, source/snapshot agreement, dump/restore and password authentication without Symfony. |

Concurrency tests need independent database connections and explicit synchronization barriers. Implement those with PHPUnit/DBAL using committed fixtures in an isolated database; a single rolled-back pgTAP transaction cannot simulate competing clients. Assert both returned outcomes and final persisted state. Use committed isolated fixtures for notification/commit tests as well.

Reuse existing PHPUnit upload/quota and handler retention tests as application regression coverage. Keep pure PHP tests for provider adapters and presentation. Database tests run without the web server, Mercure, Whisper, or AI API keys.

Local and CI database tests should run against the same test image. Existing cloud post-deploy PHPUnit can remain as a smoke/integration layer on an explicitly disposable test database. Do not assume pgTAP or `plpgsql_check` is supported on the managed service: run those in the container CI job, and keep cloud integration tests independent of test extensions.

## Permissions and operational conventions

To make the database authoritative, ordinary application roles should eventually have EXECUTE on approved commands and protected read APIs, without direct domain-table writes or unrestricted protected-table reads. Separate web, OIDC-adapter, provider-adapter, worker, migration-owner and administrative capabilities where platform grants permit. The web role can authenticate a password through the controlled routine; only the OIDC adapter may establish sessions from externally verified claims. The provider adapter receives only the credential access needed for its authenticated user; it cannot issue sessions. Messenger's infrastructure-table access is separate from domain writes.

Use narrowly scoped `SECURITY DEFINER` functions for protected reads as well as writes, with ownership/session checks inside the operation. Their non-superuser owners receive only the table privileges needed by that API. Use invoker rights for pure calculations or helpers that need no elevated access. Fix a trusted `search_path` with `pg_temp` last, schema-qualify objects, and remove default PUBLIC execution grants in the creation transaction. This lets callers use the API without receiving direct protected-table SELECT. [PostgreSQL function security](https://www.postgresql.org/docs/16/sql-createfunction.html)

PL/pgSQL routine installation does not require superuser privileges. Use the migration role with the necessary schema/language permissions and keep ordinary runtime grants bounded. The live application role cannot create roles, so provision the intended web/worker/admin role separation through supported service configuration or a verified administrative path.

User-facing routines accept `auth_token` and derive the actor internally. Worker routines use distinct grants and scoped attempt/work identifiers. Admin routines validate current database roles from an admin session; privileged bootstrap/provisioning credentials are separate from the ordinary web role. Private actor-based helpers must not be executable by ordinary callers. Verify that grants and connection configuration actually enforce these boundaries on the managed service.

Use set-based statements, parameterized calls and explicit types. Mark mutation routines VOLATILE; only mark a calculation IMMUTABLE if it truly depends on its arguments. Avoid dynamic SQL for these fixed-schema operations and avoid swallowing unexpected errors. Do not log transcripts, credentials or whole parameter payloads as routine diagnostics.

Record operation name, duration and SQLSTATE in PHP. For slow routines, inspect their inner statements with `EXPLAIN (ANALYZE, BUFFERS)` in disposable data; `ANALYZE` executes writes. `auto_explain.log_nested_statements` can expose statements inside functions when the environment permits it. [PostgreSQL auto_explain](https://www.postgresql.org/docs/16/auto-explain.html)

Existing timestamps are without time zone. Establish UTC consistently during the first slice; propose a separate audited conversion to `timestamptz` only after confirming the meaning of existing values. Do not combine an assumed historical time-zone conversion with a quota refactor.

## Delivery order and decisions

1. **Workflow foundation, after plan validation:** enable pgcrypto through the proposed service configuration and verify installation after deployment; create the PostgreSQL test database, dedicated PL/pgSQL source files, immutable SQL snapshots, pgTAP runner, PL/pgSQL checker, watch command and CI entry point. Prove the loop with quota calculation and the existing search/notification functions. Done when a SQL edit produces an understandable database test failure without starting Symfony and release replay reconstructs the same definition.
2. **Passwords, users and login sessions:** implement the identity/session data model and verify role/pgcrypto availability; implement bcrypt hashing/verification, account management, credential revisions, session issuance/resolution/revocation and OIDC provisioning. Convert login/logout, remember-me, settings, user administration and CLI provisioning to the SQL API. Reset the single user's password and invalidate old sessions at cutover, with no legacy-hash support. Keep PHP OIDC verification and Vault encryption. Done when SQL alone can authenticate a password and enforce session validity, unverified issuance is restricted, all account callers use the new API, obsolete account/session grants are removed, and password/account/session tests pass.
3. **Recordings:** implement the independent usage ledger with charges surviving deletion; migrate upload, retry, worker transitions, deletion, protected reads and affected admin edits together. All user calls use the session API. Implement the shared reconciler, attempt recovery and mandatory external-effect outbox. Remove owner editing, old ORM paths and direct recording/usage grants in this slice. Done when concurrency/recovery tests pass and every recording access uses the agreed boundary.
4. **Chat and skills:** enforce completed-recording eligibility and one active turn per session; audit duplicates; migrate all session/message/skill reads and writes. Remove obsolete chat/skill ORM paths and direct grants in this slice. Done when concurrent starts, cancellation/deletion, login expiry and late replies preserve valid state.
5. **Audit the completed boundaries:** verify there are no remaining direct ORM access paths or obsolete grants, exercise all admin commands, and prove dump/restore and client independence. Any bypass fails its owning slice's acceptance criteria; this stage introduces no deferred migration work.

Each area is implemented and tested as a complete slice with its callers updated together. The foundation comes first because development ergonomics are part of the architecture's acceptance criteria.

Agreed choices:

- PostgreSQL is required for local development, deployment and tests; retire SQLite compatibility.
- PL/pgSQL is the language for project-owned stored functions and trigger bodies; use dedicated SQL files, pgTAP and a PL/pgSQL checker. Enable pgcrypto explicitly through PostgreSQL service configuration only after the plan is validated.
- PostgreSQL owns user and login-session management, and derives the actor for protected operations from a validated session token.
- PostgreSQL also owns password hashing/verification using pgcrypto bcrypt. No backward compatibility is required: reset the single production user's password and require fresh sign-in at cutover.
- Vault continues to perform production encryption/decryption through the PHP adapter. Do not move API-key encryption or key custody into PostgreSQL.
- Retain the 30-day remembered-login baseline; require fresh sign-in at cutover.
- Retain upload charges after recording deletion until they age out of the rolling 24-hour abuse ceiling, using an independent usage ledger.
- Require completed recordings for chat and allow one active turn per chat session.
- Make routines the only ordinary write path, including admin tools, with distinct privileged commands and verified platform grants.
- Follow the delivery order above: workflow foundation, users/login sessions, recordings, then chat/skills and a final audit of completed access boundaries.

The product choices and all five architecture-review corrections are agreed, including protected definer reads, completion capabilities, concrete data invariants, unified recovery, and complete per-domain cutovers. The user subsequently authorized implementation and disposable preview-environment testing. The user reviewed the code and authorized local commits, then authorized a new data-copy preview and deployment to that preview on 2026-09-10. Production deployment is not authorized. Local recovery, role checks, migration replay and restore checks now pass; preview cutover validation is in progress.


### PHP simplification follow-up (2026-09-09)

The retained ORM model has been replaced by immutable `App\Model` read models, and fixtures now use guarded DBAL inserts. Skills send values directly to SQL commands; duplicate search work, the recording presentation voter, obsolete quota constants, and inactive EasyAdmin wiring have been removed. Password and OIDC login completion share cookie/session rotation after their respective authentication boundaries. These changes preserve the SQL API and its enforcement rules. Application PHP is down 687 net lines against the original application, excluding migrations and tests; see [accounting](php-simplification-audit.md) and [performance measurements](simplification-benchmark.md). The broader cutover checks listed above remain pending.


### Recovery and release completion (2026-09-10)

Uploads, durable audio deletion and orphan cleanup now share a PostgreSQL session advisory lock for each audio path. Orphan cleanup rechecks age and database references while holding the lock, retains recent files for ten minutes, and deletes at most fifty orphans per pass. Independent-connection tests cover active-upload exclusion and lock release on connection closure. Filesystem locks are no longer used for cross-container exclusion.

The unpublished migration drafts have been consolidated into a foundation migration and an atomic domain cutover. Future freezes snapshot only changed routines. `bin/db-dev ci` checks runtime capability separation (including DDL and cross-role access), fresh migration replay and a database-only dump/restore authentication smoke test. `app:reset-password` supports a hidden prompt or stdin for the single-user password cutover. Automated CI can mark only its own empty development database; cloned user-data previews cannot enter the destructive PHPUnit setup.


### Preview cutover validated (2026-09-10)

The data-copy preview `sp-cutover-2026-09-10` successfully deployed through the migration and endpoint-access hooks after correcting managed default EXECUTE grants. Copied recording content fingerprints were unchanged. Password reset, real HTTPS login, recording listing/details/status, profile/skill pages, non-admin denial and revocation after another reset passed. A live app/worker probe confirmed shared advisory-lock exclusion; synthetic domain API fixtures passed and were rolled back. The local suite now has 84 SQL assertions and 36 PHP tests / 117 assertions, plus fresh replay and dump/restore checks.

See [preview validation](preview-cutover-validation.md) for exact coverage, deployment findings and limits. Implementation and preview verification are complete for these paths. Production cutover remains a separately authorized operation; no production password reset, database mutation or code deployment was performed.

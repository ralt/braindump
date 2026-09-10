# PHP simplification audit

## Cutover completion accounting (2026-09-10)

After adding audio locking/orphan recovery, password-reset and guarded CI preparation commands, and broader access checks, application PHP is **3,235 lines versus 3,804 originally: 1,357 added, 1,926 deleted, net -569**. The 118 lines added after the simplification snapshot below support these remaining durability/cutover responsibilities. PHP migration wrappers are +89 after consolidating unpublished drafts; tests are +213. Reproduce against the original revision with `bin/php-line-stats e01723e`.

The following sections retain the earlier measurements and explain the original mismatch rather than silently replacing that history.

## Implemented simplification (2026-09-09)

The application now has **3,117 PHP lines versus 3,804 before the stored-procedure work: 1,239 added, 1,926 deleted, net -687 (-18.1%)**. This includes all new application files and excludes migrations, tests, benchmarks, SQL, templates, configuration, and dependencies. The simplification itself removes 674 net application lines from the audited 3,791-line implementation below.

- Replaced five mutable ORM entities with five immutable read models (214 lines, including hydration and presentation helpers). There is no application entity manager, persistence mapping, relationship collection, or setter layer. PostgreSQL commands own mutations.
- Converted fixtures to explicit guarded database inserts and reads. Quota receipts are now part of recording fixture creation rather than a hidden side effect of logging in.
- Skill forms pass values to database commands directly and preserve submitted values on validation errors.
- Removed the recording voter and its two presentation checks. These templates receive owner-authorized database reads; mutations independently authorize in PostgreSQL. HTTP CSRF protections remain.
- Removed obsolete quota constants and the extra listing/search query in the controller. Search requests now use only the selected search provider.
- Unified password/OIDC session-cookie completion after successful authentication, including previous-session revocation and Symfony session-ID rotation.
- Disabled ORM and removed unused EasyAdmin bundle, route, and template wiring. Their Composer packages remain installed, including for the historical baseline benchmark; this count makes no dependency-size claim.

Validation: 76 pgTAP assertions, manifest/PL/pgSQL checks, fresh migration replay, and 34 PHP tests with 104 assertions. Added browser coverage for search ownership/pagination, skill creation/editing/validation, and chat rendering, plus a validated-OIDC completion test covering revocation, cookie attributes, and session rotation. The OIDC completion test does not simulate external identity-provider token validation.

PHP line accounting from `bin/php-line-stats`:

| Scope | Added | Deleted | Net |
|---|---:|---:|---:|
| Application (`src/`) | 1,239 | 1,926 | **-687** |
| Tests | 385 | 250 | +135 |
| PHP migration wrappers | 557 | 0 | +557 |
| PHP benchmark runner | 113 | 0 | +113 |

SQL routine and migration-snapshot lines are separate and are not represented as PHP savings. See [simplification benchmark](simplification-benchmark.md) for runtime measurements.

This pass simplifies the PHP boundary while leaving database invariants and protected read/write routines intact. It does not close the remaining upload-lock/orphan-recovery, migration-consolidation, restore, or hosted-role/cutover checks. No commit, push, or deployment was performed in this pass.

## Original audit (before this pass)

Measured against HEAD (`e01723e09f0d071cad2f440190b2d6a576da6049`), including untracked application PHP, excluding migrations, tests, benchmark code, templates, configuration, dependencies, and SQL. Counts are physical lines including comments and whitespace; they measure size, not business-rule complexity.

Application PHP went from 3,804 to 3,791 lines: 1,077 added, 1,090 deleted, net -13. The earlier suggestion that new functionality primarily explained this result was too broad. Much of the added code replaces framework services or bridges old object models to the database API.

Exact directory reconciliation:

| Area | Before | After | Net |
|---|---:|---:|---:|
| Controllers | 1,063 | 812 | -251 |
| Repositories | 198 | 0 | -198 |
| Search providers | 301 | 164 | -137 |
| Transcription handler | 167 | 125 | -42 |
| **Subtotal shrinking areas** | **1,729** | **1,101** | **-628** |
| Database adapters | 0 | 262 | +262 |
| Entities | 732 | 805 | +73 |
| Security | 127 | 221 | +94 |
| Services | 344 | 440 | +96 |
| Commands | 642 | 701 | +59 |
| Error listener | 0 | 31 | +31 |
| **Subtotal growing areas** | **1,845** | **2,460** | **+615** |
| Unchanged areas | 230 | 230 | 0 |
| **Total application PHP** | **3,804** | **3,791** | **-13** |

These are directory net changes, not a claim that all 628 removed lines were business rules. For example, the search reduction includes deleting the 87-line SQLite provider. Controller changes include comments, transport logic, and formatting.

The eleven new application files total 596 lines:

| New responsibility | Files | Lines |
|---|---|---:|
| Recording/chat/skill SQL adapters | RecordingCommands, AiSessionCommands, SkillCommands | 162 |
| Session/authentication integration | AuthSessions, DatabaseAuthenticator, OidcSessionCookie | 184 |
| Capability connections and grant verification | Connections, DatabaseAccessCommand | 96 |
| Recovery orchestration | WorkReconciler, ReconcileWorkCommand | 123 |
| SQL error to HTTP translation | DatabaseDomainErrors | 31 |
| **Total new files** | | **596** |

The already-tracked application files shrank by a net 609 lines. Adding the 596 new-file lines yields the same net reduction of 13. These two tables are alternative decompositions of the same diff and must not be added together.

The causes are concrete:

1. **I retained the old object model and added a new loading mechanism.** All five entity classes still carry Doctrine mappings, mutable setters, relationship collections, and constructors for ORM-style creation. The SQL adapters then call new `fromDatabase` methods to reconstruct those objects. The entities grew by 73 lines instead of shrinking. Test fixtures still use EntityManager persistence, so removing ORM now requires converting fixtures as well as application consumers. `SkillController` still builds and mutates a Skill before its adapter extracts the values again. `User` still has the old plain-password form property/accessors; `AiSession` retains a user property even though ownership now derives from recording. Some relationship fields are not initialized by SQL hydration, so this is more than a cosmetic size issue.

2. **Previously configured framework functionality became repository-owned PHP.** Baseline security configuration enabled Symfony form login, logout, remember-me, its user provider, and password hashing. Those features existed, but their implementation lived in dependencies, outside the application line count. Database-issued sessions require a replacement authenticator/cookie bridge. The new authentication integration files total 184 lines; the existing OIDC provider shrank by 33. This is replacement implementation, not 184 lines of new user-facing functionality. Some HTTP integration is necessary; its current structure and duplication are still reviewable.

3. **I added a database adaptation layer without completing the presentation-model cleanup.** The recording/chat/skill wrappers total 162 lines, with another 43 for capability connections. Named adapters can be useful, but reconstructing mutable entities simply to read values back or render them adds conversion work. Error handling also overlaps between domain-specific wrappers, the central SQL error listener, and controllers. These layers should be reviewed together, rather than deleting the adapters and scattering SQL into controllers merely to lower the count.

4. **Some new resilience and verification scope really did add PHP.** The reconciler and its command total 123 lines; the new grant-check command is 53 lines. The database decides durable state, but PHP still performs filesystem/search/Messenger effects. Role separation and grant verification are new infrastructure, not proof that ownership checks were previously absent. These additions explain part of the total, not all of it.

5. **There is leftover duplication and dead scaffolding.** RecordingController still declares unused PHP quota constants after quota enforcement moved to SQL. RecordingVoter remains for two template checks even though those views receive owner-authorized recordings from the DB. Its remaining presentation use must be accounted for before deletion. The controller also currently calls `listing` and then the search provider for a search request, which duplicates the database search for the PostgreSQL provider. This duplicate controller work was outside the service-level benchmark. Transport checks such as CSRF, upload size protection, and rendering decisions should not be deleted indiscriminately: they serve the HTTP boundary, rather than replace database enforcement.

The original expectation was reasonable. Moving policy into the database should let application models and callers become simpler. The current implementation achieves database enforcement but preserves too much of the former application structure. A large reduction is not automatic, especially when replacing configured framework behavior, but the flat result is not an unavoidable property of stored procedures.

The next simplification pass should:

- Convert ORM-based test fixtures to guarded database fixtures, then remove application entity mappings and obsolete setters/relationships. Use small read models with explicit data and only the presentation behavior callers need. Keep the Symfony user interface integration.
- Pass validated request values directly to named database commands rather than mutate an entity and unpack it again.
- Consolidate cookie completion/error translation where the password and OIDC paths have identical responsibilities, retaining their separate authentication boundaries.
- Remove unused quota scaffolding and redundant presentation authorization only after checking callers; retain required CSRF and transport protections.
- Remove the duplicate search call and verify full HTTP routes, since the service benchmark did not include that controller overhead.
- Keep genuinely required external-effect execution and capability checks. Recount after the coherent cleanup; do not target a promised line reduction by compressing formatting or moving application boilerplate into test helpers.

This audit changed documentation only. It does not complete the pending upload-lock correction, orphan recovery, deployment-role verification, migration cleanup, or other remaining cutover work. No commit or push was performed as part of the audit.

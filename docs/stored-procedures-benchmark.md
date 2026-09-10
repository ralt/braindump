# Stored-procedures benchmark

Search was investigated after these read-path measurements. See [the search follow-up](search-benchmark.md) for the latest results, controlled GIN index states, and the measured write-cost tradeoff. The measurements below are retained as the earlier stages of the implementation.

The listing and read-lock corrections are implemented and tested locally. At 1,000 recordings per user, listing is 42–53% faster than the original application across the two optimized runs. Detail latency is close to the original: +2.3% in the first optimized run (an 8-microsecond increase), then -5.5% in the final run. These small detail differences do not establish a reliable speedup; the earlier larger regression is no longer reproduced.

Protected read functions now use statement snapshots without explicit row/advisory locks; write functions retain their actor/resource locks. Session validation fetches the public account fields in one query. The detail function checks ownership while selecting the recording instead of locking and fetching it separately. Ordinary listing uses a separate query branch, an owner/date/ID index, a narrow count, and a bounded fetch of full recording rows. Search-specific tuning remains deferred. See [PostgreSQL snapshot behavior](https://www.postgresql.org/docs/16/xfunc-volatility.html) and [READ COMMITTED](https://www.postgresql.org/docs/16/transaction-iso.html).

The final run uses 400 measured calls per round over three alternating rounds: **1,200 samples per sequential operation**, after warmup. Fixtures, baseline, and scope match the initial experiment described below. Medians and p95 are milliseconds; positive changes mean slower.

| Recordings/user | Operation | Before median | After median | Median change | Before p95 | After p95 |
|---:|---|---:|---:|---:|---:|---:|
| 100 | list | 0.882 | 0.507 | -42.6% | 1.653 | 0.904 |
| 100 | detail | 0.337 | 0.321 | -4.6% | 0.620 | 0.589 |
| 100 | quota | 0.420 | 0.291 | -30.8% | 0.759 | 0.564 |
| 100 | search | 0.709 | 0.515 | -27.3% | 1.422 | 1.009 |
| 1000 | list | 1.396 | 0.656 | -53.0% | 2.557 | 1.227 |
| 1000 | detail | 0.336 | 0.318 | -5.5% | 0.590 | 0.569 |
| 1000 | quota | 0.545 | 0.335 | -38.6% | 1.150 | 0.615 |
| 1000 | search | 2.384 | 3.233 | +35.6% | 4.000 | 4.630 |

Four simultaneous PHP clients, each with 400 measured operations, on the 1,000-recording/user dataset:

| Concurrent workload | Before median ms | After median ms | Before p95 ms | After p95 ms | Before ops/s | After ops/s |
|---|---:|---:|---:|---:|---:|---:|
| list same user | 1.711 | 0.869 | 2.508 | 1.424 | 2128 | 4113 |
| detail same user | 0.561 | 0.439 | 0.963 | 0.714 | 6229 | 7853 |
| quota same user | 0.677 | 0.481 | 1.090 | 0.786 | 5196 | 7411 |
| list different users | 1.840 | 0.855 | 2.770 | 1.295 | 2000 | 4276 |
| detail different users | 0.475 | 0.436 | 0.841 | 0.637 | 6863 | 8198 |
| quota different users | 0.726 | 0.537 | 1.360 | 0.920 | 4743 | 6565 |

Same-account list throughput now exceeds the original in both optimized runs (first: 2,152 → 3,873 ops/s; final: 2,128 → 4,113 ops/s). The original exclusive-lock prototype managed only 736 ops/s in its repeat run. Detail concurrency varies between batches: the first optimized run was near the original, while the final run improved. These are local measurements, not production capacity estimates.

Validation: **31 PHP tests / 77 assertions**, **67 SQL assertions**, PL/pgSQL checks, and fresh migration replay all pass. The new regression holds uncommitted user and recording updates on an independent connection and proves protected reads return committed data without waiting, including inside read-only transactions. It also proves mutations still wait for the writer and that revocation committed after a read blocks the next statement in the still-open READ COMMITTED reader transaction. A private quota helper preserves evaluation after the upload writer lock, while read-only quota checks use statement time; deterministic tests cover the inclusive 24-hour cutoff and private helper permissions.

Raw optimized measurements: [first run](../benchmarks/results-read-optimized.json.gz), [final repeat](../benchmarks/results-read-optimized-repeat.json.gz), and [updated PHP line counts](../benchmarks/php-lines-read-optimized.json). Application PHP line counts are unchanged by these SQL optimizations. The new regression test and two provisional migration wrappers add PHP outside `src`.

```sh
bin/db-benchmark --iterations 400 --rounds 3 --workers 4 --output benchmarks/results-read-optimized-repeat.json
```

No commits or deployments were performed. Full HTTP/hosted validation and the broader implementation work remain outstanding. Search at the larger dataset still regresses and is explicitly deferred.

**Historical measurements, before the read corrections**

Measured 2026-09-09. The current implementation has reproducible regressions; performance is not yet validated for cutover. These results describe the unfinished working tree, before performance tuning.

The baseline is commit `e01723e09f0d071cad2f440190b2d6a576da6049`. The comparison loads actual application code from a temporary `git archive HEAD` and the current checkout, each with its own migrated disposable database. Nothing was committed, pushed, or deployed. Both complete runs succeeded and their temporary databases were removed.

PHP 8.4.24 and PostgreSQL 16.14 (Debian 16.14-1.pgdg12+1), using the dedicated local Docker test instance. Each dataset has 20 users, with either 100 or 1,000 recordings per user (2,000 or 20,000 total), roughly 2 KB of synthetic transcript per recording, and 5% matching the search term. Each sequential operation has 20 warmups and 200 measured calls per round, across three rounds in alternating before/after order: 600 samples per cell. The entire experiment was repeated independently.

This measures warm PHP service calls plus PostgreSQL, including the old user refresh or new session resolution and domain authorization. Connections and compiled metadata are warm; Doctrine's entity map is cleared before every call. It excludes HTTP, template rendering, kernel boot, connection setup, browser/network latency, Vault, and AI providers. Therefore these are not end-to-end response times or production capacity estimates. There is no artificial network delay or production traffic/data. Result hashes must match across versions; search results are compared as sets because the previous provider did not preserve ranking during hydration.

Median and p95 latencies from the second complete run, in milliseconds; positive changes mean slower:

| Recordings/user | Operation | Before median | After median | Median change | Before p95 | After p95 |
|---:|---|---:|---:|---:|---:|---:|
| 100 | list | 0.894 | 0.731 | -18.2% | 1.866 | 1.426 |
| 100 | detail | 0.348 | 0.395 | +13.5% | 0.799 | 0.792 |
| 100 | quota | 0.404 | 0.332 | -17.8% | 0.901 | 0.609 |
| 100 | search | 0.747 | 0.595 | -20.4% | 1.543 | 1.201 |
| 1000 | list | 1.205 | 1.408 | +16.8% | 2.250 | 2.395 |
| 1000 | detail | 0.311 | 0.402 | +29.5% | 0.677 | 0.770 |
| 1000 | quota | 0.511 | 0.457 | -10.5% | 1.112 | 0.888 |
| 1000 | search | 2.279 | 3.676 | +61.3% | 3.823 | 5.067 |

The first complete run also found slower search at 1,000 recordings/user (+67.2%; second run +61.3%), slower detail reads (+13.3%; second run +29.5%), and faster quota checks (-11.4%; second run -10.5%). The exact percentages fluctuate at sub-millisecond latencies; the direction of these findings repeated. No statistical confidence interval or pass/fail threshold is claimed.

Four independent PHP clients, each executing 200 measured operations after warmup, are released together through a start barrier. This uses the 1,000-recording/user dataset. Each cell is one concurrent batch per complete experiment. Throughput includes barrier release, measured calls, and process shutdown, but excludes setup/warmup. Do not interpret the sequential reciprocal-of-mean field in the raw JSON as concurrent throughput.

| Concurrent workload | Before median ms | After median ms | Before p95 ms | After p95 ms | Before ops/s | After ops/s |
|---|---:|---:|---:|---:|---:|---:|
| list same user | 1.597 | 5.229 | 2.396 | 7.537 | 2231 | 736 |
| quota same user | 0.730 | 1.114 | 1.471 | 1.892 | 4485 | 3276 |
| list different users | 1.954 | 1.814 | 2.952 | 2.719 | 1860 | 2038 |
| quota different users | 0.639 | 0.635 | 1.179 | 1.026 | 5087 | 5554 |

Password verification has 12 samples after two warmups. With **bcrypt cost 12 on both sides**, the median is **164.4 ms in PHP versus 163.2 ms in PostgreSQL**. The PostgreSQL operation also issues a database session; the PHP comparison loads the user and verifies the password but does not run Symfony's complete login/session workflow. This is a matched-cost diagnostic, not a full login benchmark.

The baseline Symfony `auto` hasher resolves locally to bcrypt cost 13: verification alone measured 320.4 ms. The planned PostgreSQL setting is cost 12. Any apparent gain from comparing those two settings would primarily reflect lower password-hashing work, not evidence that stored procedures are faster. New PostgreSQL password fixtures are generated by pgcrypto, consistent with the accepted password cutover; no old-hash compatibility assumption is made.

The read APIs currently take an exclusive user-row lock through `require_actor`. That serializes simultaneous commands for one account and is consistent with the measured same-account contention. Preserve the required revocation/authorization guarantees while reviewing whether reads need exclusive locks. Larger-library search and pagination also need query-plan inspection before selecting an optimization; the benchmark alone does not establish their query-planner cause. Detail reads add database session validation and authorization work, so the before/after behavior is stronger as well as different.

Writes, upload staging, chat acceptance/completion, background workers, and real hosted endpoint roles have not been benchmarked here. These results cannot establish that every application path is regression-free. Repeat the measurements after the implementation and locking changes, then validate HTTP behavior and hosted latency separately.

Physical PHP line counts versus HEAD, including comments/blank lines and untracked implementation files:

| Scope | Before | After | Added | Deleted | Net |
|---|---:|---:|---:|---:|---:|
| Application | 3,804 | 3,791 | 1,077 | 1,090 | -13 |
| Tests | 824 | 872 | 69 | 21 | +48 |
| Migrations | 595 | 1,040 | 445 | 0 | +445 |
| Benchmark | 0 | 113 | 113 | 0 | +113 |

Application PHP is nearly unchanged in size: 3,804 to 3,791 lines. SQL is excluded from this PHP count; migration PHP wrappers are reported separately and remain provisional. Unrelated scratch files such as `seed_verify.php` are excluded. The benchmark runner itself is separated from application changes.

Reproduce from this working tree:

```sh
bin/db-dev up
bin/db-benchmark --iterations 200 --rounds 3 --workers 4
bin/php-line-stats
```

The benchmark refuses an unmarked test server, creates only `braindump_bench_<pid>_before/after` databases there, and removes those databases in a `finally` block. It never consumes the application's configured database URL. It uses the installed vendor dependencies for both snapshots; when comparing future dependency changes, install the baseline dependencies independently. HEAD is currently the intended pre-change baseline; committing changes will change what this command considers “before.”

Raw samples: [first complete run](../benchmarks/results.json.gz), [independent repeat](../benchmarks/results-repeat.json.gz), and [PHP line counts](../benchmarks/php-lines.json). The repeat records a SHA-256 fingerprint of the measured application, configuration, SQL sources, and migrations. The runner is [bin/db-benchmark](../bin/db-benchmark), with [PHP workload code](../benchmarks/database.php).

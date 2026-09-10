# Search benchmark and trigger investigation

The trigger stays. The local implementation simplifies the search query and configures the recording GIN index for immediate maintenance. Search is about 49% faster than the original PHP path in the final post-load benchmark. Nothing has been committed or deployed.

The search-vector trigger existed before the stored-procedures work. It fires before inserts or updates mentioning `title`/`transcription`, and stores weighted English vectors in the same transaction. It does not fire for SELECT or for status/timestamp-only updates. Keeping it makes direct database writes maintain searchable data without relying on application code. [PostgreSQL trigger events](https://www.postgresql.org/docs/16/sql-createtrigger.html)

`auto_explain` captured the actual nested PL/pgSQL queries. The original stored search already used both the owner index and full-text GIN index: there was no missing index or evidence that the trigger ran during reads. A separate full-text branch now parses `websearch_to_tsquery` once and removes the redundant empty-query condition and ranking CASE. Ranking weights and owner filtering are preserved.

The investigation found an additional benchmark variable: a bulk load left 318 GIN pending pages containing 20,000 entries in **both** versions, with identical search vectors. Cleaning that list reduced the instrumented nested search SQL median from roughly 1.89 ms to 0.21 ms (50 executions, excluding the first ten for this median), and buffer hits from 372 to 55. The baseline ID-search query benefited similarly. Those instrumented SQL times exclude PHP hydration and cannot by themselves explain the full application-level gap. The precise residual attribution between planning, execution, and hydration has not been established.

GIN's default `fastupdate=on` defers some maintenance into pending entries, which searches must also scan. PostgreSQL documents `fastupdate=off` as an option when consistent read latency matters more than update speed. That fits this application better than removing its data-maintenance trigger. [PostgreSQL GIN tradeoffs](https://www.postgresql.org/docs/16/gin-implementation.html)

Migration `Version20260909000020` sets `fastupdate=off` on `public.idx_recording_search` and calls `gin_clean_pending_list` once for existing entries. Merely changing the option does not clear the old list. Normal application autovacuum settings are unchanged. This prevents the pending-list accumulation measured here; it does not guarantee constant query latency or eliminate normal vacuum needs. [Index option semantics](https://www.postgresql.org/docs/16/sql-createindex.html)

Latest full PHP/database benchmark: 20 users × 1,000 recordings, roughly 2 KB transcripts, 50 search matches for the measured user. Three alternating rounds of 400 measured calls, with warmup: 1,200 samples per operation. No VACUUM is run after loading this final experiment. The original baseline accumulates pending entries according to its unchanged configuration; the updated index stores entries immediately according to its new configuration. Both indexed vectors are identical. All before/after result hashes match.

| Operation | Before median ms | After median ms | Median change | Before p95 ms | After p95 ms |
|---|---:|---:|---:|---:|---:|
| list | 1.409 | 0.722 | -48.8% | 2.667 | 1.536 |
| detail | 0.360 | 0.333 | -7.4% | 0.797 | 0.696 |
| quota | 0.587 | 0.351 | -40.2% | 1.301 | 0.701 |
| search | 2.371 | 1.208 | -49.0% | 4.432 | 2.385 |

The measured pending list has 318 pages before and zero afterward. Earlier intermediate runs showed why the state matters: with deferred maintenance still enabled, settled-index application search improved 2.301 → 1.145 ms, but immediately post-load it regressed 2.461 → 3.619 ms. The final index policy removes that measured post-load regression. These stages change both query structure and index policy; the final gain must not be attributed solely to PL/pgSQL or solely to query simplification.

The initial trigger instrumentation measured around 0.13 ms per recording for recomputing its weighted vector. It recorded zero search-trigger calls for timestamp-only updates. To measure the index-policy tradeoff, five batches of 1,000 actual changed-transcript updates were compared on the same disposable database, with VACUUM between batches and each update rolled back. Medians:

| Index maintenance | Time for 1,000 transcript updates |
|---|---:|
| Deferred (`fastupdate=on`) | 153.257 ms |
| Immediate (`fastupdate=off`) | 176.276 ms |

The batch costs 23.019 ms more, or about 0.023 ms per updated row in this fixture (15.0% more). This is an average from instrumented batch writes, not a standalone request latency or a bound for large transcripts. Longer transcripts and different term distributions need separate measurements if they become material.

Validation: **31 PHP tests / 77 assertions and 76 SQL assertions** pass, including read-lock/revocation regressions and search ownership, title-vs-body ranking, ranked pagination, phrase/negation/OR syntax, empty/no-match queries, and removal of obsolete terms after a transcript edit. PL/pgSQL checks and fresh migration replay also pass.

Reproduction:

```sh
bin/db-dev ci
bin/db-benchmark --rows 1000 --iterations 400 --rounds 3 --index-state fresh --output benchmarks/results-search-immediate-index.json
bin/db-benchmark --rows 1000 --iterations 400 --rounds 3 --index-state settled
bin/search-diagnostics
```

The benchmark disables background autovacuum only on disposable fixture recording tables so it cannot settle one variant mid-run. `fresh` skips explicit cleanup; `settled` runs VACUUM ANALYZE on both. Neither flag changes either version's actual GIN `fastupdate` policy. `pgstattuple` and `auto_explain` are diagnostic tools on the local disposable server, not new hosted runtime requirements. The diagnostic script captures the currently installed routines, so its output after migration 20 will naturally differ from the historical pre-change captures.

These are local warm-service measurements, excluding HTTP, connection setup, templates, external providers, and production traffic. Detail timings varied by small absolute amounts across the investigation; the latest detail improvement should not be treated as a demonstrated search-change benefit. The broader cutover still needs hosted and HTTP validation.

Evidence: [final application benchmark](../benchmarks/results-search-immediate-index.json.gz), [settled-index intermediate run](../benchmarks/results-search-settled.json.gz), [fresh-index intermediate run](../benchmarks/results-search-fresh.json.gz), [index/vector equality observations](../benchmarks/search-index-observations.json), [nested plans before/after cleanup](../benchmarks/search-diagnostics-current.json.gz), and [write-cost comparison](../benchmarks/search-index-write-cost.json.gz). Earlier raw experiments remain available alongside these files.

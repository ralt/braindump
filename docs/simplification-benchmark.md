# PHP simplification benchmark

Measured against original application commit `e01723e09f0d071cad2f440190b2d6a576da6049`. Raw results: [final run](../benchmarks/results-simplified-final.json.gz). The earlier [exploratory run](../benchmarks/results-simplified.json.gz) is retained, but the final run ran after the test suite finished.

Command: `bin/db-benchmark --rows 100 1000 --iterations 200 --rounds 3 --index-state fresh --output benchmarks/results-simplified-final.json`.

Local PHP 8.4.24, PostgreSQL 16.14, 20 users, 100/1,000 recordings each, three alternating rounds with 200 measured requests and 20 warmups per operation/round. Before uses the actual original ORM services with its identity map cleared per call; after uses current read models and stored-function adapters. Both include user refresh/session resolution. Connections are reused. This measures warm service calls, excluding HTTP, kernel boot, external providers, and network-storage I/O. The controller's duplicate search removal is therefore an additional unmeasured HTTP benefit. Result fingerprints matched.

Fresh index state uses each version's actual GIN policy: baseline has a pending list, current has `fastupdate=off`. The index-policy tradeoff and its measured write cost are documented in [search benchmark](search-benchmark.md). No production measurements or deployment occurred.

## Sequential latency

| Recordings/user | Operation | Before median ms | After median ms | Change | Before p95 ms | After p95 ms |
|---:|---|---:|---:|---:|---:|---:|
| 100 | list | 0.724 | 0.340 | -53.1% | 1.026 | 0.559 |
| 100 | detail | 0.283 | 0.262 | -7.4% | 0.372 | 0.317 |
| 100 | quota | 0.336 | 0.225 | -32.9% | 0.394 | 0.321 |
| 100 | search | 0.563 | 0.284 | -49.6% | 0.685 | 0.401 |
| 1000 | list | 0.948 | 0.510 | -46.3% | 1.342 | 0.663 |
| 1000 | detail | 0.211 | 0.259 | +22.7% | 0.379 | 0.291 |
| 1000 | quota | 0.424 | 0.271 | -36.1% | 0.480 | 0.374 |
| 1000 | search | 1.321 | 0.719 | -45.6% | 2.235 | 0.922 |

Listing and search improved substantially in both sizes. Detail performance is mixed: at 1,000 recordings/user, median increased by 0.048 ms (22.7%), mean was almost flat (0.257 → 0.258 ms), and p95 improved (0.379 → 0.291 ms). Baseline per-round medians varied from 0.317 to 0.200 ms; current varied from 0.260 to 0.239 ms. The earlier run showed a 6.9% detail median improvement at this size. This variability does not establish a dependable detail speedup or justify ignoring the worse final median.

## Four concurrent readers

At 1,000 recordings/user, 200 samples per worker:

| Operation | Before median ms | After median ms | Before p95 ms | After p95 ms |
|---|---:|---:|---:|---:|
| list_same_user | 1.202 | 0.629 | 1.480 | 0.814 |
| detail_same_user | 0.320 | 0.311 | 0.402 | 0.387 |
| quota_same_user | 0.474 | 0.322 | 0.605 | 0.399 |
| list_different_users | 1.196 | 0.656 | 1.630 | 0.798 |
| detail_different_users | 0.330 | 0.329 | 0.400 | 0.421 |
| quota_different_users | 0.488 | 0.350 | 0.636 | 0.488 |

Concurrent listing and quota reads improved; details were approximately unchanged. Independent regression tests verify that protected reads proceed while another connection holds user/recording write locks, while mutations still wait and subsequent reads see committed revocation.

Matched-cost password verification was essentially unchanged: bcrypt cost 12 medians were 151.527 ms in PHP and 151.449 ms through PostgreSQL. The old Symfony auto configuration selected cost 13 (301.466 ms); its greater cost must not be credited as a stored-procedure optimization.

## Simplification and durability

Application PHP decreased from 3,804 to 3,117 physical lines, net -687 (-18.1%), including new application files and excluding tests/migrations. See [full accounting](php-simplification-audit.md). This pass removes ORM mappings, setters, relation collections, redundant authorization presentation code, duplicate query work, and duplicated login completion. It does not move these structures into another application layer.

The database continues to enforce sessions, ownership, quota, lifecycle transitions, and completion capabilities. The SQL suite passed 76 assertions, routine checks and fresh migration replay passed, and the final PHP suite passed 34 tests / 104 assertions. Broader upload-lock/orphan-recovery, migration consolidation, dump/restore, and hosted-role/cutover checks remain open; these results do not establish production readiness.

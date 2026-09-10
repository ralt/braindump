# Hosted before/after benchmark — 2026-09-10

The recreated preview showed modest sequential improvements and substantially lower latency with four concurrent readers. Full HTTPS listing latency fell 4.3% sequentially and 23.5% with four readers; details fell 2.3% and 22.0%, respectively. The static network/router control was essentially unchanged. These are measurements from this small copied dataset, not a claim that every workload will improve by those percentages.

## Experiment

The previous `sp-cutover-2026-09-10` preview and its remote branch were deleted using Upsun CLI. A fresh preview was branched from `main` with a data copy and inherited resources. Baseline code was `e01723e09f0d071cad2f440190b2d6a576da6049`. After the baseline run, `git push upsun HEAD:refs/heads/sp-cutover-2026-09-10` deployed revision `b2d4ee3`, including the stored-procedure cutover. The deploy hook ran all three migrations and passed the runtime permission checks before the after run.

The preview URL stayed the same. App resources stayed at 0.5 shared CPU / 224 MB; PostgreSQL stayed at 0.5 shared CPU / 1,408 MB. Both had one instance. The new 0.5 CPU / 224 MB reconciliation worker remained enabled after deployment. Resource snapshots: [before](../benchmarks/hosted-resources-before.tsv), [after](../benchmarks/hosted-resources-after.tsv).

Both runs used the same copied account and recording. The database-computed recording count and content fingerprint matched. There was **one recording**, so this measures the current small dataset. The search query `database` returned no matches in either version; it measures the empty-results path, not a large search workload.

A local external Python 3.13.5 / httpx 0.28.1 client sent real HTTPS HTTP/1.1 requests with connection reuse. Timings include router, PHP-FPM, authentication, database work, template rendering and the complete HTML/JSON response download. They exclude browser JavaScript execution, secondary asset loads and password login itself. Generated passwords/cookies were private temporary state, excluded from results and Git.

Each phase warmed every route with ten requests, then ran three rounds of sixty measured requests per route in a deterministic shuffled order (180 samples per sequential route). Concurrent listing/details used four clients, each with five warmups and sixty measured requests, synchronized after warmup (240 samples per concurrent route). Concurrent clients shared the same account/session cookie, representing parallel requests from one browser. Every authenticated response had to be HTTP 200; listing/details also had to reference the expected recording. All sequential responses reported router cache `BYPASS`.

## Results

| Workload | Before median | After median | Median change | Before p95 | After p95 |
|---|---:|---:|---:|---:|---:|
| listing | 70.3 ms | 67.3 ms | -4.3% | 82.6 ms | 80.7 ms |
| details | 69.2 ms | 67.6 ms | -2.3% | 77.0 ms | 77.0 ms |
| status | 69.5 ms | 64.2 ms | -7.6% | 80.0 ms | 72.2 ms |
| search | 69.6 ms | 66.3 ms | -4.7% | 80.2 ms | 75.1 ms |
| listing — four readers | 146.5 ms | 112.2 ms | -23.5% | 175.7 ms | 159.0 ms |
| details — four readers | 159.5 ms | 124.4 ms | -22.0% | 206.4 ms | 177.6 ms |

An unchanged static `/manifest.webmanifest` control (ten warmups, sixty samples) measured **44.5 → 44.4 ms** median. Its content hash matched. This is an indicative network/router control, not an exact amount to subtract from dynamic-page latency.

The clearest result is the roughly 22–24% concurrent median improvement, accompanied by lower concurrent p95s. Sequential listing/details improvements are small relative to round-to-round variation; detail p95 was essentially unchanged. Shared CPUs and a single before/after deployment limit how confidently small changes can be attributed to this implementation. This is a preview test, not a production load test.

Full-page latency includes costs outside the database/service methods, so this experiment shows a smaller sequential improvement than the earlier service benchmark. No application tuning was performed between these two measurements; the after phase used the implementation requested for comparison.

Raw measurements: [before](../benchmarks/hosted-before.json), [after](../benchmarks/hosted-after.json), [static before](../benchmarks/hosted-control-before.json), [static after](../benchmarks/hosted-control-after.json).

## Reproduction

`benchmarks/hosted-prepare.php` is guarded to this development preview. Run it over SSH as `php /dev/stdin before` or `after`, feeding the script on stdin and redirecting output into a **private file outside the repository** (`umask 077`). It resets only the copied account password, performs real HTTPS login, and emits benchmark cookies and target metadata. Never print or commit that state file.

```sh
bin/hosted-benchmark /tmp/private-before-state.json --output benchmarks/hosted-before.json
bin/hosted-benchmark /tmp/private-before-state.json --control-only --output benchmarks/hosted-control-before.json
# Deploy the implementation, verify its hooks and resource allocation, prepare fresh after state.
bin/hosted-benchmark /tmp/private-after-state.json --output benchmarks/hosted-after.json
bin/hosted-benchmark /tmp/private-after-state.json --control-only --output benchmarks/hosted-control-after.json
```

The preview remains deployed on `b2d4ee3`. No production code/database changes or production benchmark requests were made. The reset preview password was generated for testing and not retained; use `app:reset-password` on the preview to establish an interactive-review password.

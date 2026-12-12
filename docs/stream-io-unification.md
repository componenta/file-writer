# Coordinated stream I/O candidate verification

## Current acceptance checkpoint

This section supersedes the older status statements below. Historical measurements and decisions are retained for traceability. The coordinated work is still on integration branches; no release or main merge has been performed.

| Package | Current coordinated revision | Resolver version (not a release) | Package verification |
| --- | --- | --- | --- |
| resource-stream-reader | [cbc194e](https://github.com/componenta/resource-stream-reader/commit/cbc194e1835ebbd27543b27f6b665396fa636bae) | 2.0.0 | [CI 4/4](https://github.com/componenta/resource-stream-reader/actions/runs/48920411027), 48 package tests; combined shared-kernel suite 89 tests, 97.19% mutation score |
| stream-reader | [5fca17c](https://github.com/componenta/stream-reader/commit/5fca17cd8b762a03548014ca6975983b2e2d3211) | 1.2.0 | [CI 4/4](https://github.com/componenta/stream-reader/actions/runs/48920457159), 161 tests, 100% reported mutation score |
| file-reader | [5a2e141](https://github.com/componenta/file-reader/commit/5a2e141a3a3f1945b3b2d106194a052ec6b1c7a9) | 1.1.0 | [CI 4/4](https://github.com/componenta/file-reader/actions/runs/48920455913), 203 tests, 94.87% reported mutation score |
| resource-stream-writer | [02fb20f](https://github.com/componenta/resource-stream-writer/commit/02fb20fd89888d9be72239afe244cdbe27964c59) | 1.1.0 | [CI 4/4](https://github.com/componenta/resource-stream-writer/actions/runs/48971755519), 23 tests, 97.48% reported mutation score, native-only runtime verified |
| stream-writer | [a7aeb01](https://github.com/componenta/stream-writer/commit/a7aeb01c14bdabc367400a0deb2eda320789e89d) | 1.1.0 | [CI 4/4](https://github.com/componenta/stream-writer/actions/runs/48971772697), 29 tests, 100% reported mutation score |
| file-writer | [6905ce0](https://github.com/componenta/file-writer/commit/6905ce0687eb810c3998e3747e3734728c829148) | 1.0 development alias | [Exact-pin CI 4/4](https://github.com/componenta/file-writer/actions/runs/48979028238), 208 Linux tests / 987 assertions (21 skipped); [physical mutation 468/508 (92.13% strict)](https://github.com/componenta/file-writer/actions/runs/48979028220). |
| hasher | [ac651cb](https://github.com/componenta/hasher/commit/ac651cb6e83514389d18d274a19843a4bc18e9b1) | 1.0.2 | [CI 2/2](https://github.com/componenta/hasher/actions/runs/48977783696), 28 tests, 93.10% reported mutation score |
| file-hasher | [99b7911](https://github.com/componenta/file-hasher/commit/99b7911e862ede8b279093b4c8e23c7d4540f132) | 1.0.1 | [CI 4/4](https://github.com/componenta/file-hasher/actions/runs/48978564192), 66 Linux tests; [physical mutation 134/135 (99.26%)](https://github.com/componenta/file-hasher/actions/runs/48978564033) |
| stream-iterator | [f5dfeaf](https://github.com/componenta/stream-iterator/commit/f5dfeafdde3be6d90733e653edd00921b063e8b3) | 1.0.1 | [Package CI](https://github.com/componenta/stream-iterator/actions/runs/48147982264) and prior integrated consumer contracts passed |

**Correctness:** [preceding full integration](https://github.com/componenta/file-writer/actions/runs/48977932204) passed 4/4, including 80 additional consumer assertions, the independent model (760 steps, 59,743 checks per native width), actual i386 tests and source identity/namespace ambiguity checks. The final new FileHasher test-only pin is in [6905ce0](https://github.com/componenta/file-writer/commit/6905ce0687eb810c3998e3747e3734728c829148); [CI](https://github.com/componenta/file-writer/actions/runs/48979028238) passed all four Linux/Windows PHP 8.4/8.5 jobs; Linux logs confirm 208 passed / 987 assertions (21 skipped), 80 consumer checks, and 760 steps / 59,743 exact model checks on each native width. [Physical mutation replay](https://github.com/componenta/file-writer/actions/runs/48979028220) confirmed 447 Linux kills plus 21 Windows kills, 468/508 strict (92.13%); 39 survived and one invalid mutant remain in the denominator. The subsequent documentation-only revision [`15abc2e`](https://github.com/componenta/file-writer/commit/15abc2ee2eb68ae0eb505b96964d12280e37e099) also passed [CI](https://github.com/componenta/file-writer/actions/runs/48979147149) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48979147159). Existing quality thresholds are unchanged. Mutation percentages use the respective repository's established runner and denominator; do not aggregate them as one coverage score.

**Architecture:** one canonical StreamReadMode, shared read blocks and cursor lifecycle, shared adaptive complete-write loop, and one shared checked hash loop. Keep StreamIterator's manual readiness-driven behavior and raw read boundaries, Hasher's distinct successful rewind contract, and FileHasher's descriptor/diagnostic ownership. These are not redundant public contracts. Native reader/writer remain independent of PSR at runtime; FileHasher's existing hash-branch dependency on Hasher transitively brings the PSR interface.

**Performance:** 41 stream I/O and 14 hash workloads with exact source comparisons, both OPcache modes, and separate tmpfs controls. Accepted reader and native writer optimizations remain. PSR tiny partial writes and short/capped stream hashes retain measurable overhead against the original independent implementations. The performance acceptance is therefore not complete; do not describe the full graph as regression-free. Keep the existing implementation unless a further candidate shows a reproducible net benefit without duplicating algorithms or changing observable behavior. No release authorization.

### Exact-pin performance confirmation (2026-12-12)

The Linux logs from the exact-pin CI above confirm the residual overhead against original independent sources. Ratio of the reported median candidate latency to the reported median baseline latency, minus one (not the median of paired changes):

| Workload | PHP 8.4.28 OPcache off / on | PHP 8.5.13 OPcache off / on |
| --- | --- | --- |
| Concrete PSR 4 KiB write, 1-byte acceptance | +14.3% / +18.7% | +14.5% / +13.5% |
| Concrete PSR 4 KiB write, 31-byte acceptance | +12.7% / +18.1% | +11.9% / +13.6% |
| Concrete PSR 4 KiB capped hash, 31-byte reads | +11.6% / +14.3% | +10.5% / +9.8% |
| Concrete PSR 4 KiB capped XXH3, 31-byte reads | +9.4% / +14.6% | +10.2% / +12.0% |

These are workload-specific latency measurements, not application-wide throughput regressions. All four scenarios are slower in all four configurations; the successful benchmark job is not performance acceptance. Existing correctness and mutation gates passed, but the performance gate remains open. Do not trade away validation, binary fidelity, error semantics, request bounds, or a single shared algorithm merely to improve these figures. This documentation update does not modify production sources or authorize a release.

## Latest test and optimization decisions

### Hash block-length and diagnostic-handler experiments (2026-12-12)

The shared Hasher loop was reconstructed from the retrieved source at blob `c3431e2d71a54df27e2ebd8dd257a4b92f71efd9`. Its executable body is unchanged from the reference; the local copy initially omitted one blank PHPDoc line, restored to verify the exact Git blob identity. Three alternatives replace the empty-string comparison with a measured integer length, move the zero-length check ahead of the oversize check, or explicitly prioritize the valid nonempty block. All retain the same EOF/read dispatch, failure factory and shared algorithm.

On PHP 8.4.24, 11 payload lengths, 3 request sizes, 3 caps, 2 EOF policies, 2 failure-factory choices and 19 normal/fault schedules (including false, empty, empty-at-EOF, oversized return and injected read/EOF exceptions) produced 7,524 object-model cases per candidate, 22,572 comparisons per OPcache mode and 45,144 total. All matched the reference's call trace, accepted position, digest, failure-factory messages and exception identity; accepted-prefix digests were also checked independently. The false-return schedule is synthetic, not a valid PSR-7 return type. Native php://memory checks covered 6 sizes, 3 block sizes and 2 initial positions for all four implementations: 144 executions per mode, 288 total. All matched independent hashes of the remaining bytes and final cursor/ownership.

Eight balanced rotated/reversed rounds covered seven workloads per OPcache mode using real native memory resources and concrete capped memory-backed objects. The final digest and cursor were checked outside each timed interval. Selected median paired latency differences relative to the reference (negative is faster):

| Workload | Reuse length off/on | Zero first off/on | Guarded fast path off/on |
| --- | --- | --- | --- |
| Object SHA-256, 64 B | +2.12% / -2.24% | -0.09% / -0.55% | +4.86% / -1.22% |
| Object XXH3, 4 KiB, 1 B cap | +2.46% / -1.42% | +0.97% / -1.91% | +4.38% / -3.68% |
| Object SHA-256, 4 KiB, 31 B cap | +2.08% / +2.36% | +2.46% / +3.23% | +1.77% / +2.61% |
| Object XXH3, 4 KiB, 31 B cap | +2.75% / -0.45% | +1.16% / -4.81% | +4.43% / -4.08% |
| Object XXH3, 128 KiB | +0.95% / +3.94% | -0.60% / +3.91% | +0.81% / +0.24% |
| Native SHA-256, 64 B | +1.05% / +1.12% | +1.54% / +3.96% | +3.60% / +4.59% |

For the 31-byte XXH3 workload without OPcache, all eight pairs were slower for each candidate; with OPcache all three paired ranges crossed zero. No variant is adopted.

A separate FileHasher experiment used the exact reconstructed production source at Git blob `0bff20245a0df9f071a23fbccce9cd2fadc2d413` and the verified shared hash source. The candidate caches only the stateless warning-handler closure in a method-local static, retaining the existing error-handler mask and per-operation install/restore scope. Local copies of the package interfaces and exception types supplied the minimal runtime dependencies. Public hashFile diagnostics compared 64 regular-file/URI/algorithm combinations, 3 missing/non-file/invalid-algorithm cases and 9 custom-wrapper cases (normal, nested hashing, failed/warning open, warning/stalled/failed read, warning close, simultaneous read and close warnings). All 76 cases per OPcache mode (152 comparisons total) matched digests, exception chains, warning severity/location and wrapper call sequences. Diagnostic source filenames were normalized only for the renamed local comparison class; the caller's original error handler was checked after every operation. This is not a full Pest run.

Eight alternating paired rounds on each of /tmp and /dev/shm compared four file sizes and two OPcache modes using the public FileHasher operation. On tmpfs the median differences (off/on) were +0.52%/-3.49% for empty XXH3, -0.52%/-6.11% for 64 B SHA-256, +0.79%/+0.81% for 4 KiB XXH3 and -4.70%/-1.79% for 128 KiB XXH3. All paired ranges crossed zero, including the apparent 64 B improvement with OPcache (range -17.38% to +0.98%). /tmp results were also mixed. Do not retain a process-lifetime closure solely for this unconfirmed speedup.

These were isolated local PHP diagnostics with JIT disabled, not full package/Pest/Composer verification. The local object fixtures do not establish PSR implementation conformance. The current shared hash loop and FileHasher diagnostic scopes remain unchanged; no new public APIs, production files, package pins or quality thresholds were modified. Residual short-stream/capped-read performance costs remain open. No release or main merge.

### Adaptive writer state and exception-scope experiment (2026-12-12)

The current reference is the full-progress-first shared writer kernel (native writer source blob `9071a27af40d08e2c527d6ab5b84eabb15b135fa`). Three local PHP 8.4.24 models were compared against its reproduced loop: compact request state (reuse the actual offered length in place of a separate size variable), a single outer transport-exception scope (invalid progress leaves that scope before throwing), and both combined. The compact model relies on the invariant that a complete short tail terminates; partial progress resets the next request to the accepted size. The outer-scope model additionally widens the protected region to include local loop bookkeeping, so trace parity alone is not sufficient justification to adopt it.

Nineteen input lengths (including 0, 65,535, 65,536, 65,537 and 131,073 bytes), two initial request policies, nine normal/variable progress schedules, and eighteen injected failure schedules yielded 1,026 distinct object-model scenarios per candidate. All 3,078 comparisons passed in each OPcache mode (6,156 comparisons in total, repeating the same scenarios). Exact offered strings, accepted prefix, completion, exception class/message and injected throwable/previous identity were compared. The modeled false return is a synthetic transport case, not a valid PSR-7 return type. All four models also completed 76 native memory-resource cases per mode, checking exact bytes and cursor.

Eight rotated/reversed rounds over seven workloads per OPcache mode used native memory resources and concrete capped memory-backed objects, with final byte and cursor verification outside the timed interval. Selected median same-round latency changes relative to the reference (negative is faster):

| Workload | Compact off/on | Outer off/on | Combined off/on |
| --- | --- | --- | --- |
| 4 KiB, one-byte acceptance | -0.21% / -1.54% | -1.32% / +0.20% | +0.15% / +1.02% |
| 4 KiB, 31-byte acceptance | +4.20% / +4.19% | -2.00% / +1.76% | +1.36% / +0.21% |
| 128 KiB, 1,024-byte acceptance | -6.87% / +6.32% | -7.02% / +6.89% | -3.41% / +5.98% |

Every paired range for the one-byte and 31-byte workloads crossed zero. All eight OPcache-on pairs for the compact 128 KiB case were slower (+0.37% to +14.86%). The combined model improved the OPcache-on 64-byte complete object workload in all eight rounds (-6.34% median), but not the target partial-write workloads. No candidate is adopted; retain the exact current production source and narrow exception scope. These are isolated loop diagnostics, not a full package/Pest run or release acceptance. No new behavior tests, production files, public contracts, benchmark gates, or mutation thresholds were changed. The previously recorded residual performance costs remain open.

The [pinned FileHasher mutation replay](https://github.com/componenta/file-hasher/actions/runs/48977874383) confirmed 133/135. A local PHP 8.4.24 probe demonstrated that a normal publication of a replacement regular file in a child process leaves the parent's cached stat result unchanged until cache invalidation. The [new test](https://github.com/componenta/file-hasher/commit/99b7911e862ede8b279093b4c8e23c7d4540f132) models the initial unavailable inode and requires correct digest of the newly published file after the metadata retry. It checks the resulting digest, one open/close lifecycle and unchanged file contents, rather than only asserting a call to clearstatcache. The case runs on POSIX and is skipped on Windows. The package matrix passed 4/4, 66 tests / 363 assertions on Linux and PHPStan MAX. The physical mutation audit killed 134/135 on Linux, and Windows recheck confirmed the same strict score (99.26%). The only survivor decrements the file:// prefix comparison length from seven to six. For inputs reaching that comparison after the preceding scheme predicate, a matching file:/ prefix entails the second slash; no observable distinction exists. Keep the denominator and document the equivalent mutant rather than changing working code to raise the score.

Two additional local hash-loop models grouped transport selection for EOF/read in a single branch, with repeated or hoisted object detection. PHP 8.4.24 executed the same 1,188 modeled PSR scenarios per candidate in each OPcache mode (2,376 comparisons per mode, 4,752 executions total). Exact read/EOF traces, cursor, accepted digest and exception outcomes matched the current implementation. Six balanced rounds used actual memory resources and memory-backed capped objects, SHA-256 and XXH3, and verified digest/position outside the timed interval. The paired-dispatch variant changed the 31-byte-cap SHA-256 workload by -3.17%/+1.78%, XXH3 by -3.94%/-2.99% and the 128 KiB PSR XXH3 workload by -6.08%/-3.64% (OPcache ON/OFF); all of these ranges crossed zero. Hoisted dispatch slowed native short SHA-256 by +9.79% with OPcache (all pairs slower). No variant is adopted; no production code changed. These local models are not full-package benchmarks.

## Historical checkpoints (chronological evidence)

FileWriter baseline `b14d0adbe53fb0211043292edd8725c185040e7d`. No production code change; this package already delegates native write operations.

| Package | Exact source | CI path version |
| --- | --- | --- |
| resource-stream-reader | [`a3ff3b71789b54d878e3a8068f9ef44a99bc5d39`](https://github.com/componenta/resource-stream-reader/commit/a3ff3b71789b54d878e3a8068f9ef44a99bc5d39) | 1.1.0 |
| resource-stream-writer | [`8d511ca2613afa37ac5bb3efcdd222ebd1ee1552`](https://github.com/componenta/resource-stream-writer/commit/8d511ca2613afa37ac5bb3efcdd222ebd1ee1552) | 1.1.0 |
| stream-reader | [`266e92aacb9afb4f3f5b747f0559e324d653201c`](https://github.com/componenta/stream-reader/commit/266e92aacb9afb4f3f5b747f0559e324d653201c) | 1.1.1 |
| stream-writer | [`4442282f0e9284127cbd0ad0beb67f8d60253877`](https://github.com/componenta/stream-writer/commit/4442282f0e9284127cbd0ad0beb67f8d60253877) | 1.1.0 |
| file-reader | [`3c83d3293f8ee1ec3573cdd7bd78fcc396d2e764`](https://github.com/componenta/file-reader/commit/3c83d3293f8ee1ec3573cdd7bd78fcc396d2e764) | 1.1.0 |

These are unpublished source fixtures, not releases. The original source Composer constraint remains unchanged. The existing CI matrix checks exact installed source directories before the normal native writer suite and before the full co-installation, parity, candidate-io and independent-model checks. It retains the strict ambiguous autoload check, bounded-memory stream test, actual native i386 and sparse-file positioning tests, coverage and existing benchmark runs. Physical mutation and Windows survivor replay use the same exact native writer source and retain the original audit policy.

Verified baseline native writer [CI](https://github.com/componenta/resource-stream-writer/actions/runs/48872138610): 20 tests / 61 assertions, PHPStan MAX, 94.1% line coverage, 101/103 detected mutations (98.06%). Native reader [CI](https://github.com/componenta/resource-stream-reader/actions/runs/48872636383): 46 tests / 172 assertions, PHPStan MAX, 92.7% line coverage, 275/284 detected mutations (96.83%). PSR writer [corrected CI](https://github.com/componenta/stream-writer/actions/runs/48872752371) passed. The first PSR reader run passed 157 tests / 2,284 assertions on Linux PHP 8.5 but failed static inference of an existing positive byte invariant; the corrected revision is pinned above. Exact integrated graph checks are pending. Paired performance comparison and canonical read-mode/position-lifecycle migration remain open. No main merge or release authorized.

## Coordinated canonical mode and cursor lifecycle

The [initial complete integration](https://github.com/componenta/file-writer/actions/runs/48873371662) passed all four PHP/OS jobs. Linux PHP 8.5 ran 198 FileWriter tests / 911 assertions (21 existing platform-dependent skips), the independent model (760 operation steps, 59,743 exact checks per native width), bounded-memory I/O, co-installation, and actual i386 sparse-file and rollback contracts. The physical mutation run was still in progress when this checkpoint was prepared.

Updated exact reader fixture graph:

| Package | Source revision | Candidate path version |
| --- | --- | --- |
| resource-stream-reader | [`ddb7140e7745fcf4bc1b4afb508ab2dfc7b51e32`](https://github.com/componenta/resource-stream-reader/commit/ddb7140e7745fcf4bc1b4afb508ab2dfc7b51e32) | 2.0.0 |
| stream-reader | [`ee6ffa9d0855646beca50572e11028ff82590014`](https://github.com/componenta/stream-reader/commit/ee6ffa9d0855646beca50572e11028ff82590014) | 1.2.0 |
| file-reader | [`10a21aa24ff976b368eae3168f3e398b7f47c136`](https://github.com/componenta/file-reader/commit/10a21aa24ff976b368eae3168f3e398b7f47c136) | 1.1.0 |

Both writers retain their previous verified pins. The native reader's old public ResourceStreamReadMode is removed; StreamReadMode is the single enum, provided by the native reader. Version 2.0.0 for that fixture is deliberate because the old native enum is removed. PSR 1.2.0 carries the same public StreamReadMode name from the shared dependency. Integration scripts migrate to this single type and remove the redundant mode conversion; all expected observations and checks remain unchanged. The native package excludes older PSR readers that would declare the enum again. FileWriter production dependencies and implementation are untouched. No release or main merge authorized. The refreshed graph and paired benchmark acceptance remain pending.

## Corrected graph and paired performance verification

The first canonical-mode [integration run](https://github.com/componenta/file-writer/actions/runs/48874892695) passed FileWriter's existing local tests and namespace/parity checks but failed to parse independent-model.php because the enum import appeared twice, separated by other imports. Remove the duplicate import; expected values and operation checks are unchanged. The [PSR reader](https://github.com/componenta/stream-reader/actions/runs/48874636875) and [FileReader](https://github.com/componenta/file-reader/actions/runs/48874794086) candidate suites passed. Corrected native reader [CI](https://github.com/componenta/resource-stream-reader/actions/runs/48875166160) on Linux PHP 8.5: 46 tests / 172 assertions, PHPStan MAX, 93.4% line coverage, 280/289 mutations detected (96.89%). Re-pin all three reader candidates to the same corrected graph; no production FileWriter changes.

Paired benchmarks compare exact original checkouts with exact current candidate checkouts on the same runner, using the same installed PSR dependency and unchanged FileWriter source. A separate process for each variant uses a strict source loader and verifies class file origins, including enum ownership. Five alternating rounds run with each OPcache mode (JIT and Xdebug disabled); the 22 scenarios cover small and large reads/writes, cursor mode, lines, chunks, tails, file adapters and partial writes. Results report medians and raw sample values; each worker checks data, cursor and write outcomes outside the timed interval. No performance claim until actual paired results. Existing integration and mutation gates are retained. The physical mutation audit is still pending. No versions published.

## First complete paired results and writer optimization

The [complete canonical graph run](https://github.com/componenta/file-writer/actions/runs/48875968089) passed all four PHP/OS jobs, including the independent model (760 steps and 59,743 exact checks per native width), bounded-memory I/O and actual i386 sparse-file contracts. Performance acceptance failed: the first shared callback implementation added substantial overhead. Median latency change with OPcache enabled (positive means slower):

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-prefix-64-auto | +40.5% | +51.2% |
| psr-prefix-64-auto | +73.1% | +88.8% |
| native-read-128k | +14.6% | +14.2% |
| psr-read-128k | +17.4% | +15.6% |
| native-write-64 | +20.3% | +23.8% |
| psr-write-64 | +66.6% | +75.3% |
| native-write-chunks | +53.7% | +64.8% |
| psr-write-chunks | +101.6% | +121.4% |
| file-write-64 | +2.8% | +0.8% |

The earlier [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48873372002) has now passed its Windows replay: 445 Linux kills plus 21 Windows kills, 466/506 (92.09% strict, including one invalid mutant in the denominator). This is evidence for the earlier writer dependency pin, not the new optimized graph.

Re-pin the shared writer trait [native 93e0aba](https://github.com/componenta/resource-stream-writer/commit/93e0abab836821ab4930e5a4adfd42ceb79f28dd) and [PSR 8701333](https://github.com/componenta/stream-writer/commit/8701333e54d509a129b7cdf77a637c828186d9d9). The [native CI](https://github.com/componenta/resource-stream-writer/actions/runs/48877438724) passed all four jobs: 20 tests / 61 assertions, 95.5% coverage and 94/96 detected mutations. The [PSR CI](https://github.com/componenta/stream-writer/actions/runs/48877511984) Linux PHP 8.5 job passed 19 tests / 49 assertions, 93.3% coverage and 11/11 detected local mutations. Shared algorithm coverage and mutation results are measured in the owner package. The native/PSR write loops now use one generic trait, eliminating callback allocations. No FileWriter implementation, test assertions, release versions or thresholds changed. Re-run the same paired original-source benchmark and full candidate integration before accepting the optimization. Reader overhead remains open.

## Verified writer improvement and isolated cursor optimization

The [writer-optimized graph](https://github.com/componenta/file-writer/actions/runs/48877770892) passed all four PHP/OS jobs, including actual i386 and the independent model (760 steps, 59,743 checks per runtime). Paired latency changes against the exact original sources, with OPcache enabled:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-write-64 | +5.4% | +2.3% |
| psr-write-64 | +9.6% | +17.2% |
| native-write-128k | +2.3% | +0.6% |
| psr-write-128k | +1.1% | +2.1% |
| native-write-chunks | +20.2% | +11.4% |
| psr-write-chunks | +21.8% | +22.8% |
| psr-short-write-4k | +20.2% | +18.8% |
| native-prefix-64-auto | +40.2% | +41.8% |
| psr-prefix-64-auto | +75.4% | +74.0% |

These are separate paired runs, not an absolute-time comparison between machines. Trait composition substantially reduces writer overhead, although chunk and partial-write overhead remains. The next controlled slice composes the cursor lifecycle in a shared generic trait, eliminating per-operation capability/seek/restore callback allocations. The block, line and narrow extent algorithms remain unchanged. Current source pins:

- resource-stream-reader: [`06a6a21cd1bf9132a578f91fb56eae085bfd034d`](https://github.com/componenta/resource-stream-reader/commit/06a6a21cd1bf9132a578f91fb56eae085bfd034d)
- stream-reader: [`0e0319e7b493f87def5fbbb811e04fd897b8f519`](https://github.com/componenta/stream-reader/commit/0e0319e7b493f87def5fbbb811e04fd897b8f519)
- file-reader: [`64fc9c5ee5f81daedf85302ca1a77e0929b93431`](https://github.com/componenta/file-reader/commit/64fc9c5ee5f81daedf85302ca1a77e0929b93431)

Both writers and FileWriter production code remain unchanged from the prior verified graph. The original paired benchmark and integration gates are retained. The next graph has not yet been accepted; no publication is authorized.

## Verified cursor improvement and block composition

The [cursor-optimized graph](https://github.com/componenta/file-writer/actions/runs/48878747768) passed all four PHP/OS jobs, including actual i386 and the independent model (760 steps, 59,743 checks per runtime). Paired latency changes against the exact original sources, with OPcache enabled:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-prefix-64-auto | +12.1% | +12.3% |
| psr-prefix-64-auto | +33.1% | +32.1% |
| native-prefix-64-consume | +12.0% | +12.2% |
| psr-prefix-64-consume | +29.7% | +28.1% |
| native-read-128k | +4.4% | +2.8% |
| psr-read-128k | +9.6% | +8.3% |
| native-chunks-4k | +5.1% | +8.4% |
| psr-chunks-4k | +14.5% | +19.7% |
| native-lines | +0.6% | -0.3% |
| psr-lines | +1.1% | -1.0% |
| native-tail-64 | +8.3% | +9.7% |
| psr-tail-64 | +27.0% | +24.8% |

These are separate paired runs; do not compare absolute times across runners. The remaining small-read overhead is the target of the next controlled slice. Native and PSR adapters now compose the same bounded block iterator, with one PSR binding shared by the reader and narrow extent probe. Line splitting, cursor semantics, public APIs and the writer graph remain unchanged. Current source pins:

- resource-stream-reader: [`802c3a2bc9283761cd9bd12afeb99cb74c8b372c`](https://github.com/componenta/resource-stream-reader/commit/802c3a2bc9283761cd9bd12afeb99cb74c8b372c)
- stream-reader: [`c5997a2918f6e74da9b77141b66dd1fa9de560d4`](https://github.com/componenta/stream-reader/commit/c5997a2918f6e74da9b77141b66dd1fa9de560d4)
- file-reader: [`e83e85440a208db9f8951fafe7fb5186fb916ed4`](https://github.com/componenta/file-reader/commit/e83e85440a208db9f8951fafe7fb5186fb916ed4)

No new test expectations, gates, or releases. The new candidate must pass the same correctness and performance checks.

## Verified block improvement and known-length writer follow-up

The [block-composed graph](https://github.com/componenta/file-writer/actions/runs/48881277851) passed all four PHP/OS jobs, including native i386 and the independent model (760 operation steps / 59,743 exact checks per runtime). Paired latency changes against the original sources, with OPcache enabled:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-prefix-64-auto | +1.7% | +3.0% |
| psr-prefix-64-auto | +9.9% | +8.7% |
| native-read-128k | +0.5% | -0.9% |
| psr-read-128k | +2.0% | +2.0% |
| native-chunks-4k | +0.7% | 0.0% |
| psr-chunks-4k | +4.8% | +7.1% |
| native-lines | -0.6% | -1.0% |
| psr-lines | -2.1% | -2.4% |
| native-write-chunks | +12.1% | +16.6% |
| psr-write-chunks | +21.9% | +18.5% |
| psr-short-write-4k | +19.1% | +17.8% |

The [physical mutation audit with the trait-composed writers](https://github.com/componenta/file-writer/actions/runs/48878747753) passed its cross-platform gate: 445 Linux kills plus 21 Windows kills, 466/506 (92.09% strict, including one invalid mutant in the denominator). This is evidence for the previous writer pin; do not transfer the score to a changed writer implementation without rerunning.

The [reader fixture correction](https://github.com/componenta/stream-reader/actions/runs/48881548008) passed all four jobs and eliminated all 31 mutation-preflight notices, retaining 157 tests / 2,284 assertions, 96.2% coverage and 148/148 detected local mutations. Re-pin PSR reader to the test-only revision `655ca2de066abcf636b98f46f74ea8acd708dc2b` (production source unchanged).

The next writer slice reuses the already measured chunk length, offers the original string for a complete first request and aliases the shared loop directly in the PSR adapter. The isolated PHP 8.4.24 loop comparison produced 336 matching request sequences, bytes and error outcomes, with a synthetic benchmark indicating lower sequence overhead; these are not package-level benchmark results. Native warning handling, progress validation and caller ownership remain intact. New exact writer pins:

- resource-stream-writer: [`8b21f678d0b36db5188fe48a0489972b254e2a9d`](https://github.com/componenta/resource-stream-writer/commit/8b21f678d0b36db5188fe48a0489972b254e2a9d)
- stream-writer: [`2012a72dee079265aae8ccf64f58b48a39497ed2`](https://github.com/componenta/stream-writer/commit/2012a72dee079265aae8ccf64f58b48a39497ed2)

All exact-source checks, public contract tests, paired original-source benchmarks, and physical mutation thresholds are retained. The final candidate requires verified CI and performance evidence. FileWriter production code and release versions remain unchanged.

## Verified known-length improvement and lazy partial-write candidate

The [known-length graph](https://github.com/componenta/file-writer/actions/runs/48883474953) passed all four PHP/OS jobs, including native i386 and independent model verification (760 steps, 59,743 exact checks per runtime). Paired OPcache-on latency changes against the original sources:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-prefix-64-auto | +3.4% | +5.2% |
| psr-prefix-64-auto | +10.5% | +11.6% |
| native-read-128k | +1.3% | -0.2% |
| psr-read-128k | +3.2% | +3.0% |
| native-write-64 | +0.3% | -0.1% |
| psr-write-64 | +2.0% | +2.1% |
| native-write-128k | +0.7% | 0.0% |
| psr-write-128k | +0.5% | +1.3% |
| native-write-chunks | +4.4% | +2.7% |
| psr-write-chunks | +1.7% | -0.3% |
| psr-short-write-4k | +26.5% | +23.9% |

Ordinary writes and chunk sequences are close to the original baseline. The repeated short-write workload regressed compared with the earlier trait-composed candidate. Separate CI runs have distinct paired baselines; compare relative changes, not cross-run absolute times. A local PHP 8.4.24 experiment verified 672 equivalent length/direct-mode/progress/failure combinations and measured a lazy first-class transport callable in a memory-backed synthetic transport: partial-31 -15.1%, partial-1024 -14.4% relative to the known-length loop. Full-write results were mixed (64 bytes +4.5%, 4 KiB -0.1%, 128 KiB approximately unchanged). The exact new shared loop includes native opt-out and transport exception mapping, so these isolated results cannot substitute for package-level verification.

New exact writer pins:

- resource-stream-writer: [`f74291c52fa6b80938aafcc64f80864324be0383`](https://github.com/componenta/resource-stream-writer/commit/f74291c52fa6b80938aafcc64f80864324be0383)
- stream-writer: [`28f8754f258a45f549e36e96cc7c616ea2a0b26a`](https://github.com/componenta/stream-writer/commit/28f8754f258a45f549e36e96cc7c616ea2a0b26a)

Both adapters retain their original exception semantics and the native open-resource and warning checks. The shared loop binds a direct callable only on positive short progress; no duplicate implementation or new public API. The reader graph is unchanged. FileWriter production code, existing tests and gates remain unchanged. No release authorized. Exact integrated benchmarks and physical mutation results pending.

The initial native partial-dispatch run passed runtime tests but PHPStan rejected the overly broad return type of the native opt-out hook. The corrected native revision `4fe61212db9a9eb71418929896a42f46522d6c79` narrows it to false, without runtime changes. The initial [PSR run](https://github.com/componenta/stream-writer/actions/runs/48886067140) passed all four jobs, including 19 tests / 49 assertions, PHPStan MAX, 93.7% coverage and 13/13 local mutations. Refresh both exact fixture pins, including the PSR pin-only revision `507c4e4c36e104e70c097870b11b950ec257bae9`. New integration and physical mutation runs must verify the corrected graph. No release authorized.

The [initial lazy-dispatch integration](https://github.com/componenta/file-writer/actions/runs/48886159822) passed all four jobs. OPcache-on paired short-write regression improved from +26.5%/+23.9% to +14.6%/+10.1% (PHP 8.4/8.5); PSR chunk latency increased from +1.7%/-0.3% to +8.2%/+7.5%. The native concrete false opt-out caused a legitimate static-analysis failure in the shared trait specialization. The next revision uses one bound continuation contract returning Closure, with a nullable local continuation slot until the first positive short write. The native continuation retains its open-resource checks; binding remains deferred until partial progress. The exact native source is `f7a7125e044279354233b2993b59d231f7be17b3` and the matching PSR pin is `3180fefa5ff05a8ae0c45f68b7dcee6f6f0aacde`. The [known-length physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48883475132) passed Linux/Windows replay with 466/506 (92.09% strict), still including the invalid mutant in the denominator. This score belongs to the prior graph. The corrected graph is pending acceptance; no publication is authorized.

## Verified corrected lazy-dispatch graph

The [exact integrated CI](https://github.com/componenta/file-writer/actions/runs/48887015256) for FileWriter source `5f99e19e3ff76752f94a3bad03b5e593ad8bde0f` completed all four PHP/OS jobs. The exact native writer `f7a7125e044279354233b2993b59d231f7be17b3`, PSR writer `3180fefa5ff05a8ae0c45f68b7dcee6f6f0aacde`, native reader `802c3a2bc9283761cd9bd12afeb99cb74c8b372c`, PSR reader `655ca2de066abcf636b98f46f74ea8acd708dc2b` and FileReader `e83e85440a208db9f8951fafe7fb5186fb916ed4` each have successful package CI. Linux logs confirm 198 FileWriter tests / 911 assertions (21 existing platform-dependent skips), 760 independent model steps and 59,743 exact checks per native width, bounded memory and actual i386 sparse-file contracts.

Both Linux jobs emitted all 22 scenarios in each OPcache mode, with five baseline and five candidate samples for every result (88 comparison records total). PHP 8.4.28 and 8.5.13 OPcache-on median latency deltas against the original exact sources:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-prefix-64-auto | +4.7% | +3.6% |
| psr-prefix-64-auto | +9.7% | +11.8% |
| native-prefix-64-consume | +2.5% | +3.6% |
| psr-prefix-64-consume | +6.6% | +8.0% |
| native-read-128k | +5.8% | +1.2% |
| psr-read-128k | +6.8% | +2.7% |
| native-chunks-4k | +5.1% | +1.4% |
| psr-chunks-4k | +4.7% | +6.2% |
| native-lines | +0.2% | -0.03% |
| psr-lines | -0.06% | +1.2% |
| native-tail-64 | +3.2% | +5.8% |
| psr-tail-64 | +8.4% | +10.2% |
| file-prefix-64 | +2.0% | +0.4% |
| file-tail-64 | +0.3% | +1.7% |
| native-write-64 | +1.5% | -0.03% |
| psr-write-64 | +5.6% | +7.9% |
| native-write-128k | -2.0% | +0.4% |
| psr-write-128k | +3.3% | +1.5% |
| native-write-chunks | +4.7% | +7.2% |
| psr-write-chunks | +10.1% | +4.8% |
| psr-short-write-4k | +9.7% | +15.0% |
| file-write-64 | -0.5% | +0.2% |

Relative to the known-length graph, the short-write penalty is smaller on both PHP versions, but the normal PSR chunk sequence penalty is larger. Do not equate different runners' absolute times. File-write timings have broad sample spreads; do not claim a meaningful speedup from them. The corrected graph's [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48887015214) was still in progress at verification; the previous 466/506 score is not evidence for this graph. Correctness CI passed; performance acceptance remains open.

### Next reader optimization candidate (isolated experiment only)

The shared cursor lifecycle currently accepts a Closure returning a Generator. For simple prefix, chunk and line reads the underlying generator already delays transport access until iteration. Investigate passing the unstarted generator directly into the single shared lifecycle, retaining validation timing, lazy positioning, exception priority, generator abandonment and restoration. Range, tail and adaptive-prefix operations would require equivalent lazy producer helpers; never execute positioning or transport calls before the lifecycle establishes its scope.

A local synthetic PHP 8.4.24 lifecycle comparison (not the installed packages) compared Closure and Generator parameter variants with identical cursor and block logic. All 2,160 modeled combinations of mode, length, chunk size, readability, seekability, read/restore failure and iteration/abandonment matched in observed bytes, exception messages/primary cause, trace and final cursor. Two OPcache-on trials (nine alternating rounds, 40,000 short prefix calls per variant per round) reduced median modeled latency by 14.6% and 16.3% in Auto, 19.9% and 19.4% in Consume. OPcache-off: 16.7% and 22.1%, respectively. This is diagnostic evidence, not a package speed claim. The actual reader source has not changed. Before applying the candidate, verify actual native/PSR contracts (including restoration and consumer exceptions), static analysis, all integrated dependencies, paired original-source benchmarks and mutation coverage on supported PHP versions.

Benchmark review: the existing worker checks both saved input cursors for non-consuming scenarios; its consume cases verify output but skip both cursor assertions. The independent model remains in place. Strengthen the benchmark's untimed assertions to check exact consumed cursor and unchanged other input cursor before using those cases as standalone correctness evidence. No test expectations or gates have been weakened. No release or main merge authorized.

## Direct-generator lifecycle candidate and cursor benchmark checks

The [corrected lazy-dispatch graph physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48887015214) completed successfully: 445 Linux kills, 21 additional Windows kills, 466/506 (92.09% strict, including one invalid mutant in the denominator), 39 surviving mutations. This is evidence for the writer graph pinned in that run.

The [cursor-assertion revision](https://github.com/componenta/file-writer/commit/3abde21c7cf954ee774066da49eafab3cc5c4205) independently asserts both input cursor positions after preflight and after timed execution for every scenario, including exact 64-byte consumption and preservation of the other input cursor. These checks are outside the timed interval. Its [four-job integration run](https://github.com/componenta/file-writer/actions/runs/48889583394) passed with the previous reader pins. The independent model and all existing gates remain unchanged.

A repeated isolated PHP 8.4.24 experiment with OPcache enabled confirmed all 2,160 modeled cases and median latency changes of -16.54% Auto and -18.34% Consume against the callback model. A separate local generator test confirmed that a by-reference adaptive target can be extended from the consumer between yields. These results are not package-level performance evidence.

The next exact reader graph removes the intermediate read Closure from the shared lifecycle entirely. The existing transport positioning operations for range, tail and adaptive prefix move into unstarted private generator helpers; no duplicate cursor lifecycle or block algorithm. Argument validation, caller ownership, read modes, error mapping and lazy restoration remain unchanged. Added regression tests verify that abandoned unstarted readers do not access the transport and that invalid native resources still fail on first iteration.

- Native reader: [`0359d9c`](https://github.com/componenta/resource-stream-reader/commit/0359d9cdafd9cbb074f0499496f1dfb3f29b2b15). [CI](https://github.com/componenta/resource-stream-reader/actions/runs/48889890449): all four PHP/OS jobs successful; 47 tests / 174 assertions, PHPStan MAX, 92.6% line coverage on Linux PHP 8.5.
- PSR reader: [`1ba9d15`](https://github.com/componenta/stream-reader/commit/1ba9d154461c9d4660116982495001e0eebe55ed), with the matching native dependency pinned in [CI](https://github.com/componenta/stream-reader/actions/runs/48889985265).
- FileReader: [`72780cc`](https://github.com/componenta/file-reader/commit/72780cc42f1bc8ed751d3dd89335432396390978), dependency-pin-only [CI](https://github.com/componenta/file-reader/actions/runs/48890016278).

Both writer production pins remain unchanged. This graph is a candidate, not an accepted performance result: the PSR reader and FileReader matrices and the new integrated paired benchmarks are not yet fully verified at this checkpoint. The original source benchmarks, independent model, 32-bit tests, mutation and memory gates remain intact. No releases or main merges.

## Verified direct-generator graph and complete-progress writer candidate

All three reader matrices passed with the direct-generator lifecycle: native reader 47 tests / 174 assertions, 92.6% coverage; PSR reader 159 tests / 2,288 assertions, 96.0% coverage; FileReader 203 tests / 1,983 assertions, 91.7% coverage. PHPStan MAX passed. The [exact integrated graph](https://github.com/componenta/file-writer/actions/runs/48890217176) passed all four PHP/OS jobs with strengthened untimed cursor checks, 760 independent model steps and 59,743 exact checks per native width. Both Linux jobs emitted all 44 benchmark records.

OPcache-on median latency deltas against original sources (negative is faster):

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-prefix-64-auto | -2.10% | -2.53% |
| psr-prefix-64-auto | -6.06% | -1.65% |
| native-prefix-64-consume | -5.37% | -5.89% |
| psr-prefix-64-consume | -14.77% | -10.04% |
| native-read-128k | +7.00% | -0.64% |
| psr-read-128k | +4.02% | +1.01% |
| native-chunks-4k | +3.11% | +0.23% |
| psr-chunks-4k | +6.22% | +3.53% |
| native-lines | +0.30% | +1.23% |
| psr-lines | -0.05% | -0.02% |
| native-tail-64 | -4.27% | -3.64% |
| psr-tail-64 | -4.80% | -3.09% |
| file-prefix-64 | +1.21% | -0.63% |
| file-tail-64 | +0.78% | -1.04% |
| native-write-64 | -0.07% | +1.92% |
| psr-write-64 | +5.29% | +7.38% |
| native-write-128k | -0.35% | +0.44% |
| psr-write-128k | +1.64% | +1.40% |
| native-write-chunks | +4.36% | +6.89% |
| psr-write-chunks | +10.21% | +7.49% |
| psr-short-write-4k | +11.55% | +14.72% |
| file-write-64 | -8.43% | +1.02% |

Short prefix and tail regressions are reversed on both PHP versions; the native large-read result and PSR chunk overhead merit further checking. File-write timings are variable. The previous physical mutation score applies to the unchanged writer graph only, not the next writer candidate.

A local PHP 8.4.24 synthetic experiment compared five write-loop strategies and two calculated-size variants. Eager callable binding slowed complete writes; a separate first-write path improved complete writes but slowed repeated partial writes. The selected candidate retains one adaptive loop and checks complete positive progress before the invalid-count checks. All 1,708 modeled cases matched the previous loop exactly in requests, accepted bytes, count and error outcomes, including false, zero, negative and over-reported progress and thrown exceptions. Three OPcache-on trials against the prior loop showed modeled latency reductions of 1.8–8.1% for 64-byte full writes, 1.3–5.9% for 4 KiB full writes, 1.6–1.8% for 128 KiB full writes, and mixed repeated 31-byte partial progress (-5.3% to +0.8% latency change). These are isolated synthetic transport results, not package benchmark claims. No performance threshold or public contract changed.

Exact writer pins and package results:

- Native writer [`45a60e0`](https://github.com/componenta/resource-stream-writer/commit/45a60e0f2f9791d0efdade34ffe718739d53fbf5), [CI](https://github.com/componenta/resource-stream-writer/actions/runs/48890915022): four jobs passed, 21 tests / 66 assertions, PHPStan MAX, 95.3% coverage. Added partial-stall test verifying accepted prefix, ownership and diagnostic handler restoration.
- PSR writer [`4ac771f`](https://github.com/componenta/stream-writer/commit/4ac771f8c64d4f32767befa056d186a7cf582aa8), [CI](https://github.com/componenta/stream-writer/actions/runs/48890976848): four jobs passed, 23 tests / 62 assertions, PHPStan MAX, 93.7% coverage. Added late failure mapping, programming-error identity and invalid-count tests after positive progress.

The reader pins are unchanged. The new exact integrated source [`a03dcc2`](https://github.com/componenta/file-writer/commit/a03dcc255a5f3d3f25051a5de25314d2ed085e29) pins both new writer candidates, including the native writer in both physical-mutation jobs. [Integration CI](https://github.com/componenta/file-writer/actions/runs/48891282657) and [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48891282621) were pending when this checkpoint was recorded. No main merge or release.

## Expanded write benchmarks and fused chunk budget candidate

The [complete-progress integrated graph](https://github.com/componenta/file-writer/actions/runs/48891282657) passed all four PHP/OS jobs with 760 independent model steps and 59,743 exact checks per native width. Its [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48891282621) completed both Linux and Windows phases: 445 + 21 kills, 466/506 (92.09% strict, including one invalid mutant), 39 survivors. The earlier reader-graph [mutation run](https://github.com/componenta/file-writer/actions/runs/48890217207) also passed with the same counts. These results belong to their exact native writer pins.

OPcache-on median write latency deltas from the complete-progress graph, relative to the original sources:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-write-64 | -0.45% | +0.92% |
| psr-write-64 | +7.08% | +10.39% |
| native-write-128k | -0.79% | +5.28% |
| psr-write-128k | +2.70% | +0.83% |
| native-write-chunks | +3.80% | +7.05% |
| psr-write-chunks | +3.14% | +6.37% |
| psr-short-write-4k | +11.07% | +16.07% |

The short-read speedup was reproduced, but the complete-progress writer did not consistently reduce the remaining PSR partial-write overhead. Four isolated alternative loops were tested on PHP 8.4.24: separated continuation, lazy callable with uniform progress checks, eager callable, and direct static dispatch. One initial experimental continuation incorrectly accepted an over-reported count equal to the full input length but larger than the first bounded request; it was corrected before measurement and never published. All four corrected variants matched the current loop in 1,638 modeled cases, including exact request sequences, accepted bytes, false/invalid progress and error outcomes. Seven-round alternating synthetic benchmarks (two OPcache-on trials and one off) found no robust improvement over the existing loop. Eager binding was especially costly for complete 64-byte writes (+39.1% to +51.9%). None of these alternative loops was adopted.

The PSR writer [`d8c757a`](https://github.com/componenta/stream-writer/commit/d8c757a0d9e48f750836b3b217f52bbfb00f56ff) adds a public-contract regression test rejecting a report greater than the actual offered string, even when it equals the full remaining input. The [expanded benchmark revision](https://github.com/componenta/file-writer/commit/92bde0c1e59280fa5d779114cb215a089b40f822) adds short writes at capacities of 1 and 1,024 bytes alongside the existing 31-byte scenario, and a 128 KiB workload with 1,024-byte capacity. Its [integration CI](https://github.com/componenta/file-writer/actions/runs/48892781317) passed all four jobs, with 25 scenarios per OPcache mode and the existing untimed byte/cursor assertions. No previous benchmark scenario was removed.

| Partial-write scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| 4 KiB, 31-byte capacity | +14.97% | +12.72% |
| 4 KiB, 1-byte capacity | +13.71% | +13.31% |
| 4 KiB, 1,024-byte capacity | +17.72% | +20.13% |
| 128 KiB, 1,024-byte capacity | +10.88% | +12.41% |

These paired OPcache-on results show that the remaining short-write overhead is not specific to one transport capacity.

The next isolated optimization targets chunk sequence accounting, not the adaptive partial-write loop. A synthetic PHP 8.4.24 comparison verified 1,008 combinations of limits (including null, zero, exact, and PHP_INT_MAX), empty and invalid chunks, transport failures, producer failures, accepted bytes and the producer's observations of write progress. The chosen variant initializes an integer remainder to the supplied limit or zero, uses it only when the original limit is non-null, and checks and debits a valid chunk together before invoking the transport. The local nine-round alternating benchmark of 32 chunks reduced synthetic sequence latency by 12.45% without a limit and 16.39% with a limit (OPcache on), or 13.24% and 19.64% (OPcache off). This measures accounting and a synthetic sink, not whole-package latency. The debit is unobservable if writing fails: no subsequent chunk is consumed and the local state is discarded. The original limit remains in the exception; unlimited input has no artificial cumulative bound. No user producer is advanced inside the native diagnostic scope.

New exact candidate pins:

- Native writer [`5d22c95`](https://github.com/componenta/resource-stream-writer/commit/5d22c956cc223447ebea0dc240370303c2268df7), [CI](https://github.com/componenta/resource-stream-writer/actions/runs/48893075683): 4/4 jobs, 21 tests / 66 assertions, PHPStan MAX, 95.3% coverage.
- PSR writer [`bcf6eb6`](https://github.com/componenta/stream-writer/commit/bcf6eb60f3d0d4cd404414c6f6b1363c127fca05), [CI](https://github.com/componenta/stream-writer/actions/runs/48893125061): 4/4 jobs, 27 tests / 73 assertions, PHPStan MAX, 93.7% coverage. New regression tests confirm producer is not advanced after partial progress followed by failure, for unlimited, exact and maximum integer limits.
- Integrated source [`4ce6976`](https://github.com/componenta/file-writer/commit/4ce697606a30df46c09f5b179df75aa48bdd4f2c): 27 benchmark scenarios, including bounded and unlimited native and PSR chunk writes, with all exact dependency pins updated. [Integrated CI](https://github.com/componenta/file-writer/actions/runs/48893246470) and [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48893246575) are pending acceptance. Existing checks and thresholds are retained.

The reader graph is unchanged. The partial-write problem remains open; no main merge or release.

## Verified fused chunk budget graph and balanced benchmark methodology

The [exact fused-budget graph](https://github.com/componenta/file-writer/actions/runs/48893246470) passed all four PHP/OS jobs with 27 scenarios per OPcache mode (54 comparison records per Linux job), 760 independent model steps and 59,743 exact checks per native width. Its [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48893246575) passed: 445 Linux kills plus 21 Windows kills, 466/506 (92.09% strict, including one invalid mutant in the denominator), 39 survivors. The earlier expanded-benchmark [mutation audit](https://github.com/componenta/file-writer/actions/runs/48892781467) also completed successfully with the same counts.

OPcache-on median write latency deltas against original sources:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-write-64 | +1.01% | +6.77% |
| psr-write-64 | +8.82% | +14.86% |
| native-write-128k | -0.07% | +11.27% |
| psr-write-128k | +0.35% | +18.41% |
| native-write-chunks | +9.35% | +11.51% |
| psr-write-chunks | +6.26% | +10.60% |
| native-write-chunks-unlimited | +6.62% | +7.91% |
| psr-write-chunks-unlimited | +5.96% | +14.68% |
| psr-short-write-4k (31 bytes) | +9.37% | +14.02% |
| psr-short-write-4k-1 | +10.78% | +10.79% |
| psr-short-write-4k-1024 | +15.87% | +24.02% |
| psr-short-write-128k-1024 | +9.13% | -3.19% |

These data do not establish the performance impact of the fused-budget change. The PHP 8.5 runner had substantial variability: the max/min latency spread exceeded 100% in every bounded/unlimited chunk-write case for both source variants, and reached 146% in the baseline native unlimited case. Unchanged reader operations also fluctuated: native prefix Auto -23.01%, native tail +7.58%, PSR tail +16.42% against the original sources. Previous runs cannot supply same-runner counterfactual timings. Retain the graph as a correctness-verified candidate; no final performance acceptance.

The [benchmark methodology revision](https://github.com/componenta/file-writer/commit/53d52a13b5380fd784cdd3cef4b0b7adde6a2c62) introduces an exact previous-writer comparison on the same runner, using the previous native writer `45a60e0f2f9791d0efdade34ffe718739d53fbf5` and PSR writer `d8c757a0d9e48f750836b3b217f52bbfb00f56ff`, with the identical candidate reader sources. All six permutations of original/previous/candidate worker execution order are run, so each variant occupies each position twice. Existing BENCH records preserve the historical median-ratio and sorted sample fields; new chronological pairs, paired median change, paired change range, sample spread and round order fields preserve the raw evidence. BENCH_STEP records compare the current writer graph directly against the previous writer graph, with unchanged reader scenarios serving as negative controls. All 27 scenarios and untimed correctness assertions remain unchanged. Exact previous source checkouts and source-origin assertions are retained alongside the existing original and candidate source validation.

New standalone PHP statistics tests cover balanced permutations, odd/even medians, chronological pairing, the distinction between median of ratios and ratio of medians, spread and invalid/incomplete samples. They passed locally on PHP 8.4.24; the local Git blob hashes match the published statistics helper and test. Package code and quality thresholds are unchanged in this revision. The [new integration run](https://github.com/componenta/file-writer/actions/runs/48896109534) is pending; no claim of improved package performance is made. No main merge or release.

## Verified balanced comparisons and PSR read dispatch candidate

The [balanced three-way run](https://github.com/componenta/file-writer/actions/runs/48896109534) and [fixture-strengthened run](https://github.com/componenta/file-writer/actions/runs/48897508846) passed all four PHP/OS jobs. The fixture revision [`92c1a13`](https://github.com/componenta/file-writer/commit/92c1a13942e69fbad06c7195b907b5e3d850e916) uses distinct 64-byte binary lines and 4 KiB chunks, and seeds write destinations with the bytewise complement of the expected output before preflight and before measurement. Fixture and statistics checks pass. This catches stale-output and reordering defects that could be masked by repeated identical blocks. Correctness assertions remain outside timed intervals. Each Linux job emits 108 records (27 scenarios, two OPcache modes, two comparisons). The independent model still checks 760 steps and 59,743 exact observations per native width. The [fixture-strengthened physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48897508730) passed with 466/506 (92.09% strict).

The direct comparison of fused budget accounting with its previous writer graph, using median same-round latency changes, reproduces the OPcache-off improvement:

| Scenario | PHP 8.4 ON | PHP 8.5 ON | PHP 8.4 OFF | PHP 8.5 OFF |
| --- | ---: | ---: | ---: | ---: |
| native-write-chunks | -1.41% | -0.52% | -3.85% | -3.34% |
| psr-write-chunks | -0.38% | -0.54% | -3.36% | -5.31% |
| native-write-chunks-unlimited | -0.73% | -0.80% | -2.47% | -1.42% |
| psr-write-chunks-unlimited | +0.24% | +0.30% | -1.50% | -3.65% |

Retain the simpler fused accounting. The modest OPcache-on changes do not establish an additional speedup. Compared with original sources, PSR partial writes still show +9.54%/+12.56% at 31-byte capacity and +15.16%/+21.06% at 1,024-byte capacity (PHP 8.4/8.5 with OPcache). PSR 4 KiB chunk reads show +4.23%/+7.24%. Short consuming prefixes remain faster (-7.48%/-10.16% for PSR).

The next isolated candidate fuses the PSR read operation and positive-result validation into the existing shared PSR block binding, removing the unused internal StreamReadResult helper. A source scan of the current PSR reader tree found no other callers. The native and shared block algorithms, request boundaries, cursor lifecycle, public API and error messages are unchanged. EOF state queries remain outside read exception translation. Two regression tests verify no read at known EOF and preservation of the original EOF-query exception and restoration of the cursor after an empty read.

A local synthetic PHP 8.4.24 model compared 3,520 combinations of content, capacity, limit, chunk size, complete/prefix reads and injected read/EOF faults: returned blocks, errors, transport calls and final cursor matched. Two eight-round alternating OPcache-on trials of the simplified shared-block model reduced median latency by 7.61–10.31% for a short prefix, 12.84–17.83% for chunks, and 20.91–21.33% for repeated short reads; large-read changes were less stable. These are isolated model timings, not package performance claims.

The initial [PSR reader revision](https://github.com/componenta/stream-reader/commit/b71f3a795d152fb0f1fa41755b7be7a0718c7a9c) passed 161 tests / 2,293 assertions but failed PHPStan due to incorrect inference of the repeated stateful EOF query. The [corrected revision](https://github.com/componenta/stream-reader/commit/adc878d1dc96eb66a1f5f772d2d201f1ae79a00a) handles empty-read validation in a private helper, retaining the positive-result fast path and both EOF observations without suppressing analysis. [Package CI](https://github.com/componenta/stream-reader/actions/runs/48905954193) and [integrated CI](https://github.com/componenta/file-writer/actions/runs/48906007084) are pending full verification at this checkpoint. The integrated revision [`67b20d0`](https://github.com/componenta/file-writer/commit/67b20d04fc9b1dba2f653b2f331853a1d6e3b091) compares the corrected PSR reader with its exact previous revision `1ba9d154461c9d4660116982495001e0eebe55ed`; all other candidate package pins are identical in both variants. Existing source-origin checks, fixture checks, original-source baseline and quality gates remain intact. No main merge or release.

## Verified PSR read dispatch and native diagnostic handler candidate

The [corrected PSR read graph](https://github.com/componenta/file-writer/actions/runs/48906007084) passed all four PHP/OS jobs, including the independent model (760 steps, 59,743 exact checks per native width), statistics and strengthened fixture checks. The balanced exact-source comparison confirms the performance benefit of the PSR read dispatch change. Median same-round latency changes with OPcache enabled (negative is faster):

| PSR read scenario | PHP 8.4 vs previous | PHP 8.5 vs previous | PHP 8.4 vs original | PHP 8.5 vs original |
| --- | ---: | ---: | ---: | ---: |
| prefix-64-auto | -6.45% | -5.09% | -10.87% | -7.69% |
| prefix-64-consume | -7.86% | -6.67% | -15.68% | -13.55% |
| read-128k | -2.32% | -2.02% | -1.09% | -1.93% |
| chunks-4k | -12.43% | -12.84% | -6.50% | -7.96% |
| tail-64 | -4.70% | -6.23% | -9.96% | -6.98% |

Retain the fused PSR read dispatch. All six same-round comparisons in these scenarios favor the candidate on both PHP versions. No meaningful improvement is established for line reading; the PHP 8.4 line and file-write results show high variability. The remaining PSR write overhead against original sources is still measurable, especially short writes. It is not affected by the read-only change.

The next isolated change targets native write diagnostics. The stateless warning closure is allocated once per PHP process/request lifetime of the static local variable, instead of anew for each diagnostic scope. It captures no stream or caller handler. Each installation still has its own matching restore; producer iteration remains outside the scope. A local PHP 8.4.24 experiment with real memory streams, fresh/cached/named handler alternatives, nine alternating measurement rounds and 96 nested-handler checks per trial passed. With the exact static initializer, median latency changes for the isolated handler/write workload relative to fresh closures were -22.95% (64 bytes) and -22.26% (4 KiB) with OPcache, and -19.79% / -21.99% without it. These are isolated microbenchmark timings, not package performance claims; some individual rounds were noisy.

Native candidate [`d7f9f8a`](https://github.com/componenta/resource-stream-writer/commit/d7f9f8a7e7f326b94bf087b837031218936ad02b) introduced the cache and a regression test covering repeated successful and failed operations under different application handlers. The initial CI failed because its new test reused a wrapper lacking stream_eof; local PHP reproduction confirmed the missing-method warning is emitted only once per handle. The corrected test opens a fresh fault fixture for each handler scope without weakening assertions. Production code is unchanged by the test correction.

Exact candidate pins: native writer [`e2082c4`](https://github.com/componenta/resource-stream-writer/commit/e2082c4512494e9403a21dbceab83210f0de0abb), PSR writer [`9e875fc`](https://github.com/componenta/stream-writer/commit/9e875fc38ac00b33b81436d54012ac476dbfa710) (CI dependency-pin only), integrated source [`3306979`](https://github.com/componenta/file-writer/commit/33069791c6a3273e0d87f32b09a79ddade38fca0). The previous comparison uses native writer `5d22c956cc223447ebea0dc240370303c2268df7` with all other candidate production sources identical. [Native CI](https://github.com/componenta/resource-stream-writer/actions/runs/48907726331), [PSR CI](https://github.com/componenta/stream-writer/actions/runs/48907748894), [integrated CI](https://github.com/componenta/file-writer/actions/runs/48907808873) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48907809080) are pending full acceptance. The PSR partial-write overhead remains open. No main merge or release.

The corrected fixture passed all 22 tests, but PHPStan rejected the inferred mixed type of the dynamic local static initializer. The final candidate stores the same stateless closure in a private typed nullable Closure property, initialized with null coalescing; no analysis suppression was added. The repeated local PHP 8.4.24 handler workload passed 96 nested-handler checks in each OPcache mode. Its typed-property variant had median paired latency changes of -33.53% (64 bytes) and -16.04% (4 KiB) with OPcache, and -10.94% / -14.34% without OPcache. Individual 64-byte OPcache-on rounds ranged from -60.94% to +14.66%, so this is not reliable evidence of package-level speedup. The benchmark includes one additional static method dispatch in the cached variant.

Final native candidate [`6e36652`](https://github.com/componenta/resource-stream-writer/commit/6e3665217efd9d0cf1e5dc89c1d3fa30b36d413b) passed [CI](https://github.com/componenta/resource-stream-writer/actions/runs/48907999316) on all four PHP/OS configurations: 22 tests / 84 assertions, PHPStan MAX, 95.2% coverage on Linux PHP 8.5. Final PSR writer dependency-only pin [`2a4e859`](https://github.com/componenta/stream-writer/commit/2a4e8599d36457b4a65366e8c7a5a64be78ac17d) and integrated candidate [`6bad23c`](https://github.com/componenta/file-writer/commit/6bad23c03676f8f5ddd35596b2bf44e0a3ee5faa) replace the interim pins above. [PSR CI](https://github.com/componenta/stream-writer/actions/runs/48908105507), [integrated CI](https://github.com/componenta/file-writer/actions/runs/48908151413) and [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48908151540) still require full verification. No main merge or release.

## Verified native write diagnostic cache and native read diagnostic candidate

The [typed diagnostic cache integrated run](https://github.com/componenta/file-writer/actions/runs/48908151413) passed all four PHP/OS jobs. The strengthened benchmark fixture/statistics checks and the independent model (760 steps, 59,743 exact checks per native width) passed. The [PSR writer dependency-only CI](https://github.com/componenta/stream-writer/actions/runs/48908105507) also passed. Median same-round changes for the native writer relative to the preceding exact native writer graph:

| Scenario | PHP 8.4 ON | PHP 8.5 ON | PHP 8.4 OFF | PHP 8.5 OFF |
| --- | ---: | ---: | ---: | ---: |
| native-write-64 | -5.78% | -6.81% | -3.17% | -7.28% |
| native-write-128k | -1.92% | -3.94% | +0.21% | -0.13% |
| native-write-chunks | -15.00% | -11.13% | -10.66% | -10.74% |
| native-write-chunks-unlimited | -13.81% | -12.79% | -11.97% | -10.59% |

All six same-round comparisons favor the cached handler for small native writes and both chunk scenarios on both PHP versions, with and without OPcache. Large writes have less stable measurements. Against original sources with OPcache enabled, native writes of 64 bytes are -3.68%/-7.20%, 128 KiB -2.67%/-4.38%, bounded chunks -8.78%/-8.66%, unlimited chunks -8.64%/-6.08% (PHP 8.4/8.5). Retain the native write cache. The preceding [PSR-read graph physical mutation](https://github.com/componenta/file-writer/actions/runs/48906007113) passed 466/506 (92.09% strict). The current native writer [physical mutation](https://github.com/componenta/file-writer/actions/runs/48908151540) still awaits full cross-platform verification at this checkpoint.

PSR short writes remain slower than the original implementation: +6.82%/+12.23% at 31-byte capacity and +15.42%/+17.57% at 1,024-byte capacity with OPcache. A local PHP 8.4.24 synthetic transport experiment compared four alternative shared-loop implementations with the current loop, checking 1,680 modeled cases for request sequence, accepted bytes, count and error outcome. All matched. Simplifying progress/growth checks showed mixed gains; direct static transport dispatch was slower for repeated small partial writes. A direct object method variant reduced synthetic median latency for several workloads (64-byte complete -11.13%, 4 KiB complete -7.66%, 4 KiB/1,024-byte capacity -25.96%, 128 KiB/1,024-byte capacity -10.85%), but integrating that form would require reconsidering the current transport abstraction and measuring its native-side costs. No new writer loop, dependency, duplicate algorithm or public interface is adopted from this experiment. These are isolated synthetic sink timings, not package measurements.

The next isolated candidate applies the same cached stateless diagnostic strategy to native reads, metadata inspection and positioning. Local PHP 8.4.24 experiments with actual memory-stream resources compared the existing fresh first-class callable and a typed nullable cached Closure property. In each OPcache mode 48 combinations of payload lengths, positions, preserve/consume policies and caller handlers matched in output, final cursor and restored handler identity. Nine alternating benchmark rounds per workload showed the following median same-round latency changes:

| Workload | OPcache ON | OPcache OFF |
| --- | ---: | ---: |
| 64-byte preserved prefix model | -25.14% | -23.29% |
| 64-byte consuming prefix model | -17.42% | -17.43% |
| 4 KiB preserved prefix model | -25.03% | -24.69% |
| 64 KiB preserved prefix model | -10.55% | -11.15% |

The isolated model includes real metadata, tell, seek, read and scoped handler installation/restoration, but does not execute the full library. The actual candidate changes only handler allocation at the four existing scope entry sites. Each install still has its original finally-based restore; warning translation, open-resource checks, generator ownership, cursor lifecycle and capability checks are unchanged. Added contract tests for successive distinct caller handlers across prefix/range/tail, complete-read-limit failure and abandoned lazy iteration. Existing fiber and nested fault tests remain.

Exact new reader pins:
- Native reader [`1f653aa`](https://github.com/componenta/resource-stream-reader/commit/1f653aa1b80e7b675a6b8d56e904e38f1307df94), [CI](https://github.com/componenta/resource-stream-reader/actions/runs/48909305669).
- PSR reader dependency-only pin [`f087acc`](https://github.com/componenta/stream-reader/commit/f087acc1d7bdb006f043151c6734d9d37a646f4c), [CI](https://github.com/componenta/stream-reader/actions/runs/48909347435).
- FileReader dependency-only pin [`9aa6621`](https://github.com/componenta/file-reader/commit/9aa6621554b2465b3fdd60347805e536224be972), [CI](https://github.com/componenta/file-reader/actions/runs/48909352670).

Integrated candidate [`d095909`](https://github.com/componenta/file-writer/commit/d095909c6ae4f2f45c5e8902c4c8b26af4790711) compares the new native reader with its exact previous revision `0359d9cdafd9cbb074f0499496f1dfb3f29b2b15`, with all other candidate production sources identical. [Integration CI](https://github.com/componenta/file-writer/actions/runs/48909397536) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48909397598) were not yet complete when checked. No quality gates weakened. No main merge or release.

## Verified native read cache and remaining PSR write costs

The [native reader handler-cache integrated run](https://github.com/componenta/file-writer/actions/runs/48909397536) passed all four PHP/OS jobs with 760 independent model steps and 59,743 exact checks per native width. The native reader, PSR reader and FileReader matrices passed all 12 jobs: 48, 161 and 203 tests respectively. Median same-round latency changes relative to the preceding exact native reader, with OPcache enabled:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-prefix-64-auto | -9.53% | -10.22% |
| native-prefix-64-consume | -5.33% | -6.33% |
| native-read-128k | -4.56% | -3.56% |
| native-chunks-4k | -3.79% | -3.34% |
| native-tail-64 | -9.29% | -11.70% |
| file-prefix-64 | -1.15% | -1.73% |
| file-tail-64 | -1.82% | -2.33% |

The corresponding OPcache-off native prefix, range-independent chunk, complete-read and tail workloads also improved. Retain the cache. Native line timings were mixed; no meaningful line speedup is established. The comparison measures exact library revisions; the unchanged PSR and writer paths remain negative controls.

The [typed native writer physical mutation run](https://github.com/componenta/file-writer/actions/runs/48908151540) reported 467/506 (92.29% strict), with 445 Linux kills and 22 Windows additions. A [repeat on the identical FileWriter and native writer production sources](https://github.com/componenta/file-writer/actions/runs/48909397598) reported 466/506 (92.09%), with 21 Windows additions. Both passed the unchanged 90% gate. Do not count the extra kill as a stable increase. The sole difference in the Windows survivor logs is IncrementInteger at FileWriter.php:404, changing the private staging-mode comparison from 0o600 to decimal 385 (0o601). The guarded protect operation does not apply chmod on Windows, so a Windows-only kill of this mutation is not reliable evidence of testing its permission contract. The exact incidental failure is not established by the survivor logs.

The next isolated local PHP 8.4.24 experiment explored moving the exception boundary outside the write loop, simplifying request growth, a separately bound continuation and explicit remaining-size accounting. All 1,680 modeled cases matched the current algorithm in request sequence, output, progress and error outcome. Repeated nine-round synthetic comparisons with OPcache enabled and disabled showed mixed results. The separate continuation duplicates control logic and did not provide a robust improvement across full and partial writes. None of these alternatives was adopted.

Two additional synthetic sequence experiments compared eager binding once per sequence and retaining the lazily bound continuation between chunks. Each matched 1,568 array-based combinations of chunk values, limits, transport capacities and failure outcomes. For sequences of 32 chunks of 4 KiB with a 1,024-byte transport cap, lazy reuse reduced median synthetic latency by 12.63% (unlimited) and 12.20% (bounded) with OPcache, and 9.78% / 8.53% without it. However, the one-chunk complete-write case regressed by 4.54–7.30% with OPcache and 18.41–21.07% without it. Eager binding also regressed ordinary single-chunk writes by approximately 20% in the OPcache-on model. Neither change is adopted. These are diagnostic synthetic sink measurements, not package performance claims.

The [expanded benchmark revision](https://github.com/componenta/file-writer/commit/df0900984295e33e1687f4128362b0b53d4c0999) adds six workloads without removing the existing 27: one 64-byte chunk for each transport, and bounded/unlimited PSR sequences of 32 distinct 4 KiB chunks with 31-byte and 1,024-byte transport capacities. Every write scenario must have an explicit verification target and matching expected output length. The [four-job integration run](https://github.com/componenta/file-writer/actions/runs/48910830802) passed with 33 scenarios per OPcache mode and 264 comparison records across both PHP versions. Median paired deltas versus original sources with OPcache enabled:

| Scenario | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| native-write-chunks-64 | -9.31% | -3.56% |
| psr-write-chunks-64 | +16.39% | +14.89% |
| psr-short-write-chunks-31 | +7.67% | +15.26% |
| psr-short-write-chunks-31-unlimited | +7.69% | +15.63% |
| psr-short-write-chunks-1024 | +16.35% | +16.28% |
| psr-short-write-chunks-1024-unlimited | +17.60% | +16.56% |

The short-sequence overhead is confirmed; ordinary single-chunk PSR writes are also a relevant acceptance workload. No new writer loop or transport dependency is introduced.

The [publication-mode regression revision](https://github.com/componenta/file-writer/commit/5ae5d2836d10b8ad29d170e49379a1dca5065765) adds nine public-contract POSIX cases for create, writeAtomic and replaceAtomic with modes 0577, 0600 and 0601, using an isolated private directory and checking exact mode and binary output. Both adjacent modes exercise the actual final-mode contract that the decrement/increment guard mutations can violate on POSIX. Windows skips these POSIX-only cases rather than claiming chmod coverage there. [CI](https://github.com/componenta/file-writer/actions/runs/48911110873) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48911110871) require full verification. No production code, existing quality threshold, or release changed in these two revisions. No main merge or publication.

## Verified POSIX boundaries and FileWriter diagnostic-cache candidate

The [publication-mode regression CI](https://github.com/componenta/file-writer/actions/runs/48911110873) completed all four PHP/OS jobs. The Linux PHP 8.4 log confirms all nine mode-boundary cases passed (207 passed tests, 953 assertions, 21 existing platform-dependent skips); Windows PHP 8.5 confirms the nine POSIX-only cases are skipped, rather than asserting unsupported mode semantics (153 passed, 725 assertions, 75 skips). PHPStan MAX passed. The [physical mutation replay](https://github.com/componenta/file-writer/actions/runs/48911110871) was still running when checked; the stable mutation score has not yet been revised.

Three additional shared write-loop models were tested locally on PHP 8.4.24: reuse a single current request-size variable, calculate bounded request sizes without measuring the substring, and reuse one size variable with min-based growth. The current algorithm is the reference. All three alternatives matched the reference in 2,232 modeled scenarios each (6,696 comparisons), including varying transport capacity, direct/bounded first request, exact request contents, accepted bytes, false/invalid progress and thrown exception outcomes. Seven alternating rounds per workload compared a counting sink and a memory-stream-backed transport, with OPcache enabled and disabled. No candidate gives a robust improvement across full and partial writes. For example, without OPcache the single-size variant increased latency on repeated 31-byte progress by 9.61% in the counting sink and 6.18% in the memory-backed transport. The calculated-size variant increased these timings by 12.50% and 11.16%, respectively. The PSR writer algorithm remains unchanged. Model timings are diagnostic, not exact package measurements.

The next isolated production candidate reuses FileWriter's two stateless diagnostic callbacks (throwing diagnostic translation and ignored lstat diagnostics), using the typed nullable Closure property pattern already verified for native stream reading and writing. A local PHP 8.4.24 model using real file operations verified 48 successful repeated/nested diagnostic scope sequences per OPcache mode, including missing-file observation, native warning conversion, preservation of the underlying cause and restoration of distinct application handlers. Nine alternating rounds produced these median same-round latency changes:

| Model workload | OPcache ON | OPcache OFF |
| --- | ---: | ---: |
| Existing file lstat | -8.48% | -6.34% |
| Missing file lstat | -9.42% | -10.69% |
| fstat | -5.72% | -0.03% |
| In-place write 64 bytes | -5.28% | +1.54% |
| In-place write 4 KiB | -5.35% | -6.83% |

These models include actual metadata, locking and writes but not the complete FileWriter algorithm. Several ranges cross zero; the small-write OPcache-off result is mixed. Treat the cache as a candidate, not a package speed claim. Both scopes retain their original warning masks, exception mapping and finally-based handler restoration. The new public-contract test covers repeated operations under distinct application handlers, nested file writes from a producer, exclusive-create failure, original producer exception identity, failed atomic publication cleanup and successful publication.

The [candidate revision](https://github.com/componenta/file-writer/commit/b8345e8ef3fe7147ea697345970fbcd2a7233d64) also updates the balanced benchmark loader: the previous variant now selects FileWriter source from exact parent `04965f6b0290cd9ab66f1193ab3ae71de0c52498` with the same current dependency sources, and the original variant selects exact FileWriter baseline `b14d0adbe53fb0211043292edd8725c185040e7d` with original dependency sources. The parent and original FileWriter.php blob hashes were identical before this change. Source-origin and exact checkout assertions remain enabled. The candidate uses the current FileWriter source. All 33 previous workloads remain; added in-place 4 KiB and atomic 64-byte writes for 35 total scenarios with bytewise seed and output validation. [Integrated CI](https://github.com/componenta/file-writer/actions/runs/48912120315) passed composer check on both Linux PHP versions but was not yet complete when checked; [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48912120243) is pending. All other package source pins and quality gates are unchanged. No main merge or release.

## Verified POSIX mutation gains and controlled file-write measurements

The [POSIX mode-boundary physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48911110871) completed successfully: 447 Linux kills plus 21 Windows kills, 468/506 (92.49% strict), with 37 survivors and one invalid mutation counted in the denominator. The two additional Linux kills relative to the stable 445/506 Linux baseline follow the new public-contract permission tests. This supersedes the earlier unstable 467/506 result for the previous production source, not for the diagnostic-cache production candidate.

The [FileWriter diagnostic-cache integrated run](https://github.com/componenta/file-writer/actions/runs/48912120315) passed all four PHP/OS jobs. Linux logs show 208 passing tests, 987 assertions, 21 platform-dependent skips and PHPStan MAX success. Both Linux jobs emitted all 140 comparative records for the 35 scenarios and both OPcache modes; the independent model retained 760 operations and 59,743 exact checks per native width. Ordinary file-write timings on hosted runner storage were highly variable. For example, the PHP 8.4 OPcache-on baseline 4 KiB file-write sample spread was 540.9%, and the same-round previous/candidate comparison ranged from -30.4% to +67.9%. No reproducible ordinary-filesystem speedup can be claimed from those measurements.

The remaining PSR write overhead was reproduced on that run: with OPcache enabled, single-chunk PSR writes of 64 bytes were +14.20%/+16.68%, and partial sequences with a 1,024-byte transport capacity were +19.95%/+19.53% relative to original sources (PHP 8.4/8.5). The PSR writer algorithm remains unchanged.

The [controlled-storage benchmark revision](https://github.com/componenta/file-writer/commit/a80ab657ba3971d6ec1a1bd7065bba7be6f4b161) retains every ordinary benchmark and adds a separate file-write-only comparison on a private directory on verified Linux tmpfs. The existing original/previous/candidate source isolation, balanced six-round order, bytewise seed, cursor and output assertions remain in place. The fixture allocator rejects a missing requested directory rather than falling back to default temporary storage. The new fixture and scope tests passed locally on PHP 8.4.24 on both the default storage and tmpfs; both local source blob hashes match the published Git blobs.

The [controlled-storage CI](https://github.com/componenta/file-writer/actions/runs/48912627462) passed all four PHP/OS jobs, including the two Linux tmpfs runs. Median same-round changes relative to the exact preceding FileWriter production source with identical dependency sources:

| File-write workload on tmpfs | PHP 8.4 ON | PHP 8.5 ON | PHP 8.4 OFF | PHP 8.5 OFF |
| --- | ---: | ---: | ---: | ---: |
| In-place 64 bytes | -2.54% | -2.77% | -0.68% | -1.91% |
| In-place 4 KiB | -2.87% | -2.36% | -1.12% | -2.34% |
| Atomic 64 bytes | -0.46% | -1.32% | -0.75% | -2.07% |

All six OPcache-on in-place write pairs favor the cache on both PHP versions; all six pairs for all three workloads favor the candidate on PHP 8.5 in both OPcache modes. PHP 8.4 atomic and OPcache-off ranges cross zero, so those gains are less conclusive. The comparison isolates CPU and memory-backed filesystem overhead, not disk durability or production-storage latency. Retain the two stateless cached handlers as a correctness-verified candidate with reproducible improvement in the controlled short in-place writes. Final physical mutation acceptance for the changed FileWriter production source is still pending in [run 48912120243](https://github.com/componenta/file-writer/actions/runs/48912120243) and [run 48912627477](https://github.com/componenta/file-writer/actions/runs/48912627477). No additional production code changes, API changes, threshold reductions, main merge or release.

## Verified FileWriter mutation gate and direct shared writer dispatch

Both exact FileWriter diagnostic-cache physical mutation runs ([48912120243](https://github.com/componenta/file-writer/actions/runs/48912120243), [48912627477](https://github.com/componenta/file-writer/actions/runs/48912627477)) completed with the same result: 447 Linux kills, 21 additional Windows kills, 468/508 (92.13% strict), 39 survivors, one invalid mutation included in the denominator. The two additional generated mutations reflect the changed FileWriter source. Its controlled-storage speedup and quality gate are verified.

The remaining PSR writer cost motivates direct dispatch in the existing shared adaptive request loop. Local PHP 8.4.24 experiments first compared the current loop, a compact for-loop, repeated static adapter calls and a direct-object control: 1,512 exact modeled comparisons passed. A second experiment compared the existing PSR-shaped adapter with two direct-dispatch variants: 1,008 modeled comparisons passed (14 input lengths, 18 progress/failure schedules, direct and bounded first requests, two variants). Exact requested strings, accepted bytes and exception type/message matched, including false, zero, negative and over-reported progress and thrown exceptions.

Selected candidate retains the existing shared loop, request sizes, progress validation and exception translation, but directly invokes the validated PSR object's write method or native fwrite with the open-resource check. It removes the abstract writePart and partialWriter bridges and their concrete implementations. No new public contract or duplicated adaptive algorithm. The native package gains psr/http-message ^2.0 in require-dev only, to analyze the explicit internal resource|StreamInterface contract; runtime require remains PHP only. No PSR object or PSR dependency is required to use native resources.

Local model median paired latency deltas versus the existing PSR-shaped adapter, on PHP 8.4.24 (five alternating rounds, a memory-stream-backed synthetic limited transport, including sink reset):

| Model workload | OPcache ON | OPcache OFF |
| --- | ---: | ---: |
| Complete 64 bytes | -9.90% | -11.06% |
| Complete 4 KiB | -10.89% | -11.00% |
| Complete 128 KiB | -4.42% | -1.31% |
| 4 KiB, 31-byte capacity | -6.41% | -6.17% |
| 4 KiB, 1,024-byte capacity | -14.73% | -18.36% |
| 128 KiB, 1,024-byte capacity | -1.68% | -2.49% |
| 512 bytes, 1-byte capacity | -2.93% | -5.19% |

A separate real native memory-resource model included the open-resource guard in both implementations and verified bytes/cursor after each timed batch. Seven alternating rounds showed direct native 64-byte writes -19.81%/-14.55% and 4 KiB -12.59%/-11.12% (OPcache ON/OFF). The direct 128 KiB result was -1.41%/-1.15%. Bounded 128 KiB without OPcache was essentially flat (+0.13%). These are model measurements, not exact package or Guzzle decorator benchmark results. Native metadata/diagnostic scopes are not included in this local microbenchmark.

Exact candidate pins:
- Native writer [`aa03a6a`](https://github.com/componenta/resource-stream-writer/commit/aa03a6a7224ff72d0f85a05d0f4b40ce4a817656), [CI](https://github.com/componenta/resource-stream-writer/actions/runs/48914494860): 4/4 jobs, 23 tests / 90 assertions, 95.0% source line coverage on Linux PHP 8.5, PHPStan MAX and existing mutation gate passed. Added a public-contract test for a resource closed by a producer, including stopped iteration and handler restoration.
- PSR writer [`5a49cb2`](https://github.com/componenta/stream-writer/commit/5a49cb25cc07bb760485ec7028bc92bdc155395c), [CI](https://github.com/componenta/stream-writer/actions/runs/48914556459): 4/4 jobs, 28 tests / 78 assertions, 92.8% source line coverage, PHPStan MAX and existing mutation gate passed. Added a regression test for nested writes during partial progress to a separate destination.

Integrated [`582aaee`](https://github.com/componenta/file-writer/commit/582aaeeab97ce1aca5967ae9a7afcb62ace823c7) selects the exact preceding native and PSR writer revisions for the previous benchmark variant, retaining the current reader and FileWriter sources. The original source variant remains unchanged. All 35 ordinary workloads and the separate tmpfs scope remain intact. [Integration CI](https://github.com/componenta/file-writer/actions/runs/48914673821) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48914673853) still require full verification. No main merge or release.

## Verified direct write dispatch and transport-independent benchmark controls

The [direct-dispatch integration run](https://github.com/componenta/file-writer/actions/runs/48914673821) completed all four PHP/OS jobs. Linux reports 208 passed tests, 987 assertions, 21 platform-dependent skips and PHPStan MAX success. Each Linux job emitted all 140 ordinary comparative benchmark records (35 workloads, two OPcache modes, two comparisons); fixture/statistics checks and the independent model (760 steps, 59,743 exact checks per native width) passed. The [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48914673853) completed with 447 Linux kills, 21 additional Windows kills, 468/508 (92.13% strict), 39 survivors and one invalid mutant in the denominator. The mutation gate remains unchanged.

Median same-round latency deltas with OPcache enabled:

| Workload | PHP 8.4 vs previous | PHP 8.5 vs previous | PHP 8.4 vs original | PHP 8.5 vs original |
| --- | ---: | ---: | ---: | ---: |
| native-write-64 | -0.12% | -2.62% | -8.92% | -8.37% |
| native-write-chunks | -2.45% | -3.82% | -12.76% | -11.88% |
| native-write-chunks-unlimited | -2.35% | -2.62% | -12.50% | -11.64% |
| psr-write-64 | -6.44% | -4.65% | +2.48% | +4.02% |
| psr-write-chunks-64 | -2.25% | -3.12% | +8.44% | +12.90% |
| psr-write-chunks | -5.40% | -4.66% | -0.24% | +1.90% |
| psr-write-chunks-unlimited | -5.41% | -5.20% | +1.01% | +2.79% |
| psr-short-write-4k (31 bytes) | -0.62% | -0.96% | +12.62% | +11.45% |
| psr-short-write-4k-1 | -1.40% | -1.94% | +14.92% | +11.19% |
| psr-short-write-4k-1024 | -9.07% | -9.57% | +6.86% | +6.58% |
| psr-short-write-128k-1024 | +0.29% | +0.22% | +10.75% | +10.60% |
| psr-short-write-chunks-31 | -0.63% | -0.69% | +12.90% | +10.50% |
| psr-short-write-chunks-1024 | -9.62% | -9.42% | +6.49% | +5.80% |

The direct-dispatch kernel is retained. All six same-round pairs favored it for PSR 64-byte writes, bounded PSR chunk sequences, and PSR partial writes and sequences with a 1,024-byte cap on both PHP versions with OPcache enabled. The native bounded chunk path improved on both versions. Small partial writes and the large partial-write scenario remain open; unchanged reader controls do not establish any reader speedup. The large-write timing ranges are mixed.

Four additional alternatives were compared locally on PHP 8.4.24 against the direct-dispatch kernel: hoisted object detection, normalization of false native progress to zero, flattened progress validation, and normalized flattened validation. All four matched the reference in 504 modeled cases each (2,016 comparisons), including exact request sequences, bytes and exception outcomes. Ten rotated/reversed rounds were measured on memory-backed synthetic capped object transports and actual native memory resources, in both OPcache modes. No alternative provided a robust improvement across full and partial writes. For example, without OPcache the flattened candidate increased modeled 31-byte-capacity partial-write latency by 8.09%, and the 64-byte native workload by 12.74%. Several other timing ranges were very noisy. None is adopted; production algorithms remain unchanged.

The native writer [`18af555`](https://github.com/componenta/resource-stream-writer/commit/18af55581336e147be311ac8ecd90e8caba0b39e) adds an actual Composer no-dev installation check to the existing matrix. Its [CI](https://github.com/componenta/resource-stream-writer/actions/runs/48916682861) passed all four configurations, including the native-only fixture that asserts the PSR-7 interface is unavailable, writes binary data, exercises a bounded producer, verifies accepted bytes, cursor, caller ownership, native exceptions and restored diagnostic handler. The PSR writer [`6211d2c`](https://github.com/componenta/stream-writer/commit/6211d2cc9364f739b754d5a11ca2f5930c5218ed) updates the exact native pin; [CI](https://github.com/componenta/stream-writer/actions/runs/48916736199) passed all four jobs. These are test/CI-only changes: runtime source files and runtime dependency requirements are unchanged.

The [concrete transport benchmark revision](https://github.com/componenta/file-writer/commit/27516449e168641f1d7801d0e8fd916402c057f2) adds a concrete capped PSR-7 implementation to compare ordinary method dispatch against the existing FnStream closure-decorator workloads. The fixture delegates to the same underlying sink and enforces a positive per-write capacity; a separate fixture contract check verifies capacities, bytes and cursor. Six new workloads cover 4 KiB writes with caps 1/31/1,024, 128 KiB writes at 1,024, and 32-chunk sequences at 31/1,024. The original 35 scenarios remain (41 total). Exact candidate pins are updated; previous and original comparison sources remain unchanged. [Integration CI](https://github.com/componenta/file-writer/actions/runs/48916833185) and [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48916833164) for the expanded verification revision are pending completion. No release or main merge.

## Verified concrete PSR transport results and coordinated metadata

The [41-scenario integrated benchmark](https://github.com/componenta/file-writer/actions/runs/48916833185) passed all four PHP/OS jobs. The six added concrete PSR transport scenarios passed fixture validation, the independent model retained 760 operations and 59,743 exact checks per native width, and each Linux job emitted 164 ordinary comparative records. The [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48916833164) retained 468/508 (92.13% strict), with 447 Linux kills and 21 additional Windows kills.

Median same-round latency changes versus original sources with OPcache enabled:

| Partial-write workload (4 KiB input) | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| FnStream, 1-byte capacity | +13.96% | +14.39% |
| Concrete transport, 1-byte capacity | +15.89% | +18.77% |
| FnStream, 31-byte capacity | +14.09% | +13.64% |
| Concrete transport, 31-byte capacity | +18.36% | +16.37% |
| FnStream, 1,024-byte capacity | +6.75% | +6.92% |
| Concrete transport, 1,024-byte capacity | +8.62% | +6.65% |

The residual overhead is not specific to closure-based FnStream dispatch. Direct shared dispatch remains the accepted production kernel. Four further local variants (compile-time transport constants, two constant-dispatch baseline-style loops, and a dynamic-dispatch baseline-style loop) matched 2,016 modeled comparisons of exact requested strings, accepted bytes and exception outcomes. Ten rotated/reversed measurement rounds per workload on PHP 8.4.24, with both OPcache settings, did not support adopting any variant. The constant-dispatch variant increased the modeled 31-byte-capacity latency by 10.20% with OPcache and 9.50% without; the dynamic baseline-style loop reduced modeled latency for some very short partial writes but increased native 64-byte latency by 13.85% and 13.35% respectively. These are isolated model measurements, not package performance claims. No production loop change is adopted.

A coordinated metadata review identified stale development branch aliases, installation constraints, missing descriptions of the shared native dependencies, a broken PSR reader link to its former local StreamReadMode file, and six obsolete ResourceStreamReadMode signatures in the Russian native reader README. Align both README languages and the dev-main aliases with the existing coordinated integration versions (not newly selected release numbers):

| Package | Existing integration target | Metadata revision |
| --- | --- | --- |
| resource-stream-reader | 2.0.0 | [0d91ec4](https://github.com/componenta/resource-stream-reader/commit/0d91ec43d9d1030e4f7df493063523384b8c765f) |
| stream-reader | 1.2.0 | [b6a342e](https://github.com/componenta/stream-reader/commit/b6a342efc8f96ede7019d1bb1de71e56bbcf4d1e) |
| file-reader | 1.1.0 | [bec69db](https://github.com/componenta/file-reader/commit/bec69db2ad8ca4167c0deaa681911a42772a8afe) |
| resource-stream-writer | 1.1.0 | [26ac81a](https://github.com/componenta/resource-stream-writer/commit/26ac81af0beb15dc3de914cf0bd6f9780214217d) |
| stream-writer | 1.1.0 | [413e72a](https://github.com/componenta/stream-writer/commit/413e72a8dba3d2242a5b4e1c3cf784cfc58662da) |

All five src tree hashes were independently compared before and after the metadata changes and are identical. The existing runtime constraints are unchanged. FileWriter keeps its 1.0 development alias and existing compatible native writer requirement. The coordinated pins are updated in [27ddaf5](https://github.com/componenta/file-writer/commit/27ddaf5336d4182050d2b3eb9c0659eaf90d67ac). The candidate configuration now verifies the package name and dev-main alias before applying a path repository version override, so future metadata drift cannot be masked by that override. This guard covers the writer-only physical mutation installation as well as the complete integration graph. Final CI and mutation checks for the metadata-only revisions remain necessary. No versions tagged, no release, no main merge.

## Verified merged reader graph and short-progress-first writer candidate

The metadata-guarded [integration CI](https://github.com/componenta/file-writer/actions/runs/48918908707) and [physical mutation run](https://github.com/componenta/file-writer/actions/runs/48918908706) passed, the latter with 468/508 kills (92.13% strict). Subsequently the reader integration branches advanced to merge commits: native reader `cbc194e1835ebbd27543b27f6b665396fa636bae`, PSR reader `5fca17cd8b762a03548014ca6975983b2e2d3211`, FileReader `5a2e141a3a3f1945b3b2d106194a052ec6b1c7a9`. All three package matrices passed; the [new integrated source graph](https://github.com/componenta/file-writer/commit/732dc2779ae1a73b47ac9c2cf90223d8db1a5428) passed [CI](https://github.com/componenta/file-writer/actions/runs/48920497530) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48920497479), also 468/508. The current reader revisions are retained unchanged in the next candidate. Relative to the original source with OPcache enabled, median paired latency deltas in this merged graph were native prefix Auto -16.48%/-14.17%, PSR prefix Consume -16.90%/-20.06%, native chunks -4.94%/-5.29%, PSR chunks -6.57%/-9.15% and native tail -17.87%/-15.16% (PHP 8.4/8.5).

The new writer experiment evaluates the existing full-progress-first direct-dispatch kernel against three equivalent control-flow variants: partial-first with explicit false rejection, partial-first with a compact nonpositive count check, and partial-first with explicit normalization of native fwrite false to integer zero. Local PHP 8.4.24 modeled 18 input lengths, 21 transport progress/failure schedules and both initial request policies (756 cases per alternative, 2,268 distinct comparisons). Exact offered strings, accepted bytes, exception type and message matched. The normalized model uses the same synthetic transport fault schedules; actual native-resource behavior is additionally checked by the real package tests and no-dev runtime fixture. Two six-round balanced comparisons on real memory resources and memory-backed capped object sinks retained cursor and byte assertions outside the timed interval. The explicit-false partial-first alternative did not show a reliable gain. The compact and normalized forms showed potential in partial workloads but also mixed or worse full-write timings. In the second comparison, normalized partial-first relative to the existing reference had the following median paired latency deltas:

| Workload | OPcache ON | OPcache OFF |
| --- | ---: | ---: |
| Complete PSR-shaped 64 bytes | +0.30% | +0.08% |
| Complete PSR-shaped 4 KiB | +0.25% | +4.57% |
| 4 KiB, 1-byte capacity | -6.80% | -8.33% |
| 4 KiB, 31-byte capacity | -5.55% | -3.65% |
| 4 KiB, 1,024-byte capacity | -5.26% | -6.42% |
| 128 KiB, 1,024-byte capacity | -5.26% | -7.38% |
| Native 64 bytes | +2.66% | +13.39% |
| Native 4 KiB | +5.11% | +5.02% |

Several ranges were noisy, especially native short complete writes. These models do not execute the full package. Treat this as a candidate, not an accepted performance change. The production variant normalizes the native false result explicitly, checks the short-progress branch first, and preserves the existing cap, growth algorithm and over-report rejection. There is still a single shared adaptive loop and no new public API or runtime dependency.

Exact candidate pins:
- Native writer [`1ada2ca`](https://github.com/componenta/resource-stream-writer/commit/1ada2ca0033c7fc21b23cd0ebdabc0d10e18b77c), [CI](https://github.com/componenta/resource-stream-writer/actions/runs/48971046055): 4/4 jobs, 23 tests / 90 assertions, 93.9% line coverage, PHPStan MAX, mutation gate and no-dev runtime checks passed.
- PSR writer [`f56c810`](https://github.com/componenta/stream-writer/commit/f56c8108eb055e952cd8897bff4e7b0a716f2388), [CI](https://github.com/componenta/stream-writer/actions/runs/48971095584): 4/4 jobs, 29 tests / 144 assertions, 92.8% line coverage, PHPStan MAX and mutation gate passed. New public-transport test verifies every offered string against the unwritten suffix, nonempty bounded requests, reduction following partial progress, recovery to the bounded request size, exact final bytes and caller ownership.
- Integrated [`c95088c`](https://github.com/componenta/file-writer/commit/c95088c5a5a1b3660696115f12e151aeb4c03a43) compares the new kernel against the immediately preceding writer graph `26ac81af0beb15dc3de914cf0bd6f9780214217d` / `413e72a8dba3d2242a5b4e1c3cf784cfc58662da`, with all other candidate production sources identical. [Integration CI](https://github.com/componenta/file-writer/actions/runs/48971148335) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48971148338) require completion before acceptance. No main merge or release.

Consumer review: Hasher, FileHasher and StreamIterator share some read-progress validation concepts with the readers, but their public contracts are not identical (hash cursor policy, file acquisition/wrapper handling, raw transport chunks and optional empty reads respectively). No substitution of their implementations or new dependency is introduced in this checkpoint.

## Short-progress candidate decision and restored writer graph

The [short-progress-first integration run](https://github.com/componenta/file-writer/actions/runs/48971148335) passed all four PHP/OS jobs. The independent model retained 760 operation steps and 59,743 exact checks per native width. All 41 ordinary workloads, two OPcache modes and two exact-source comparisons produced 164 records per Linux job.

Median same-round latency changes relative to the preceding full-progress-first direct-dispatch writer graph:

| Workload | PHP 8.4 ON | PHP 8.5 ON | PHP 8.4 OFF | PHP 8.5 OFF |
| --- | ---: | ---: | ---: | ---: |
| native-write-64 | +1.87% | -0.03% | +2.53% | +0.25% |
| native-write-chunks | +2.05% | +0.24% | +3.84% | +2.06% |
| psr-write-64 | +1.13% | -1.29% | +0.21% | +0.39% |
| psr-write-chunks | +1.08% | +3.39% | +2.29% | +0.44% |
| psr-short-write-4k (31 bytes) | -1.55% | -1.30% | -4.54% | -5.41% |
| psr-short-write-4k-1 | -1.60% | -1.95% | -3.51% | -3.79% |
| psr-short-write-4k-1024 | -0.33% | -0.90% | -2.63% | -1.85% |
| psr-concrete-short-write-4k-31 | -1.72% | +0.35% | -6.79% | -4.43% |
| psr-concrete-short-write-4k-1024 | -0.89% | -0.56% | -3.66% | -0.38% |

The short-progress-first candidate improves selected partial writes without OPcache, but OPcache-on improvements are mostly small or mixed. Native complete writes incur a measurable cost in some configurations, and ordinary PSR chunk sequences do not consistently improve. The residual short-write regression versus original PSR sources remains. Reject the candidate as a general-purpose default rather than accepting a tradeoff merely to improve selected partial-write microbenchmarks.

A further local PHP 8.4.24 experiment investigated delaying request-size recovery until 2, 4 or 8 complete requests after a short write. The reference and all three variants passed 1,248 model checks per OPcache mode (the same case set repeated in both modes): exact complete output, bounded nonempty follow-up requests, first-request policy, and identical outcomes for injected first/second-request failures. This experiment intentionally changes request-size recovery, so it is not an exact request-trace equivalence proof for all successful workloads. Eight rotated/reversed timing rounds used actual memory resources and memory-backed capped objects. None of the three variants gave robust gains for partial writes. For example, the four-success variant changed 31-byte-capacity latency by -1.02% with OPcache and -1.03% without, with ranges crossing zero; its 1,024-byte-capacity result was -5.06% and +1.94%, respectively. Do not introduce the extra recovery counter or change the adaptive policy.

Restore the previously verified direct-dispatch, full-progress-first production source in native writer [`02fb20f`](https://github.com/componenta/resource-stream-writer/commit/02fb20fd89888d9be72239afe244cdbe27964c59). Its StreamWriteOperations.php Git blob is exactly `9071a27af40d08e2c527d6ab5b84eabb15b135fa`, matching the previously accepted revision. The PSR writer [`a7aeb01`](https://github.com/componenta/stream-writer/commit/a7aeb01c14bdabc367400a0deb2eda320789e89d) retains the new adaptive-request regression test and updates its exact native pin. The integrated revision [`02c1957`](https://github.com/componenta/file-writer/commit/02c1957b390068064f2436e5ca415a32e11bcf26) uses the restored graph as candidate and the rejected short-progress graph as previous, allowing a direct confirmation of the decision on the same runner. The reader merge revisions and FileWriter production source remain unchanged. The native package [CI](https://github.com/componenta/resource-stream-writer/actions/runs/48971755519) passed; [PSR CI](https://github.com/componenta/stream-writer/actions/runs/48971772697), [integration CI](https://github.com/componenta/file-writer/actions/runs/48971823996) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48971823887) were not yet fully verified at this checkpoint. The rejected candidate's [physical mutation](https://github.com/componenta/file-writer/actions/runs/48971148338) also remained pending. The most recent fully verified accepted merged-reader graph has 468/508 kills (92.13% strict). No main merge, release, threshold reduction or new runtime dependency.

## Verified restored writer graph and coordinated hash consumers

The [restored writer graph CI](https://github.com/componenta/file-writer/actions/runs/48971823996) passed all four PHP/OS jobs, including the independent model (760 steps, 59,743 exact checks per native width). Its [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48971823887) passed with 468/508 kills (92.13% strict), 447 Linux kills and 21 additional Windows kills. The restored direct-dispatch writer production source remains the accepted kernel. The adaptive-request regression test is retained.

A review of current consumer branches found an existing coordinated hashing implementation in `refactor/unify-hash-streams`, rather than the published 1.0.1 packages used by the prior integration installation. Hasher and FileHasher already share one StreamHashOperations::update implementation on those branches. Do not introduce a competing hash loop or overwrite their branch work. The PSR Hasher rewinds before and after a successful digest, leaves the failure cursor untouched, and propagates transport exceptions. FileHasher owns its file descriptor and retains its separate acquisition and cleanup contract. StreamIterator preserves individual short-read boundaries and byte-offset keys, allows explicit readiness-driven empty reads, and clears previously published state after a failed advance. StreamReader coalesces logical chunks, follows StreamReadMode and classifies expected read failures. These differences preclude replacing the consumers wholesale with StreamReader. Further low-level validation sharing would require an explicit policy and comparative performance evidence; no such production change is adopted here.

The [consumer integration revision](https://github.com/componenta/file-writer/commit/3e9fefce69ae6b4a097281e246794defe1e8fc9e) adds exact checkouts and source-identity assertions for these three packages, without changing their runtime source files or manifests:

| Consumer | Exact revision | Integration resolver version |
| --- | --- | --- |
| Hasher | [7886d2c](https://github.com/componenta/hasher/commit/7886d2c2c1f85c3c119e7a98f406b0203a06bc41) | 1.0.2 |
| FileHasher | [fbe9bc2](https://github.com/componenta/file-hasher/commit/fbe9bc201fada50143ace455166339ddfda0e91f) | 1.0.1 |
| StreamIterator | [f5dfeaf](https://github.com/componenta/stream-iterator/commit/f5dfeafdde3be6d90733e653edd00921b063e8b3) | 1.0.1 |

The Hasher override follows FileHasher's own pinned-dependency CI requirement. FileHasher and StreamIterator use their prior resolved 1.0.1 numbers solely for the test solver, not as release declarations. All three manifests currently lack a dev-main alias; the integration configuration asserts that absence explicitly, while preserving the strict alias checks for the five existing coordinated dependencies. The Hasher candidate [CI](https://github.com/componenta/hasher/actions/runs/48895675242) passed 2/2 jobs, 18 tests / 111 assertions, 96.4% line coverage and the existing mutation gate. FileHasher candidate [CI](https://github.com/componenta/file-hasher/actions/runs/48896161252) passed 4/4 jobs, 63 tests / 344 assertions on Linux PHP 8.5; its [physical mutation audit](https://github.com/componenta/file-hasher/actions/runs/48896161315) passed 133/137 (97.08% strict). The actual FileHasher branch depends on Hasher, which itself depends on the PSR interface. This is an existing candidate dependency tradeoff, not a new dependency introduced by the integration change.

The [expanded integration CI](https://github.com/componenta/file-writer/actions/runs/48973696440) passed 4/4 jobs. Logs confirm the exact Hasher, FileHasher and StreamIterator commits above on Linux and Windows, with native 32-bit PHP reruns on both Linux jobs. Every run passed the 80 new consumer contract assertions: binary short-read boundary and cursor differences, successful EOF established by read, default nonprogress rejection, manual readiness-driven continuation, oversized result rejection, exception identity/cause, borrowed-stream ownership, and source origin of the shared hash implementation. The existing independent model still passed 760 steps and 59,743 exact checks per native width. The namespace ambiguity check and source-tree comparisons passed. Production source files of all packages are unchanged by this integration revision.

The [hash-consumer benchmark revision](https://github.com/componenta/file-writer/commit/3d30c2b1ddb91bcef05821f059737ccfdf95ef05) adds six workloads comparing the original Hasher `fa7f59c6d2e87996a3f386469b804ac22f22aee1` and FileHasher `e296db9ea87f0a641e7478f2e59400abc89c00bb` against the coordinated hash branches: 64-byte string control, PSR 64 bytes, PSR 128 KiB, PSR 4 KiB with 31-byte read cap, file 64 bytes and file 128 KiB. File fixtures run on verified Linux tmpfs to reduce storage variability. The benchmark uses separate source-isolated processes, reflection and checkout assertions, six balanced paired rounds per OPcache mode, independent expected digests, preflight and final digest/cursor checks and unchanged-file checks. It reuses the established statistics implementation. Existing 41 ordinary workloads and the file-write-only tmpfs comparison remain. The [hash benchmark CI](https://github.com/componenta/file-writer/actions/runs/48974001001) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48974000999) were still running when checked; no hash speedup is claimed. No main merge, release or change to the hash integration branches.

## Verified hash closure-loop cost and direct shared dispatch candidate

The [six-workload hash benchmark CI](https://github.com/componenta/file-writer/actions/runs/48974001001) passed all four PHP/OS jobs. The exact branch installation, 80 consumer-contract assertions and 760-step independent model (59,743 exact checks per native width) passed. The preceding [consumer integration physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48973696441) also passed 468/508 (92.13% strict). The benchmark exposed a reproducible short-stream overhead in the existing closure-based StreamHashOperations loop.

Median same-round latency changes relative to the original Hasher and FileHasher sources:

| Hash workload | PHP 8.4 ON | PHP 8.5 ON | PHP 8.4 OFF | PHP 8.5 OFF |
| --- | ---: | ---: | ---: | ---: |
| String 64 bytes | -0.33% | -0.50% | +0.32% | -0.65% |
| PSR 64 bytes | +33.80% | +39.63% | +37.05% | +35.29% |
| PSR 128 KiB | +0.52% | +0.41% | +0.46% | +0.57% |
| PSR 4 KiB, 31-byte cap | +4.68% | +1.13% | +3.31% | +2.58% |
| File 64 bytes on tmpfs | +5.75% | +1.56% | +6.33% | +1.89% |
| File 128 KiB on tmpfs | +0.70% | +0.24% | +0.77% | +0.62% |

Every paired measurement of the 64-byte PSR workload shows a regression. The OPcache-on medians were approximately 609.0 to 811.2 ns on PHP 8.4, and 711.3 to 996.7 ns on PHP 8.5. The string control remains effectively unchanged. Focus the next candidate on per-operation closure creation and transport dispatch, rather than changing hash block sizes or cursor policy.

A local PHP 8.4.24 model compared the existing closure kernel against two direct-dispatch variants (repeated object detection and hoisted object detection). In each OPcache mode, 11 payload sizes, three request sizes, nine read schedules and two EOF policies gave 594 fault/normal scenarios per candidate, 1,188 exact comparisons total. Both variants matched requested call traces, accepted position, hash of accepted bytes, exception type/message and identity for injected exceptions. Six balanced rounds used real memory resources and memory-backed capped objects, with digest and cursor assertions outside the measured interval. The local model is not the full package, and the same scenario set was repeated rather than generating additional distinct scenarios. Selected direct-dispatch model deltas relative to the current closure kernel:

| Model workload | OPcache ON | OPcache OFF |
| --- | ---: | ---: |
| PSR-shaped 64 bytes | -23.53% | -26.91% |
| PSR-shaped 4 KiB | -6.34% | -4.99% |
| PSR-shaped 128 KiB | -0.56% | +3.61% |
| PSR-shaped 4 KiB, 31-byte cap | +0.37% | -3.55% |
| Native memory 64 bytes | -31.67% | -30.78% |
| Native memory 128 KiB | +1.17% | -4.86% |

Short native and PSR model improvements are the motivation for the candidate. Larger workloads and capped reads have mixed ranges. No package speedup is claimed from the local model.

The candidate keeps one shared checked hash loop. It accepts a prepared native resource or PSR stream directly; the PSR façade no longer allocates read, EOF or failure closures. FileHasher supplies a single failure factory for its own exception contract. The façade still owns cursor policy, diagnostic scopes and cleanup. Native false return, oversized result and non-EOF empty read are rejected; transport exceptions and EOF-query exceptions are not caught by the kernel. No block sizes, algorithms, public façade signatures, dependency constraints or runtime requirements change.

- Hasher [`73f05e9`](https://github.com/componenta/hasher/commit/73f05e9a10cfb1fc0b5a2653437e10c04136f643), [CI](https://github.com/componenta/hasher/actions/runs/48975115980) passed 2/2, 26 tests / 160 assertions, 96.0% line coverage, PHPStan MAX and existing mutation gate. New cases cover the cross-package native kernel with actual borrowed resources, exact digest/position/ownership, native false and stalled read handling with a consumer-specific exception factory, and the public Hasher's original throwable identity after a failed post-empty EOF query.
- FileHasher [`1a257c2`](https://github.com/componenta/file-hasher/commit/1a257c21f1f3fd4e3d6c96220d86a10ecb5b47c7), [CI](https://github.com/componenta/file-hasher/actions/runs/48975155249) passed 4/4. The [physical mutation audit](https://github.com/componenta/file-hasher/actions/runs/48975155253) passed its Linux stage; Windows recheck was pending when checked.
- The [integrated candidate](https://github.com/componenta/file-writer/commit/e5fcb8d4fd3d743f8ef868a9113e42368d3af2ad) pins the two new hash revisions. Its hash benchmark compares original, previous shared-closure and direct-dispatch sources in separate processes using the existing six-round balanced order, reflection and exact revision checks, and retains all six workloads and both OPcache modes. BENCH_HASH reports original versus candidate; BENCH_HASH_STEP isolates previous versus candidate. The [integration CI](https://github.com/componenta/file-writer/actions/runs/48975285747) and [physical mutation audit](https://github.com/componenta/file-writer/actions/runs/48975285736) remain pending completion. Reader/writer production sources and exact pins are unchanged. No main merge or release.

## Verified direct hash dispatch and fast-hash benchmark controls

The [direct-hash integration CI](https://github.com/componenta/file-writer/actions/runs/48975285747) passed all four PHP/OS jobs, including the 80 consumer-contract assertions and 760-step independent model with 59,743 exact checks per native width. The [FileHasher physical mutation audit](https://github.com/componenta/file-hasher/actions/runs/48975155253) passed on both platforms with 131/135 kills (97.04% strict), four survivors, 63 tests on Linux and four Windows platform skips. The preceding [FileWriter mutation replay](https://github.com/componenta/file-writer/actions/runs/48974000999) retained 468/508 kills (92.13% strict).

The direct shared hash dispatch substantially reduces short-operation closure overhead, but does not remove all regression. Median same-round changes relative to the preceding closure kernel:

| Hash workload | PHP 8.4 ON | PHP 8.5 ON | PHP 8.4 OFF | PHP 8.5 OFF |
| --- | ---: | ---: | ---: | ---: |
| String 64 bytes | -2.60% | +1.28% | +1.33% | +0.25% |
| PSR 64 bytes | -17.74% | -19.04% | -17.17% | -20.02% |
| PSR 128 KiB | +0.21% | +0.29% | +0.65% | +0.34% |
| PSR 4 KiB, 31-byte cap | +7.12% | +2.07% | +13.34% | +3.97% |
| File 64 bytes on tmpfs | -0.92% | -0.99% | -1.55% | -0.56% |
| File 128 KiB on tmpfs | -0.32% | -0.46% | -0.50% | -0.28% |

All six paired short-PSR comparisons favor direct dispatch in both OPcache modes and PHP versions. The capped-read workload is a confirmed tradeoff, not an improvement. Compared with original sources with OPcache enabled, residual median PSR 64-byte costs are +12.75%/+13.37% (approximately 739.1 to 830.5 ns and 982.6 to 1,114.0 ns for PHP 8.4/8.5), while PSR 4 KiB capped reads are +7.98%/+6.27%. Full 128 KiB PSR hashes differ by less than 1% in these runs. Retain the direct kernel for now, with the remaining capped-read and short-stream costs explicitly open.

Four loop variants were compared locally on PHP 8.4.24: hoisted transport detection, nonempty-first validation, grouped false/empty validation with hoisted detection, and grouped validation with repeated detection. The same 594 modeled PSR cases per alternative ran under each OPcache mode, producing 2,376 exact comparisons per mode (4,752 executions across both), matching read/EOF traces, position, hash of accepted bytes, exception type/message and injected throwable identity. Ten rotated/reversed rounds measured a memory-backed object transport and actual native memory resources. All timing ranges were mixed or unfavorable; for instance, the hoisted variant gave -4.05% on capped PSR reads with OPcache but +0.33% without, with ranges crossing zero. No variant is adopted.

A separate local experiment evaluated stateless native diagnostic caching through a static local in a readonly model class, retaining warning masks, finally restoration and nested operation behavior. Each OPcache mode passed 224 handler/digest checks. Eight paired rounds used actual temporary files in /dev/shm where available. Relative to fresh diagnostics, the cached handler model showed -2.93%/-2.68% for stat, +0.39%/-1.41% for 64-byte file hashes, and +1.38%/-8.55% for 128 KiB hashes (ON/OFF); all ranges crossed zero. Do not remove readonly or add a new diagnostic class for this inconclusive gain.

A final specialization model tested a trait composed into native and object classes with a class-constant transport choice. Alongside the hoisted control, 1,188 exact modeled PSR comparisons passed per OPcache mode. Six rotated/reversed rounds directly invoked the specialized class method for each transport. The specialization slowed the capped PSR case by +12.96%/+16.48% (ON/OFF), with every pair slower. No compile-time specialization or duplicate hash loop is introduced. These local studies are isolated diagnostic models, not package performance claims.

The [expanded hash benchmark revision](https://github.com/componenta/file-writer/commit/d22e44613fb86119654fc3175dcabe3e3fb4645f) retains the six existing SHA-256 workloads and adds eight controls (14 hash workloads total): empty PSR SHA-256, concrete capped-read SHA-256, XXH3 string/short PSR/large PSR/concrete capped PSR/short file/large file. The concrete transport fixture now supports an independent optional read cap; its contract checks verify exact binary bytes, offsets, EOF, requested-length bounds, invalid capacity rejection and independence from the write cap. Existing write benchmarks and ordinary SHA-256 fixtures are retained. The fast algorithm is a performance control, not a cryptographic substitute for SHA-256. All comparisons retain exact source checkouts and reflection checks, balanced order, independent digest and cursor assertions, and tmpfs for file workloads. [Expanded CI](https://github.com/componenta/file-writer/actions/runs/48976820690) and [physical mutation](https://github.com/componenta/file-writer/actions/runs/48976820684) were still running when checked; the [direct-hash graph physical mutation](https://github.com/componenta/file-writer/actions/runs/48975285736) had passed its Linux stage and awaited Windows recheck. No production source, dependency, quality threshold, main merge or release changed in this checkpoint.

## Verified expanded hash benchmarks and strengthened consumer contracts

The [expanded hash integration run](https://github.com/componenta/file-writer/actions/runs/48976820690) passed all four PHP/OS jobs. Both Linux jobs emitted 56 hash comparison records (14 workloads, two OPcache modes, two exact-source comparisons), passed the concrete transport fixture, the 80 consumer-contract assertions and the independent model with 760 steps and 59,743 exact checks per native width.

Median paired latency changes versus original Hasher/FileHasher sources with OPcache enabled:

| Workload | PHP 8.4 | PHP 8.5 |
| --- | ---: | ---: |
| SHA-256 PSR 64 bytes | +11.54% | +8.44% |
| SHA-256 PSR empty | +8.22% | +7.48% |
| SHA-256 PSR 128 KiB | +0.96% | +0.73% |
| SHA-256 concrete 4 KiB, 31-byte cap | +10.19% | +9.70% |
| XXH3 PSR 64 bytes | +10.08% | +8.90% |
| XXH3 PSR 128 KiB | +5.30% | +3.40% |
| XXH3 concrete 4 KiB, 31-byte cap | +12.25% | +11.08% |
| XXH3 file 128 KiB | +1.28% | +0.05% |

The additional controls confirm short-stream and capped-read overhead independently of the closure decorator and slow hash computation. Direct dispatch remains the current shared kernel; these residual costs remain documented.

A local PHP 8.4.24 experiment tested three additional source variants: move native false-result rejection inside the native branch, use the measured string length for the empty check, and combine both changes. Each variant matched the current kernel in 594 modeled PSR cases (1,782 exact comparisons per OPcache mode, 3,564 executions in total), including exact read/EOF traces, cursor, digest of accepted bytes and exception type/message/identity. The same case set was repeated under both OPcache settings. Eight rotated/reversed timing rounds used memory-backed object transports and actual native memory resources. The combined variant changed the capped 31-byte workload by -5.37% with OPcache and -4.62% without it, but the paired ranges crossed zero. The branch-only variant changed PSR 64-byte latency by +5.10%/-6.67% (ON/OFF), with mixed results elsewhere. None is adopted. The local models are not exact package measurements, and no new production loop is introduced.

The FileHasher physical audit identified missing coverage of the regular-file type contract when initially unavailable inode information becomes available on retry. The [test revision](https://github.com/componenta/file-hasher/commit/6edbaff2a3603c8f616aac14ec059215dab8a225) adds two cases combining named/opened metadata retry with an executable regular-file mode. Both cases verify the real digest and descriptor lifecycle, retaining the existing fault-injection infrastructure. [CI](https://github.com/componenta/file-hasher/actions/runs/48977742614) passed 4/4 (65 tests, 356 assertions on Linux). The Linux stage of the [physical audit](https://github.com/componenta/file-hasher/actions/runs/48977742657) killed 133/135 (98.52% strict), up from 131/135; both retry-mode increment mutations were detected. Two Linux survivors remain: the local file URI prefix-length decrement (equivalent for strings satisfying the scheme-prefix predicate, since a matching file:/ prefix must then be followed by the second slash), and cache invalidation before retry (not proven equivalent). The Windows recheck was pending when inspected.

Hasher [`ac651cb`](https://github.com/componenta/hasher/commit/ac651cb6e83514389d18d274a19843a4bc18e9b1) adds two shared-kernel contract tests: incremental hash context composition across native and PSR sources without taking ownership, and rejection of an oversized PSR block without modifying the already accepted digest, preserving the consumer's exact exception. [CI](https://github.com/componenta/hasher/actions/runs/48977783696) passed 2/2 (28 tests, 175 assertions, 96.0% line coverage, 93.10% reported mutation score, PHPStan MAX). The two uncovered integer mutations of the private read-size constant are still reported; no threshold or existing assertion was weakened.

FileHasher [`f61ba3a`](https://github.com/componenta/file-hasher/commit/f61ba3a8f0eacfbff79e1e29d72e7d445c98cf9d) pins the strengthened Hasher test revision and passed [CI](https://github.com/componenta/file-hasher/actions/runs/48977874426) on all four configurations. The [integrated pin update](https://github.com/componenta/file-writer/commit/13baadc0375cf0f3e9a85ae3717d6b00eef02c3c) uses both new test/CI-only revisions; production sources and benchmark comparison kernels are unchanged. [Integration CI](https://github.com/componenta/file-writer/actions/runs/48977932204), [FileWriter mutation replay](https://github.com/componenta/file-writer/actions/runs/48977932138), and the [pinned FileHasher mutation replay](https://github.com/componenta/file-hasher/actions/runs/48977874383) require final verification. No main merge or release.


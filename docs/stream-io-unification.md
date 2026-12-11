# Coordinated stream I/O candidate verification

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

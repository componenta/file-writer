# Componenta File Writer

[Русский](README.ru.md)

Complete binary-safe writes, append, exclusive creation and atomic file replacement for local regular files. Requires PHP 8.4+ within PHP 8.x and [componenta/resource-stream-writer](https://github.com/componenta/resource-stream-writer) 1.x. No PSR-7 dependency.

## Installation

```sh
composer require componenta/file-writer:^1.0.2
```

## Quick start

```php
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\FileWriteOptions;

FileWriter::writeAtomic($authorizedPath, '{"enabled":true}');
FileWriter::append($authorizedLogPath, "event\n");
FileWriter::create($authorizedNewPath, 'content', new FileWriteOptions(maxBytes: 1024));
```

The application authorizes the paths and owns domain-specific coordination, serialization and PHP OPcache invalidation. The writer owns and closes all file handles it opens.

## API

### write()

`write(string $path, string|iterable $content, FileWriteLock $lock = FileWriteLock::Exclusive, FileWriteOptions $options = new FileWriteOptions()): void`

Replaces contents in place, creating a file if absent. Files are opened for writing without truncation, verified and locked before truncation. Read permission is not required. Returns nothing on success. A failed write can leave an empty or partially written file. A concurrent deletion or replacement may cause a newly created empty file to remain; external namespace changes are outside the guarantee.

### append()

`append(string $path, string|iterable $content, FileWriteLock $lock = FileWriteLock::Exclusive, FileWriteOptions $options = new FileWriteOptions()): void`

Appends without truncation, creating a file if absent. Every append uses native append mode, including newly created files. Without a lock, concurrent writers can interleave chunks but append writes do not seek back over existing bytes. Returns nothing. Prior and partially appended bytes remain on failure; no rollback is attempted.

### appendWithRollback()

`appendWithRollback(string $path, string|iterable $content, FileWriteLock $lock = FileWriteLock::Exclusive, FileWriteOptions $options = new FileWriteOptions()): void`

Appends a record under an exclusive lock. If writing, flushing, synchronizing or consuming the producer fails before closing the file, attempts to restore its original length on the same descriptor before releasing the lock. Use this for cooperating append-only log writers when a partial record is unacceptable. An absent file is created and may remain empty after rollback; permissions, timestamps and creation itself are not rolled back. Unlocked writers or external modifications are outside the guarantee. A close failure is reported, but cannot be rolled back after the descriptor is closed. An unlocked policy (`FileWriteLock::None`) is rejected before touching the path.

Returns nothing on success. Throws `InvalidArgumentException` for invalid input or an unlocked policy; expected file failures implement `FileWriteExceptionInterface`. If rollback fails, `FileWriteCleanupException` retains the original failure and the restoration failure. Producer exceptions propagate unchanged when restoration and cleanup succeed.

On 32-bit PHP, this operation also needs read permission on the same file. Before writing or consuming the producer, it verifies the original length on the locked append handle. An unverified length raises `FileWriteException` before writing.

### replaceAtomic()

Publishes to a trusted local directory entry with the new file's native creation mode. Use this when the mode should come from the destination directory and process umask. The optional `createdPermissionsMask` filters the resulting POSIX mode. An explicit `FileWriteOptions::permissions` overrides the mask.

An existing symbolic or hard link is replaced as a directory entry. The linked contents are left intact. Native rename rejects an existing directory. The temporary file uses the selected native mode while data is written. With explicit permissions, it is private while writing and receives its final mode before renaming. Use `writeAtomic()` when a private temporary file and validation of the existing destination are required. Stream-wrapper paths are rejected by both operations.

### create()

`create(string $path, string|iterable $content, FileWriteOptions $options = new FileWriteOptions()): void`

Exclusively creates a previously absent file. An existing destination is never overwritten. An observed existing regular destination causes `FileWriteDestinationExistsException` (a subtype of `FileWriteException`); unavailable or invalid paths are not reported as ordinary conflicts. The new name may be visible before the write completes. The operation does not acquire a file lock: do not allow other writers to modify the newly created file before creation completes. Attempts to remove its own incomplete file on failure. Returns nothing.

### writeAtomic()

`writeAtomic(string $path, string|iterable $content, FileWriteOptions $options = new FileWriteOptions()): void`

Creates a unique temporary file exclusively in the destination directory, writes and closes it, then publishes it using the native atomic replacement operation. A failure before publication preserves the previous destination, subject to concurrent external changes. Returns nothing. On filesystems supporting atomic replacement, readers see either the old file or the complete replacement. No fallback to unlink-then-rename; an unsupported replacement fails. Concurrent publishers use last-successful-rename semantics, not compare-and-swap.

### Shared arguments and failures

| Argument | Description |
| --- | --- |
| $path | Caller-authorized local regular file path, absolute or relative; missing files may be created. |
| $content | Binary string or iterable of strings, consumed once; empty contents and chunks are permitted. |
| $lock | Optional exclusive-lock policy for in-place writes and append operations. |
| $options | Immutable write policy; defaults described below. |

All file operations return void. They throw `InvalidArgumentException` for invalid arguments, non-string chunks or explicit POSIX permissions on unsupported platforms, and `FileWriteExceptionInterface` for expected file I/O, locking, limit or cleanup failures. Producer exceptions propagate unchanged when cleanup succeeds.

## FileWriteOptions

`__construct(?int $maxBytes = null, ?int $permissions = null, ?int $directoryPermissions = null, bool $sync = false)`

| Property | Meaning |
| --- | --- |
| maxBytes | Nonnegative limit on newly written bytes, not final file size. null means unlimited. Strings are checked before file mutation; iterables are checked before each chunk. |
| permissions | POSIX mode 0000–0777. null preserves existing permission bits and defaults new files to 0600, except when using `replaceAtomic()` with the native creation mode. Explicit values override the selected policy. |
| directoryPermissions | POSIX mode 0000–0777 for recursively creating missing parent directories, subject to umask. null requires existing parents. The mode argument has platform-native behavior. |
| sync | Request fsync on the file before close; default false. Always flushes PHP buffers. Does not sync the containing directory. |

The constructor throws `InvalidArgumentException` for invalid numeric values. Options are read-only.

## FileWriteLock

| Case | Meaning |
| --- | --- |
| None | No advisory lock. |
| Exclusive | Wait for an exclusive lock (default); no library-imposed timeout. |
| ExclusiveNonBlocking | Attempt an exclusive lock without waiting. |

Locks coordinate with FileReader's shared locks when both use the same opened file. They are held until the handle is closed. Atomic replacement changes the file identity; it does not lock the destination and cannot replace application-level coordination for multi-step updates. Nonblocking acquisition is not asynchronous I/O.

## Exceptions

All file failures are in `Componenta\Stdlib\Exception`.

| Type | Meaning |
| --- | --- |
| FileWriteExceptionInterface | Marker for expected file write failures. |
| FileWriteException | Invalid destination, unavailable file, native operation or publication failure, including directory inspection denied by PHP's filesystem restrictions. |
| FileWriteDestinationExistsException | Exclusive creation encountered an existing regular file. |
| FileWriteLimitException | The configured byte limit was exceeded; maxBytes exposes the limit. |
| FileWriteLockException | Requested lock failed; wouldBlock distinguishes reported contention. |
| FileWriteCleanupException | Both primary operation and rollback or cleanup failed; writeFailure retains the primary error and getPrevious() the cleanup error. |

```php
use Componenta\Stdlib\Exception\FileWriteExceptionInterface;
use Componenta\Stdlib\Exception\FileWriteLockException;
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\FileWriteLock;

try {
    FileWriter::append($authorizedPath, "event\n", FileWriteLock::ExclusiveNonBlocking);
} catch (FileWriteLockException $error) {
    if (!$error->wouldBlock) {
        throw $error;
    }
    // Handle contention according to application policy.
} catch (FileWriteExceptionInterface $error) {
    // Handle an expected file failure.
}
```

## Safety and limits

Use only caller-authorized paths in trusted directories. All PHP stream-wrapper schemes (including custom schemes), NUL and directories are rejected. The default operations also reject final symbolic links, special files and hard-linked files on supported filesystems. Existing parent symlinks are not prohibited. Opened-file verification reduces races but cannot prevent all concurrent path replacement or provide authorization. File identity is checked with the native device and file identifiers on both POSIX and Windows. This relies on the filesystem reporting stable identifiers and link counts; a 32-bit PHP build may truncate native identifiers. A zero file identifier is retried once on the same descriptor or named path, as appropriate; an unidentifiable file is rejected. Cleanup never treats two zero identifiers as proof of ownership. The library does not inspect or manage Windows ACLs. On POSIX, new files are initially created with the native permissions subject to umask; create() and writeAtomic() restrict them to 0600 before writing content and apply final permissions before closing. Another process that opened the initially visible file can retain access through its descriptor, so sensitive data requires a private directory or restrictive umask. In-place writes apply the requested permissions before writing. Atomic replacement does not preserve ownership, ACLs, timestamps or other metadata. Cleanup can fail; the failure is reported. A successful atomic rename is not a power-loss durability guarantee. A byte limit is not a time or memory bound. The destination parent is resolved to an absolute directory before a producer is invoked; later working-directory changes do not redirect writes. To avoid stale resolution of an ancestor changed by another process before the operation, the writer invalidates PHP's realpath cache before resolving the parent (including before optional directory creation). This clears the process's realpath cache, not just the final path entry. Producers must not concurrently replace the destination or its directories.

Required native file I/O, error-handler and stream operations are checked before modifying the destination. Operation-specific capabilities (exclusive locking, truncation, synchronization, directory creation, POSIX permissions and atomic publication/cleanup) are required only where the selected operation and destination need them. Missing required capabilities cause an expected file failure. Do not recursively acquire a lock on the same destination from its producer.

On Windows, device namespace paths, drive-relative names, reserved device names (including superscript device digits), alternate data stream names, invalid final-name characters and final names ending in a space or dot are unsupported. These final-name checks run before optional parent-directory creation. Use ordinary absolute or relative file paths instead. File locks may be mandatory; an unlocked read during another operation's exclusive lock is not guaranteed.

The library does not suspend execution itself. A blocking file lock or write can block the PHP execution thread; do not use blocking lock acquisition from another fiber while a producer is suspended holding the same lock. A producer must not change process-wide error handlers without restoring them.

For a streaming transformation of a file using `FileReader::readChunks()` on the same path, use `writeAtomic()` so the source remains available until the producer finishes. In-place `write()` truncates before consuming the producer and can deadlock if it attempts to acquire a shared lock on that same file. Do not use append operations with a producer reading the growing destination.

On POSIX, in-place write and append open existing destinations in nonblocking mode to avoid hanging if a regular file is replaced by a named pipe between path inspection and open. The opened descriptor must still pass regular-file and identity checks; this does not make file I/O or lock acquisition asynchronous.

On POSIX, all owned writer descriptors are opened close-on-exec. Executed children spawned by producers cannot retain these descriptors or their advisory locks. Fork without exec still requires application coordination.

The audit integration suite also verifies the three reader APIs, both hashers and StreamIterator against a 32 MiB file under a 16 MiB PHP memory limit. It records the resolved source commit of each candidate dependency. The Linux CI additionally runs a native i386 PHP image against sparse files beyond the signed and unsigned 32-bit size boundaries.

When rollback, close or removal of an incomplete publication throws while another failure is active, `FileWriteCleanupException` retains the primary failure in `writeFailure` and the cleanup failure in `getPrevious()`, even for unexpected cleanup throwables. Multiple cleanup failures form a nested chain. A standalone unexpected programming error is not reclassified as an ordinary I/O error.

## Process-aware quality gates

On Linux, `composer coverage:processes` requires Xdebug and Python 3 and merges actual child-process line hits with the complete source denominator from Pest's Clover report. The floor is 90%, without ignoring platform-specific lines. The operating-system file-size-limit fixture still runs but cannot emit a report after reducing its hard file-size limit; forcibly killed children also cannot report shutdown coverage. `.coverage/merged.json` records per-file uncovered lines and the exact parent/merged totals.

The physical mutation job installs Infection separately from ordinary CI (`composer config allow-plugins.infection/extension-installer true`, then `composer require --dev infection/infection:^0.35.14`). Run `composer mutation` with Xdebug and Python 3 on Linux. Infection supplies default-profile AST mutants including uncovered code; each is linted and executed in an isolated physical copy using the full Pest suite and its real child processes. Only recorded JUnit test failures count as kills, not timeouts, syntax-invalid mutants or infrastructure failures. Windows re-evaluates Linux survivors with the same source and dependency manifest; the combined denominator stays fixed and the strict floor is 90%. Reports are saved under `.mutation/`.

The `data:` URI form without `://` is also rejected, before any destination directory is created. On POSIX, an ordinary basename beginning with `data:` can still be addressed using an explicit absolute path or a `./` prefix.

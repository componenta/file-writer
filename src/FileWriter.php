<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Componenta\Stdlib\Exception\FileWriteCleanupException;
use Componenta\Stdlib\Exception\FileWriteException;
use Componenta\Stdlib\Exception\FileWriteDestinationExistsException;
use Componenta\Stdlib\Exception\FileWriteExceptionInterface;
use Componenta\Stdlib\Exception\FileWriteLimitException;
use Componenta\Stdlib\Exception\FileWriteLockException;
use Componenta\Stdlib\Exception\ResourceStreamWriteException;
use Componenta\Stdlib\Exception\ResourceStreamWriteExceptionInterface;
use Componenta\Stdlib\Exception\ResourceStreamWriteLimitException;
use ErrorException;
use InvalidArgumentException;
use Random\RandomException;
use Throwable;

/** Complete writes to caller-authorized local regular files. */
final class FileWriter
{
    /** @var (\Closure(int, string, string, int): never)|null */
    private static ?\Closure $warningHandler = null;

    /** @var (\Closure(): bool)|null */
    private static ?\Closure $ignoredDiagnosticHandler = null;

    private function __construct() {}

    /**
     * Replace contents in place; create the file if absent.
     *
     * @param string|iterable<string> $content
     * @throws InvalidArgumentException
     * @throws FileWriteExceptionInterface
     */
    public static function write(
        string $path,
        string|iterable $content,
        FileWriteLock $lock = FileWriteLock::Exclusive,
        FileWriteOptions $options = new FileWriteOptions(),
    ): void {
        self::requireLock($lock);
        self::requireTruncate();
        $path = self::prepare($path, $content, $options);
        self::inPlace($path, $content, $lock, $options, false);
    }

    /**
     * Append without truncating the existing file; create it if absent.
     *
     * @param string|iterable<string> $content
     * @throws InvalidArgumentException
     * @throws FileWriteExceptionInterface
     */
    public static function append(
        string $path,
        string|iterable $content,
        FileWriteLock $lock = FileWriteLock::Exclusive,
        FileWriteOptions $options = new FileWriteOptions(),
    ): void {
        self::requireLock($lock);
        $path = self::prepare($path, $content, $options);
        self::inPlace($path, $content, $lock, $options, true);
    }

    /**
     * Append a complete record or restore the original length on failure,
     * while holding an exclusive lock on the same opened file.
     *
     * @param string|iterable<string> $content
     * @throws InvalidArgumentException
     * @throws FileWriteExceptionInterface
     */
    public static function appendWithRollback(
        string $path,
        string|iterable $content,
        FileWriteLock $lock = FileWriteLock::Exclusive,
        FileWriteOptions $options = new FileWriteOptions(),
    ): void {
        if ($lock === FileWriteLock::None) {
            throw new InvalidArgumentException('Append rollback requires an exclusive lock.');
        }
        self::requireLock($lock);
        self::requireTruncate();
        if (PHP_INT_SIZE === 4) {
            self::requireFunctions('fseek', 'fread', 'feof');
        }
        $path = self::prepare($path, $content, $options);
        self::inPlace($path, $content, $lock, $options, true, rollback: true);
    }

    /**
     * Create a previously absent file exclusively. Never overwrite an existing name.
     *
     * @param string|iterable<string> $content
     * @throws InvalidArgumentException
     * @throws FileWriteExceptionInterface
     */
    public static function create(
        string $path,
        string|iterable $content,
        FileWriteOptions $options = new FileWriteOptions(),
    ): void {
        self::requireFunctions('unlink');
        self::requirePermissions();
        $path = self::prepare($path, $content, $options);
        self::publish($path, $content, $options, false);
    }

    /**
     * Publish complete contents using a new file in the destination directory.
     *
     * @param string|iterable<string> $content
     * @throws InvalidArgumentException
     * @throws FileWriteExceptionInterface
     */
    public static function writeAtomic(
        string $path,
        string|iterable $content,
        FileWriteOptions $options = new FileWriteOptions(),
    ): void {
        self::publishAtomic($path, $content, $options, null);
    }

    /**
     * Atomically replace a trusted local directory entry using the new file's native creation mode.
     * A symbolic or hard link at the destination is replaced as a name; its target is not written.
     * The native rename operation determines whether the destination can be replaced.
     *
     * @param string|iterable<string> $content
     * @param int $createdPermissionsMask POSIX mask for the new file's mode, unless options specify permissions.
     * @throws InvalidArgumentException
     * @throws FileWriteExceptionInterface
     */
    public static function replaceAtomic(
        string $path,
        string|iterable $content,
        FileWriteOptions $options = new FileWriteOptions(),
        int $createdPermissionsMask = 0o777,
    ): void {
        if ($createdPermissionsMask < 0 || $createdPermissionsMask > 0o777) {
            throw new InvalidArgumentException('Created permissions mask must be between 0000 and 0777.');
        }

        self::publishAtomic($path, $content, $options, $createdPermissionsMask);
    }

    /** @param string|iterable<string> $content */
    private static function publishAtomic(
        string $path,
        string|iterable $content,
        FileWriteOptions $options,
        ?int $createdPermissionsMask,
    ): void {
        self::requireFunctions('rename', 'unlink', 'random_bytes');
        if ($createdPermissionsMask !== 0o777) {
            self::requirePermissions();
        }
        $path = self::prepare($path, $content, $options);
        self::publish($path, $content, $options, true, $createdPermissionsMask);
    }

    /** @param string|iterable<string> $content */
    private static function prepare(string $path, string|iterable $content, FileWriteOptions $options): string
    {
        if ($path === '' || str_contains($path, "\0")
            || preg_match('~\A[a-z0-9+.-]+://~i', $path) === 1
            || strncasecmp($path, 'data:', 5) === 0
            || in_array(basename($path), ['', '.', '..'], true)
            || str_ends_with($path, '/')
            || (DIRECTORY_SEPARATOR === '\\' && str_ends_with($path, '\\'))) {
            throw new FileWriteException('Expected a local regular file path.');
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            $normalized = str_replace('\\', '/', $path);
            $name = basename($normalized);
            // Device namespaces, drive-relative names and alternate data
            // streams do not share ordinary file replacement semantics.
            if (str_starts_with($normalized, '//./') || str_starts_with($normalized, '//?/')
                || preg_match('~\A[A-Za-z]:(?!/)~', $normalized) === 1
                || preg_match('~[<>:"|?*\x00-\x1f]~', $name) !== 0
                || str_ends_with($name, '.') || str_ends_with($name, ' ')
                || preg_match('~\A(?:CON|PRN|AUX|NUL|CONIN\$|CONOUT\$|(?:COM|LPT)(?:[1-9]|\xC2[\xB9\xB2\xB3]|[\xB9\xB2\xB3]))(?:[ .]*\.|\z)~i', $name) !== 0) {
                throw new FileWriteException('Unsupported Windows file name or device path.');
            }
        }
        if ($options->permissions !== null && DIRECTORY_SEPARATOR !== '/') {
            throw new InvalidArgumentException('Explicit POSIX file permissions are unsupported on this platform.');
        }
        if (is_string($content) && $options->maxBytes !== null && strlen($content) > $options->maxBytes) {
            throw new FileWriteLimitException($options->maxBytes);
        }
        if ($options->sync && !function_exists('fsync')) {
            throw new FileWriteException('File synchronization is unavailable.');
        }
        self::requireFunctions(
            'fopen', 'fclose', 'fwrite', 'stream_get_meta_data', 'fflush',
            'realpath', 'is_dir', 'lstat', 'fstat', 'clearstatcache', 'set_error_handler',
            'restore_error_handler',
        );
        if ($options->permissions !== null) {
            self::requirePermissions();
        }

        $directory = dirname($path);
        // An external process can replace a symlink in an ancestor directory.
        // Invalidating only the final directory's realpath entry leaves cached
        // ancestors in place and can resolve a new operation to the old path.
        clearstatcache(true);
        $directoryPermissions = $options->directoryPermissions;
        if ($directoryPermissions !== null && !self::isDirectory($directory)) {
            self::requireFunctions('mkdir');
            try {
                $created = self::native(
                    static fn (): bool => mkdir($directory, $directoryPermissions, true),
                    'Unable to create destination directory.',
                );
            } catch (FileWriteException $failure) {
                clearstatcache(true);
                try {
                    $exists = self::isDirectory($directory);
                } catch (FileWriteException) {
                    // The original mkdir diagnostic is the actionable cause.
                    throw $failure;
                }
                if (!$exists) {
                    throw $failure;
                }
                $created = true;
            }
            if (!$created && !self::isDirectory($directory)) {
                throw new FileWriteException('Unable to create destination directory.');
            }
            // Directory creation (including a concurrent creator) may have
            // changed cached intermediate components.
            clearstatcache(true);
        }
        $resolved = self::native(static fn () => realpath($directory), 'Unable to resolve destination directory.');
        if ($resolved === false || !self::isDirectory($resolved)) {
            throw new FileWriteException('Destination directory is unavailable.');
        }

        // Anchor the path before calling a producer; its working-directory changes
        // must not redirect publication or cleanup. Preserve native parent resolution.
        return rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . basename($path);
    }

    private static function isDirectory(string $path): bool
    {
        return self::native(static fn (): bool => is_dir($path), 'Unable to inspect destination directory.');
    }

    /** @param string|iterable<string> $content */
    private static function inPlace(
        string $path,
        string|iterable $content,
        FileWriteLock $lock,
        FileWriteOptions $options,
        bool $append,
        bool $rollback = false,
    ): void {
        $checkLength = $rollback && PHP_INT_SIZE === 4;
        $mode = $append ? ($checkLength ? 'a+b' : 'ab') : 'cb';
        $existing = self::inspect($path);
        $created = false;
        if ($existing === null) {
            self::requirePermissions();
            try {
                $handle = self::open($path, 'xb');
                $created = true;
            } catch (FileWriteException $error) {
                // A cooperating writer may have created the file in the meantime.
                // Retry only when a regular destination now exists.
                $existing = self::inspect($path);
                if ($existing === null) {
                    throw $error;
                }
                $handle = self::open($path, $mode);
            }
        } else {
            $handle = self::open($path, $mode);
        }

        if ($created && $append) {
            // Exclusive creation and native append are different PHP open modes.
            // Reopen the newly created file in append mode; merely seeking to the
            // end once would allow unlocked concurrent appenders to overwrite data.
            $openingFailure = null;
            try {
                $existing = self::stat($handle);
                self::verifyPath($path, $existing);
                // Ensure reopening succeeds even with a restrictive process
                // umask. No payload has been written at this point.
                self::protect($path, 0o600);
            } catch (Throwable $error) {
                $openingFailure = $error;
                throw $error;
            } finally {
                self::close($handle, $openingFailure);
            }
            $handle = self::open($path, $mode);
        }
        $failure = null;
        $originalSize = null;
        try {
            self::verify($handle, $path, $existing);
            self::lock($handle, $lock);
            self::verify($handle, $path, $existing);
            $verifiedSize = $checkLength ? self::originalLength($handle) : null;

            if ($options->permissions !== null || $created) {
                self::protect($path, $options->permissions ?? 0o600);
            }

            // Never truncate before validating the opened file and taking the lock.
            if (!$append) {
                if (!self::native(static fn (): bool => ftruncate($handle, 0), 'Unable to truncate file.')) {
                    throw new FileWriteException('Unable to truncate file.');
                }
            }

            if ($rollback) {
                $originalSize = $verifiedSize ?? self::originalLength($handle);
            }
            self::writeContents($handle, $content, $options);
            self::verify($handle, $path, $existing);
            self::synchronize($handle, $options);
        } catch (Throwable $error) {
            $failure = $error;
            if ($originalSize !== null) {
                try {
                    self::restoreLength($handle, $originalSize, $options);
                } catch (Throwable $restoreFailure) {
                    $failure = new FileWriteCleanupException($error, $restoreFailure);
                }
            }
            throw $failure;
        } finally {
            try {
                self::close($handle, $failure);
            } finally {
                // ftruncate() does not invalidate PHP's cached path metadata.
                // In particular, a failed replacement or append rollback must
                // not leave the previous (or transient) size cached.
                clearstatcache(true, $path);
            }
        }
    }

    /** @param string|iterable<string> $content */
    private static function publish(
        string $path,
        string|iterable $content,
        FileWriteOptions $options,
        bool $atomic,
        ?int $createdPermissionsMask = null,
    ): void {
        $existing = $createdPermissionsMask === null ? self::inspect($path) : null;
        if (!$atomic && $existing !== null) {
            throw new FileWriteDestinationExistsException('Destination file already exists.');
        }

        $target = $path;
        if ($atomic) {
            try {
                $target = dirname($path) . DIRECTORY_SEPARATOR . '.componenta-write-' . bin2hex(random_bytes(16)) . '.tmp';
            } catch (RandomException $error) {
                throw new FileWriteException('Unable to generate a temporary file name.', previous: $error);
            }
        }

        try {
            $handle = self::open($target, 'x+b');
        } catch (FileWriteException $error) {
            if (!$atomic) {
                // Do not guess from the system warning. A regular destination
                // observed after failed exclusive creation is a conflict.
                try {
                    $exists = self::inspect($target) !== null;
                } catch (FileWriteException) {
                    throw $error;
                }
                if ($exists) {
                    throw new FileWriteDestinationExistsException('Destination file already exists.', previous: $error);
                }
            }
            throw $error;
        }
        $owned = null;
        $failure = null;
        try {
            try {
                $owned = self::stat($handle);
                self::verify($handle, $target, $owned);
                $defaultMode = $createdPermissionsMask === null
                    ? (($existing['mode'] ?? 0o600) & 0o777)
                    : ($owned['mode'] & $createdPermissionsMask);
                $mode = $options->permissions ?? $defaultMode;
                $privateWhileWriting = $createdPermissionsMask === null || $options->permissions !== null;
                if ($privateWhileWriting) {
                    self::protect($target, 0o600);
                } elseif ($createdPermissionsMask !== 0o777) {
                    self::protect($target, $mode);
                }
                self::writeContents($handle, $content, $options);
                self::verify($handle, $target, $owned);
                if ($privateWhileWriting && $mode !== 0o600) {
                    self::protect($target, $mode);
                }
                self::synchronize($handle, $options);
            } catch (Throwable $error) {
                $failure = $error;
                throw $error;
            } finally {
                self::close($handle, $failure);
            }

            if ($atomic) {
                // The strict operation also validates the existing destination.
                // The directory-entry operation leaves the destination to rename.
                // Neither mode is a compare-and-swap or an authorization boundary.
                if ($createdPermissionsMask === null) {
                    self::inspect($path);
                }
                self::verifyPath($target, $owned);
                if (!self::native(static fn (): bool => rename($target, $path), 'Unable to publish file.')) {
                    throw new FileWriteException('Unable to publish file.');
                }
                clearstatcache(true, $path);
            }
        } catch (Throwable $error) {
            // The path belongs to us only after successful exclusive open.
            // Never unlink a replacement introduced by another process.
            try {
                if ($owned === null) {
                    throw new FileWriteException('Cannot verify ownership of incomplete file.');
                }
                self::verifyPath($target, $owned);
                if (!self::native(static fn (): bool => unlink($target), 'Unable to remove incomplete file.')) {
                    throw new FileWriteException('Unable to remove incomplete file.');
                }
            } catch (Throwable $cleanup) {
                throw new FileWriteCleanupException($error, $cleanup);
            }
            throw $error;
        }
    }

    /**
     * @param resource $handle
     * @param string|iterable<string> $content
     */
    private static function writeContents(mixed $handle, string|iterable $content, FileWriteOptions $options): void
    {
        $producerFailure = null;
        try {
            if (is_string($content)) {
                // prepare() already checks the string's byte limit.
                ResourceStreamWriter::write($handle, $content);
            } else {
                // Mark dependency-shaped exceptions from the producer before
                // delegating; they are not failures of the writer itself.
                $guarded = (static function () use ($content, &$producerFailure): \Generator {
                    try {
                        yield from $content;
                    } catch (ResourceStreamWriteExceptionInterface $error) {
                        $producerFailure = $error;
                        throw $error;
                    }
                })();
                ResourceStreamWriter::writeChunks($handle, $guarded, $options->maxBytes);
            }
        } catch (ResourceStreamWriteLimitException $error) {
            // The guarded generator assigns the captured reference during writeChunks().
            // @phpstan-ignore identical.alwaysFalse
            if ($producerFailure === $error) {
                throw $error;
            }
            throw new FileWriteLimitException($error->maxBytes);
        } catch (ResourceStreamWriteException $error) {
            // The guarded generator assigns the captured reference during writeChunks().
            // @phpstan-ignore identical.alwaysFalse
            if ($producerFailure === $error) {
                throw $error;
            }
            throw new FileWriteException('Unable to write complete file contents.', previous: $error);
        }

        if (!self::native(static fn (): bool => fflush($handle), 'Unable to flush file.')) {
            throw new FileWriteException('Unable to flush file.');
        }
    }

    /** @param resource $handle */
    private static function synchronize(mixed $handle, FileWriteOptions $options): void
    {
        if ($options->sync && !self::native(static fn (): bool => fsync($handle), 'Unable to synchronize file.')) {
            throw new FileWriteException('Unable to synchronize file.');
        }
    }

    /**
     * @param resource $handle
     * @return int<0, max>
     */
    private static function originalLength(mixed $handle): int
    {
        $size = self::stat($handle)['size'];
        if ($size < 0) {
            throw new FileWriteException('Invalid original file length.');
        }
        if (PHP_INT_SIZE === 4) {
            self::verifyRollbackLength($handle, $size);
        }

        return $size;
    }

    /**
     * @param resource $handle
     * @param int<0, max> $size
     */
    private static function verifyRollbackLength(mixed $handle, int $size): void
    {
        $message = 'Unable to verify original file length for append rollback.';
        $verified = self::native(
            static function () use ($handle, $size): bool {
                // A wrapped stat size can be positive. Verify the last byte
                // and EOF at the reported boundary on the locked descriptor.
                if (fseek($handle, max(0, $size - 1), SEEK_SET) !== 0) {
                    return false;
                }
                if ($size > 0) {
                    $lastByte = fread($handle, 1);
                    if ($lastByte === false || $lastByte === '') {
                        return false;
                    }
                }

                return fread($handle, 1) === '' && feof($handle) && fseek($handle, 0, SEEK_END) === 0;
            },
            $message,
        );
        if (!$verified) {
            throw new FileWriteException($message);
        }
    }

    /**
     * @param resource $handle
     * @param int<0, max> $size
     */
    private static function restoreLength(mixed $handle, int $size, FileWriteOptions $options): void
    {
        // Keep the exclusive lock until restoration and flushing finish.
        if (!self::native(static fn (): bool => ftruncate($handle, $size), 'Unable to restore original file length.')) {
            throw new FileWriteException('Unable to restore original file length.');
        }
        if (!self::native(static fn (): bool => fflush($handle), 'Unable to flush restored file.')) {
            throw new FileWriteException('Unable to flush restored file.');
        }
        if (self::stat($handle)['size'] !== $size) {
            throw new FileWriteException('Restored file length does not match the original length.');
        }
        self::synchronize($handle, $options);
    }

    private static function requireFunctions(string ...$functions): void
    {
        foreach ($functions as $function) {
            if (!function_exists($function)) {
                throw new FileWriteException('Required native write function is unavailable: ' . $function);
            }
        }
    }

    private static function requirePermissions(): void
    {
        if (DIRECTORY_SEPARATOR === '/') {
            self::requireFunctions('chmod');
        }
    }

    private static function requireLock(FileWriteLock $lock): void
    {
        if ($lock !== FileWriteLock::None && !function_exists('flock')) {
            throw new FileWriteLockException(false);
        }
    }

    private static function requireTruncate(): void
    {
        if (!function_exists('ftruncate')) {
            throw new FileWriteException('File truncation is unavailable.');
        }
    }

    /** @return resource */
    private static function open(string $path, string $mode): mixed
    {
        // A regular path can become a FIFO between lstat() and fopen().
        // On POSIX use nonblocking acquisition until the opened descriptor is
        // verified as a regular file. O_NONBLOCK has no effect on regular files.
        // Exclusive creation cannot open an existing FIFO.
        if (DIRECTORY_SEPARATOR === '/') {
            if ($mode === 'ab' || $mode === 'a+b' || $mode === 'cb') {
                $mode .= 'n';
            }
            // Producers may spawn processes while this descriptor is open.
            // Prevent an exec'd child from retaining data or advisory locks.
            $mode .= 'e';
        }
        $handle = self::native(static fn () => fopen($path, $mode), 'Unable to open file.');
        if ($handle === false) {
            throw new FileWriteException('Unable to open file.');
        }
        return $handle;
    }

    /** @param resource $handle */
    private static function lock(mixed $handle, FileWriteLock $lock): void
    {
        if ($lock === FileWriteLock::None) {
            return;
        }
        $wouldBlock = 0;
        try {
            $acquired = self::native(
                static function () use ($handle, $lock, &$wouldBlock): bool {
                    return flock($handle, $lock === FileWriteLock::Exclusive ? LOCK_EX : LOCK_EX | LOCK_NB, $wouldBlock);
                },
                'Unable to lock file.',
            );
        } catch (FileWriteException $error) {
            throw new FileWriteLockException($wouldBlock === 1, $error);
        }
        if (!$acquired) {
            throw new FileWriteLockException($wouldBlock === 1);
        }
    }

    private static function protect(string $path, int $mode): void
    {
        if (DIRECTORY_SEPARATOR === '/'
            && !self::native(static fn (): bool => chmod($path, $mode), 'Unable to set file permissions.')) {
            throw new FileWriteException('Unable to set file permissions.');
        }
    }

    /** @return array{mode:int,dev:int,ino:int,nlink:int,size:int}|null */
    private static function inspect(string $path): ?array
    {
        clearstatcache(true, $path);
        // Missing and inaccessible paths may both produce a warning. Exclusive
        // creation/opening remains authoritative; never guess the reason.
        set_error_handler(self::$ignoredDiagnosticHandler ??= static fn (): bool => true, E_WARNING | E_NOTICE);
        try {
            $stat = lstat($path);
        } finally {
            restore_error_handler();
        }
        if ($stat === false) {
            return null;
        }
        self::assertRegular($stat);
        if ($stat['ino'] === 0) {
            // Missing identity is not evidence that the file is absent.
            // Reinspect once, without ever treating an unidentifiable existing
            // name as an opportunity for exclusive creation.
            clearstatcache(true, $path);
            $stat = self::native(static fn () => lstat($path), 'Unable to inspect file identity.');
            if ($stat === false || $stat['ino'] === 0) {
                throw new FileWriteException('Cannot establish named file identity.');
            }
            self::assertRegular($stat);
        }
        return $stat;
    }

    /**
     * @param resource $handle
     * @return array{mode:int,dev:int,ino:int,nlink:int,size:int}
     */
    private static function stat(mixed $handle): array
    {
        $stat = self::native(static fn () => fstat($handle), 'Unable to inspect opened file.');
        if ($stat === false) {
            throw new FileWriteException('Unable to inspect opened file.');
        }
        self::assertRegular($stat);
        if ($stat['ino'] === 0) {
            // Native metadata may transiently omit the file identifier.
            // Retry the same descriptor, never replace it with named metadata.
            $stat = self::native(static fn () => fstat($handle), 'Unable to inspect opened file.');
            if ($stat === false || $stat['ino'] === 0) {
                throw new FileWriteException('Cannot establish opened file identity.');
            }
            self::assertRegular($stat);
        }
        return $stat;
    }

    /** @param array{mode:int,dev:int,ino:int,nlink:int,size:int} $stat */
    private static function assertRegular(array $stat): void
    {
        if (($stat['mode'] & 0o170000) !== 0o100000
            || $stat['nlink'] !== 1) {
            throw new FileWriteException('Expected a regular file without symbolic or hard links.');
        }
    }

    /**
     * @param resource $handle
     * @param array{mode:int,dev:int,ino:int,nlink:int,size:int}|null $expected
     */
    private static function verify(mixed $handle, string $path, ?array $expected): void
    {
        $opened = self::stat($handle);
        if ($expected !== null && !self::sameFile($opened, $expected)) {
            throw new FileWriteException('Destination changed during opening.');
        }
        self::verifyPath($path, $opened);
    }

    /** @param array{mode:int,dev:int,ino:int,nlink:int,size:int} $expected */
    private static function verifyPath(string $path, array $expected): void
    {
        $named = self::inspect($path);
        if ($named === null || !self::sameFile($named, $expected)) {
            throw new FileWriteException('File path no longer identifies the opened file.');
        }
    }

    /**
     * @param array{mode:int,dev:int,ino:int,nlink:int,size:int} $a
     * @param array{mode:int,dev:int,ino:int,nlink:int,size:int} $b
     */
    private static function sameFile(array $a, array $b): bool
    {
        // PHP 7.4+ exposes native file identifiers on Windows as well.
        return $a['dev'] === $b['dev'] && $a['ino'] === $b['ino'];
    }

    /** @param resource $handle */
    private static function close(mixed $handle, ?Throwable $failure): void
    {
        try {
            if (!self::native(static fn (): bool => fclose($handle), 'Unable to close file.')) {
                throw new FileWriteException('Unable to close file.');
            }
        } catch (Throwable $cleanup) {
            if ($failure !== null) {
                throw new FileWriteCleanupException($failure, $cleanup);
            }
            throw $cleanup;
        }
    }

    /**
     * Translate native diagnostics only within a single I/O operation.
     * @template T
     * @param callable():T $operation
     * @return T
     */
    private static function native(callable $operation, string $message): mixed
    {
        set_error_handler(
            self::$warningHandler ??= static function (int $severity, string $error, string $file, int $line): never {
                throw new ErrorException($error, 0, $severity, $file, $line);
            },
            E_WARNING | E_NOTICE,
        );
        try {
            return $operation();
        } catch (ErrorException $error) {
            throw new FileWriteException($message, previous: $error);
        } finally {
            restore_error_handler();
        }
    }
}

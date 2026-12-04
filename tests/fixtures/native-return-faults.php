<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    function mkdir(string $path, int $mode = 0777, bool $recursive = false): bool
    {
        $GLOBALS['mkdirAttempted'] = true;
        switch ($GLOBALS['stage']) {
            case 'mkdir-warning-race':
                \mkdir($path, $mode, $recursive);
                throw $GLOBALS['fault'];
            case 'mkdir-warning':
            case 'mkdir-inspect-warning':
                throw $GLOBALS['fault'];
            case 'mkdir-false':
                return false;
            case 'mkdir-false-race':
                \mkdir($path, $mode, $recursive);
                return false;
        }
        return \mkdir($path, $mode, $recursive);
    }

    function is_dir(string $path): bool
    {
        if ($GLOBALS['stage'] === 'mkdir-inspect-warning' && $GLOBALS['mkdirAttempted']) {
            throw new \ErrorException('secondary directory inspection fault');
        }
        return \is_dir($path);
    }

    function fopen(string $path, string $mode): mixed
    {
        $stage = $GLOBALS['stage'];
        if (str_starts_with($mode, 'x')) {
            if ($stage === 'open-race' || $stage === 'create-conflict') {
                \file_put_contents($path, 'competitor');
                return false;
            }
            if ($stage === 'create-directory-conflict') {
                \mkdir($path);
                return false;
            }
            if (in_array($stage, ['open-false', 'atomic-open-false'], true)) {
                return false;
            }
        }
        if ($stage === 'identity-changed' && basename($path) === 'data.bin') {
            // realpath may canonicalize drive-letter case, separators and
            // short Windows directory names before calling fopen().
            if (!\rename($path, $path . '.previous') || \file_put_contents($path, 'competitor') !== 10) {
                throw new \LogicException('Cannot substitute the fixture.');
            }
            $GLOBALS['identitySubstituted'] = true;
        }
        return \fopen($path, $mode);
    }

    function chmod(string $path, int $mode): bool
    {
        if ($GLOBALS['stage'] === 'append-create-chmod') {
            return false;
        }
        return \chmod($path, $mode);
    }

    function random_bytes(int $length): string
    {
        if ($GLOBALS['stage'] === 'random-failure') {
            throw $GLOBALS['randomFault'];
        }
        return \random_bytes($length);
    }

    function fstat($handle): array|false
    {
        if ($GLOBALS['stage'] === 'initial-stat-false') {
            return false;
        }
        return \fstat($handle);
    }

    function flock($handle, int $operation, ?int &$wouldBlock = null): bool
    {
        if ($GLOBALS['stage'] === 'lock-warning') {
            $wouldBlock = 0;
            throw $GLOBALS['fault'];
        }
        return \flock($handle, $operation, $wouldBlock);
    }

    function ftruncate($handle, int $size): bool
    {
        ++$GLOBALS['truncateCalls'];
        if (in_array($GLOBALS['stage'], ['truncate-false', 'rollback-false'], true)) {
            return false;
        }
        if ($GLOBALS['stage'] === 'rollback-length-mismatch') {
            return true;
        }
        return \ftruncate($handle, $size);
    }

    function fflush($handle): bool
    {
        ++$GLOBALS['flushCalls'];
        if (($GLOBALS['stage'] === 'flush-false' && $GLOBALS['flushCalls'] === 1)
            || $GLOBALS['stage'] === 'rollback-flush-false') {
            return false;
        }
        return \fflush($handle);
    }

    function fsync($handle): bool
    {
        ++$GLOBALS['syncCalls'];
        if ($GLOBALS['stage'] === 'sync-false' && $GLOBALS['syncCalls'] === 1) {
            return false;
        }
        return \fsync($handle);
    }

    function fclose($handle): bool
    {
        ++$GLOBALS['closeCalls'];
        $closed = \fclose($handle);
        return $GLOBALS['stage'] === 'close-false' ? false : $closed;
    }

    function rename(string $from, string $to): bool
    {
        if ($GLOBALS['stage'] === 'rename-false') {
            return false;
        }
        return \rename($from, $to);
    }

    function unlink(string $path): bool
    {
        if ($GLOBALS['stage'] === 'unlink-false') {
            return false;
        }
        return \unlink($path);
    }
}

namespace {
    use Componenta\Stdlib\Exception\FileWriteCleanupException;
    use Componenta\Stdlib\Exception\FileWriteDestinationExistsException;
    use Componenta\Stdlib\Exception\FileWriteException;
    use Componenta\Stdlib\Exception\FileWriteLockException;
    use Componenta\Stdlib\FileWriteOptions;
    use Componenta\Stdlib\FileWriter;

    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    function checkFault(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new LogicException($message);
        }
    }

    $dir = $argv[1];
    $stage = $GLOBALS['stage'] = $argv[2];
    $path = $GLOBALS['path'] = $dir . DIRECTORY_SEPARATOR . 'data.bin';
    $GLOBALS['fault'] = new ErrorException('native injected warning');
    $GLOBALS['randomFault'] = new \Random\RandomException('entropy unavailable');
    $GLOBALS['mkdirAttempted'] = false;
    $GLOBALS['identitySubstituted'] = false;
    $GLOBALS['truncateCalls'] = $GLOBALS['flushCalls'] = $GLOBALS['syncCalls'] = $GLOBALS['closeCalls'] = 0;
    $missing = in_array($stage, ['open-race', 'create-conflict', 'create-directory-conflict',
        'open-false', 'append-create-chmod'], true);
    if (!$missing) {
        file_put_contents($path, 'original');
    }
    $producerFault = new DomainException('producer stopped');
    $producerFails = in_array($stage, ['rollback-false', 'rollback-flush-false', 'rollback-length-mismatch', 'unlink-false'], true);
    $consumed = false;
    $producer = (static function () use (&$consumed, $producerFault, $producerFails): Generator {
        $consumed = true;
        yield 'payload';
        if ($producerFails) {
            throw $producerFault;
        }
    })();
    $handler = static fn (): bool => true;
    set_error_handler($handler);
    try {
        $failure = null;
        try {
            if (str_starts_with($stage, 'mkdir-')) {
                $path = $dir . DIRECTORY_SEPARATOR . 'child' . DIRECTORY_SEPARATOR . 'file';
                FileWriter::write($path, $producer, options: new FileWriteOptions(directoryPermissions: 0700));
            } elseif (in_array($stage, ['create-conflict', 'create-directory-conflict'], true)) {
                FileWriter::create($path, $producer);
            } elseif (in_array($stage, ['random-failure', 'atomic-open-false', 'initial-stat-false', 'rename-false', 'unlink-false'], true)) {
                FileWriter::writeAtomic($path, $producer);
            } elseif (in_array($stage, ['open-race', 'append-create-chmod'], true)) {
                FileWriter::append($path, $producer);
            } elseif (in_array($stage, ['open-false', 'identity-changed', 'lock-warning', 'truncate-false'], true)) {
                FileWriter::write($path, $producer);
            } else {
                FileWriter::appendWithRollback($path, $producer, options: new FileWriteOptions(sync: $stage === 'sync-false'));
            }
        } catch (Throwable $error) {
            $failure = $error;
        }

        $successes = ['mkdir-warning-race', 'mkdir-false-race', 'open-race'];
        if (in_array($stage, $successes, true)) {
            checkFault($failure === null && $consumed, 'Recoverable race failed: ' . ($failure?->getMessage() ?? 'no input'));
            checkFault(file_get_contents($path) === ($stage === 'open-race' ? 'competitorpayload' : 'payload'), 'Race lost data.');
        } else {
            checkFault($stage !== 'identity-changed' || $GLOBALS['identitySubstituted'], 'File identity fault hook was not reached.');
            checkFault($failure !== null, 'Expected fault did not fail: ' . $stage);
            $late = ['rename-false', 'unlink-false', 'flush-false', 'sync-false', 'rollback-false', 'rollback-flush-false', 'rollback-length-mismatch', 'close-false'];
            checkFault($consumed === in_array($stage, $late, true), 'Incorrect producer consumption.');
            $message = match ($stage) {
                'mkdir-warning', 'mkdir-inspect-warning', 'mkdir-false' => 'Unable to create destination directory.',
                'open-false', 'atomic-open-false', 'create-directory-conflict' => 'Unable to open file.',
                'append-create-chmod' => 'Unable to set file permissions.',
                'random-failure' => 'Unable to generate a temporary file name.',
                'rename-false' => 'Unable to publish file.',
                'truncate-false' => 'Unable to truncate file.',
                'identity-changed' => 'Destination changed during opening.',
                'flush-false' => 'Unable to flush file.',
                'sync-false' => 'Unable to synchronize file.',
                'close-false' => 'Unable to close file.',
                default => null,
            };
            if ($message !== null) {
                checkFault($failure instanceof FileWriteException && $failure->getMessage() === $message,
                    'Wrong failure: ' . get_class($failure) . ': ' . $failure->getMessage());
            }
            if (in_array($stage, ['mkdir-warning', 'mkdir-inspect-warning'], true)) {
                checkFault($failure->getPrevious() === $GLOBALS['fault'], 'Lost original mkdir fault.');
            }
            if ($stage === 'random-failure') {
                checkFault($failure->getPrevious() === $GLOBALS['randomFault'], 'Lost entropy fault.');
            }
            if ($stage === 'create-conflict') {
                checkFault($failure instanceof FileWriteDestinationExistsException && $failure->getPrevious() instanceof FileWriteException,
                    'Exclusive conflict not classified.');
            }
            if ($stage === 'lock-warning') {
                checkFault($failure instanceof FileWriteLockException && !$failure->wouldBlock
                    && $failure->getPrevious()?->getPrevious() === $GLOBALS['fault'], 'Lock fault misclassified.');
            }
            $cleanupMessage = match ($stage) {
                'rollback-false' => 'Unable to restore original file length.',
                'rollback-flush-false' => 'Unable to flush restored file.',
                'rollback-length-mismatch' => 'Restored file length does not match the original length.',
                'unlink-false' => 'Unable to remove incomplete file.',
                'initial-stat-false' => 'Cannot verify ownership of incomplete file.',
                default => null,
            };
            if ($cleanupMessage !== null) {
                checkFault($failure instanceof FileWriteCleanupException && $failure->getPrevious()?->getMessage() === $cleanupMessage,
                    'Wrong cleanup cause.');
                if ($stage === 'initial-stat-false') {
                    checkFault($failure->writeFailure->getMessage() === 'Unable to inspect opened file.', 'Lost initial stat error.');
                } else {
                    checkFault($failure->writeFailure === $producerFault, 'Lost producer error.');
                }
            }

            $expected = match ($stage) {
                'create-conflict', 'identity-changed' => 'competitor',
                'append-create-chmod' => '',
                'open-false', 'create-directory-conflict', 'mkdir-warning', 'mkdir-inspect-warning', 'mkdir-false' => null,
                'rollback-false', 'rollback-length-mismatch', 'close-false' => 'originalpayload',
                default => 'original',
            };
            if ($expected === null) {
                checkFault(!is_file($path), 'Unexpected destination file.');
            } else {
                checkFault(file_get_contents($path) === $expected, 'Fault changed unexpected bytes.');
            }
            $temps = glob($dir . DIRECTORY_SEPARATOR . '.componenta-write-*');
            checkFault(count($temps) === (in_array($stage, ['initial-stat-false', 'unlink-false'], true) ? 1 : 0), 'Unexpected temporary file state.');
            if ($stage === 'identity-changed') {
                checkFault(file_get_contents($path . '.previous') === 'original', 'Original inode was modified.');
            }
            if (is_file($path)) {
                $probe = fopen($path, 'r+b');
                try {
                    checkFault(flock($probe, LOCK_EX | LOCK_NB), 'Fault leaked a file lock.');
                } finally {
                    fclose($probe);
                }
            }
        }
        $installed = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        checkFault($installed === $handler, 'Native operation leaked its error handler.');
    } finally {
        restore_error_handler();
    }

    echo "Native return contracts verified.\n";
}

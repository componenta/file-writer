<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    function fflush($handle): bool
    {
        ++$GLOBALS['flushCalls'];
        if ($GLOBALS['stage'] === 'flush' && $GLOBALS['flushCalls'] === 1) {
            throw $GLOBALS['primary'];
        }
        return \fflush($handle);
    }

    function fsync($handle): bool
    {
        ++$GLOBALS['syncCalls'];
        if ($GLOBALS['stage'] === 'sync' && $GLOBALS['syncCalls'] === 1) {
            throw $GLOBALS['primary'];
        }
        return \fsync($handle);
    }

    function ftruncate($handle, int $size): bool
    {
        ++$GLOBALS['truncateCalls'];
        if (in_array($GLOBALS['stage'], ['rollback', 'rollback-close'], true)) {
            throw $GLOBALS['rollback'];
        }
        return \ftruncate($handle, $size);
    }

    function fclose($handle): bool
    {
        ++$GLOBALS['closeCalls'];
        $closed = \fclose($handle);
        if (in_array($GLOBALS['stage'], ['close', 'producer-close', 'rollback-close', 'atomic-close'], true)) {
            throw $GLOBALS['close'];
        }
        return $closed;
    }

    function unlink(string $path): bool
    {
        if ($GLOBALS['stage'] === 'atomic-unlink') {
            throw $GLOBALS['unlink'];
        }
        return \unlink($path);
    }
}

namespace {
    use Componenta\Stdlib\Exception\FileWriteCleanupException;
    use Componenta\Stdlib\Exception\FileWriteException;
    use Componenta\Stdlib\FileWriteOptions;
    use Componenta\Stdlib\FileWriter;

    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new LogicException($message);
        }
    }

    $path = $argv[1];
    $stage = $GLOBALS['stage'] = $argv[2];
    $GLOBALS['primary'] = new ErrorException('primary native fault');
    $GLOBALS['rollback'] = new LogicException('unexpected rollback fault');
    $GLOBALS['close'] = new LogicException('unexpected close fault');
    $GLOBALS['unlink'] = new LogicException('unexpected unlink fault');
    $GLOBALS['flushCalls'] = $GLOBALS['syncCalls'] = $GLOBALS['truncateCalls'] = $GLOBALS['closeCalls'] = 0;
    $producerFault = new DomainException('producer fault');
    $producerFails = in_array($stage, ['rollback', 'rollback-close', 'producer-close', 'atomic-unlink'], true);
    $producer = (static function () use ($producerFault, $producerFails): Generator {
        yield "\0partial";
        if ($producerFails) {
            throw $producerFault;
        }
    })();
    $handler = static fn (): bool => true;
    set_error_handler($handler);
    try {
        $observed = null;
        try {
            if (str_starts_with($stage, 'atomic-')) {
                FileWriter::writeAtomic($path, $producer);
            } else {
                FileWriter::appendWithRollback($path, $producer, options: new FileWriteOptions(sync: $stage === 'sync'));
            }
        } catch (Throwable $failure) {
            $observed = $failure;
        }

        check($observed !== null, 'The operation unexpectedly succeeded.');
        $expected = "original";
        switch ($stage) {
            case 'flush':
            case 'sync':
                check($observed instanceof FileWriteException && $observed->getPrevious() === $GLOBALS['primary'],
                    'Original native flush/sync fault was lost.');
                check($GLOBALS['truncateCalls'] === 1, 'Expected one rollback truncate.');
                break;
            case 'rollback':
                check($observed instanceof FileWriteCleanupException
                    && $observed->writeFailure === $producerFault
                    && $observed->getPrevious() === $GLOBALS['rollback'], 'Rollback fault lost primary cause.');
                $expected .= "\0partial";
                break;
            case 'producer-close':
                check($observed instanceof FileWriteCleanupException
                    && $observed->writeFailure === $producerFault
                    && $observed->getPrevious() === $GLOBALS['close'], 'Close fault lost producer cause.');
                break;
            case 'rollback-close':
                check($observed instanceof FileWriteCleanupException
                    && $observed->getPrevious() === $GLOBALS['close'], 'Outer close fault was lost.');
                $inner = $observed->writeFailure;
                check($inner instanceof FileWriteCleanupException
                    && $inner->writeFailure === $producerFault
                    && $inner->getPrevious() === $GLOBALS['rollback'], 'Nested rollback fault lost primary cause.');
                $expected .= "\0partial";
                break;
            case 'close':
                check($observed === $GLOBALS['close'], 'Unexpected standalone close fault was changed.');
                $expected .= "\0partial";
                break;
            case 'atomic-close':
                check($observed === $GLOBALS['close'], 'Unexpected atomic close fault was changed.');
                break;
            case 'atomic-unlink':
                check($observed instanceof FileWriteCleanupException
                    && $observed->writeFailure === $producerFault
                    && $observed->getPrevious() === $GLOBALS['unlink'], 'Unlink fault lost producer cause.');
                break;
            default:
                throw new LogicException('Unknown fault stage.');
        }

        check(file_get_contents($path) === $expected, 'Unexpected file content after failure.');
        check($GLOBALS['closeCalls'] === 1, 'Owned descriptor was not closed exactly once.');
        $temporary = glob(dirname($path) . '/.componenta-write-*');
        check(count($temporary) === ($stage === 'atomic-unlink' ? 1 : 0), 'Unexpected temporary-file state.');

        $probe = fopen($path, 'r+b');
        check(is_resource($probe), 'Cannot open lock probe.');
        try {
            check(flock($probe, LOCK_EX | LOCK_NB), 'The operation leaked its exclusive lock.');
        } finally {
            fclose($probe);
        }
        $installed = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        check($installed === $handler, 'Native error handler leaked.');
    } finally {
        restore_error_handler();
    }
    echo "Native cleanup contract verified.\n";
}

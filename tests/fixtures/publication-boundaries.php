<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    function fopen(string $path, string $mode): mixed
    {
        $handle = \fopen($path, $mode);
        if (is_resource($handle)) {
            $GLOBALS['openedPath'] = $path;
            if ($GLOBALS['stage'] === 'before-lock') {
                substitutePath($path);
            }
        }
        return $handle;
    }

    function flock($handle, int $operation, ?int &$wouldBlock = null): bool
    {
        ++$GLOBALS['lockCalls'];
        $locked = \flock($handle, $operation, $wouldBlock);
        if ($locked && $GLOBALS['stage'] === 'after-lock') {
            substitutePath($GLOBALS['openedPath']);
        }
        return $locked;
    }

    function fstat($handle): array|false
    {
        $stat = \fstat($handle);
        if (++$GLOBALS['statCalls'] === 1 && $GLOBALS['stage'] === 'initial-temp') {
            substitutePath($GLOBALS['openedPath']);
        }
        return $stat;
    }

    function fsync($handle): bool
    {
        ++$GLOBALS['syncCalls'];
        if (!\fflush($handle)) {
            throw new \LogicException('Cannot flush sync fixture.');
        }
        // Inspect the same descriptor rather than opening a second handle
        // through a mandatory Windows lock during append rollback.
        $stat = \fstat($handle);
        $GLOBALS['syncedSizes'][] = $stat === false ? null : $stat['size'];
        if ($GLOBALS['stage'] === 'sync-atomic') {
            $GLOBALS['destinationBeforeSync'][] = file_get_contents($GLOBALS['destination']);
        }
        return \fsync($handle);
    }

    function fclose($handle): bool
    {
        $result = \fclose($handle);
        if ($GLOBALS['stage'] === 'after-close') {
            substitutePath($GLOBALS['openedPath']);
        }
        return $result;
    }

    function substitutePath(string $path): void
    {
        if (!\rename($path, $path . '.previous') || \file_put_contents($path, 'competitor') !== 10) {
            throw new \LogicException('Could not substitute fixture path.');
        }
    }
}

namespace {
    use Componenta\Stdlib\Exception\FileWriteExceptionInterface;
    use Componenta\Stdlib\FileWriteOptions;
    use Componenta\Stdlib\FileWriter;

    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    function checkBoundary(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new LogicException($message);
        }
    }

    $path = $argv[1];
    $stage = $GLOBALS['stage'] = $argv[2];
    $GLOBALS['openedPath'] = '';
    $GLOBALS['statCalls'] = $GLOBALS['lockCalls'] = $GLOBALS['syncCalls'] = 0;
    $GLOBALS['syncedSizes'] = [];
    $GLOBALS['destinationBeforeSync'] = [];
    $GLOBALS['destination'] = $path;
    file_put_contents($path, 'original');
    $consumed = false;
    $cause = new DomainException('producer');
    $producer = (static function () use (&$consumed, $stage, $path, $cause): Generator {
        $consumed = true;
        yield 'payload';
        if (in_array($stage, ['after-producer', 'temp-producer'], true)) {
            \Componenta\Stdlib\substitutePath($GLOBALS['openedPath']);
        }
        if ($stage === 'destination-link') {
            if (!rename($path, $path . '.original') || !link($path . '.original', $path)) {
                throw new LogicException('Could not create destination hard link.');
            }
        }
        if ($stage === 'sync-rollback') {
            throw $cause;
        }
    })();
    $failure = null;
    try {
        if (in_array($stage, ['before-lock', 'after-lock', 'after-producer'], true)) {
            FileWriter::write($path, $producer);
        } elseif ($stage === 'sync-rollback') {
            FileWriter::appendWithRollback($path, $producer, options: new FileWriteOptions(sync: true));
        } else {
            FileWriter::writeAtomic($path, $producer, new FileWriteOptions(sync: true));
        }
    } catch (Throwable $error) {
        $failure = $error;
    }

    if ($stage === 'sync-atomic') {
        checkBoundary($failure === null && $consumed, 'Atomic sync failed.');
        checkBoundary($GLOBALS['syncCalls'] === 1 && $GLOBALS['syncedSizes'] === [7] && $GLOBALS['destinationBeforeSync'] === ['original'], 'Complete temp file was not synced before publication.');
        checkBoundary(file_get_contents($path) === 'payload', 'Wrong published data.');
    } elseif ($stage === 'sync-rollback') {
        checkBoundary($failure === $cause && $consumed, 'Rollback did not preserve producer fault.');
        checkBoundary($GLOBALS['syncCalls'] === 1 && $GLOBALS['syncedSizes'] === [8], 'Rollback was not synced after restoring length.');
        checkBoundary(file_get_contents($path) === 'original', 'Rollback changed original bytes.');
    } else {
        checkBoundary($failure instanceof FileWriteExceptionInterface, 'Expected observed namespace replacement to fail.');
        $early = in_array($stage, ['before-lock', 'after-lock', 'initial-temp'], true);
        checkBoundary($consumed !== $early, 'Producer ran before file identity was verified.');
        if ($stage === 'before-lock') {
            checkBoundary($GLOBALS['lockCalls'] === 0, 'Attempted to lock a known substituted destination.');
        }
        if ($stage === 'after-lock') {
            checkBoundary($GLOBALS['lockCalls'] === 1, 'Expected replacement at successful lock.');
        }
        if (in_array($stage, ['before-lock', 'after-lock'], true)) {
            checkBoundary(file_get_contents($path . '.previous') === 'original', 'Replaced original inode was truncated.');
        }
        if (in_array($stage, ['before-lock', 'after-lock', 'after-producer'], true)) {
            checkBoundary(file_get_contents($path) === 'competitor', 'Substitute destination was modified.');
        } elseif ($stage === 'destination-link') {
            checkBoundary(file_get_contents($path) === 'original' && file_get_contents($path . '.original') === 'original',
                'Strict atomic publication accepted a linked destination.');
        } else {
            checkBoundary(file_get_contents($path) === 'original', 'Failed publication changed the original file.');
            checkBoundary(file_get_contents($GLOBALS['openedPath']) === 'competitor', 'Cleanup removed or modified a substituted temp file.');
            if ($stage !== 'after-close') {
                checkBoundary($GLOBALS['syncCalls'] === 0, 'Synced a known substituted temporary file.');
            }
        }
    }

    echo "Publication boundary verified.\n";
}

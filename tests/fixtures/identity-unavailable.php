<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    function lstat(string $path): array|false
    {
        $stat = \lstat($path);
        if ($stat === false) {
            return false;
        }
        ++$GLOBALS['namedCalls'];
        if ($GLOBALS['stage'] === 'named-zero'
            || ($GLOBALS['stage'] === 'named-transient' && $GLOBALS['namedCalls'] === 1)
            || ($GLOBALS['stage'] === 'named-disappears' && $GLOBALS['namedCalls'] === 1)
            || ($GLOBALS['stage'] === 'cleanup-zero' && $GLOBALS['producerFailed'])) {
            $stat['ino'] = 0;
        } elseif ($GLOBALS['stage'] === 'named-disappears') {
            return false;
        }
        return $stat;
    }

    function fstat($handle): array|false
    {
        $stat = \fstat($handle);
        if ($stat === false) {
            return false;
        }
        ++$GLOBALS['openedCalls'];
        if (in_array($GLOBALS['stage'], ['opened-zero', 'both-zero', 'atomic-zero'], true)
            || ($GLOBALS['stage'] === 'opened-transient' && $GLOBALS['openedCalls'] === 1)
            || ($GLOBALS['stage'] === 'opened-disappears' && $GLOBALS['openedCalls'] === 1)) {
            $stat['ino'] = 0;
        } elseif ($GLOBALS['stage'] === 'opened-disappears') {
            return false;
        }
        return $stat;
    }

    function fopen(string $path, string $mode): mixed
    {
        ++$GLOBALS['opens'];
        $GLOBALS['openedPath'] = $path;
        return \fopen($path, $mode);
    }

    function fclose($handle): bool
    {
        ++$GLOBALS['closes'];
        return \fclose($handle);
    }
}

namespace {
    use Componenta\Stdlib\Exception\FileWriteException;
    use Componenta\Stdlib\Exception\FileWriteCleanupException;
    use Componenta\Stdlib\FileWriter;

    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    function checkIdentity(bool $ok, string $message): void
    {
        if (!$ok) {
            throw new LogicException($message);
        }
    }

    $path = $argv[1];
    $stage = $GLOBALS['stage'] = $argv[2];
    $GLOBALS['namedCalls'] = $GLOBALS['openedCalls'] = $GLOBALS['opens'] = $GLOBALS['closes'] = 0;
    $GLOBALS['openedPath'] = '';
    $GLOBALS['producerFailed'] = false;
    file_put_contents($path, 'original');
    $producerFault = new DomainException('primary producer failure');
    $consumed = false;
    $producer = (static function () use (&$consumed, $stage, $producerFault): Generator {
        $consumed = true;
        yield 'payload';
        if ($stage === 'cleanup-zero') {
            $GLOBALS['producerFailed'] = true;
            throw $producerFault;
        }
    })();
    $handler = static fn (): bool => true;
    set_error_handler($handler);
    try {
        $failure = null;
        try {
            if (in_array($stage, ['atomic-zero', 'cleanup-zero'], true)) {
                FileWriter::writeAtomic($path, $producer);
            } else {
                FileWriter::write($path, $producer);
            }
        } catch (Throwable $error) {
            $failure = $error;
        }

        if (in_array($stage, ['named-transient', 'opened-transient'], true)) {
            checkIdentity($failure === null && $consumed, 'Transient identity failure was not recovered.');
            checkIdentity(file_get_contents($path) === 'payload', 'Successful retry changed the requested bytes.');
            checkIdentity($GLOBALS['opens'] === 1 && $GLOBALS['closes'] === 1, 'Retry reopened or leaked the descriptor.');
            checkIdentity($GLOBALS['namedCalls'] >= 2 && $GLOBALS['openedCalls'] >= 2, 'Identity not rechecked.');
        } elseif (in_array($stage, ['atomic-zero', 'cleanup-zero'], true)) {
            checkIdentity($failure instanceof FileWriteCleanupException, 'Unprovable ownership was not reported.');
            checkIdentity(file_get_contents($path) === 'original', 'Failed atomic operation altered the destination.');
            checkIdentity($GLOBALS['opens'] === 1 && $GLOBALS['closes'] === 1, 'Descriptor leaked on failure.');
            checkIdentity(is_file($GLOBALS['openedPath']), 'Unidentifiable temporary file was removed.');
            if ($stage === 'atomic-zero') {
                checkIdentity(!$consumed && $failure->writeFailure instanceof FileWriteException
                    && $failure->writeFailure->getMessage() === 'Cannot establish opened file identity.', 'Wrong initial identity failure.');
            } else {
                checkIdentity($consumed && $failure->writeFailure === $producerFault
                    && $failure->getPrevious()?->getMessage() === 'Cannot establish named file identity.', 'Cleanup lost the primary failure.');
            }
        } else {
            checkIdentity($failure instanceof FileWriteException && !$consumed, 'Unknown identity permitted a destructive write.');
            checkIdentity(file_get_contents($path) === 'original', 'Unknown identity altered the destination.');
            $named = str_starts_with($stage, 'named-');
            checkIdentity($failure->getMessage() === ($named ? 'Cannot establish named file identity.' : 'Cannot establish opened file identity.'), 'Wrong identity diagnostic.');
            checkIdentity($GLOBALS['opens'] === ($named ? 0 : 1) && $GLOBALS['closes'] === ($named ? 0 : 1), 'Wrong descriptor ownership.');
        }
        $installed = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        checkIdentity($installed === $handler, 'Native error handler leaked.');
    } finally {
        restore_error_handler();
    }
    echo "File identity contract verified.\n";
}

<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    const PHP_INT_SIZE = 4;

    function fseek($handle, int $offset, int $whence = SEEK_SET): int
    {
        if (($GLOBALS['boundaryFault'] === 'seek-start' && $whence === SEEK_SET)
            || ($GLOBALS['boundaryFault'] === 'seek-end' && $whence === SEEK_END)) {
            return -1;
        }
        return \fseek($handle, $offset, $whence);
    }

    function fread($handle, int $length): string|false
    {
        if ($GLOBALS['boundaryFault'] === 'read-false') {
            return false;
        }
        if ($GLOBALS['boundaryFault'] === 'read-empty') {
            return '';
        }
        return \fread($handle, $length);
    }

    function feof($handle): bool
    {
        return $GLOBALS['boundaryFault'] === 'no-eof' ? false : \feof($handle);
    }

    function fstat($handle): array|false
    {
        $stat = \fstat($handle);
        if ($stat !== false && $GLOBALS['reportedSize'] !== null) {
            $stat['size'] = $GLOBALS['reportedSize'];
        }
        return $stat;
    }
}

namespace {
    use Componenta\Stdlib\Exception\FileWriteException;
    use Componenta\Stdlib\FileWriter;

    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    $path = $argv[1];
    $bytes = "ab\0cdef";
    $GLOBALS['boundaryFault'] = null;
    foreach ([-1, 0, 2, strlen($bytes) - 1, strlen($bytes) + 1] as $reported) {
        file_put_contents($path, $bytes);
        $GLOBALS['reportedSize'] = $reported;
        $consumed = false;
        $record = (static function () use (&$consumed): Generator {
            $consumed = true;
            yield 'must not write';
        })();
        try {
            FileWriter::appendWithRollback($path, $record);
            throw new LogicException('Expected an unreliable original length to fail.');
        } catch (FileWriteException $error) {
            if ($consumed || file_get_contents($path) !== $bytes) {
                throw new LogicException('Unverified length allowed a write.', previous: $error);
            }
        }
        $handle = fopen($path, 'r+b');
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw new LogicException('Verification failure leaked the exclusive lock.');
            }
        } finally {
            fclose($handle);
        }
    }

    // An apparent EOF after an invalid native operation is not evidence that
    // the original length is safe to use for ftruncate().
    $GLOBALS['reportedSize'] = strlen($bytes);
    foreach (['seek-start', 'seek-end', 'read-false', 'read-empty', 'no-eof'] as $fault) {
        file_put_contents($path, $bytes);
        $GLOBALS['boundaryFault'] = $fault;
        $consumed = false;
        $record = (static function () use (&$consumed): Generator {
            $consumed = true;
            yield 'must not write';
        })();
        try {
            FileWriter::appendWithRollback($path, $record);
            throw new LogicException('Expected boundary verification to fail: ' . $fault);
        } catch (FileWriteException $error) {
            if ($consumed || file_get_contents($path) !== $bytes) {
                throw new LogicException('Failed boundary verification permitted writes: ' . $fault, previous: $error);
            }
        }
        $probe = fopen($path, 'r+b');
        try {
            if (!flock($probe, LOCK_EX | LOCK_NB)) {
                throw new LogicException('Boundary verification leaked a lock.');
            }
        } finally {
            fclose($probe);
        }
    }
    $GLOBALS['boundaryFault'] = null;

    // One byte beyond a reported zero boundary must not be skipped.
    file_put_contents($path, 'x');
    $GLOBALS['reportedSize'] = 0;
    try {
        FileWriter::appendWithRollback($path, 'wrong');
        throw new LogicException('A nonempty file was accepted at a false zero boundary.');
    } catch (FileWriteException) {
        if (file_get_contents($path) !== 'x') {
            throw new LogicException('The one-byte file was modified.');
        }
    }

    // Conversely, a genuinely empty file must support both rollback and
    // successful append, without requiring a byte before offset zero.
    file_put_contents($path, '');
    $GLOBALS['reportedSize'] = null;
    $emptyFailure = new LogicException('empty producer');
    try {
        FileWriter::appendWithRollback($path, (static function () use ($emptyFailure): Generator {
            yield "\0partial";
            throw $emptyFailure;
        })());
        throw new LogicException('Expected empty-file producer failure.');
    } catch (LogicException $error) {
        if ($error !== $emptyFailure || file_get_contents($path) !== '') {
            throw new LogicException('Empty-file rollback failed.', previous: $error);
        }
    }
    FileWriter::appendWithRollback($path, "\0first");
    if (file_get_contents($path) !== "\0first") {
        throw new LogicException('Valid zero-boundary append failed.');
    }

    file_put_contents($path, $bytes);
    $GLOBALS['reportedSize'] = null;
    $failure = new LogicException('producer');
    $record = (static function () use ($failure): Generator {
        yield "\0partial";
        throw $failure;
    })();
    try {
        FileWriter::appendWithRollback($path, $record);
        throw new LogicException('Expected the producer exception.');
    } catch (LogicException $error) {
        if ($error !== $failure || file_get_contents($path) !== $bytes) {
            throw new LogicException('Rollback did not restore the verified original length.', previous: $error);
        }
    }
    FileWriter::appendWithRollback($path, "\0complete");
    if (file_get_contents($path) !== $bytes . "\0complete") {
        throw new LogicException('A valid narrow append did not preserve existing bytes.');
    }

    echo "Narrow rollback length contract verified.\n";
}

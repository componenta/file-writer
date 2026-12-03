<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    const PHP_INT_SIZE = 4;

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
    foreach ([-1, 0, 2, strlen($bytes) + 1] as $reported) {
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

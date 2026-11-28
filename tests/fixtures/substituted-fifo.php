<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    function fopen(string $path, string $mode): mixed
    {
        if ($path === $GLOBALS['fifoPath'] && str_starts_with($mode, $GLOBALS['openMode'])) {
            if (!\unlink($path) || !\posix_mkfifo($path, 0600)) {
                throw new \LogicException('Fixture failed to substitute a FIFO.');
            }
            $GLOBALS['substituted'] = true;
        }
        return \fopen($path, $mode);
    }
}

namespace {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    use Componenta\Stdlib\Exception\FileWriteExceptionInterface;
    use Componenta\Stdlib\FileWriter;

    $GLOBALS['fifoPath'] = $argv[1];
    $operation = $argv[2];
    $GLOBALS['openMode'] = $operation === 'write' ? 'cb' : 'ab';
    $GLOBALS['substituted'] = false;
    $consumed = false;
    $content = (static function () use (&$consumed): Generator {
        $consumed = true;
        yield 'must not write';
    })();

    try {
        FileWriter::$operation($GLOBALS['fifoPath'], $content);
        throw new LogicException('Expected the substituted FIFO to be rejected.');
    } catch (FileWriteExceptionInterface $error) {
        if (!$GLOBALS['substituted'] || $consumed || filetype($GLOBALS['fifoPath']) !== 'fifo') {
            throw new LogicException('Invalid FIFO failure or producer consumed.', previous: $error);
        }
        echo "Substituted FIFO rejected.\n";
    }
}

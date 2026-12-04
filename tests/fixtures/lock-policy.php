<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    function flock($handle, int $operation, ?int &$wouldBlock = null): bool
    {
        $GLOBALS['lockCalls'][] = $operation;
        switch ($GLOBALS['stage']) {
            case 'contention':
                $wouldBlock = 1;
                return false;
            case 'native-false':
                $wouldBlock = 0;
                return false;
            case 'native-warning':
                $wouldBlock = 0;
                throw $GLOBALS['warning'];
            default:
                return true;
        }
    }
}

namespace {
    use Componenta\Stdlib\Exception\FileWriteLockException;
    use Componenta\Stdlib\FileWriteLock;
    use Componenta\Stdlib\FileWriter;

    require dirname(__DIR__, 2) . '/vendor/autoload.php';

    function checkLock(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new LogicException($message);
        }
    }

    $path = $argv[1];
    $stage = $GLOBALS['stage'] = $argv[2];
    $GLOBALS['lockCalls'] = [];
    $GLOBALS['warning'] = new ErrorException('native flock warning', 0, E_WARNING, __FILE__, __LINE__);
    $policy = match ($stage) {
        'unlocked' => FileWriteLock::None,
        'blocking', 'native-false', 'native-warning' => FileWriteLock::Exclusive,
        default => FileWriteLock::ExclusiveNonBlocking,
    };
    $operation = $argv[3];

    file_put_contents($path, 'original');
    $consumed = false;
    $producer = (static function () use (&$consumed): Generator {
        $consumed = true;
        yield 'payload';
    })();

    $failure = null;
    try {
        FileWriter::$operation($path, $producer, $policy);
    } catch (Throwable $error) {
        $failure = $error;
    }

    $expectedCalls = match ($policy) {
        FileWriteLock::None => [],
        FileWriteLock::Exclusive => [LOCK_EX],
        FileWriteLock::ExclusiveNonBlocking => [LOCK_EX | LOCK_NB],
    };
    checkLock($GLOBALS['lockCalls'] === $expectedCalls, 'Incorrect native locking policy.');
    if (in_array($stage, ['contention', 'native-false', 'native-warning'], true)) {
        checkLock($failure instanceof FileWriteLockException, 'Expected classified lock failure.');
        checkLock($failure->wouldBlock === ($stage === 'contention'), 'Wrong contention classification.');
        checkLock($failure->getMessage() === ($stage === 'contention' ? 'File lock would block.' : 'Unable to acquire file lock.'), 'Wrong lock diagnostic.');
        if ($stage === 'native-warning') {
            checkLock($failure->getPrevious()?->getPrevious() === $GLOBALS['warning'], 'Original native cause was lost.');
        }
        checkLock(!$consumed && file_get_contents($path) === 'original', 'Failed lock allowed mutation or input consumption.');
    } else {
        checkLock($failure === null && $consumed, 'Valid locking policy failed.');
        checkLock(file_get_contents($path) === ($operation === 'write' ? 'payload' : 'originalpayload'), 'Unexpected contents.');
    }
    echo "Lock policy verified.\n";
}

<?php

declare(strict_types=1);

namespace Componenta\Stdlib {
    // Exercise the same narrow-integer preflight used on a real 32-bit PHP.
    const PHP_INT_SIZE = 4;
}

namespace {
    use Componenta\Stdlib\Exception\FileWriteExceptionInterface;
    use Componenta\Stdlib\Exception\FileWriteLockException;
    use Componenta\Stdlib\FileWriteLock;
    use Componenta\Stdlib\FileWriteOptions;
    use Componenta\Stdlib\FileWriter;

    // Composer may itself need the deliberately disabled native function.
    spl_autoload_register(static function (string $class): void {
        $prefix = 'Componenta\\Stdlib\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        foreach ([dirname(__DIR__, 2) . '/src/', dirname(__DIR__, 2) . '/vendor/componenta/resource-stream-writer/src/'] as $source) {
            if (is_file($source . $relative)) {
                require $source . $relative;
                return;
            }
        }
    });

    function checkCapability(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new LogicException($message);
        }
    }

    [$script, $dir, $operation, $disabled, $scenario] = $argv;
    checkCapability(!function_exists($disabled), 'Native function was not disabled.');
    $path = $dir . DIRECTORY_SEPARATOR . 'data.bin';
    if ($scenario !== 'absent' && $scenario !== 'missing-directory') {
        file_put_contents($path, 'original');
    }
    if ($scenario === 'missing-directory') {
        $path = $dir . DIRECTORY_SEPARATOR . 'new' . DIRECTORY_SEPARATOR . 'data.bin';
    }
    $options = new FileWriteOptions(
        permissions: $scenario === 'explicit-permissions' ? 0600 : null,
        directoryPermissions: $scenario === 'missing-directory' ? 0700 : null,
    );
    $consumed = false;
    $producer = (static function () use (&$consumed): Generator {
        $consumed = true;
        yield 'payload';
    })();
    $failure = null;
    try {
        if (in_array($operation, ['write', 'append', 'appendWithRollback'], true)) {
            FileWriter::$operation($path, $producer,
                $scenario === 'unlocked' ? FileWriteLock::None : FileWriteLock::Exclusive, $options);
        } else {
            FileWriter::$operation($path, $producer, $options);
        }
    } catch (Throwable $error) {
        $failure = $error;
    }

    if (in_array($scenario, ['unlocked', 'native-mode'], true)) {
        checkCapability($failure === null && $consumed, 'Unused capability became required: ' . ($failure?->getMessage() ?? 'no input'));
        checkCapability(file_get_contents($path) === 'payload', 'Valid operation changed unexpected bytes.');
    } else {
        checkCapability($failure instanceof FileWriteExceptionInterface, 'Missing capability did not produce a file exception.');
        checkCapability(!$consumed, 'Missing capability allowed producer consumption.');
        if ($disabled === 'flock') {
            checkCapability($failure instanceof FileWriteLockException && !$failure->wouldBlock, 'Unavailable lock was misclassified.');
        } elseif ($disabled === 'ftruncate') {
            checkCapability($failure->getMessage() === 'File truncation is unavailable.', 'Wrong truncate diagnostic.');
        } else {
            checkCapability($failure->getMessage() === 'Required native write function is unavailable: ' . $disabled, 'Wrong capability diagnostic.');
        }
        if (in_array($scenario, ['absent', 'missing-directory'], true)) {
            checkCapability(!file_exists($path), 'Missing capability created the destination.');
            if ($scenario === 'missing-directory') {
                checkCapability(!is_dir(dirname($path)), 'Missing mkdir capability created a directory.');
            }
        } else {
            checkCapability(file_get_contents($path) === 'original', 'Missing capability changed the destination.');
        }
    }
    echo "Native capability verified.\n";
}

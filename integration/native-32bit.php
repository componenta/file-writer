<?php

declare(strict_types=1);

use Componenta\Stdlib\Exception\FileExceptionInterface;
use Componenta\Stdlib\Exception\FileWriteExceptionInterface;
use Componenta\Stdlib\Exception\ResourceStreamReadExceptionInterface;
use Componenta\Stdlib\Exception\StreamExceptionInterface;
use Componenta\Stdlib\FileReader;
use Componenta\Stdlib\FileReadLock;
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\ResourceStreamReader;
use Componenta\Stdlib\ResourceStreamReadMode;
use Componenta\Stdlib\StreamReadMode;
use Componenta\Stdlib\StreamIterator;
use Componenta\Stdlib\StreamReader;
use GuzzleHttp\Psr7\Utils;

require dirname(__DIR__) . '/vendor/autoload.php';

function check32(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

check32(PHP_INT_SIZE === 4, 'This check requires a native 32-bit PHP executable.');
printf("Native PHP %s, PHP_INT_SIZE=%d, machine=%s\n", PHP_VERSION, PHP_INT_SIZE, php_uname('m'));

$root = $argv[1];
foreach (['signed.bin', 'unsigned.bin'] as $name) {
    $path = $root . '/' . $name;
    clearstatcache(true, $path);
    $reported = stat($path);
    printf("%s: PHP stat size=%s\n", $name, var_export($reported === false ? false : $reported['size'], true));

    // On systems whose stat cannot describe a large file at all, an explicit
    // file exception is acceptable; successful calls must never return wrong bytes.
    try {
        check32(FileReader::readPrefix($path, 4) === 'HEAD', 'Wrong large-file prefix.');
        check32(FileReader::readRange($path, 32, 5) === 'RANGE', 'Large-file range was truncated by wrapped stat.');
        check32(FileReader::readRange($path, PHP_INT_MAX - 7, 4) === 'NEAR', 'Wrong representable large-file offset.');
        $chunks = FileReader::readChunks($path, 4, lock: FileReadLock::Shared);
        try {
            check32($chunks->current() === 'HEAD', 'Wrong first lazy chunk.');
        } finally {
            unset($chunks);
        }
    } catch (FileExceptionInterface $error) {
        check32($reported === false, 'Representable large-file prefix/range failed: ' . $error->getMessage());
    }

    try {
        FileReader::read($path, 64);
        throw new LogicException('A large file bypassed the complete-read limit.');
    } catch (FileExceptionInterface) {
        // Either the size is unavailable or the byte limit was enforced.
    }

    // An unrepresentable file end may cause an explicit positioning failure.
    // Returning bytes from a wrapped positive offset is never acceptable.
    try {
        check32(FileReader::readTail($path, 8) === 'REALTAIL', 'Wrong file tail returned successfully.');
    } catch (FileExceptionInterface) {
    }

    $consumed = false;
    $producer = (static function () use (&$consumed): Generator {
        $consumed = true;
        yield 'must not write';
    })();
    try {
        FileWriter::appendWithRollback($path, $producer);
        throw new LogicException('Rollback accepted an unrepresentable original length.');
    } catch (FileWriteExceptionInterface) {
        check32(!$consumed, 'Unsafe append advanced the producer.');
    }

    $native = fopen($path, 'rb');
    check32(is_resource($native), 'Cannot open sparse fixture.');
    try {
        check32(ResourceStreamReader::readRange($native, 32, 5) === 'RANGE', 'Wrong native range.');
        check32(ResourceStreamReader::readRange($native, PHP_INT_MAX - 7, 4) === 'NEAR', 'Wrong native range near PHP_INT_MAX.');
        try {
            check32(ResourceStreamReader::readTail($native, 8) === 'REALTAIL', 'Wrong native tail returned successfully.');
        } catch (ResourceStreamReadExceptionInterface) {
        }
        check32(ftell($native) === 0, 'Native reader failed to restore the initial position.');

        $psr = Utils::streamFor($native);
        try {
            check32(StreamReader::readRange($psr, 32, 5) === 'RANGE', 'PSR range depended on overflowing size metadata.');
            check32(StreamReader::readRange($psr, PHP_INT_MAX - 7, 4) === 'NEAR', 'PSR range failed at a representable large offset.');
            try {
                check32(StreamReader::readTail($psr, 8) === 'REALTAIL', 'Wrong PSR tail returned successfully.');
            } catch (StreamExceptionInterface) {
            }
            check32($psr->tell() === 0, 'PSR reader failed to restore the initial position.');

            // A representable key is valid even near PHP_INT_MAX; the next
            // unrepresentable key must not be published as a negative offset.
            $psr->seek(PHP_INT_MAX - 7);
            $iterator = new StreamIterator($psr, 4);
            $iterator->next();
            check32($iterator->valid() && $iterator->key() === PHP_INT_MAX - 7
                && $iterator->current() === 'NEAR', 'Wrong first iterator chunk near the integer boundary.');
            $iterator->next();
            check32($iterator->valid() && $iterator->key() === PHP_INT_MAX - 3
                && $iterator->current() === "\0\0\0\0", 'Wrong second iterator chunk near the integer boundary.');
            try {
                $iterator->next();
                throw new LogicException('An unrepresentable iterator offset was accepted.');
            } catch (RuntimeException) {
                check32(!$iterator->valid() && $iterator->current() === '', 'Iterator published stale bytes after overflow.');
            }

            // Sequential Consume does not capture an unrepresentable cursor.
            // These relative seeks are representable even when the absolute
            // position is outside PHP's integer range.
            check32(fseek($native, -8, SEEK_END) === 0, 'Cannot position native cursor near the true end.');
            check32(ResourceStreamReader::readPrefix($native, 8, ResourceStreamReadMode::Consume) === 'REALTAIL',
                'Native consume incorrectly depended on an absolute cursor.');
            $psr->seek(-8, SEEK_END);
            check32(StreamReader::readPrefix($psr, 8, StreamReadMode::Consume) === 'REALTAIL',
                'PSR consume incorrectly depended on an absolute cursor.');

        } finally {
            $psr->detach();
        }
    } finally {
        fclose($native);
    }
}

$small = tempnam($root, 'small-');
check32(is_string($small), 'Cannot create small rollback fixture.');
try {
    file_put_contents($small, "a\0b");
    check32(FileReader::readTail($small, 2) === "\0b", 'Small tail changed.');
    $failure = new LogicException('producer');
    try {
        FileWriter::appendWithRollback($small, (static function () use ($failure): Generator {
            yield "\xffpartial";
            throw $failure;
        })());
        throw new LogicException('Producer failure was swallowed.');
    } catch (LogicException $actual) {
        check32($actual === $failure, 'Original producer error was not retained.');
    }
    check32(file_get_contents($small) === "a\0b", 'Small rollback changed content.');
    FileWriter::appendWithRollback($small, 'complete');
    check32(file_get_contents($small) === "a\0bcomplete", 'Small successful append changed content.');
} finally {
    unlink($small);
}
echo "Native 32-bit sparse file and rollback contracts verified.\n";

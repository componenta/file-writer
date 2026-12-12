<?php

declare(strict_types=1);

use Componenta\Stdlib\FileReader;
use Componenta\Stdlib\FileReadLock;
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\FileWriteLock;
use Componenta\Stdlib\Exception\FileWriteLockException;
use Componenta\Stdlib\ResourceStreamWriter;
use Componenta\Stdlib\ResourceStreamReader;
use Componenta\Stdlib\StreamReadMode;
use Componenta\Stdlib\StreamReader;
use Componenta\Stdlib\StreamWriter;
use GuzzleHttp\Psr7\Utils;

require dirname(__DIR__) . '/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$directory = sys_get_temp_dir() . '/componenta-writer-integration-' . bin2hex(random_bytes(12));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create fixture directory.');
}
$path = $directory . '/data.bin';
try {
    FileWriter::create($path, "a\0b");
    check(FileReader::read($path, lock: FileReadLock::Shared) === "a\0b", 'Shared-lock read after exclusive creation failed.');
    $reader = FileReader::readChunks($path, chunkSize: 1, lock: FileReadLock::Shared);
    try {
        check($reader->current() === 'a', 'Lazy reader did not acquire the file.');
        try {
            FileWriter::write($path, 'wrong', FileWriteLock::ExclusiveNonBlocking);
            throw new RuntimeException('Writer unexpectedly acquired a lock while reader was active.');
        } catch (FileWriteLockException $error) {
            check($error->wouldBlock, 'Expected genuine lock contention.');
        }
    } finally {
        unset($reader);
    }
    FileWriter::write($path, ['new', "\0data"]);
    check(FileReader::read($path) === "new\0data", 'Complete replacement mismatch.');
    FileWriter::writeAtomic($path, ['atomic', ' replacement']);
    check(FileReader::read($path) === 'atomic replacement', 'Atomic replacement mismatch.');

    // Exercise the current native and PSR-7 write paths across request
    // boundaries, and read back the exact binary data with both reader APIs.
    $payload = str_repeat("\0\xffabc", 25000);
    $chunks = [
        substr($payload, 0, 65535),
        '',
        substr($payload, 65535, 1),
        substr($payload, 65536),
    ];
    FileWriter::writeAtomic($path, $chunks, new \Componenta\Stdlib\FileWriteOptions(maxBytes: strlen($payload)));
    check(FileReader::read($path, lock: FileReadLock::Shared) === $payload, 'Binary file writer/reader mismatch.');

    // A lazy reader of the destination must see the previous complete file
    // until the producer finishes. Its shared lock must be released before
    // publication on platforms that restrict renaming open files.
    // Use a byte-wise transformation that does not depend on chunk boundaries.
    $transformed = (static function () use ($path): Generator {
        foreach (FileReader::readChunks($path, chunkSize: 4093, lock: FileReadLock::Shared) as $chunk) {
            yield strtr($chunk, 'abc', 'ABC');
        }
    })();
    FileWriter::writeAtomic($path, $transformed);
    check(FileReader::read($path) === strtr($payload, 'abc', 'ABC'), 'Lazy same-file atomic transformation mismatch.');
    FileWriter::write($path, 'after transformation', FileWriteLock::ExclusiveNonBlocking);
    check(FileReader::read($path) === 'after transformation', 'Reader lock remained held after publication.');

    if (PHP_OS_FAMILY !== 'Windows') {
        FileWriter::writeAtomic($path, "ab\0cdefghijk");
        $originalPrefix = FileReader::readAdaptivePrefix(
            $path,
            3,
            8,
            static function (string $probe) use ($path): bool {
                check($probe === "ab\0", 'The probe must contain the initial bytes of the old file.');
                FileWriter::writeAtomic($path, 'replacement');

                return true;
            },
            FileReadLock::Shared,
        );
        check($originalPrefix === "ab\0cdefg", 'Adaptive reading must finish on the original file after publication.');
        check(FileReader::read($path) === 'replacement', 'A new reader must see the atomically published bytes.');
        echo "Adaptive reader retained the original file across FileWriter::writeAtomic().\n";
    } else {
        echo "Adaptive replacement case skipped on Windows because replacing an open file is not generally supported.\n";
    }

    $binaryStream = Utils::streamFor();
    try {
        StreamWriter::writeChunks($binaryStream, $chunks, strlen($payload));
        $binaryPosition = $binaryStream->tell();
        check(StreamReader::read($binaryStream) === $payload, 'Binary PSR-7 writer/reader mismatch.');
        check($binaryStream->tell() === $binaryPosition, 'Binary PSR-7 reader changed the caller position.');
    } finally {
        $binaryStream->close();
    }


    $native = fopen('php://temp', 'w+b');
    if ($native === false) {
        throw new RuntimeException('Cannot create stream fixture.');
    }
    $stream = null;
    try {
        ResourceStreamWriter::writeChunks($native, $chunks, strlen($payload));
        $nativePosition = ftell($native);
        check(ResourceStreamReader::read($native, strlen($payload)) === $payload, 'Binary native stream writer/reader mismatch.');
        check(ftell($native) === $nativePosition, 'Native reader changed the caller position.');
        check(ResourceStreamReader::readRange($native, 65535, 3) === substr($payload, 65535, 3), 'Native reader range mismatch.');
        rewind($native);
        $nativeChunks = ResourceStreamReader::readChunks($native, 4093, mode: StreamReadMode::Consume);
        check($nativeChunks->current() === substr($payload, 0, 4093), 'Native reader first chunk mismatch.');
        unset($nativeChunks);
        check(ftell($native) === 4093, 'Native consume mode read beyond the delivered chunk.');
        rewind($native);
        ftruncate($native, 0);
        ResourceStreamWriter::writeChunks($native, ['first', "\0"]);
        $stream = Utils::streamFor($native);
        $stream->seek(0, SEEK_END);
        StreamWriter::write($stream, 'last');
        $position = $stream->tell();
        check(StreamReader::read($stream) === "first\0last", 'PSR-7/native writer interoperability mismatch.');
        check($stream->tell() === $position, 'Reader did not restore the caller position.');
    } finally {
        if ($stream !== null) {
            $stream->close();
        } elseif (is_resource($native)) {
            fclose($native);
        }
    }

    foreach ([
        \Componenta\Stdlib\Exception\FileExceptionInterface::class,
        \Componenta\Stdlib\Exception\FileWriteExceptionInterface::class,
        \Componenta\Stdlib\Exception\StreamExceptionInterface::class,
        \Componenta\Stdlib\Exception\StreamWriteExceptionInterface::class,
        \Componenta\Stdlib\Exception\ResourceStreamWriteExceptionInterface::class,
        \Componenta\Stdlib\Exception\ResourceStreamReadExceptionInterface::class,
    ] as $contract) {
        check(interface_exists($contract), 'Missing expected exception contract: ' . $contract);
    }
    echo "Reader/writer co-installation and resource/lock contracts verified.\n";
} finally {
    if (is_file($path)) {
        unlink($path);
    }
    rmdir($directory);
}

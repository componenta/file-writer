<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriteOptions;
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\ResourceStreamWriter;
use Componenta\Stdlib\StreamWriter;
use GuzzleHttp\Psr7\Utils;

require dirname(__DIR__) . '/vendor/autoload.php';

const CHUNK_BYTES = 65536;
const CHUNK_COUNT = 512;
const TOTAL_BYTES = CHUNK_BYTES * CHUNK_COUNT;

function checkStreaming(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return Generator<int, string> */
function binaryChunks(): Generator
{
    for ($index = 0; $index < CHUNK_COUNT; ++$index) {
        // Distinct binary chunks also detect reordering or duplication.
        yield str_repeat(pack('N', $index), intdiv(CHUNK_BYTES, 4));
    }
}

function temporaryStream(): mixed
{
    $stream = fopen('php://temp/maxmemory:262144', 'w+b');
    if ($stream === false) {
        throw new RuntimeException('Unable to create a temporary stream.');
    }
    return $stream;
}

function verifyStream(mixed $stream, string $expected): void
{
    checkStreaming(is_resource($stream), 'Writer closed the caller-owned stream.');
    checkStreaming(ftell($stream) === TOTAL_BYTES, 'Incorrect resulting stream position.');
    checkStreaming(rewind($stream), 'Unable to rewind the temporary stream.');
    $digest = hash_init('sha256');
    checkStreaming(hash_update_stream($digest, $stream) === TOTAL_BYTES, 'Incorrect stream length.');
    checkStreaming(hash_final($digest) === $expected, 'Binary stream contents differ.');
}

// The input is twice the process's configured memory limit. An accidental
// collection of all chunks into one string or array must fail this check.
checkStreaming(ini_get('memory_limit') === '16M', 'Run with -d memory_limit=16M.');
$digest = hash_init('sha256');
foreach (binaryChunks() as $chunk) {
    hash_update($digest, $chunk);
}
unset($chunk);
$expected = hash_final($digest);

$native = temporaryStream();
try {
    ResourceStreamWriter::writeChunks($native, binaryChunks(), TOTAL_BYTES);
    verifyStream($native, $expected);
} finally {
    fclose($native);
}

$native = temporaryStream();
$psr = null;
try {
    $psr = Utils::streamFor($native);
    StreamWriter::writeChunks($psr, binaryChunks(), TOTAL_BYTES);
    checkStreaming($psr->tell() === TOTAL_BYTES && $psr->isWritable(), 'PSR-7 ownership or position changed.');
    verifyStream($native, $expected);
} finally {
    if ($psr !== null) {
        $psr->close();
    } elseif (is_resource($native)) {
        fclose($native);
    }
}

$directory = sys_get_temp_dir() . '/componenta-streaming-integration-' . bin2hex(random_bytes(12));
checkStreaming(mkdir($directory, 0700), 'Unable to create the fixture directory.');
$path = $directory . DIRECTORY_SEPARATOR . 'data.bin';
try {
    FileWriter::create($path, 'previous');
    FileWriter::writeAtomic($path, binaryChunks(), new FileWriteOptions(maxBytes: TOTAL_BYTES));
    checkStreaming(filesize($path) === TOTAL_BYTES, 'Incorrect published file size.');
    checkStreaming(hash_file('sha256', $path) === $expected, 'Binary file contents differ.');
} finally {
    if (is_file($path)) {
        unlink($path);
    }
    rmdir($directory);
}

printf(
    "All three writers streamed %d bytes each under memory_limit=%s; peak PHP memory: %d bytes.\n",
    TOTAL_BYTES,
    ini_get('memory_limit'),
    memory_get_peak_usage(true),
);

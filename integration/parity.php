<?php

declare(strict_types=1);

use Componenta\Stdlib\FileReader;
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\ResourceStreamReader;
use Componenta\Stdlib\ResourceStreamWriter;
use Componenta\Stdlib\StreamReader;
use Componenta\Stdlib\StreamWriter;
use Componenta\Stdlib\ResourceStreamReadMode;
use Componenta\Stdlib\StreamReadMode;
use GuzzleHttp\Psr7\Utils;

require dirname(__DIR__) . '/vendor/autoload.php';

function assertParity(mixed $actual, mixed $expected, string $message): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($message);
    }
}

$path = tempnam(sys_get_temp_dir(), 'componenta-reader-parity-');
if ($path === false) {
    throw new RuntimeException('Unable to create parity fixture.');
}

try {
    $pattern = implode('', array_map(chr(...), range(0, 255)));
    foreach ([0, 1, 8191, 8192, 8193, 65535, 65536, 65537, 131101] as $size) {
        $payload = substr(str_repeat($pattern, intdiv($size, 256) + 1), 0, $size);
        $parts = $payload === '' ? [''] : str_split($payload, 4093);
        FileWriter::writeAtomic($path, $parts);
        $native = fopen('php://temp', 'w+b');
        if ($native === false) {
            throw new RuntimeException('Unable to open native fixture.');
        }
        $psr = Utils::streamFor();
        try {
            ResourceStreamWriter::writeChunks($native, $parts, $size);
            StreamWriter::writeChunks($psr, $parts, $size);
            $position = min(3, $size);
            fseek($native, $position);
            $psr->seek($position);
            assertParity(FileReader::read($path, $size), $payload, 'Complete file read: ' . $size);
            assertParity(ResourceStreamReader::read($native, $size), $payload, 'Complete native read: ' . $size);
            assertParity(StreamReader::read($psr, $size), $payload, 'Complete PSR read: ' . $size);
            foreach ([0, 1, 8192, 65536] as $length) {
                $prefix = substr($payload, 0, $length);
                $tail = $length === 0 ? '' : substr($payload, -$length);
                assertParity(FileReader::readPrefix($path, $length), $prefix, 'File prefix');
                assertParity(ResourceStreamReader::readPrefix($native, $length), $prefix, 'Native prefix');
                assertParity(StreamReader::readPrefix($psr, $length), $prefix, 'PSR prefix');
                assertParity(FileReader::readTail($path, $length), $tail, 'File tail');
                assertParity(ResourceStreamReader::readTail($native, $length), $tail, 'Native tail');
                assertParity(StreamReader::readTail($psr, $length), $tail, 'PSR tail');
                foreach ([0, min(8191, $size), $size, $size + 1] as $offset) {
                    $range = substr($payload, $offset, $length);
                    assertParity(FileReader::readRange($path, $offset, $length), $range, 'File range');
                    assertParity(ResourceStreamReader::readRange($native, $offset, $length), $range, 'Native range');
                    assertParity(StreamReader::readRange($psr, $offset, $length), $range, 'PSR range');
                }
            }
            foreach ([1, 7, 8191, 8192, 8193, 65536] as $chunkSize) {
                if ($chunkSize === 1 && $size > 8193) {
                    continue;
                }
                $chunks = $payload === '' ? [] : str_split($payload, $chunkSize);
                assertParity(iterator_to_array(FileReader::readChunks($path, $chunkSize, $size)), $chunks, 'File chunks');
                assertParity(iterator_to_array(ResourceStreamReader::readChunks($native, $chunkSize, $size)), $chunks, 'Native chunks');
                assertParity(iterator_to_array(ResourceStreamReader::readChunks($native, $chunkSize, $size, readAhead: true)), $chunks, 'Native read-ahead');
                assertParity(iterator_to_array(StreamReader::readChunks($psr, $chunkSize, $size)), $chunks, 'PSR chunks');
            }

            $split = explode("\n", $payload);
            $last = array_pop($split);
            $lines = array_map(static fn (string $part): string => $part . "\n", $split);
            if ($last !== '') {
                $lines[] = $last;
            }
            assertParity(iterator_to_array(FileReader::readLines($path, maxBytes: $size)), $lines, 'File lines');
            assertParity(iterator_to_array(ResourceStreamReader::readLines($native, maxBytes: $size)), $lines, 'Native lines');
            assertParity(iterator_to_array(StreamReader::readLines($psr, maxBytes: $size)), $lines, 'PSR lines');
            assertParity(ftell($native), $position, 'Native position not restored');
            assertParity($psr->tell(), $position, 'PSR position not restored');
            assertParity(ResourceStreamReader::read($native, mode: ResourceStreamReadMode::Consume), substr($payload, $position), 'Native consume mode');
            assertParity(StreamReader::read($psr, mode: StreamReadMode::Consume), substr($payload, $position), 'PSR consume mode');
        } finally {
            fclose($native);
            $psr->close();
        }
    }
    echo "Cross-package read/write parity verified.\n";
} finally {
    unlink($path);
}

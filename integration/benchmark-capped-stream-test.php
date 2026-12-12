<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Utils;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/benchmark-capped-stream.php';

function checkCappedStream(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$payload = str_repeat("abc\0\xff", 300);
foreach ([1, 31, 1024] as $capacity) {
    $inner = Utils::streamFor('');
    try {
        $stream = new BenchmarkCappedStream($inner, $capacity);
        checkCappedStream($stream->isWritable() && $stream->isReadable() && $stream->isSeekable(), 'Unexpected transport capabilities.');
        $position = 0;
        while ($position < strlen($payload)) {
            $remaining = substr($payload, $position);
            $accepted = $stream->write($remaining);
            checkCappedStream($accepted === min($capacity, strlen($remaining)), 'Transport did not enforce capacity.');
            $position += $accepted;
            checkCappedStream($stream->tell() === $position && $inner->tell() === $position, 'Incorrect transport cursor.');
        }
        checkCappedStream($stream->getSize() === strlen($payload), 'Incorrect transport size.');
        $stream->rewind();
        checkCappedStream($stream->getContents() === $payload, 'Incorrect transported bytes.');
        checkCappedStream($inner->isWritable(), 'Fixture closed the underlying stream.');
        foreach ([0, -1] as $invalid) {
            $rejected = false;
            try {
                new BenchmarkCappedStream($inner, $invalid);
            } catch (InvalidArgumentException) {
                $rejected = true;
            }
            checkCappedStream($rejected, 'Invalid capacity accepted.');
        }
    } finally {
        $inner->close();
    }
}

// Read and write capacities are independent. Verify byte positions as well
// as accepted counts so the benchmark cannot silently hash a different input.
foreach ([1, 31, 1024] as $capacity) {
    $inner = Utils::streamFor($payload);
    try {
        $stream = new BenchmarkCappedStream($inner, PHP_INT_MAX, readCapacity: $capacity);
        $position = 0;
        $actual = '';
        while (!$stream->eof()) {
            $bytes = $stream->read(4096);
            $expected = substr($payload, $position, min(4096, $capacity));
            checkCappedStream($bytes === $expected, 'Incorrect capped read bytes.');
            if ($bytes === '') {
                checkCappedStream($stream->eof(), 'Unexpected stalled fixture read.');
                break;
            }
            $position += strlen($bytes);
            $actual .= $bytes;
            checkCappedStream($stream->tell() === $position && $inner->tell() === $position, 'Incorrect capped read cursor.');
        }
        checkCappedStream($actual === $payload, 'Capped read lost or repeated bytes.');
        $stream->rewind();
        checkCappedStream($stream->read(1) === $payload[0], 'Read exceeded requested length.');
        $stream->rewind();
        checkCappedStream($stream->write($payload) === strlen($payload), 'Read cap incorrectly limits writes.');

        foreach ([0, -1] as $invalid) {
            $rejected = false;
            try {
                new BenchmarkCappedStream($inner, PHP_INT_MAX, readCapacity: $invalid);
            } catch (InvalidArgumentException) {
                $rejected = true;
            }
            checkCappedStream($rejected, 'Invalid read capacity accepted.');
        }
    } finally {
        $inner->close();
    }
}

echo "Concrete PSR benchmark transport verified.\n";

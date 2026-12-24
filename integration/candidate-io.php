<?php

declare(strict_types=1);

use Componenta\Lock\LockMode;
use Componenta\Stdlib\FileHasher;
use Componenta\Stdlib\FileLock;
use Componenta\Stdlib\FileReader;
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\Hasher;
use Componenta\Stdlib\ResourceStreamReader;
use Componenta\Stdlib\ResourceStreamWriter;
use Componenta\Stdlib\StreamIterator;
use Componenta\Stdlib\StreamReader;
use Componenta\Stdlib\StreamWriter;
use GuzzleHttp\Psr7\Utils;
use Random\Engine\Mt19937;
use Random\Randomizer;

require dirname(__DIR__) . '/vendor/autoload.php';

// Record the resolved source commits rather than merely the requested branch names.
foreach (['file-reader', 'resource-stream-reader', 'stream-reader', 'file-writer',
    'resource-stream-writer', 'stream-writer', 'file-hasher', 'hasher', 'stream-iterator',
    'file-lock', 'clock'] as $name) {
    $package = 'componenta/' . $name;
    printf("%s %s %s\n", $package,
        \Composer\InstalledVersions::getPrettyVersion($package) ?? '(unknown version)',
        \Composer\InstalledVersions::getReference($package) ?? '(root checkout)');
}


function same(mixed $actual, mixed $expected, string $context): void
{
    if ($actual !== $expected) {
        throw new RuntimeException('Candidate parity failed: ' . $context);
    }
}

$random = new Randomizer(new Mt19937(0x5EED));
$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'componenta-candidate-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create candidate integration directory.');
}
$path = $directory . DIRECTORY_SEPARATOR . 'payload.bin';
$lockPath = $directory . DIRECTORY_SEPARATOR . 'publication.lock';
$cases = 0;
try {
    $sizes = [0, 1, 2, 8191, 8192, 8193, 65535, 65536, 65537];
    for ($i = 0; $i < 40; ++$i) {
        $sizes[] = $random->getInt(0, 80000);
    }
    foreach ($sizes as $size) {
        $bytes = $size === 0 ? '' : $random->getBytes($size);
        $parts = [''];
        for ($offset = 0; $offset < $size;) {
            $part = substr($bytes, $offset, $random->getInt(1, 5000));
            $parts[] = $part;
            $offset += strlen($part);
            if ($random->getInt(0, 3) === 0) {
                $parts[] = '';
            }
        }
        // Atomic publication is coordinated via a stable, separate file.
        $guard = FileLock::acquire($lockPath, LockMode::Exclusive);
        try {
            same($guard->isHeld(), true, 'stable lock ownership');
            FileWriter::writeAtomic($path, $parts);
        } finally {
            $guard->release();
        }
        same($guard->isHeld(), false, 'stable lock release');
        $native = fopen('php://temp', 'w+b');
        if ($native === false) {
            throw new RuntimeException('Unable to allocate native fixture.');
        }
        $psr = Utils::streamFor();
        try {
            ResourceStreamWriter::writeChunks($native, $parts, $size);
            StreamWriter::writeChunks($psr, $parts, $size);
            $offset = $random->getInt(0, $size + 1);
            $length = $random->getInt(0, 100000);
            $chunkSize = $random->getInt(1, 5000);
            $position = $random->getInt(0, $size);
            fseek($native, $position);
            $psr->seek($position);
            same(FileReader::read($path, $size), $bytes, 'file complete read');
            same(ResourceStreamReader::read($native, $size), $bytes, 'native complete read');
            same(StreamReader::read($psr, $size), $bytes, 'PSR complete read');
            $expected = substr($bytes, $offset, $length);
            same(FileReader::readRange($path, $offset, $length), $expected, 'file range');
            same(ResourceStreamReader::readRange($native, $offset, $length), $expected, 'native range');
            same(StreamReader::readRange($psr, $offset, $length), $expected, 'PSR range');
            $chunks = $bytes === '' ? [] : str_split($bytes, $chunkSize);
            same(iterator_to_array(FileReader::readChunks($path, $chunkSize, $size)), $chunks, 'file chunks');
            same(iterator_to_array(ResourceStreamReader::readChunks($native, $chunkSize, $size, readAhead: true)), $chunks, 'native chunks');
            same(iterator_to_array(StreamReader::readChunks($psr, $chunkSize, $size)), $chunks, 'PSR chunks');

            $probe = $random->getInt(1, 20);
            $selected = $probe + $random->getInt(1, 20);
            $budget = $selected + 1;
            $decision = static fn (string $prefix): int|bool => strlen($prefix) === $probe ? $selected : false;
            $expected = substr($bytes, 0, $selected);
            same(FileReader::readAdaptivePrefix($path, $probe, $budget, $decision), $expected, 'file adaptive prefix');
            same(StreamReader::readAdaptivePrefix($psr, $probe, $budget, $decision), $expected, 'PSR adaptive prefix');
            same(ftell($native), $position, 'native cursor restoration');
            same($psr->tell(), $position, 'PSR cursor restoration');

            foreach (['sha256', 'sha512', 'xxh3'] as $algorithm) {
                $digest = hash($algorithm, $bytes);
                same((new FileHasher($algorithm))->hashFile($path)->hex, $digest, 'file hash ' . $algorithm);
                same((new Hasher($algorithm))->hash($psr)->hex, $digest, 'PSR hash ' . $algorithm);
                same($psr->tell(), 0, 'hasher rewind');
            }
            $iterator = new StreamIterator($psr, $chunkSize);
            $actual = '';
            $at = 0;
            foreach ($iterator as $key => $chunk) {
                same($key, $at, 'iterator offset');
                $actual .= $chunk;
                $at += strlen($chunk);
            }
            same($actual, $bytes, 'iterator data');
            ++$cases;
        } finally {
            fclose($native);
            $psr->close();
        }
    }
    // A real write-only borrowed stream cannot be treated as hashable,
    // even when its underlying file is empty.
    $writeOnly = fopen($path, 'wb');
    if ($writeOnly === false) {
        throw new RuntimeException('Cannot open write-only integration fixture.');
    }
    $borrowed = Utils::streamFor($writeOnly);
    try {
        same($borrowed->isReadable(), false, 'write-only fixture readability');
        try {
            (new Hasher())->hash($borrowed);
            throw new LogicException('Unreadable stream accepted for hashing.');
        } catch (RuntimeException $error) {
            same($error->getMessage(), 'Stream is not readable.', 'unreadable hash error');
        }
        same($borrowed->isWritable(), true, 'hasher preserved write-only resource ownership');
        same($borrowed->tell(), 0, 'unreadable hash preserved cursor');
    } finally {
        $borrowed->close();
    }

    printf("Verified %d deterministic binary candidate cases across file, native and PSR IO, hashes, locks and iteration.\n", $cases);
} finally {
    foreach ([$path, $lockPath] as $entry) {
        if (is_file($entry)) {
            unlink($entry);
        }
    }
    rmdir($directory);
}

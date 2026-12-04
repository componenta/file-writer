<?php

declare(strict_types=1);

use Componenta\Stdlib\Exception\FileWriteDestinationExistsException;
use Componenta\Stdlib\Exception\FileWriteLimitException;
use Componenta\Stdlib\Exception\ResourceStreamReadSizeLimitException;
use Componenta\Stdlib\Exception\ResourceStreamWriteLimitException;
use Componenta\Stdlib\Exception\StreamSizeLimitException;
use Componenta\Stdlib\Exception\StreamWriteLimitException;
use Componenta\Stdlib\FileHasher;
use Componenta\Stdlib\FileLock;
use Componenta\Stdlib\FileLockSet;
use Componenta\Stdlib\FileReader;
use Componenta\Stdlib\FileWriteOptions;
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\Hasher;
use Componenta\Stdlib\LockMode;
use Componenta\Stdlib\ResourceStreamReader;
use Componenta\Stdlib\ResourceStreamReadMode;
use Componenta\Stdlib\ResourceStreamWriter;
use Componenta\Stdlib\StreamIterator;
use Componenta\Stdlib\StreamReader;
use Componenta\Stdlib\StreamReadMode;
use Componenta\Stdlib\StreamWriter;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Random\Engine\Mt19937;
use Random\Randomizer;

require dirname(__DIR__) . '/vendor/autoload.php';

// Independent string/cursor oracle, not one library used as another's oracle.
// Fail even if PHP assertions are compiled out. Record the seed and dependencies.
const AUDIT_SEED = 0x71a025;
$random = new Randomizer(new Mt19937(AUDIT_SEED));
$checks = 0;
$steps = 0;

function same(mixed $actual, mixed $expected, string $where): void
{
    ++$GLOBALS['checks'];
    if ($actual !== $expected) {
        throw new RuntimeException("Independent model mismatch ($where, step {$GLOBALS['steps']}, seed " . AUDIT_SEED . ').');
    }
}

function rejects(string $class, callable $call, string $where): void
{
    try {
        $call();
    } catch (Throwable $failure) {
        same($failure instanceof $class, true, $where . ': ' . get_class($failure));
        return;
    }
    throw new RuntimeException('Expected exception: ' . $class . ' (' . $where . ')');
}

function bytes(Randomizer $random, int $size): string
{
    return $size === 0 ? '' : $random->getBytes($size);
}

/** Model an overwrite at a representable position without truncating the suffix. */
function overwrite(string $old, int $position, string $new): string
{
    return substr($old, 0, $position) . $new . substr($old, $position + strlen($new));
}

function nativeContents($handle, int $position): string
{
    same(ftell($handle), $position, 'native resulting position');
    same(fseek($handle, 0), 0, 'native inspection rewind');
    $content = stream_get_contents($handle);
    if (!is_string($content)) {
        throw new RuntimeException('Cannot inspect native fixture.');
    }
    same(fseek($handle, $position), 0, 'native inspection restore');
    return $content;
}

function linesOf(string $content): array
{
    $parts = explode("\n", $content);
    $last = array_pop($parts);
    $lines = array_map(static fn (string $line): string => $line . "\n", $parts);
    if ($last !== '') {
        $lines[] = $last;
    }
    return $lines;
}

printf("Independent model seed=%d; PHP=%s; integerBytes=%d\n", AUDIT_SEED, PHP_VERSION, PHP_INT_SIZE);
foreach (['file-reader', 'file-writer', 'file-lock', 'file-hasher', 'hasher', 'stream-iterator',
    'stream-reader', 'stream-writer', 'resource-stream-reader', 'resource-stream-writer'] as $name) {
    printf("componenta/%s %s\n", $name, \Composer\InstalledVersions::getReference('componenta/' . $name) ?? 'root checkout');
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'componenta-model-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Cannot create independent model directory.');
}
$path = $directory . DIRECTORY_SEPARATOR . 'data.bin';
$lockA = $directory . DIRECTORY_SEPARATOR . 'a.lock';
$lockB = $directory . DIRECTORY_SEPARATOR . 'b.lock';

try {
    foreach ([0, 1, 7, 8191, 8192, 8193, 65535, 65536, 65537, 131077] as $initialSize) {
        $model = bytes($random, $initialSize);
        $native = fopen('php://temp', 'w+b');
        if (!is_resource($native)) {
            throw new RuntimeException('Cannot open native fixture.');
        }
        $inner = Utils::streamFor($model);
        $readIndex = 0;
        $writeIndex = 0;
        $readSchedule = [1, 7, 63, 1024, 17, 8191, 65536];
        $writeSchedule = [17, 1, 256, 4093, 65536, 3];
        $psr = FnStream::decorate($inner, [
            'read' => static function (int $length) use ($inner, &$readIndex, $readSchedule): string {
                $bound = $readSchedule[$readIndex++ % count($readSchedule)];
                return $inner->read(min($length, $bound));
            },
            'write' => static function (string $content) use ($inner, &$writeIndex, $writeSchedule): int {
                $bound = $writeSchedule[$writeIndex++ % count($writeSchedule)];
                return $inner->write(substr($content, 0, $bound));
            },
        ]);
        try {
            same(fwrite($native, $model), strlen($model), 'initial native fixture');
            for ($i = 0; $i < 60; ++$i) {
                ++$steps;
                $size = strlen($model);
                $position = $random->getInt(0, $size);
                same(fseek($native, $position), 0, 'native initial seek');
                $psr->seek($position);
                $mode = $i % 3 === 0 ? ResourceStreamReadMode::Auto : ResourceStreamReadMode::Consume;
                $psrMode = $mode === ResourceStreamReadMode::Auto ? StreamReadMode::Auto : StreamReadMode::Consume;
                $start = $mode === ResourceStreamReadMode::Auto ? 0 : $position;
                $resultPosition = $position;
                switch ($i % 10) {
                    case 0:
                        $new = bytes($random, $random->getInt(0, 3000));
                        ResourceStreamWriter::write($native, $new);
                        StreamWriter::write($psr, $new);
                        $model = overwrite($model, $position, $new);
                        $resultPosition += strlen($new);
                        break;
                    case 1:
                        $a = bytes($random, $random->getInt(0, 200));
                        $b = bytes($random, $random->getInt(1, 200));
                        $limit = strlen($a) + strlen($b) - 1;
                        rejects(ResourceStreamWriteLimitException::class, static fn () =>
                            ResourceStreamWriter::writeChunks($native, ['', $a, $b], $limit), 'native whole-chunk rejection');
                        rejects(StreamWriteLimitException::class, static fn () =>
                            StreamWriter::writeChunks($psr, ['', $a, $b], $limit), 'PSR whole-chunk rejection');
                        $model = overwrite($model, $position, $a);
                        $resultPosition += strlen($a);
                        break;
                    case 2:
                        $parts = ['', bytes($random, 13), '', bytes($random, 97)];
                        $joined = implode('', $parts);
                        ResourceStreamWriter::writeChunks($native, $parts, strlen($joined));
                        StreamWriter::writeChunks($psr, $parts, strlen($joined));
                        $model = overwrite($model, $position, $joined);
                        $resultPosition += strlen($joined);
                        break;
                    case 3:
                        $length = $random->getInt(0, 100000);
                        $expected = substr($model, $start, $length);
                        same(ResourceStreamReader::readPrefix($native, $length, $mode), $expected, 'native prefix');
                        same(StreamReader::readPrefix($psr, $length, $psrMode), $expected, 'PSR short-read prefix');
                        $resultPosition = $mode === ResourceStreamReadMode::Consume ? $position + strlen($expected) : $position;
                        break;
                    case 4:
                        $available = $size - $start;
                        $limit = max(0, $available - 1);
                        if ($available === 0) {
                            same(ResourceStreamReader::read($native, 0, $mode), '', 'native exact empty limit');
                            same(StreamReader::read($psr, 0, $psrMode), '', 'PSR exact empty limit');
                        } else {
                            rejects(ResourceStreamReadSizeLimitException::class, static fn () =>
                                ResourceStreamReader::read($native, $limit, $mode), 'native one-byte overflow');
                            rejects(StreamSizeLimitException::class, static fn () =>
                                StreamReader::read($psr, $limit, $psrMode), 'PSR one-byte overflow');
                        }
                        $resultPosition = $mode === ResourceStreamReadMode::Consume ? $size : $position;
                        break;
                    case 5:
                        $offset = $random->getInt(0, $size);
                        $length = $random->getInt(0, 70000);
                        $expected = substr($model, $offset, $length);
                        same(ResourceStreamReader::readRange($native, $offset, $length, $mode), $expected, 'native absolute range');
                        same(StreamReader::readRange($psr, $offset, $length, $psrMode), $expected, 'PSR absolute range');
                        $resultPosition = $mode === ResourceStreamReadMode::Consume ? $offset + strlen($expected) : $position;
                        break;
                    case 6:
                        $length = $random->getInt(0, 70000);
                        $expected = $length === 0 ? '' : substr($model, -$length);
                        same(ResourceStreamReader::readTail($native, $length, $mode), $expected, 'native tail');
                        same(StreamReader::readTail($psr, $length, $psrMode), $expected, 'PSR tail');
                        $resultPosition = $mode === ResourceStreamReadMode::Consume ? $size : $position;
                        break;
                    case 7:
                        $chunkSize = [1, 7, 127, 8191, 8192, 8193, 65536][$random->getInt(0, 6)];
                        $remaining = substr($model, $start);
                        $expected = $remaining === '' ? [] : str_split($remaining, $chunkSize);
                        same(iterator_to_array(ResourceStreamReader::readChunks($native, $chunkSize, strlen($remaining), $mode, readAhead: true)), $expected, 'native chunk boundaries');
                        same(iterator_to_array(StreamReader::readChunks($psr, $chunkSize, strlen($remaining), $psrMode)), $expected, 'PSR coalesced short-read boundaries');
                        $resultPosition = $mode === ResourceStreamReadMode::Consume ? $size : $position;
                        break;
                    case 8:
                        $remaining = substr($model, $start);
                        $expected = linesOf($remaining);
                        same(iterator_to_array(ResourceStreamReader::readLines($native, strlen($remaining), mode: $mode)), $expected, 'native binary LF lines');
                        same(iterator_to_array(StreamReader::readLines($psr, strlen($remaining), mode: $psrMode)), $expected, 'PSR binary LF lines');
                        $resultPosition = $mode === ResourceStreamReadMode::Consume ? $size : $position;
                        break;
                    case 9:
                        $algorithm = $i % 2 === 0 ? 'sha512' : 'xxh3';
                        same((new Hasher($algorithm))->hash($psr), hash($algorithm, $model), 'PSR short-read hash');
                        same($psr->tell(), 0, 'hasher success rewind');
                        $iterator = new StreamIterator($psr, 257);
                        $at = 0;
                        foreach ($iterator as $offset => $chunk) {
                            same($offset, $at, 'iterator absolute offset');
                            same($chunk, substr($model, $at, strlen($chunk)), 'iterator exact bytes');
                            same($iterator->current(), $chunk, 'iterator current idempotence');
                            $at += strlen($chunk);
                        }
                        same($at, strlen($model), 'iterator full extent');
                        // Only the PSR fixture was consumed here.
                        $psr->seek($position);
                        break;
                }
                same($psr->tell(), $resultPosition, 'PSR resulting cursor');
                $psr->rewind();
                same($psr->getContents(), $model, 'PSR complete state');
                $psr->seek($resultPosition);
                same(nativeContents($native, $resultPosition), $model, 'native complete state');
            }
        } finally {
            $psr->close();
            fclose($native);
        }

        // A separate stable lock protects publication; actual file bytes,
        // not FileReader, are the writer oracle.
        $set = FileLockSet::acquire([$lockB, $lockA, $lockB], LockMode::Exclusive);
        try {
            same(FileLock::tryAcquire($lockA, LockMode::Exclusive), null, 'set owns first lock');
            same(FileLock::tryAcquire($lockB, LockMode::Exclusive), null, 'set owns second lock');
            FileWriter::writeAtomic($path, $model, new FileWriteOptions(maxBytes: strlen($model)));
            same(file_get_contents($path), $model, 'initial atomic publication');
            for ($i = 0; $i < 16; ++$i) {
                ++$steps;
                $addition = bytes($random, $random->getInt(1, 400));
                if ($i % 4 === 0) {
                    FileWriter::append($path, ['', $addition]);
                    $model .= $addition;
                } elseif ($i % 4 === 1) {
                    $cause = new LogicException('independent producer fault');
                    try {
                        FileWriter::appendWithRollback($path, (static function () use ($addition, $cause): Generator {
                            yield $addition;
                            throw $cause;
                        })());
                        throw new RuntimeException('Producer failure swallowed.');
                    } catch (LogicException $actual) {
                        same($actual, $cause, 'exact producer exception');
                    }
                } elseif ($i % 4 === 2) {
                    rejects(FileWriteLimitException::class, static fn () =>
                        FileWriter::writeAtomic($path, [$addition, 'x'], new FileWriteOptions(maxBytes: strlen($addition))), 'atomic limit rollback');
                } else {
                    FileWriter::write($path, $addition);
                    $model = $addition;
                }
                same(file_get_contents($path), $model, 'actual file state');
                same(FileReader::read($path, strlen($model)), $model, 'file complete read');
                same(FileReader::readTail($path, 37), substr($model, -37), 'file tail');
                same(FileReader::readRange($path, 9, 41), substr($model, 9, 41), 'file absolute range');
                same(iterator_to_array(FileReader::readLines($path)), linesOf($model), 'file LF lines');
                same((new FileHasher())->hashFile($path), hash('sha256', $model), 'file digest');
                same(glob($directory . DIRECTORY_SEPARATOR . '.componenta-write-*'), [], 'no orphan temporary files');
            }
            rejects(FileWriteDestinationExistsException::class, static fn () => FileWriter::create($path, 'wrong'), 'exclusive create');
            same(file_get_contents($path), $model, 'exclusive conflict preserves content');
        } finally {
            $set->release();
        }
        $again = FileLockSet::tryAcquire([$lockA, $lockB], LockMode::Exclusive);
        same($again instanceof FileLockSet, true, 'set released both descriptors');
        $again?->release();
    }
    printf("Independent model verified %d operation steps and %d exact checks.\n", $steps, $checks);
} finally {
    foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $entry) {
        unlink($entry->getPathname());
    }
    rmdir($directory);
}

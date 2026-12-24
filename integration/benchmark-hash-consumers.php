<?php

declare(strict_types=1);

use Componenta\Stdlib\FileHasher;
use Componenta\Stdlib\Hasher;
use Componenta\Stdlib\StreamHashOperations;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;

require __DIR__ . '/benchmark-statistics.php';
require __DIR__ . '/benchmark-fixtures.php';

function checkHashBench(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function hashWorker(string $variant, string $opcache, string $directory): array
{
    $root = dirname(__DIR__);
    require $root . '/vendor/autoload.php';
    require __DIR__ . '/benchmark-capped-stream.php';

    $prefix = 'Componenta\\Stdlib\\';
    $sourcePrefix = match ($variant) {
        'baseline' => '.baseline-',
        'previous' => '.previous-',
        'candidate' => '.integration-',
        default => throw new InvalidArgumentException('Unknown hash variant.'),
    };
    $roots = [$root . '/' . $sourcePrefix . 'hasher/src', $root . '/' . $sourcePrefix . 'file-hasher/src'];
    foreach ($roots as $path) {
        checkHashBench(is_dir($path), 'Missing hash source checkout: ' . $path);
    }
    spl_autoload_register(static function (string $class) use ($prefix, $roots): void {
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        $matches = array_values(array_filter(array_map(static fn (string $dir): string => $dir . '/' . $relative, $roots), is_file(...)));
        checkHashBench(count($matches) === 1, 'Expected exactly one selected hash source for ' . $class);
        require $matches[0];
    }, prepend: true);
    foreach ([
        Hasher::class => $roots[0] . '/Hasher.php',
        FileHasher::class => $roots[1] . '/FileHasher.php',
    ] + ($variant !== 'baseline' ? [StreamHashOperations::class => $roots[0] . '/StreamHashOperations.php'] : []) as $class => $path) {
        checkHashBench((new ReflectionClass($class))->getFileName() === realpath($path), 'Wrong loaded hash source for ' . $class);
    }
    checkHashBench(extension_loaded('Zend OPcache') && (string) ini_get('opcache.enable_cli') === $opcache, 'Wrong OPcache setting.');

    $large = implode('', benchmarkLines());
    $small = substr($large, 0, 64);
    $block = substr($large, 0, 4096);
    $psrEmpty = Utils::streamFor('');
    $psrSmall = Utils::streamFor($small);
    $psrLarge = Utils::streamFor($large);
    $partialInner = Utils::streamFor($block);
    $partial = FnStream::decorate($partialInner, [
        'read' => static fn (int $length): string => $partialInner->read(min($length, 31)),
    ]);
    $concretePartial = new BenchmarkCappedStream($partialInner, PHP_INT_MAX, readCapacity: 31);
    $smallFile = benchmarkTempFile($directory, 'hash-small-');
    $largeFile = benchmarkTempFile($directory, 'hash-large-');
    try {
        checkHashBench(file_put_contents($smallFile, $small) === strlen($small), 'Cannot write small hash fixture.');
        checkHashBench(file_put_contents($largeFile, $large) === strlen($large), 'Cannot write large hash fixture.');
        $hasher = new Hasher();
        $fileHasher = new FileHasher();
        checkHashBench(in_array('xxh3', hash_algos(), true), 'XXH3 is required for the fast-hash control.');
        $fastHasher = new Hasher('xxh3');
        $fastFileHasher = new FileHasher('xxh3');
        // Expected digests are computed from the independent byte fixture.
        // Compare the hexadecimal representation after timing the operation.
        $cases = [
            'hash-string-64' => [static fn () => $hasher->hash($small), hash('sha256', $small), 20000, null],
            'hash-psr-64' => [static fn () => $hasher->hash($psrSmall), hash('sha256', $small), 10000, $psrSmall],
            'hash-psr-128k' => [static fn () => $hasher->hash($psrLarge), hash('sha256', $large), 200, $psrLarge],
            'hash-psr-4k-cap31' => [static fn () => $hasher->hash($partial), hash('sha256', $block), 300, $partialInner],
            'hash-file-64' => [static fn () => $fileHasher->hashFile($smallFile), hash('sha256', $small), 1000, null],
            'hash-file-128k' => [static fn () => $fileHasher->hashFile($largeFile), hash('sha256', $large), 200, null],
            'hash-psr-empty' => [static fn () => $hasher->hash($psrEmpty), hash('sha256', ''), 10000, $psrEmpty],
            'hash-psr-concrete-4k-cap31' => [static fn () => $hasher->hash($concretePartial), hash('sha256', $block), 300, $partialInner],
            'hash-xxh3-string-64' => [static fn () => $fastHasher->hash($small), hash('xxh3', $small), 20000, null],
            'hash-xxh3-psr-64' => [static fn () => $fastHasher->hash($psrSmall), hash('xxh3', $small), 10000, $psrSmall],
            'hash-xxh3-psr-128k' => [static fn () => $fastHasher->hash($psrLarge), hash('xxh3', $large), 1500, $psrLarge],
            'hash-xxh3-concrete-4k-cap31' => [static fn () => $fastHasher->hash($concretePartial), hash('xxh3', $block), 500, $partialInner],
            'hash-xxh3-file-64' => [static fn () => $fastFileHasher->hashFile($smallFile), hash('xxh3', $small), 1000, null],
            'hash-xxh3-file-128k' => [static fn () => $fastFileHasher->hashFile($largeFile), hash('xxh3', $large), 500, null],
        ];
        $results = [];
        foreach ($cases as $name => [$operation, $expected, $iterations, $stream]) {
            if ($stream !== null) {
                $stream->seek($stream === $psrEmpty ? 0 : 1);
            }
            checkHashBench((string) $operation() === $expected, 'Incorrect preflight hash: ' . $name);
            if ($stream !== null) {
                checkHashBench($stream->tell() === 0 && $stream->isReadable(), 'Incorrect preflight stream state: ' . $name);
            }
            for ($i = 0; $i < min(100, $iterations); ++$i) {
                $operation();
            }
            $start = hrtime(true);
            for ($i = 0; $i < $iterations; ++$i) {
                $actual = $operation();
            }
            $results[$name] = (hrtime(true) - $start) / $iterations;
            checkHashBench((string) $actual === $expected, 'Incorrect measured hash: ' . $name);
            if ($stream !== null) {
                checkHashBench($stream->tell() === 0 && $stream->isReadable(), 'Incorrect measured stream state: ' . $name);
            }
        }
        checkHashBench(file_get_contents($smallFile) === $small && file_get_contents($largeFile) === $large, 'Hashing changed file contents.');
        return $results;
    } finally {
        $psrEmpty->close();
        $psrSmall->close();
        $psrLarge->close();
        $partial->close();
        unlink($smallFile);
        unlink($largeFile);
    }
}

if (($argv[1] ?? '') === '--worker') {
    echo json_encode(hashWorker($argv[2], $argv[3], $argv[4]), JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
}

$opcache = $argv[1] ?? '0';
checkHashBench(in_array($opcache, ['0', '1'], true), 'Expected OPcache mode 0 or 1.');
$directory = $argv[2] ?? sys_get_temp_dir();
checkHashBench(is_dir($directory) && is_writable($directory), 'Hash benchmark directory unavailable.');
// Six balanced rounds; each variant occupies each position twice.
$orders = benchmarkOrders();
$samples = ['baseline' => [], 'previous' => [], 'candidate' => []];
$scenarioNames = null;
foreach ($orders as $order) {
    foreach ($order as $variant) {
        $process = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=' . $opcache, '-d', 'opcache.jit=0',
            '-d', 'opcache.jit_buffer_size=0', __FILE__, '--worker', $variant, $opcache, $directory],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        checkHashBench(is_resource($process), 'Cannot start hash benchmark worker.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        checkHashBench(proc_close($process) === 0, 'Hash worker failed: ' . $error . $output);
        $times = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        checkHashBench(is_array($times) && $times !== [], 'Missing hash benchmark measurements.');
        $scenarioNames ??= array_keys($times);
        checkHashBench(array_keys($times) === $scenarioNames, 'Hash benchmark scenario list differs.');
        foreach ($times as $name => $time) {
            $samples[$variant][$name][] = $time;
        }
    }
}
foreach ($samples['baseline'] as $name => $before) {
    $metadata = [
        'scenario' => $name, 'php' => PHP_VERSION, 'opcache' => (int) $opcache,
        'roundOrders' => $orders,
    ];
    $after = $samples['candidate'][$name] ?? [];
    echo 'BENCH_HASH ', json_encode($metadata + benchmarkComparison($before, $after), JSON_THROW_ON_ERROR), PHP_EOL;
    echo 'BENCH_HASH_STEP ', json_encode($metadata + benchmarkComparison($samples['previous'][$name] ?? [], $after), JSON_THROW_ON_ERROR), PHP_EOL;
}

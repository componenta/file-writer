<?php

declare(strict_types=1);

use Componenta\Stdlib\FileReader;
use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\ResourceStreamReader;
use Componenta\Stdlib\ResourceStreamWriter;
use Componenta\Stdlib\StreamReader;
use Componenta\Stdlib\StreamReadMode;
use Componenta\Stdlib\StreamWriter;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;

require __DIR__ . '/benchmark-statistics.php';
require __DIR__ . '/benchmark-fixtures.php';

function ensure(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function worker(string $variant, string $opcache, string $scope, string $directory): array
{
    $root = dirname(__DIR__);
    require $root . '/vendor/autoload.php';
    require __DIR__ . '/benchmark-capped-stream.php';
    $prefix = 'Componenta\\Stdlib\\';
    $packages = ['resource-stream-reader', 'resource-stream-writer', 'stream-reader', 'stream-writer', 'file-reader'];
    $roots = array_map(static function (string $package) use ($root, $variant): string {
        $sourcePrefix = match (true) {
            $variant === 'baseline' => '.baseline-',
            $variant === 'previous' && in_array($package, ['resource-stream-writer', 'stream-writer'], true) => '.previous-',
            default => '.integration-',
        };
        return $root . '/' . $sourcePrefix . $package . '/src';
    }, $packages);
    $roots[] = $root . match ($variant) {
        'baseline' => '/.baseline-file-writer/src',
        default => '/src',
    };
    foreach ($roots as $path) {
        ensure(is_dir($path), 'Missing exact source checkout: ' . $path);
    }
    spl_autoload_register(static function (string $class) use ($prefix, $roots): void {
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        $matches = array_values(array_filter(array_map(static fn (string $dir): string => $dir . '/' . $relative, $roots), is_file(...)));
        ensure(count($matches) === 1, 'Expected exactly one selected source for ' . $class);
        require $matches[0];
    }, prepend: true);

    foreach ([
        ResourceStreamReader::class => $roots[0] . '/ResourceStreamReader.php',
        ResourceStreamWriter::class => $roots[1] . '/ResourceStreamWriter.php',
        StreamReader::class => $roots[2] . '/StreamReader.php',
        StreamWriter::class => $roots[3] . '/StreamWriter.php',
        FileReader::class => $roots[4] . '/FileReader.php',
        FileWriter::class => $roots[5] . '/FileWriter.php',
        StreamReadMode::class => ($variant === 'baseline' ? $roots[2] : $roots[0]) . '/StreamReadMode.php',
    ] as $class => $source) {
        ensure((new ReflectionClass($class))->getFileName() === realpath($source), 'Wrong loaded source for ' . $class);
    }
    ensure(extension_loaded('Zend OPcache') && (string) ini_get('opcache.enable_cli') === $opcache, 'Wrong OPcache setting');
    $nativeMode = $variant === 'baseline'
        ? \Componenta\Stdlib\ResourceStreamReadMode::Consume : StreamReadMode::Consume;
    $lines = benchmarkLines();
    $payload = implode('', $lines);
    $small = substr($payload, 0, 64);
    $chunks = str_split($payload, 4096);
    $native = fopen('php://memory', 'w+b');
    $nativeOut = fopen('php://memory', 'w+b');
    $psr = Utils::streamFor($payload);
    $psrOutHandle = fopen('php://memory', 'w+b');
    $shortHandle = fopen('php://memory', 'w+b');
    $shortLargeHandle = fopen('php://memory', 'w+b');
    ensure(is_resource($psrOutHandle) && is_resource($shortHandle) && is_resource($shortLargeHandle), 'Cannot create PSR output fixtures');
    $psrOut = Utils::streamFor($psrOutHandle);
    $shortInner = Utils::streamFor($shortHandle);
    $short = FnStream::decorate($shortInner, [
        'write' => static fn (string $bytes): int => $shortInner->write(substr($bytes, 0, 31)),
    ]);
    $shortOne = FnStream::decorate($shortInner, [
        'write' => static fn (string $bytes): int => $shortInner->write(substr($bytes, 0, 1)),
    ]);
    $shortWide = FnStream::decorate($shortInner, [
        'write' => static fn (string $bytes): int => $shortInner->write(substr($bytes, 0, 1024)),
    ]);
    $shortLargeInner = Utils::streamFor($shortLargeHandle);
    $shortLarge = FnStream::decorate($shortLargeInner, [
        'write' => static fn (string $bytes): int => $shortLargeInner->write(substr($bytes, 0, 1024)),
    ]);
    $shortLargeNarrow = FnStream::decorate($shortLargeInner, [
        'write' => static fn (string $bytes): int => $shortLargeInner->write(substr($bytes, 0, 31)),
    ]);
    // A concrete PSR implementation provides a control without FnStream's
    // closure-based dispatch; both fixtures use the same underlying sink.
    $concreteOne = new BenchmarkCappedStream($shortInner, 1);
    $concreteNarrow = new BenchmarkCappedStream($shortInner, 31);
    $concreteWide = new BenchmarkCappedStream($shortInner, 1024);
    $concreteLargeNarrow = new BenchmarkCappedStream($shortLargeInner, 31);
    $concreteLargeWide = new BenchmarkCappedStream($shortLargeInner, 1024);
    $file = benchmarkTempFile($directory, 'io-bench-in-');
    $out = benchmarkTempFile($directory, 'io-bench-out-');
    ensure(is_resource($native) && is_resource($nativeOut) && is_string($file) && is_string($out), 'Cannot create local benchmark fixtures');
    try {
        ensure(fwrite($native, $payload) === strlen($payload), 'Cannot prepare native input');
        ensure(file_put_contents($file, $payload) === strlen($payload), 'Cannot prepare file input');
        fseek($native, 7);
        $psr->seek(7);
        $cases = [
            'native-prefix-64-auto' => [static fn () => ResourceStreamReader::readPrefix($native, 64), $small, 20000],
            'psr-prefix-64-auto' => [static fn () => StreamReader::readPrefix($psr, 64), $small, 20000],
            'native-prefix-64-consume' => [static function () use ($native, $nativeMode): string {
                rewind($native);
                return ResourceStreamReader::readPrefix($native, 64, $nativeMode);
            }, $small, 20000],
            'psr-prefix-64-consume' => [static function () use ($psr): string {
                $psr->rewind();
                return StreamReader::readPrefix($psr, 64, StreamReadMode::Consume);
            }, $small, 20000],
            'native-read-128k' => [static fn () => ResourceStreamReader::read($native), $payload, 1500],
            'psr-read-128k' => [static fn () => StreamReader::read($psr), $payload, 1500],
            'native-chunks-4k' => [static fn () => iterator_to_array(ResourceStreamReader::readChunks($native, 4096, readAhead: true)), $chunks, 500],
            'psr-chunks-4k' => [static fn () => iterator_to_array(StreamReader::readChunks($psr, 4096)), $chunks, 500],
            'native-lines' => [static fn () => iterator_to_array(ResourceStreamReader::readLines($native)), $lines, 150],
            'psr-lines' => [static fn () => iterator_to_array(StreamReader::readLines($psr)), $lines, 150],
            'native-tail-64' => [static fn () => ResourceStreamReader::readTail($native, 64), substr($payload, -64), 10000],
            'psr-tail-64' => [static fn () => StreamReader::readTail($psr, 64), substr($payload, -64), 10000],
            'file-prefix-64' => [static fn () => FileReader::readPrefix($file, 64), $small, 4000],
            'file-tail-64' => [static fn () => FileReader::readTail($file, 64), substr($payload, -64), 4000],
            'native-write-64' => [static function () use ($nativeOut, $small): int {
                rewind($nativeOut);
                ResourceStreamWriter::write($nativeOut, $small);
                return ftell($nativeOut);
            }, 64, 20000],
            'psr-write-64' => [static function () use ($psrOut, $small): int {
                $psrOut->rewind();
                StreamWriter::write($psrOut, $small);
                return $psrOut->tell();
            }, 64, 20000],
            'native-write-128k' => [static function () use ($nativeOut, $payload): int {
                rewind($nativeOut);
                ResourceStreamWriter::write($nativeOut, $payload);
                return ftell($nativeOut);
            }, strlen($payload), 1500],
            'psr-write-128k' => [static function () use ($psrOut, $payload): int {
                $psrOut->rewind();
                StreamWriter::write($psrOut, $payload);
                return $psrOut->tell();
            }, strlen($payload), 1500],
            'native-write-chunks-64' => [static function () use ($nativeOut, $small): int {
                rewind($nativeOut);
                ResourceStreamWriter::writeChunks($nativeOut, [$small], 64);
                return ftell($nativeOut);
            }, 64, 20000],
            'psr-write-chunks-64' => [static function () use ($psrOut, $small): int {
                $psrOut->rewind();
                StreamWriter::writeChunks($psrOut, [$small], 64);
                return $psrOut->tell();
            }, 64, 20000],
            'native-write-chunks' => [static function () use ($nativeOut, $chunks, $payload): int {
                rewind($nativeOut);
                ResourceStreamWriter::writeChunks($nativeOut, $chunks, strlen($payload));
                return ftell($nativeOut);
            }, strlen($payload), 500],
            'psr-write-chunks' => [static function () use ($psrOut, $chunks, $payload): int {
                $psrOut->rewind();
                StreamWriter::writeChunks($psrOut, $chunks, strlen($payload));
                return $psrOut->tell();
            }, strlen($payload), 500],
            'native-write-chunks-unlimited' => [static function () use ($nativeOut, $chunks, $payload): int {
                rewind($nativeOut);
                ResourceStreamWriter::writeChunks($nativeOut, $chunks);
                return ftell($nativeOut);
            }, strlen($payload), 500],
            'psr-write-chunks-unlimited' => [static function () use ($psrOut, $chunks, $payload): int {
                $psrOut->rewind();
                StreamWriter::writeChunks($psrOut, $chunks);
                return $psrOut->tell();
            }, strlen($payload), 500],
            'psr-short-write-4k' => [static function () use ($shortInner, $short, $chunks): int {
                $shortInner->rewind();
                StreamWriter::write($short, $chunks[0]);
                return $shortInner->tell();
            }, 4096, 500],
            'psr-short-write-4k-1' => [static function () use ($shortInner, $shortOne, $chunks): int {
                $shortInner->rewind();
                StreamWriter::write($shortOne, $chunks[0]);
                return $shortInner->tell();
            }, 4096, 50],
            'psr-short-write-4k-1024' => [static function () use ($shortInner, $shortWide, $chunks): int {
                $shortInner->rewind();
                StreamWriter::write($shortWide, $chunks[0]);
                return $shortInner->tell();
            }, 4096, 2000],
            'psr-short-write-128k-1024' => [static function () use ($shortLargeInner, $shortLarge, $payload): int {
                $shortLargeInner->rewind();
                StreamWriter::write($shortLarge, $payload);
                return $shortLargeInner->tell();
            }, strlen($payload), 300],
            'psr-short-write-chunks-31' => [static function () use ($shortLargeInner, $shortLargeNarrow, $chunks, $payload): int {
                $shortLargeInner->rewind();
                StreamWriter::writeChunks($shortLargeNarrow, $chunks, strlen($payload));
                return $shortLargeInner->tell();
            }, strlen($payload), 50],
            'psr-short-write-chunks-31-unlimited' => [static function () use ($shortLargeInner, $shortLargeNarrow, $chunks, $payload): int {
                $shortLargeInner->rewind();
                StreamWriter::writeChunks($shortLargeNarrow, $chunks);
                return $shortLargeInner->tell();
            }, strlen($payload), 50],
            'psr-short-write-chunks-1024' => [static function () use ($shortLargeInner, $shortLarge, $chunks, $payload): int {
                $shortLargeInner->rewind();
                StreamWriter::writeChunks($shortLarge, $chunks, strlen($payload));
                return $shortLargeInner->tell();
            }, strlen($payload), 300],
            'psr-short-write-chunks-1024-unlimited' => [static function () use ($shortLargeInner, $shortLarge, $chunks, $payload): int {
                $shortLargeInner->rewind();
                StreamWriter::writeChunks($shortLarge, $chunks);
                return $shortLargeInner->tell();
            }, strlen($payload), 300],
            'psr-concrete-short-write-4k-1' => [static function () use ($concreteOne, $chunks): int {
                $concreteOne->rewind();
                StreamWriter::write($concreteOne, $chunks[0]);
                return $concreteOne->tell();
            }, 4096, 50],
            'psr-concrete-short-write-4k-31' => [static function () use ($concreteNarrow, $chunks): int {
                $concreteNarrow->rewind();
                StreamWriter::write($concreteNarrow, $chunks[0]);
                return $concreteNarrow->tell();
            }, 4096, 500],
            'psr-concrete-short-write-4k-1024' => [static function () use ($concreteWide, $chunks): int {
                $concreteWide->rewind();
                StreamWriter::write($concreteWide, $chunks[0]);
                return $concreteWide->tell();
            }, 4096, 2000],
            'psr-concrete-short-write-128k-1024' => [static function () use ($concreteLargeWide, $payload): int {
                $concreteLargeWide->rewind();
                StreamWriter::write($concreteLargeWide, $payload);
                return $concreteLargeWide->tell();
            }, strlen($payload), 300],
            'psr-concrete-short-write-chunks-31' => [static function () use ($concreteLargeNarrow, $chunks, $payload): int {
                $concreteLargeNarrow->rewind();
                StreamWriter::writeChunks($concreteLargeNarrow, $chunks, strlen($payload));
                return $concreteLargeNarrow->tell();
            }, strlen($payload), 50],
            'psr-concrete-short-write-chunks-1024' => [static function () use ($concreteLargeWide, $chunks, $payload): int {
                $concreteLargeWide->rewind();
                StreamWriter::writeChunks($concreteLargeWide, $chunks, strlen($payload));
                return $concreteLargeWide->tell();
            }, strlen($payload), 300],
            'file-write-64' => [static function () use ($out, $small): int {
                FileWriter::write($out, $small);
                return 64;
            }, 64, 1000],
            'file-write-4k' => [static function () use ($out, $chunks): int {
                FileWriter::write($out, $chunks[0]);
                return 4096;
            }, 4096, 300],
            'file-atomic-write-64' => [static function () use ($out, $small): int {
                FileWriter::writeAtomic($out, $small);
                return 64;
            }, 64, 300],
        ];

        $cases = benchmarkSelectCases($cases, $scope);
        $times = [];
        foreach ($cases as $name => [$operation, $expected, $iterations]) {
            $nativeBefore = ftell($native);
            $psrBefore = $psr->tell();
            ensure(is_int($nativeBefore), 'Cannot determine native input position: ' . $name);
            // Each consuming prefix case rewinds only its own input first.
            $nativeAfter = $name === 'native-prefix-64-consume' ? strlen($small) : $nativeBefore;
            $psrAfter = $name === 'psr-prefix-64-consume' ? strlen($small) : $psrBefore;
            $target = match (true) {
                str_starts_with($name, 'native-write') => $nativeOut,
                str_starts_with($name, 'psr-write') => $psrOutHandle,
                str_starts_with($name, 'psr-short-write-4k'),
                str_starts_with($name, 'psr-concrete-short-write-4k') => $shortHandle,
                $name === 'psr-short-write-128k-1024',
                str_starts_with($name, 'psr-short-write-chunks-'),
                $name === 'psr-concrete-short-write-128k-1024',
                str_starts_with($name, 'psr-concrete-short-write-chunks-') => $shortLargeHandle,
                str_starts_with($name, 'file-write-'),
                str_starts_with($name, 'file-atomic-write-') => $out,
                default => null,
            };
            $expectedOutput = match (true) {
                str_ends_with($name, 'write-64'),
                str_ends_with($name, 'write-chunks-64') => $small,
                str_starts_with($name, 'psr-short-write-4k'),
                str_starts_with($name, 'psr-concrete-short-write-4k'),
                $name === 'file-write-4k' => $chunks[0],
                default => $payload,
            };
            if (str_contains($name, 'write-')) {
                ensure($target !== null, 'Missing write verification target: ' . $name);
                ensure(strlen($expectedOutput) === $expected, 'Incorrect expected output length: ' . $name);
            }
            if ($target !== null) {
                benchmarkSeedOutput($target, $expectedOutput);
            }
            ensure($operation() === $expected, 'Incorrect preflight result: ' . $name);
            ensure(ftell($native) === $nativeAfter, 'Unexpected native preflight cursor: ' . $name);
            ensure($psr->tell() === $psrAfter, 'Unexpected PSR preflight cursor: ' . $name);
            if ($target !== null) {
                benchmarkVerifyOutput($target, $expectedOutput, $name . ' preflight');
            }
            for ($i = 0; $i < min(100, $iterations); ++$i) {
                $operation();
            }
            if ($target !== null) {
                benchmarkSeedOutput($target, $expectedOutput);
            }
            $start = hrtime(true);
            for ($i = 0; $i < $iterations; ++$i) {
                $actual = $operation();
            }
            $times[$name] = (hrtime(true) - $start) / $iterations;
            ensure($actual === $expected, 'Incorrect measured result: ' . $name);
            ensure(ftell($native) === $nativeAfter, 'Unexpected native measured cursor: ' . $name);
            ensure($psr->tell() === $psrAfter, 'Unexpected PSR measured cursor: ' . $name);
            if ($target !== null) {
                benchmarkVerifyOutput($target, $expectedOutput, $name . ' measured');
            }
        }
        return $times;
    } finally {
        fclose($native);
        fclose($nativeOut);
        $psr->close();
        $psrOut->close();
        $shortInner->close();
        $shortLargeInner->close();
        unlink($file);
        unlink($out);
    }
}

if (($argv[1] ?? '') === '--worker') {
    ensure(in_array($argv[2] ?? '', ['baseline', 'previous', 'candidate'], true), 'Invalid worker variant');
    echo json_encode(worker($argv[2], $argv[3], $argv[4], $argv[5]), JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
}

$opcache = $argv[1] ?? '0';
ensure(in_array($opcache, ['0', '1'], true), 'Expected OPcache mode 0 or 1');
$scope = $argv[2] ?? 'all';
ensure(in_array($scope, ['all', 'file-writes'], true), 'Invalid benchmark scope');
$directory = $argv[3] ?? sys_get_temp_dir();
ensure(is_dir($directory) && is_writable($directory), 'Benchmark directory unavailable');
$record = $scope === 'file-writes' ? 'BENCH_FILE' : 'BENCH';
$samples = ['baseline' => [], 'previous' => [], 'candidate' => []];
$orders = benchmarkOrders();
$scenarioNames = null;
foreach ($orders as $order) {
    foreach ($order as $variant) {
        $process = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=' . $opcache, '-d', 'opcache.jit=0',
            '-d', 'opcache.jit_buffer_size=0', __FILE__, '--worker', $variant, $opcache, $scope, $directory],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        ensure(is_resource($process), 'Cannot start benchmark worker');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        ensure(proc_close($process) === 0, 'Worker failed: ' . $error . $output);
        $times = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        ensure(is_array($times) && $times !== [], 'Missing worker measurements');
        $scenarioNames ??= array_keys($times);
        ensure(array_keys($times) === $scenarioNames, 'Worker scenario list differs');
        foreach ($times as $name => $time) {
            $samples[$variant][$name][] = $time;
        }
    }
}

foreach ($samples['baseline'] as $name => $before) {
    $after = $samples['candidate'][$name] ?? [];
    $metadata = [
        'scenario' => $name, 'php' => PHP_VERSION, 'opcache' => (int) $opcache,
        'roundOrders' => $orders, 'scope' => $scope,
    ];
    // Keep BENCH and its existing fields for original-source comparisons.
    echo $record . ' ', json_encode($metadata + benchmarkComparison($before, $after), JSON_THROW_ON_ERROR), PHP_EOL;
    // The previous variant differs only in the two coordinated writer sources.
    echo $record . '_STEP ', json_encode(
        $metadata + benchmarkComparison($samples['previous'][$name] ?? [], $after),
        JSON_THROW_ON_ERROR,
    ), PHP_EOL;
}

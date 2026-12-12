<?php

declare(strict_types=1);

require __DIR__ . '/benchmark-fixtures.php';

function checkFixture(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function rejectIncorrectOutput(mixed $target, string $expected): void
{
    try {
        benchmarkVerifyOutput($target, $expected, 'fixture-test');
    } catch (RuntimeException $error) {
        checkFixture($error->getMessage() === 'Incorrect written bytes: fixture-test', 'Unexpected fixture failure.');
        return;
    }
    throw new RuntimeException('Incorrect bytes passed verification.');
}

$lines = benchmarkLines();
$payload = implode('', $lines);
checkFixture(count($lines) === 2048 && count(array_unique($lines)) === 2048, 'Expected distinct lines.');
checkFixture(strlen($payload) === 131072, 'Unexpected payload size.');
foreach ($lines as $line) {
    checkFixture(strlen($line) === 64 && substr_count($line, "\n") === 1 && str_ends_with($line, "\n") && str_contains($line, "\0"), 'Incorrect binary line.');
}
$chunks = str_split($payload, 4096);
checkFixture(count($chunks) === 32 && count(array_unique($chunks)) === 32, 'Expected distinct chunks.');
$handle = fopen('php://memory', 'w+b');
$file = tempnam(sys_get_temp_dir(), 'io-fixture-');
checkFixture(is_resource($handle) && is_string($file), 'Cannot create fixtures.');
try {
    foreach ([$handle, $file] as $target) {
        $write = static function (string $bytes) use ($target): void {
            if (is_string($target)) {
                checkFixture(file_put_contents($target, $bytes) === strlen($bytes), 'File write failed.');
            } else {
                checkFixture(rewind($target) && ftruncate($target, 0) && fwrite($target, $bytes) === strlen($bytes), 'Stream write failed.');
            }
        };
        foreach ([$payload, substr($payload, 0, 64), "\0\xff", ''] as $expected) {
            $write($expected);
            benchmarkVerifyOutput($target, $expected, 'fixture-test');
            benchmarkSeedOutput($target, $expected);
            $seed = benchmarkReadOutput($target);
            checkFixture(strlen($seed) === strlen($expected), 'Seed must preserve length.');
            if ($expected !== '') {
                checkFixture(($seed ^ $expected) === str_repeat("\xff", strlen($expected)), 'Seed must alter every byte.');
                rejectIncorrectOutput($target, $expected);
            }
            $write($expected);
            benchmarkVerifyOutput($target, $expected, 'fixture-test');
            $write($expected . 'x');
            rejectIncorrectOutput($target, $expected);
        }
        $write($chunks[1] . $chunks[0] . implode('', array_slice($chunks, 2)));
        rejectIncorrectOutput($target, $payload);
        $write(substr($payload, 0, -1));
        rejectIncorrectOutput($target, $payload);
    }
} finally {
    fclose($handle);
    unlink($file);
}
$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'io-bench-location-' . bin2hex(random_bytes(8));
checkFixture(mkdir($directory, 0700), 'Cannot create benchmark directory.');
try {
    $fixture = benchmarkTempFile($directory, 'io-test-');
    try {
        checkFixture(realpath(dirname($fixture)) === realpath($directory), 'Wrong fixture directory.');
        checkFixture(is_file($fixture), 'Expected a real fixture.');
    } finally {
        unlink($fixture);
    }
    $rejected = false;
    try {
        benchmarkTempFile($directory . DIRECTORY_SEPARATOR . 'missing', 'io-test-');
    } catch (RuntimeException) {
        $rejected = true;
    }
    checkFixture($rejected, 'Missing directory must not fall back.');
} finally {
    rmdir($directory);
}
$cases = ['native-write-64' => [1], 'file-prefix-64' => [2], 'file-write-64' => [3], 'file-write-4k' => [4], 'file-atomic-write-64' => [5]];
checkFixture(benchmarkSelectCases($cases, 'all') === $cases, 'Full scope must retain all workloads.');
checkFixture(benchmarkSelectCases($cases, 'file-writes') === array_slice($cases, 2, null, true), 'Wrong file-write scope.');
$rejected = false;
try {
    benchmarkSelectCases($cases, 'invalid');
} catch (InvalidArgumentException) {
    $rejected = true;
}
checkFixture($rejected, 'Invalid scope must fail.');
echo "Benchmark fixture checks passed.\n";

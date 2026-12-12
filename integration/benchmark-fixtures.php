<?php

declare(strict_types=1);

/** @return list<string> */
function benchmarkLines(): array
{
    $lines = [];
    for ($i = 0; $i < 2048; ++$i) {
        // 64 binary-safe bytes including one LF. Every line is distinct.
        $lines[] = sprintf('%04x', $i) . str_repeat("a\0b", 19) . "ab\n";
    }
    return $lines;
}

/** @param resource|string $target */
function benchmarkSeedOutput(mixed $target, string $expected): void
{
    // Same size, but every byte differs. A no-op or seek-only writer cannot
    // pass verification just because a previous iteration wrote the payload.
    $seed = $expected ^ str_repeat("\xff", strlen($expected));
    $length = strlen($seed);
    if (is_string($target)) {
        $ok = file_put_contents($target, $seed) === $length;
    } else {
        $ok = rewind($target) && ftruncate($target, 0) && fwrite($target, $seed) === $length;
    }
    if (!$ok || benchmarkReadOutput($target) !== $seed) {
        throw new RuntimeException('Cannot initialize benchmark output.');
    }
}

/** @param resource|string $target */
function benchmarkReadOutput(mixed $target): string
{
    $bytes = is_string($target)
        ? file_get_contents($target)
        : (rewind($target) ? stream_get_contents($target) : false);
    if ($bytes === false) {
        throw new RuntimeException('Cannot read benchmark output.');
    }
    return $bytes;
}

/** @param resource|string $target */
function benchmarkVerifyOutput(mixed $target, string $expected, string $scenario): void
{
    if (benchmarkReadOutput($target) !== $expected) {
        throw new RuntimeException('Incorrect written bytes: ' . $scenario);
    }
}

/** Keep the requested storage location; tempnam can otherwise fall back to the system directory. */
function benchmarkTempFile(string $directory, string $prefix): string
{
    $resolved = realpath($directory);
    if ($resolved === false || !is_dir($resolved) || !is_writable($resolved)) {
        throw new RuntimeException('Benchmark directory unavailable.');
    }
    $path = tempnam($resolved, $prefix);
    if ($path === false) {
        throw new RuntimeException('Cannot create benchmark file.');
    }
    if (realpath(dirname($path)) !== $resolved) {
        unlink($path);
        throw new RuntimeException('Benchmark file escaped the requested directory.');
    }
    return $path;
}

/** Select the existing file-write workloads without changing their operation or validation. */
function benchmarkSelectCases(array $cases, string $scope): array
{
    return match ($scope) {
        'all' => $cases,
        'file-writes' => array_filter(
            $cases,
            static fn (string $name): bool => str_starts_with($name, 'file-write-')
                || str_starts_with($name, 'file-atomic-write-'),
            ARRAY_FILTER_USE_KEY,
        ),
        default => throw new InvalidArgumentException('Invalid benchmark scope.'),
    };
}

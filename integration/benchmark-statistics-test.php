<?php

declare(strict_types=1);

require __DIR__ . '/benchmark-statistics.php';

function checkBenchmark(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$orders = benchmarkOrders();
$variants = ['baseline', 'previous', 'candidate'];
checkBenchmark(count($orders) === 6 && count(array_unique(array_map(static fn (array $order): string => implode(',', $order), $orders))) === 6, 'Expected six distinct rounds.');
foreach ($orders as $order) {
    checkBenchmark(count($order) === 3 && count(array_intersect($order, $variants)) === 3 && count(array_unique($order)) === 3, 'Each variant must occur exactly once per round.');
}
foreach ($variants as $variant) {
    for ($position = 0; $position < 3; ++$position) {
        checkBenchmark(count(array_filter($orders, static fn (array $order): bool => $order[$position] === $variant)) === 2, 'Unbalanced variant order.');
    }
}
checkBenchmark(benchmarkMedian([9, 1, 4]) === 4.0, 'Odd median.');
checkBenchmark(benchmarkMedian([9, 1, 4, 6]) === 5.0, 'Even median.');
$before = [100, 1000, 100, 1000, 100, 1000];
$after = [80, 1200, 80, 1200, 80, 1200];
$result = benchmarkComparison($before, $after);
checkBenchmark($result['pairedSamplesNs'] === ['before' => $before, 'after' => $after], 'Chronological pairs must be retained.');
checkBenchmark(abs($result['pairedMedianChangePercent']) < 1e-10, 'Paired median must use same-round ratios.');
checkBenchmark(abs($result['changePercent'] - (640 / 550 - 1) * 100) < 1e-10, 'Historical median ratio.');
checkBenchmark(abs($result['pairedChangeRangePercent'][0] + 20) < 1e-10 && abs($result['pairedChangeRangePercent'][1] - 20) < 1e-10, 'Paired range.');
checkBenchmark(abs($result['sampleSpreadPercent']['before'] - 900) < 1e-10, 'Sample spread.');
foreach ([[], [1, 2], [1, 1, 1, 1, 1, 0], [1, 1, 1, 1, 1, -1], [1, 1, 1, 1, 1, INF], [1, 1, 1, 1, 1, NAN], [1, 1, 1, 1, 1, '1'], [1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1, 6 => 1]] as $invalid) {
    foreach ([[$before, $invalid], [$invalid, $after]] as [$a, $b]) {
        $rejected = false;
        try {
            benchmarkComparison($a, $b);
        } catch (RuntimeException) {
            $rejected = true;
        }
        checkBenchmark($rejected, 'Invalid samples must fail.');
    }
}
echo "Benchmark statistics checks passed.\n";

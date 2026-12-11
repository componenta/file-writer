<?php

declare(strict_types=1);

/** @return list<list<string>> */
function benchmarkOrders(): array
{
    // Every variant occurs twice in each position; each pair has equal order.
    return [
        ['baseline', 'previous', 'candidate'],
        ['candidate', 'previous', 'baseline'],
        ['previous', 'candidate', 'baseline'],
        ['baseline', 'candidate', 'previous'],
        ['candidate', 'baseline', 'previous'],
        ['previous', 'baseline', 'candidate'],
    ];
}

/** @param non-empty-list<float|int> $values */
function benchmarkMedian(array $values): float
{
    sort($values, SORT_NUMERIC);
    $middle = intdiv(count($values), 2);
    return count($values) % 2 === 0
        ? ($values[$middle - 1] + $values[$middle]) / 2
        : (float) $values[$middle];
}

/**
 * Retain chronological pairs as well as the historical ratio of medians.
 * Positive percentage changes indicate increased latency.
 *
 * @param list<float|int> $before
 * @param list<float|int> $after
 */
function benchmarkComparison(array $before, array $after): array
{
    if (!array_is_list($before) || !array_is_list($after) || count($before) !== count(benchmarkOrders()) || count($after) !== count($before)) {
        throw new RuntimeException('Incomplete paired benchmark samples.');
    }
    $changes = [];
    foreach ($before as $i => $value) {
        if ((!is_int($value) && !is_float($value)) || !is_finite($value) || $value <= 0
            || (!is_int($after[$i]) && !is_float($after[$i])) || !is_finite($after[$i]) || $after[$i] <= 0) {
            throw new RuntimeException('Invalid benchmark sample.');
        }
        $changes[] = ($after[$i] / $value - 1) * 100;
    }
    $beforeMedian = benchmarkMedian($before);
    $afterMedian = benchmarkMedian($after);
    $beforeSorted = $before;
    $afterSorted = $after;
    sort($beforeSorted, SORT_NUMERIC);
    sort($afterSorted, SORT_NUMERIC);

    return [
        'medianNs' => ['before' => $beforeMedian, 'after' => $afterMedian],
        'samplesNs' => ['before' => $beforeSorted, 'after' => $afterSorted],
        'changePercent' => ($afterMedian / $beforeMedian - 1) * 100,
        'pairedSamplesNs' => ['before' => $before, 'after' => $after],
        'pairedChangesPercent' => $changes,
        'pairedMedianChangePercent' => benchmarkMedian($changes),
        'pairedChangeRangePercent' => [min($changes), max($changes)],
        'sampleSpreadPercent' => [
            'before' => (max($before) / min($before) - 1) * 100,
            'after' => (max($after) / min($after) - 1) * 100,
        ],
    ];
}

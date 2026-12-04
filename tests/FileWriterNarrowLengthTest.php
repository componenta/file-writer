<?php

declare(strict_types=1);

it('rejects wrapped original lengths before advancing the producer and verifies rollback on the narrow branch', function (): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Subprocess support is required.');
    }
    $path = tempnam(sys_get_temp_dir(), 'file-narrow-rollback-');
    expect($path)->toBeString();
    try {
        $process = proc_open([PHP_BINARY, ...((getenv('COMPONENTA_FILE_WRITER_COVERAGE_DIR') !== false)
                ? ['-d', 'auto_prepend_file=' . __DIR__ . '/Support/CollectCoverage.php'] : []), __DIR__ . '/fixtures/narrow-rollback-length.php', $path],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        expect(is_resource($process))->toBeTrue();
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        expect(proc_close($process))->toBe(0, (string) $errors);
        expect($errors)->toBe('');
        expect($output)->toBe("Narrow rollback length contract verified.\n");
    } finally {
        unlink($path);
    }
});

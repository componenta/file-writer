<?php

declare(strict_types=1);

it('rejects a FIFO substituted during the native open without waiting or consuming the producer', function (string $operation): void {
    if (PHP_OS_FAMILY === 'Windows' || !function_exists('posix_mkfifo') || !function_exists('proc_open')) {
        $this->markTestSkipped('POSIX FIFO and process support required.');
    }
    $directory = sys_get_temp_dir() . '/file-writer-fifo-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    $path = $directory . '/file';
    file_put_contents($path, 'original');
    $process = null;
    $pipes = [];
    try {
        $process = proc_open([PHP_BINARY, ...((getenv('COMPONENTA_FILE_WRITER_COVERAGE_DIR') !== false)
                ? ['-d', 'auto_prepend_file=' . __DIR__ . '/Support/CollectCoverage.php'] : []), __DIR__ . '/fixtures/substituted-fifo.php', $path, $operation],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        expect(is_resource($process))->toBeTrue();
        $deadline = hrtime(true) + 5_000_000_000;
        do {
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            usleep(10000);
        } while (hrtime(true) < $deadline);
        if ($status['running']) {
            proc_terminate($process, 9);
            $this->fail('Opening the substituted FIFO blocked.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        expect($status['exitcode'])->toBe(0, (string) $stderr);
        expect($stdout)->toContain('Substituted FIFO rejected.');
    } finally {
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
        if (file_exists($path)) {
            unlink($path);
        }
        rmdir($directory);
    }
})->with(['write', 'append', 'appendWithRollback']);

<?php

declare(strict_types=1);

it('retains the complete primary and cleanup failure chain and closes owned descriptors', function (string $stage): void {
    if (!function_exists('proc_open') || ($stage === 'sync' && !function_exists('fsync'))) {
        $this->markTestSkipped('Required native process or synchronization support is unavailable.');
    }
    $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'componenta-cleanup-' . bin2hex(random_bytes(8));
    expect(mkdir($directory, 0700))->toBeTrue();
    $path = $directory . DIRECTORY_SEPARATOR . 'data.bin';
    try {
        expect(file_put_contents($path, 'original'))->toBe(8);
        $child = proc_open([PHP_BINARY, ...((getenv('COMPONENTA_FILE_WRITER_COVERAGE_DIR') !== false)
                ? ['-d', 'auto_prepend_file=' . __DIR__ . '/Support/CollectCoverage.php'] : []), __DIR__ . '/fixtures/native-cleanup-faults.php', $path, $stage],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        expect(is_resource($child))->toBeTrue();
        fclose($pipes[0]);
        try {
            $start = microtime(true);
            do {
                $status = proc_get_status($child);
                if (!$status['running']) {
                    break;
                }
                usleep(10000);
            } while (microtime(true) - $start < 10);
            if ($status['running']) {
                proc_terminate($child, 9);
                $this->fail('Native fault fixture did not finish.');
            }
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            expect($status['exitcode'])->toBe(0, (string) $error);
            expect($output)->toBe("Native cleanup contract verified.\n");
            expect($error)->toBe('');
        } finally {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($child);
        }
    } finally {
        foreach (glob($directory . DIRECTORY_SEPARATOR . '*') ?: [] as $entry) {
            unlink($entry);
        }
        foreach (glob($directory . DIRECTORY_SEPARATOR . '.componenta-write-*') ?: [] as $entry) {
            unlink($entry);
        }
        rmdir($directory);
    }
})->with(['flush', 'sync', 'rollback', 'producer-close', 'rollback-close', 'close', 'atomic-close', 'atomic-unlink']);

<?php

declare(strict_types=1);

it('retries transient native identity failures but refuses destructive operations and cleanup without ownership proof', function (string $stage): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Subprocess support required.');
    }
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'componenta-identity-' . bin2hex(random_bytes(8));
    expect(mkdir($dir, 0700))->toBeTrue();
    try {
        $options = getenv('COMPONENTA_FILE_WRITER_COVERAGE_DIR') !== false
            ? ['-d', 'auto_prepend_file=' . __DIR__ . '/Support/CollectCoverage.php'] : [];
        $process = proc_open([PHP_BINARY, ...$options, __DIR__ . '/fixtures/identity-unavailable.php',
            $dir . DIRECTORY_SEPARATOR . 'data.bin', $stage],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        expect(is_resource($process))->toBeTrue();
        fclose($pipes[0]);
        try {
            $deadline = microtime(true) + 10;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    break;
                }
                usleep(10000);
            } while (microtime(true) < $deadline);
            if ($status['running']) {
                proc_terminate($process, 9);
                throw new LogicException('Identity fixture timed out.');
            }
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            expect($status['exitcode'])->toBe(0, (string) $error);
            expect($output)->toBe("File identity contract verified.\n");
            expect($error)->toBe('');
        } finally {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
    } finally {
        foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $entry) {
            unlink($entry->getPathname());
        }
        rmdir($dir);
    }
})->with(['named-zero', 'named-transient', 'named-disappears', 'opened-zero',
    'opened-transient', 'opened-disappears', 'atomic-zero', 'cleanup-zero']);

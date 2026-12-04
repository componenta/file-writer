<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriter;

it('handles native false returns, concurrent creation and verification failures without losing causes', function (string $stage): void {
    if (!function_exists('proc_open') || ($stage === 'sync-false' && !function_exists('fsync'))
        || ($stage === 'append-create-chmod' && DIRECTORY_SEPARATOR !== '/')) {
        $this->markTestSkipped('Required native operation is unavailable.');
    }
    $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'componenta-return-' . bin2hex(random_bytes(8));
    expect(mkdir($directory, 0700))->toBeTrue();
    try {
        $options = getenv('COMPONENTA_FILE_WRITER_COVERAGE_DIR') !== false
            ? ['-d', 'auto_prepend_file=' . __DIR__ . '/Support/CollectCoverage.php'] : [];
        $process = proc_open([PHP_BINARY, ...$options, __DIR__ . '/fixtures/native-return-faults.php', $directory, $stage],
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
                $this->fail('Native return fixture timed out.');
            }
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            expect($status['exitcode'])->toBe(0, (string) $err);
            expect($out)->toBe("Native return contracts verified.\n");
            expect($err)->toBe('');
        } finally {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
    } finally {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($directory);
    }
})->with([
    'mkdir-warning-race', 'mkdir-warning', 'mkdir-inspect-warning', 'mkdir-false', 'mkdir-false-race',
    'open-race', 'create-conflict', 'create-directory-conflict', 'open-false', 'atomic-open-false',
    'append-create-chmod', 'random-failure', 'initial-stat-false', 'lock-warning', 'truncate-false',
    'identity-changed', 'flush-false', 'sync-false', 'rollback-false', 'rollback-flush-false',
    'rollback-length-mismatch', 'close-false', 'rename-false', 'unlink-false',
]);

it('rejects invalid replacement permission masks before consuming input or creating files', function (int $mask): void {
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'componenta-mask-' . bin2hex(random_bytes(8));
    $consumed = false;
    $producer = (static function () use (&$consumed): Generator {
        $consumed = true;
        yield 'wrong';
    })();
    expect(fn () => FileWriter::replaceAtomic($path, $producer, createdPermissionsMask: $mask))
        ->toThrow(InvalidArgumentException::class);
    expect($consumed)->toBeFalse();
    expect(file_exists($path))->toBeFalse();
})->with([-1, 0o1000, PHP_INT_MAX]);

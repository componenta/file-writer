<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriteOptions;
use Componenta\Stdlib\FileWriter;

it('enforces identity checks and sync semantics at native publication boundaries', function (string $stage): void {
    if (!function_exists('proc_open') || !function_exists('fsync')) {
        $this->markTestSkipped('Native subprocess and synchronization support required.');
    }
    if (!str_starts_with($stage, 'sync-') && DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX open-inode replacement semantics required.');
    }
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'componenta-boundary-' . bin2hex(random_bytes(8));
    expect(mkdir($dir, 0700))->toBeTrue();
    $path = $dir . DIRECTORY_SEPARATOR . 'data.bin';
    try {
        $options = getenv('COMPONENTA_FILE_WRITER_COVERAGE_DIR') !== false
            ? ['-d', 'auto_prepend_file=' . __DIR__ . '/Support/CollectCoverage.php'] : [];
        $process = proc_open([PHP_BINARY, ...$options, __DIR__ . '/fixtures/publication-boundaries.php', $path, $stage],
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
                $this->fail('Publication boundary fixture timed out.');
            }
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            expect($status['exitcode'])->toBe(0, (string) $error);
            expect($output)->toBe("Publication boundary verified.\n");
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
})->with(['before-lock', 'after-lock', 'after-producer', 'initial-temp',
    'temp-producer', 'after-close', 'destination-link', 'sync-atomic', 'sync-rollback']);

it('accepts inclusive option boundaries and exact write byte budgets', function (): void {
    foreach ([0, 0o777] as $permission) {
        $options = new FileWriteOptions(maxBytes: 0, permissions: $permission, directoryPermissions: $permission);
        expect($options->maxBytes)->toBe(0);
        expect($options->permissions)->toBe($permission);
        expect($options->directoryPermissions)->toBe($permission);
    }
    $path = tempnam(sys_get_temp_dir(), 'file-writer-exact-budget-');
    expect($path)->toBeString();
    try {
        FileWriter::write($path, '', options: new FileWriteOptions(maxBytes: 0));
        expect(file_get_contents($path))->toBe('');
        FileWriter::write($path, "a\0b", options: new FileWriteOptions(maxBytes: 3));
        expect(file_get_contents($path))->toBe("a\0b");
        FileWriter::append($path, '', options: new FileWriteOptions(maxBytes: 0));
        expect(file_get_contents($path))->toBe("a\0b");
    } finally {
        unlink($path);
    }
});

it('applies explicit in-place and replacement permissions including zero masks', function (): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX modes required.');
    }
    $path = tempnam(sys_get_temp_dir(), 'file-writer-mode-boundary-');
    expect($path)->toBeString();
    $originalUmask = umask(0);
    try {
        FileWriter::write($path, 'first', options: new FileWriteOptions(permissions: 0641));
        clearstatcache(true, $path);
        expect(fileperms($path) & 0777)->toBe(0641);
        FileWriter::writeAtomic($path, 'second');
        clearstatcache(true, $path);
        expect(fileperms($path) & 0777)->toBe(0641);
        FileWriter::replaceAtomic($path, 'third', createdPermissionsMask: 0);
        clearstatcache(true, $path);
        expect(fileperms($path) & 0777)->toBe(0);
        chmod($path, 0600);
        FileWriter::replaceAtomic($path, 'last', new FileWriteOptions(permissions: 0641));
        clearstatcache(true, $path);
        expect(fileperms($path) & 0777)->toBe(0641);
        expect(file_get_contents($path))->toBe('last');
    } finally {
        umask($originalUmask);
        chmod($path, 0600);
        unlink($path);
    }
});


it('publishes the exact requested permissions on both sides of the temporary private mode', function (string $operation, int $mode): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX modes required.');
    }
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'file-writer-final-mode-' . bin2hex(random_bytes(8));
    expect(mkdir($dir, 0700))->toBeTrue();
    $path = $dir . DIRECTORY_SEPARATOR . 'data.bin';
    try {
        if ($operation !== 'create') {
            expect(file_put_contents($path, 'old'))->toBe(3);
        }
        $bytes = "new\0bytes";
        FileWriter::$operation($path, $bytes, new FileWriteOptions(permissions: $mode));
        clearstatcache(true, $path);
        $permissions = fileperms($path);
        expect($permissions)->toBeInt();
        expect($permissions & 0o777)->toBe($mode);
        expect(file_get_contents($path))->toBe($bytes);
    } finally {
        if (is_file($path)) {
            chmod($path, 0600);
            unlink($path);
        }
        rmdir($dir);
    }
})->with(['create', 'writeAtomic', 'replaceAtomic'])->with([0o577, 0o600, 0o601]);

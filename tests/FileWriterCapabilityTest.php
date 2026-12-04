<?php

declare(strict_types=1);

function runWriterCapabilityFixture(string $fixture, array $arguments, ?string $disabled = null): void
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'componenta-capability-' . bin2hex(random_bytes(8));
    expect(mkdir($dir, 0700))->toBeTrue();
    try {
        $command = [PHP_BINARY];
        if (getenv('COMPONENTA_FILE_WRITER_COVERAGE_DIR') !== false) {
            $command = [...$command, '-d', 'auto_prepend_file=' . __DIR__ . '/Support/CollectCoverage.php'];
        }
        if ($disabled !== null) {
            $command = [...$command, '-d', 'disable_functions=' . $disabled];
        }
        $process = proc_open([...$command, __DIR__ . '/fixtures/' . $fixture,
            $fixture === 'lock-policy.php' ? $dir . DIRECTORY_SEPARATOR . 'data.bin' : $dir,
            ...$arguments], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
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
                throw new LogicException('Capability fixture timed out.');
            }
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            expect($status['exitcode'])->toBe(0, (string) $error);
            expect($error)->toBe('');
            expect($output)->toBe($fixture === 'lock-policy.php'
                ? "Lock policy verified.\n" : "Native capability verified.\n");
        } finally {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($dir);
    }
}

it('selects the exact native lock policy and distinguishes contention from native failures', function (string $stage, string $operation): void {
    if (!function_exists('proc_open')) {
        $this->markTestSkipped('Subprocess support required.');
    }
    runWriterCapabilityFixture('lock-policy.php', [$stage, $operation]);
})->with([
    ['blocking', 'write'], ['nonblocking', 'write'], ['unlocked', 'write'],
    ['contention', 'write'], ['native-false', 'append'], ['native-warning', 'appendWithRollback'],
    ['blocking', 'appendWithRollback'], ['nonblocking', 'appendWithRollback'],
]);

it('checks operation-specific native capabilities before touching the destination or producer', function (string $operation, string $disabled, string $scenario): void {
    if (!function_exists('proc_open') || ($disabled === 'chmod' && DIRECTORY_SEPARATOR !== '/')) {
        $this->markTestSkipped('Required subprocess or POSIX permission semantics unavailable.');
    }
    runWriterCapabilityFixture('native-capabilities-extra.php', [$operation, $disabled, $scenario], $disabled);
})->with([
    ['append', 'flock', 'existing'],
    ['appendWithRollback', 'flock', 'existing'],
    ['appendWithRollback', 'ftruncate', 'existing'],
    ['appendWithRollback', 'fseek', 'existing'],
    ['appendWithRollback', 'fread', 'existing'],
    ['appendWithRollback', 'feof', 'existing'],
    ['create', 'unlink', 'absent'],
    ['create', 'chmod', 'absent'],
    ['append', 'chmod', 'absent'],
    ['write', 'chmod', 'explicit-permissions'],
    ['write', 'mkdir', 'missing-directory'],
    ['write', 'flock', 'unlocked'],
    ['replaceAtomic', 'chmod', 'native-mode'],
]);

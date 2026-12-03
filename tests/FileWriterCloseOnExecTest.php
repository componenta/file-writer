<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriter;

it('does not pass owned writer descriptors to an exec child while producing content', function (string $operation): void {
    if (PHP_OS_FAMILY !== 'Linux' || !is_dir('/proc/self/fd') || !function_exists('proc_open')) {
        $this->markTestSkipped('Linux descriptor and subprocess support is required.');
    }
    $directory = sys_get_temp_dir() . '/componenta-writer-exec-' . bin2hex(random_bytes(8));
    expect(mkdir($directory, 0700))->toBeTrue();
    $directory = realpath($directory);
    expect($directory)->toBeString();
    $path = $directory . '/data';
    $process = null;
    $pipes = [];
    $initial = match ($operation) {
        'append', 'appendWithRollback', 'write', 'writeAtomic', 'replaceAtomic' => 'previous',
        default => '',
    };
    try {
        if ($operation !== 'create' && $operation !== 'append-new' && $operation !== 'write-new') {
            file_put_contents($path, $initial);
        }
        $producer = (static function () use ($directory, &$process, &$pipes): Generator {
            yield 'first';
            $probe = <<<'PHP'
foreach (glob('/proc/self/fd/*') as $fd) {
    $target = @readlink($fd);
    if (is_string($target) && str_starts_with($target, $argv[1] . '/')) {
        echo "inherited\n";
        break;
    }
}
echo "ready\n";
fflush(STDOUT);
fgets(STDIN);
PHP;
            $process = proc_open([PHP_BINARY, '-r', $probe, $directory],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            expect(is_resource($process))->toBeTrue();
            stream_set_timeout($pipes[1], 5);
            expect(fgets($pipes[1]))->toBe("ready\n");
            yield 'second';
        })();
        $method = match ($operation) {
            'append-new' => 'append',
            'write-new' => 'write',
            default => $operation,
        };
        FileWriter::$method($path, $producer);
        $expected = match ($operation) {
            'append', 'appendWithRollback' => $initial . 'firstsecond',
            default => 'firstsecond',
        };
        expect(file_get_contents($path))->toBe($expected);
        $handle = fopen($path, 'r+b');
        expect(is_resource($handle))->toBeTrue();
        try {
            expect(flock($handle, LOCK_EX | LOCK_NB))->toBeTrue();
        } finally {
            fclose($handle);
        }
        fclose($pipes[0]);
        unset($pipes[0]);
        expect(stream_get_contents($pipes[2]))->toBe('');
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        $pipes = [];
        expect(proc_close($process))->toBe(0);
        $process = null;
    } finally {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
        foreach (glob($directory . '/*') as $entry) {
            if (is_file($entry)) {
                unlink($entry);
            }
        }
        rmdir($directory);
    }
})->with(['create', 'write', 'write-new', 'append', 'append-new', 'appendWithRollback', 'writeAtomic', 'replaceAtomic']);

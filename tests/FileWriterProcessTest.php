<?php

declare(strict_types=1);

use Componenta\Stdlib\Exception\FileWriteLockException;
use Componenta\Stdlib\FileWriteLock;
use Componenta\Stdlib\FileWriter;

beforeEach(function (): void {
    if (DIRECTORY_SEPARATOR !== '/' || !function_exists('proc_open') || !function_exists('stream_select')) {
        $this->markTestSkipped('POSIX process pipes are unavailable.');
    }

    $this->directory = sys_get_temp_dir() . '/componenta-write-process-' . bin2hex(random_bytes(12));
    mkdir($this->directory, 0700);
    $this->path = $this->directory . '/data.bin';
});

afterEach(function (): void {
    if (!isset($this->directory)) {
        return;
    }
    foreach (glob($this->directory . '/{*,.componenta-write-*}', GLOB_BRACE) ?: [] as $file) {
        unlink($file);
    }
    rmdir($this->directory);
});

it('restores a failed record before an independent process can append', function (): void {
    FileWriter::create($this->path, "original\n");

    withFileWriterChild(
        <<<'PHP'
        require $argv[1];
        try {
            \Componenta\Stdlib\FileWriter::appendWithRollback($argv[2], (static function (): Generator {
                yield "partial";
                echo "locked\n";
                fflush(STDOUT);
                if (fgets(STDIN) !== "abort\n") {
                    throw new UnexpectedValueException('Invalid parent response.');
                }
                throw new LogicException('expected producer failure');
            })());
            exit(3);
        } catch (LogicException $error) {
            if ($error->getMessage() !== 'expected producer failure') {
                throw $error;
            }
        }
        echo "rolled back\n";
        PHP,
        $this->path,
        static function (array $pipes, string $path): void {
            expect(readFileWriterChildLine($pipes[1]))->toBe("locked\n");
            try {
                FileWriter::append($path, "wrong\n", FileWriteLock::ExclusiveNonBlocking);
                throw new RuntimeException('Another process acquired an exclusive lock during rollback-protected append.');
            } catch (FileWriteLockException $error) {
                expect($error->wouldBlock)->toBeTrue();
            }

            fwrite($pipes[0], "abort\n");
            fflush($pipes[0]);
            expect(readFileWriterChildLine($pipes[1]))->toBe("rolled back\n");
            FileWriter::append($path, "next\n");
            expect(file_get_contents($path))->toBe("original\nnext\n");
        },
    );
});

it('does not expose an incomplete atomic publication to an independent reader', function (): void {
    FileWriter::create($this->path, 'old');

    withFileWriterChild(
        <<<'PHP'
        require $argv[1];
        \Componenta\Stdlib\FileWriter::writeAtomic($argv[2], (static function (): Generator {
            yield 'new';
            echo "partial\n";
            fflush(STDOUT);
            if (fgets(STDIN) !== "publish\n") {
                throw new UnexpectedValueException('Invalid parent response.');
            }
            yield ' data';
        })());
        echo "published\n";
        PHP,
        $this->path,
        static function (array $pipes, string $path): void {
            expect(readFileWriterChildLine($pipes[1]))->toBe("partial\n");
            expect(file_get_contents($path))->toBe('old');
            fwrite($pipes[0], "publish\n");
            fflush($pipes[0]);
            expect(readFileWriterChildLine($pipes[1]))->toBe("published\n");
            expect(file_get_contents($path))->toBe('new data');
        },
    );
});

it('serializes competing multi-chunk appenders without interleaving or losing records', function (): void {
    withFileWriterChild(
        <<<'PHP'
        require $argv[1];
        echo "ready\n";
        fflush(STDOUT);
        if (fgets(STDIN) !== "start\n") {
            exit(3);
        }
        for ($i = 0; $i < 40; ++$i) {
            \Componenta\Stdlib\FileWriter::appendWithRollback($argv[2], ['child:', (string) $i, "\n"]);
        }
        echo "finished\n";
        PHP,
        $this->path,
        static function (array $pipes, string $path): void {
            expect(readFileWriterChildLine($pipes[1]))->toBe("ready\n");
            fwrite($pipes[0], "start\n");
            fflush($pipes[0]);
            for ($i = 0; $i < 40; ++$i) {
                FileWriter::append($path, ['parent:', (string) $i, "\n"]);
            }
            expect(readFileWriterChildLine($pipes[1]))->toBe("finished\n");

            $actual = file($path, FILE_IGNORE_NEW_LINES);
            $expected = [];
            for ($i = 0; $i < 40; ++$i) {
                $expected[] = 'parent:' . $i;
                $expected[] = 'child:' . $i;
            }
            sort($actual);
            sort($expected);
            expect($actual)->toBe($expected);
        },
    );
});

it('reports an unavailable native operation before mutating the file', function (string $disabled): void {
    FileWriter::create($this->path, 'preserved');

    withFileWriterChild(
        <<<'PHP'
        if ($argv[3] === 'is_dir') {
            // Composer itself can call is_dir() during bootstrap. Load the
            // library independently to isolate its disabled-function contract.
            spl_autoload_register(static function (string $class) use ($argv): void {
                $prefix = 'Componenta\\Stdlib\\';
                if (str_starts_with($class, $prefix)) {
                    require dirname($argv[1], 2) . '/src/'
                        . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                }
            });
        } else {
            require $argv[1];
        }
        if (function_exists($argv[3])) {
            exit(3);
        }
        try {
            if ($argv[3] === 'fsync') {
                \Componenta\Stdlib\FileWriter::writeAtomic($argv[2], 'wrong', new \Componenta\Stdlib\FileWriteOptions(sync: true));
            } elseif (in_array($argv[3], ['rename', 'unlink', 'chmod', 'random_bytes'], true)) {
                \Componenta\Stdlib\FileWriter::writeAtomic($argv[2], 'wrong');
            } else {
                \Componenta\Stdlib\FileWriter::write($argv[2], 'wrong');
            }
        } catch (\Componenta\Stdlib\Exception\FileWriteExceptionInterface) {
            echo "unavailable\n";
            exit(0);
        }
        exit(4);
        PHP,
        $this->path,
        static function (array $pipes, string $path): void {
            expect(readFileWriterChildLine($pipes[1]))->toBe("unavailable\n");
            expect(file_get_contents($path))->toBe('preserved');
        },
        ['-d', 'disable_functions=' . $disabled],
        [$disabled],
    );
})->with([
    'flock', 'ftruncate', 'fsync', 'fwrite', 'stream_get_meta_data', 'fflush',
    'fopen', 'fclose', 'fstat', 'lstat', 'realpath', 'rename', 'unlink',
    'chmod', 'random_bytes', 'clearstatcache', 'set_error_handler', 'restore_error_handler', 'is_dir',
]);

/**
 * Use explicit pipe handshakes rather than sleeps. Bound waits and terminate the
 * child on failure so a broken lock implementation cannot hang the test suite.
 */
function withFileWriterChild(
    string $script,
    string $path,
    Closure $assert,
    array $phpOptions = [],
    array $arguments = [],
): void {
    // The resource-limit fixture lowers the hard file-size limit to 8 bytes.
    // It still executes during coverage, but cannot write a coverage report.
    if (getenv('COMPONENTA_FILE_WRITER_COVERAGE_DIR') !== false && !str_contains($script, 'posix_setrlimit(')) {
        $script = 'require ' . var_export(__DIR__ . '/Support/CollectCoverage.php', true) . '; ' . $script;
    }
    $process = proc_open(
        [PHP_BINARY, ...$phpOptions, '-r', $script, '--', dirname(__DIR__) . '/vendor/autoload.php', $path, ...$arguments],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start child PHP process.');
    }

    $completed = false;
    try {
        $assert($pipes, $path);
        $completed = true;
    } catch (Throwable $failure) {
        // Report bootstrap errors and failed child assertions instead of an
        // opaque premature EOF, while preserving the parent's primary error.
        stream_set_blocking($pipes[2], false);
        $diagnostic = stream_get_contents($pipes[2]);
        if (is_string($diagnostic) && trim($diagnostic) !== '') {
            throw new RuntimeException(
                $failure->getMessage() . "\nChild diagnostic: " . trim($diagnostic),
                previous: $failure,
            );
        }
        throw $failure;
    } finally {
        if (!$completed) {
            proc_terminate($process);
        }
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        $exit = proc_close($process);
    }
    expect($exit)->toBe(0);
}

function readFileWriterChildLine(mixed $pipe): string
{
    $read = [$pipe];
    $write = null;
    $except = null;
    if (stream_select($read, $write, $except, 10) !== 1) {
        throw new RuntimeException('Child process did not report its expected state within ten seconds.');
    }
    $line = fgets($pipe);
    if ($line === false) {
        throw new RuntimeException('Child process terminated before reporting its expected state.');
    }
    return $line;
}


it('does not require unused native capabilities for an existing in-place destination', function (): void {
    FileWriter::create($this->path, 'old');

    withFileWriterChild(
        <<<'PHP'
        require $argv[1];
        \Componenta\Stdlib\FileWriter::write($argv[2], 'replacement');
        \Componenta\Stdlib\FileWriter::append($argv[2], '!');
        echo "written\n";
        PHP,
        $this->path,
        static function (array $pipes, string $path): void {
            expect(readFileWriterChildLine($pipes[1]))->toBe("written\n");
            expect(file_get_contents($path))->toBe('replacement!');
        },
        ['-d', 'disable_functions=rename,unlink,chmod,mkdir,fsync,random_bytes'],
    );
});

it('preserves the original file on an actual operating-system write failure', function (string $operation): void {
    if (!function_exists('posix_setrlimit') || !function_exists('pcntl_signal')
        || !defined('POSIX_RLIMIT_FSIZE') || !defined('SIGXFSZ')) {
        $this->markTestSkipped('POSIX file-size resource limits are unavailable.');
    }
    FileWriter::create($this->path, 'prior');

    withFileWriterChild(
        <<<'PHP'
        require $argv[1];
        if (!pcntl_signal(SIGXFSZ, SIG_IGN) || !posix_setrlimit(POSIX_RLIMIT_FSIZE, 8, 8)) {
            exit(5);
        }
        try {
            if ($argv[3] === 'atomic') {
                \Componenta\Stdlib\FileWriter::writeAtomic($argv[2], str_repeat('x', 32));
            } else {
                \Componenta\Stdlib\FileWriter::appendWithRollback($argv[2], str_repeat('x', 32));
            }
        } catch (\Componenta\Stdlib\Exception\FileWriteExceptionInterface $error) {
            if (!$error->getPrevious() instanceof \Componenta\Stdlib\Exception\ResourceStreamWriteException) {
                throw $error;
            }
            echo "native write failure\n";
            exit(0);
        }
        exit(6);
        PHP,
        $this->path,
        static function (array $pipes, string $path): void {
            expect(readFileWriterChildLine($pipes[1]))->toBe("native write failure\n");
            expect(file_get_contents($path))->toBe('prior');
            expect(glob(dirname($path) . '/.componenta-write-*'))->toBe([]);
        },
        arguments: [$operation],
    );
})->with(['atomic', 'append']);


it('translates restricted directory diagnostics into file exceptions without leaking warnings', function (): void {
    FileWriter::create($this->path, 'original');
    // An existing, restricted parent reliably emits a diagnostic.
    // realpath() of a non-existent parent is also allowed to return false
    // without any native warning.
    $outside = dirname($this->directory) . '/componenta-forbidden-' . bin2hex(random_bytes(8)) . '.bin';

    withFileWriterChild(
        <<<'PHP'
        require $argv[1];
        // Load the exception and writer dependencies before restricting file access.
        class_exists(\Componenta\Stdlib\FileWriter::class);
        class_exists(\Componenta\Stdlib\FileWriteOptions::class);
        class_exists(\Componenta\Stdlib\Exception\FileWriteException::class);
        $allowed = dirname($argv[1]) . PATH_SEPARATOR . dirname($argv[1], 2)
            . PATH_SEPARATOR . dirname($argv[2]);
        if (ini_set('open_basedir', $allowed) === false) {
            exit(3);
        }
        $handler = static function (int $level, string $message, string $file, int $line): never {
            throw new ErrorException('Diagnostic leaked to caller: ' . $message, 0, $level, $file, $line);
        };
        set_error_handler($handler);
        try {
            foreach ([null, 0700] as $mode) {
                try {
                    \Componenta\Stdlib\FileWriter::writeAtomic($argv[3], 'wrong',
                        new \Componenta\Stdlib\FileWriteOptions(directoryPermissions: $mode));
                    exit(4);
                } catch (\Componenta\Stdlib\Exception\FileWriteException $failure) {
                    if (!$failure->getPrevious() instanceof ErrorException
                        || str_contains($failure->getPrevious()->getMessage(), 'Diagnostic leaked to caller')) {
                        exit(5);
                    }
                }
                $previous = set_error_handler(static fn (): bool => true);
                restore_error_handler();
                if ($previous !== $handler) {
                    exit(6);
                }
            }
            echo "restricted\n";
        } finally {
            restore_error_handler();
        }
        PHP,
        $this->path,
        static function (array $pipes, string $path) use ($outside): void {
            expect(readFileWriterChildLine($pipes[1]))->toBe("restricted\n");
            expect(file_get_contents($path))->toBe('original');
            expect(file_exists($outside))->toBeFalse();
        },
        arguments: [$outside],
    );
});


it('resolves the current parent after an independent process switches an ancestor symlink', function (bool $createDirectory, bool $chained): void {
    if (!function_exists('symlink')) {
        $this->markTestSkipped('Symbolic links are unavailable.');
    }

    $oldRoot = $this->directory . '/old';
    $newRoot = $this->directory . '/new';
    $link = $this->directory . '/current';
    $indirect = $this->directory . '/indirect';
    $changedLink = $chained ? $indirect : $link;
    $oldDirectory = $oldRoot . '/nested';
    $newDirectory = $newRoot . '/nested';
    mkdir($oldRoot, 0700);
    mkdir($newRoot, 0700);
    mkdir($oldDirectory, 0700);
    if (!$createDirectory) {
        mkdir($newDirectory, 0700);
    }

    $oldFile = $oldDirectory . '/file.bin';
    $newFile = $newDirectory . '/file.bin';
    file_put_contents($oldFile, 'old');
    try {
        if ($chained) {
            // Clearing each lexical ancestor is insufficient: the cached
            // intermediate symlink is not an ancestor of the requested path.
            expect(symlink($oldRoot, $indirect))->toBeTrue();
            expect(symlink($indirect, $link))->toBeTrue();
        } else {
            expect(symlink($oldRoot, $link))->toBeTrue();
        }
        $destination = $link . '/nested/file.bin';
        // Prime both the ancestor and the descendant realpath entries.
        expect(realpath(dirname($destination)))->toBe(realpath($oldDirectory));

        withFileWriterChild(
            <<<'PHP'
            if (!unlink($argv[3]) || !symlink($argv[4], $argv[3])) {
                exit(3);
            }
            echo "switched\n";
            PHP,
            $destination,
            static function (array $pipes, string $path) use ($oldFile, $newFile, $createDirectory): void {
                expect(readFileWriterChildLine($pipes[1]))->toBe("switched\n");
                // Do not clear the parent's realpath cache in the test: the
                // library must resolve the new destination itself.
                FileWriter::writeAtomic(
                    $path,
                    'replacement',
                    new \Componenta\Stdlib\FileWriteOptions(directoryPermissions: $createDirectory ? 0700 : null),
                );
                expect(file_get_contents($oldFile))->toBe('old');
                expect(file_get_contents($newFile))->toBe('replacement');
            },
            arguments: [$changedLink, $newRoot],
        );
    } finally {
        clearstatcache(true);
        foreach ([$link, $indirect] as $symlink) {
            if (is_link($symlink)) {
                unlink($symlink);
            }
        }
        foreach ([$oldFile, $newFile] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach ([$oldDirectory, $newDirectory, $oldRoot, $newRoot] as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }
})->with([
    'existing directory through direct link' => [false, false],
    'missing directory through direct link' => [true, false],
    'existing directory through chained links' => [false, true],
    'missing directory through chained links' => [true, true],
]);

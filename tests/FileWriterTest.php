<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\FileWriteLock;
use Componenta\Stdlib\FileWriteOptions;
use Componenta\Stdlib\Exception\FileWriteExceptionInterface;
use Componenta\Stdlib\Exception\FileWriteLimitException;
use Componenta\Stdlib\Exception\FileWriteLockException;

beforeEach(function (): void {
    $this->directory = sys_get_temp_dir() . '/componenta-write-test-' . bin2hex(random_bytes(12));
    mkdir($this->directory, 0700);
    $this->path = $this->directory . '/data.bin';
});

afterEach(function (): void {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($this->directory);
});

it('creates and replaces in place without retaining an old suffix', function (): void {
    FileWriter::write($this->path, 'long content');
    FileWriter::write($this->path, "\0\xff");
    expect(file_get_contents($this->path))->toBe("\0\xff");
    FileWriter::write($this->path, '');
    expect(file_get_contents($this->path))->toBe('');
});

it('appends in order and creates an absent file', function (): void {
    FileWriter::append($this->path, ['ab', '', 'cd']);
    FileWriter::append($this->path, 'ef');
    expect(file_get_contents($this->path))->toBe('abcdef');
});

it('creates exclusively without replacing an existing file', function (): void {
    FileWriter::create($this->path, 'original');
    try {
        FileWriter::create($this->path, 'replacement');
        $this->fail('Expected exclusive creation failure.');
    } catch (\Componenta\Stdlib\Exception\FileWriteDestinationExistsException $error) {
        expect($error)->toBeInstanceOf(\Componenta\Stdlib\Exception\FileWriteException::class);
        expect(file_get_contents($this->path))->toBe('original');
    }
});

it('atomically publishes a complete replacement after consuming the iterable', function (): void {
    FileWriter::create($this->path, 'old');
    $path = $this->path;
    $source = (static function () use ($path): Generator {
        yield 'new';
        expect(file_get_contents($path))->toBe('old');
        yield "\0data";
    })();
    FileWriter::writeAtomic($path, $source);
    expect(file_get_contents($path))->toBe("new\0data");
    expect(glob($this->directory . '/.componenta-write-*'))->toBe([]);
});

it('publishes over a hard-linked name without writing through the old link', function (): void {
    $name = $this->directory . '/linked.bin';
    file_put_contents($this->path, 'original');
    if (!@link($this->path, $name)) {
        $this->markTestSkipped('The fixture filesystem does not support hard links.');
    }
    FileWriter::replaceAtomic($name, ['new', ' data']);

    expect(file_get_contents($name))->toBe('new data')
        ->and(file_get_contents($this->path))->toBe('original')
        ->and(glob($this->directory . '/.componenta-write-*'))->toBe([]);
});

it('derives replacement permissions from the new inode and the requested mask', function (): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX permissions are unavailable.');
    }
    file_put_contents($this->path, 'previous');
    chmod($this->path, 0600);
    $previous = umask(0);
    try {
        FileWriter::replaceAtomic($this->path, 'published', createdPermissionsMask: 0o755);

        clearstatcache(true, $this->path);
        expect(file_get_contents($this->path))->toBe('published')
            ->and(fileperms($this->path) & 0o777)->toBe(0644);
    } finally {
        umask($previous);
    }
});

it('preserves a previous file and removes temporary data on an iterable failure', function (): void {
    FileWriter::create($this->path, 'old');
    $failure = new LogicException('producer failed');
    try {
        FileWriter::writeAtomic($this->path, (static function () use ($failure): Generator {
            yield 'partial';
            throw $failure;
        })());
        $this->fail('Expected producer failure.');
    } catch (LogicException $error) {
        expect($error)->toBe($failure);
    }
    expect(file_get_contents($this->path))->toBe('old');
    expect(glob($this->directory . '/.componenta-write-*'))->toBe([]);
});

it('removes its incomplete exclusive creation after a limit failure', function (): void {
    expect(fn () => FileWriter::create($this->path, ['abc', 'def'], new FileWriteOptions(maxBytes: 4)))
        ->toThrow(FileWriteLimitException::class);
    expect(file_exists($this->path))->toBeFalse();
});

it('checks string limits before truncation and iterable limits before the overflowing chunk', function (): void {
    FileWriter::create($this->path, 'old');
    expect(fn () => FileWriter::write($this->path, 'oversized', options: new FileWriteOptions(maxBytes: 1)))
        ->toThrow(FileWriteLimitException::class);
    expect(file_get_contents($this->path))->toBe('old');
    expect(fn () => FileWriter::append($this->path, ['ab', 'cde'], options: new FileWriteOptions(maxBytes: 3)))
        ->toThrow(FileWriteLimitException::class);
    expect(file_get_contents($this->path))->toBe('oldab');
});

it('does not truncate while an incompatible lock is held', function (): void {
    FileWriter::create($this->path, 'old');
    $handle = fopen($this->path, 'rb');
    try {
        expect(flock($handle, LOCK_SH))->toBeTrue();
        try {
            FileWriter::write($this->path, 'new', FileWriteLock::ExclusiveNonBlocking);
            $this->fail('Expected lock contention.');
        } catch (FileWriteLockException $error) {
            expect($error->wouldBlock)->toBeTrue();
        }
        expect(file_get_contents($this->path))->toBe('old');
    } finally {
        fclose($handle);
    }
    FileWriter::write($this->path, 'new');
    expect(file_get_contents($this->path))->toBe('new');
});

it('rejects special paths and directories without changing existing files', function (): void {
    FileWriter::create($this->path, 'old');
    foreach ([$this->directory, 'php://temp', "invalid\0path"] as $path) {
        try {
            FileWriter::writeAtomic($path, 'new');
            $this->fail('Expected invalid destination failure.');
        } catch (FileWriteExceptionInterface) {
            expect(file_get_contents($this->path))->toBe('old');
        }
    }
});

it('rejects a symbolic link without replacing the link or changing its target', function (): void {
    if (!function_exists('symlink')) {
        $this->markTestSkipped('Symbolic links are unavailable.');
    }
    FileWriter::create($this->path, 'old');
    $link = $this->directory . '/link';
    // Windows may expose symlink() without granting permission to create links.
    if (PHP_OS_FAMILY === 'Windows') {
        set_error_handler(fn (int $severity, string $message) => $this->markTestSkipped($message), E_WARNING);
    }
    try {
        expect(symlink($this->path, $link))->toBeTrue();
    } finally {
        if (PHP_OS_FAMILY === 'Windows') {
            restore_error_handler();
        }
    }

    expect(fn () => FileWriter::writeAtomic($link, 'new'))->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class);
    expect(is_link($link))->toBeTrue();
    expect(file_get_contents($this->path))->toBe('old');
});

it('preserves existing permission bits when replacing atomically and defaults new files to private', function (): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX permissions are unavailable.');
    }
    FileWriter::create($this->path, 'old');
    clearstatcache(true, $this->path);
    expect(fileperms($this->path) & 0777)->toBe(0600);
    chmod($this->path, 0640);
    FileWriter::writeAtomic($this->path, 'new');
    clearstatcache(true, $this->path);
    expect(fileperms($this->path) & 0777)->toBe(0640);
    FileWriter::writeAtomic($this->path, '', new FileWriteOptions(permissions: 0600));
    clearstatcache(true, $this->path);
    expect(fileperms($this->path) & 0777)->toBe(0600);
});

it('creates parent directories only when requested', function (): void {
    $path = $this->directory . '/a/b/data';
    try {
        FileWriter::writeAtomic($path, 'data');
        $this->fail('Expected missing parent failure.');
    } catch (FileWriteExceptionInterface) {
        expect(is_dir(dirname($path)))->toBeFalse();
    }
    FileWriter::writeAtomic($path, 'data', new FileWriteOptions(directoryPermissions: 0700));
    expect(file_get_contents($path))->toBe('data');
});

it('restores the previous error handler before invoking user iterators', function (): void {
    $handler = static fn (): bool => true;
    set_error_handler($handler);
    try {
        FileWriter::writeAtomic($this->path, (static function () use ($handler): Generator {
            $previous = set_error_handler(static fn (): bool => true);
            restore_error_handler();
            expect($previous)->toBe($handler);
            yield 'ok';
        })());
        expect(file_get_contents($this->path))->toBe('ok');
    } finally {
        restore_error_handler();
    }
});

it('restores each current application handler across repeated publications and failures', function (): void {
    $probe = static fn (): bool => true;
    $handlers = [static fn (): bool => true, static fn (): bool => false];
    foreach ($handlers as $index => $handler) {
        $path = $this->directory . '/data-' . $index;
        $nested = $this->directory . '/nested-' . $index;
        $assertHandler = static function () use ($handler, $probe): void {
            $previous = set_error_handler($probe);
            restore_error_handler();
            expect($previous)->toBe($handler);
        };
        set_error_handler($handler);
        try {
            FileWriter::create($path, (static function () use ($nested, $assertHandler): Generator {
                $assertHandler();
                yield 'a';
                $assertHandler();
                FileWriter::write($nested, 'nested');
                $assertHandler();
                yield 'b';
            })());
            $assertHandler();
            expect(file_get_contents($path))->toBe('ab')
                ->and(file_get_contents($nested))->toBe('nested');

            expect(fn () => FileWriter::create($path, 'wrong'))
                ->toThrow(\Componenta\Stdlib\Exception\FileWriteDestinationExistsException::class);
            $assertHandler();
            expect(file_get_contents($path))->toBe('ab');

            $cause = new LogicException('Producer failed.');
            try {
                FileWriter::writeAtomic($path, (static function () use ($cause, $assertHandler): Generator {
                    $assertHandler();
                    yield 'wrong';
                    $assertHandler();
                    throw $cause;
                })());
                $this->fail('Expected producer failure.');
            } catch (LogicException $error) {
                expect($error)->toBe($cause);
            }
            $assertHandler();
            expect(file_get_contents($path))->toBe('ab');
            expect(glob($this->directory . '/.componenta-write-*'))->toBe([]);

            FileWriter::writeAtomic($path, 'published');
            $assertHandler();
            expect(file_get_contents($path))->toBe('published');
        } finally {
            restore_error_handler();
        }
    }
});

it('validates option invariants at construction', function (array $args): void {
    expect(fn () => new FileWriteOptions(...$args))->toThrow(InvalidArgumentException::class);
})->with([[['maxBytes' => -1]], [['permissions' => 01000]], [['directoryPermissions' => -1]]]);


it('anchors relative paths before invoking the producer', function (): void {
    $cwd = getcwd();
    $other = $this->directory . '/other';
    mkdir($other);
    chdir($this->directory);
    try {
        FileWriter::create('data.bin', 'old');
        FileWriter::writeAtomic('data.bin', (static function () use ($other): Generator {
            yield 'a';
            chdir($other);
            yield 'b';
        })());
        expect(file_get_contents($this->path))->toBe('ab');
        expect(file_exists($other . '/data.bin'))->toBeFalse();
    } finally {
        chdir($cwd);
    }
});

it('holds the requested exclusive lock throughout lazy append', function (): void {
    FileWriter::create($this->path, 'old');
    $path = $this->path;
    FileWriter::append($path, (static function () use ($path): Generator {
        $reader = fopen($path, 'rb');
        try {
            $wouldBlock = 0;
            expect(flock($reader, LOCK_SH | LOCK_NB, $wouldBlock))->toBeFalse();
            expect($wouldBlock)->toBe(1);
            yield 'new';
        } finally {
            fclose($reader);
        }
    })());
    expect(file_get_contents($path))->toBe('oldnew');
});

it('rejects hard-linked targets without changing shared data', function (string $operation): void {
    if (!function_exists('link')) {
        $this->markTestSkipped('Hard links are unavailable.');
    }
    FileWriter::create($this->path, 'old');
    $alias = $this->directory . '/alias';
    set_error_handler(static fn (): bool => true, E_WARNING | E_NOTICE);
    try {
        $linked = link($this->path, $alias);
    } finally {
        restore_error_handler();
    }
    if (!$linked) {
        $this->markTestSkipped('The fixture filesystem does not support hard links.');
    }
    clearstatcache(true, $alias);
    $metadata = lstat($alias);
    expect($metadata['nlink'])->toBeGreaterThan(1);
    expect(fn () => FileWriter::$operation($alias, 'new'))
        ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class);
    expect(file_get_contents($this->path))->toBe('old');
    expect(file_get_contents($alias))->toBe('old');
})->with(['write', 'append', 'appendWithRollback', 'writeAtomic', 'create']);

it('supports explicit synchronization of a complete file', function (): void {
    if (!function_exists('fsync')) {
        $this->markTestSkipped('fsync is unavailable.');
    }
    FileWriter::writeAtomic($this->path, 'synced', new FileWriteOptions(sync: true));
    expect(file_get_contents($this->path))->toBe('synced');
});

it('rejects a non-string producer chunk without publishing partial data', function (): void {
    FileWriter::create($this->path, 'old');
    expect(fn () => FileWriter::writeAtomic($this->path, ['new', 123]))
        ->toThrow(InvalidArgumentException::class);
    expect(file_get_contents($this->path))->toBe('old');
    expect(glob($this->directory . '/.componenta-write-*'))->toBe([]);
});


it('restores the previous log record after a producer exception', function (): void {
    FileWriter::create($this->path, "previous\n");
    $failure = new LogicException('Producer failed.');
    $path = $this->path;
    try {
        FileWriter::appendWithRollback($path, (static function () use ($failure, $path): Generator {
            yield 'partial';
            if (DIRECTORY_SEPARATOR === '/') {
                expect(file_get_contents($path))->toBe("previous\npartial");
            }
            throw $failure;
        })());
        $this->fail('Expected producer failure.');
    } catch (LogicException $error) {
        expect($error)->toBe($failure);
    }
    expect(file_get_contents($path))->toBe("previous\n");
    FileWriter::appendWithRollback($path, "complete\n");
    expect(file_get_contents($path))->toBe("previous\ncomplete\n");
});

it('restores prior length on byte limit and invalid chunk failures', function (): void {
    FileWriter::create($this->path, 'original');
    expect(fn () => FileWriter::appendWithRollback($this->path, ['ab', 'cde'], options: new FileWriteOptions(maxBytes: 3)))
        ->toThrow(FileWriteLimitException::class);
    expect(file_get_contents($this->path))->toBe('original');
    expect(fn () => FileWriter::appendWithRollback($this->path, ['ab', 123]))
        ->toThrow(InvalidArgumentException::class);
    expect(file_get_contents($this->path))->toBe('original');
});

it('retains an empty newly created file after rolling back an unsuccessful append', function (): void {
    expect(fn () => FileWriter::appendWithRollback($this->path, ['a', 'b'], options: new FileWriteOptions(maxBytes: 1)))
        ->toThrow(FileWriteLimitException::class);
    expect(file_get_contents($this->path))->toBe('');
});

it('rejects unlocked rollback before creating any path or consuming data', function (): void {
    $path = $this->directory . '/missing/data';
    expect(fn () => FileWriter::appendWithRollback($path, (static function (): Generator {
        throw new LogicException('Must not iterate.');
        yield '';
    })(), FileWriteLock::None, new FileWriteOptions(directoryPermissions: 0700)))
        ->toThrow(InvalidArgumentException::class);
    expect(file_exists(dirname($path)))->toBeFalse();
});

it('does not append or roll back when a nonblocking exclusive lock cannot be acquired', function (): void {
    FileWriter::create($this->path, 'original');
    $handle = fopen($this->path, 'rb');
    try {
        expect(flock($handle, LOCK_SH))->toBeTrue();
        try {
            FileWriter::appendWithRollback($this->path, 'wrong', FileWriteLock::ExclusiveNonBlocking);
            $this->fail('Expected lock contention.');
        } catch (FileWriteLockException $error) {
            expect($error->wouldBlock)->toBeTrue();
        }
        expect(file_get_contents($this->path))->toBe('original');
    } finally {
        fclose($handle);
    }
});

it('keeps unpublished content private even when the final mode is public', function (): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX permissions are unavailable.');
    }
    FileWriter::create($this->path, 'old', new FileWriteOptions(permissions: 0644));
    $directory = $this->directory;
    FileWriter::writeAtomic($this->path, (static function () use ($directory): Generator {
        yield 'new';
        $files = glob($directory . '/.componenta-write-*');
        expect($files)->toHaveCount(1);
        clearstatcache(true, $files[0]);
        expect(fileperms($files[0]) & 0777)->toBe(0600);
        yield ' content';
    })());
    clearstatcache(true, $this->path);
    expect(fileperms($this->path) & 0777)->toBe(0644);
    expect(file_get_contents($this->path))->toBe('new content');
});

it('never deletes another file that replaced its temporary path', function (): void {
    FileWriter::create($this->path, 'old');
    $directory = $this->directory;
    $failure = new LogicException('Producer failed.');
    $replacement = $directory . '/replacement';
    file_put_contents($replacement, 'unrelated');
    try {
        FileWriter::writeAtomic($this->path, (static function () use ($directory, $replacement, $failure): Generator {
            yield 'partial';
            $files = glob($directory . '/.componenta-write-*');
            expect($files)->toHaveCount(1);
            // PHP can rename an open file on supported filesystems. If the
            // platform denies it, no namespace replacement has occurred.
            set_error_handler(static fn (): bool => true, E_WARNING | E_NOTICE);
            try {
                $moved = rename($files[0], $directory . '/displaced');
            } finally {
                restore_error_handler();
            }
            if (!$moved) {
                throw new \PHPUnit\Framework\SkippedWithMessageException('The filesystem does not permit renaming an open file.');
            }
            expect(rename($replacement, $files[0]))->toBeTrue();
            throw $failure;
        })());
        $this->fail('Expected failure to verify cleanup ownership.');
    } catch (\Componenta\Stdlib\Exception\FileWriteCleanupException $error) {
        expect($error->writeFailure)->toBe($failure);
        expect($error->getPrevious())->toBeInstanceOf(\Componenta\Stdlib\Exception\FileWriteException::class);
    }
    expect(file_get_contents($this->path))->toBe('old');
    $files = glob($directory . '/.componenta-write-*');
    expect($files)->toHaveCount(1);
    expect(file_get_contents($files[0]))->toBe('unrelated');
});


it('uses native append for every chunk even when the destination was initially absent', function (): void {
    $path = $this->path;
    FileWriter::append($path, (static function () use ($path): Generator {
        yield 'first';
        file_put_contents($path, 'middle', FILE_APPEND);
        yield 'last';
    })(), FileWriteLock::None);

    expect(file_get_contents($path))->toBe('firstmiddlelast');
});

it('can replace a writable file without requiring read permission', function (): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX permissions are unavailable.');
    }
    FileWriter::create($this->path, 'old', new FileWriteOptions(permissions: 0200));
    clearstatcache(true, $this->path);
    try {
        if (is_readable($this->path)) {
            $this->markTestSkipped('Current identity can read write-only files.');
        }
        FileWriter::write($this->path, 'new');
        clearstatcache(true, $this->path);
        expect(fileperms($this->path) & 0777)->toBe(0200);
    } finally {
        chmod($this->path, 0600);
    }
    expect(file_get_contents($this->path))->toBe('new');
});


it('can append to a new file even when umask initially removes all permissions', function (): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX permissions are unavailable.');
    }
    $previous = umask(0777);
    try {
        FileWriter::append($this->path, 'new');
    } finally {
        umask($previous);
    }
    expect(file_get_contents($this->path))->toBe('new');
    clearstatcache(true, $this->path);
    expect(fileperms($this->path) & 0777)->toBe(0600);
});

it('distinguishes an existing destination from an unavailable parent', function (): void {
    FileWriter::create($this->path, 'original');
    expect(fn () => FileWriter::create($this->path, 'new'))
        ->toThrow(\Componenta\Stdlib\Exception\FileWriteDestinationExistsException::class);
    try {
        FileWriter::create($this->directory . '/missing/file', 'new');
        $this->fail('Expected unavailable parent failure.');
    } catch (\Componenta\Stdlib\Exception\FileWriteException $error) {
        expect($error)->not->toBeInstanceOf(\Componenta\Stdlib\Exception\FileWriteDestinationExistsException::class);
    }
});


it('rejects Windows device names and alternate data streams before opening them', function (): void {
    if (DIRECTORY_SEPARATOR !== '\\') {
        $this->markTestSkipped('Windows path semantics are unavailable.');
    }
    FileWriter::create($this->path, 'old');
    foreach ([
        $this->path . ':extra',
        $this->directory . '/NUL',
        $this->directory . '/con.txt',
        $this->directory . '/COM1.txt',
        $this->directory . '/LPT2 .txt',
        $this->path . '.',
        $this->path . ' ',
        'C:relative.txt',
        '\\\\.\\NUL',
    ] as $path) {
        expect(fn () => FileWriter::write($path, 'wrong'))->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class);
    }
    expect(file_get_contents($this->path))->toBe('old');
});


it('retains both native publication and cleanup failures without discarding the old file', function (): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX directory permissions are unavailable.');
    }
    $directory = $this->directory;
    $path = $this->path;
    FileWriter::create($path, 'original');
    chmod($directory, 0500);
    clearstatcache(true, $directory);
    try {
        if (is_writable($directory)) {
            $this->markTestSkipped('Current identity bypasses directory permissions.');
        }
    } finally {
        chmod($directory, 0700);
    }

    try {
        try {
            FileWriter::writeAtomic($path, (static function () use ($directory): Generator {
                yield 'replacement';
                if (!chmod($directory, 0500)) {
                    throw new RuntimeException('Unable to restrict the fixture directory.');
                }
            })());
            $this->fail('Expected publication and cleanup failures.');
        } catch (\Componenta\Stdlib\Exception\FileWriteCleanupException $failure) {
            expect($failure->writeFailure)->toBeInstanceOf(\Componenta\Stdlib\Exception\FileWriteException::class);
            expect($failure->writeFailure->getPrevious())->toBeInstanceOf(ErrorException::class);
            expect($failure->getPrevious())->toBeInstanceOf(\Componenta\Stdlib\Exception\FileWriteException::class);
            expect($failure->getPrevious()->getPrevious())->toBeInstanceOf(ErrorException::class);
        }
    } finally {
        chmod($directory, 0700);
    }

    expect(file_get_contents($path))->toBe('original');
    $temporary = glob($directory . '/.componenta-write-*');
    expect($temporary)->toHaveCount(1);
    expect(file_get_contents($temporary[0]))->toBe('replacement');
});

it('rejects a named pipe before opening or consuming the input', function (string $operation): void {
    if (DIRECTORY_SEPARATOR !== '/' || !function_exists('posix_mkfifo')) {
        $this->markTestSkipped('POSIX named pipes are unavailable.');
    }
    expect(posix_mkfifo($this->path, 0600))->toBeTrue();
    $input = (static function (): Generator {
        throw new LogicException('A special file must be rejected before consuming data.');
        yield '';
    })();

    expect(fn () => FileWriter::$operation($this->path, $input))
        ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class);
    clearstatcache(true, $this->path);
    expect(filetype($this->path))->toBe('fifo');
})->with(['write', 'append', 'appendWithRollback', 'writeAtomic', 'create']);

it('leaves the previous contents and permissions intact if atomic replacement exceeds its byte limit', function (): void {
    FileWriter::create($this->path, 'previous');
    $before = fileperms($this->path);
    expect(fn () => FileWriter::writeAtomic(
        $this->path,
        ['ab', 'cde'],
        new FileWriteOptions(maxBytes: 4),
    ))->toThrow(FileWriteLimitException::class);
    clearstatcache(true, $this->path);
    expect(file_get_contents($this->path))->toBe('previous');
    expect(fileperms($this->path))->toBe($before);
    expect(glob($this->directory . '/.componenta-write-*'))->toBe([]);
});


it('does not misclassify a producer exception as an internal dependency failure', function (): void {
    FileWriter::create($this->path, 'original');
    $producerFailure = new \Componenta\Stdlib\Exception\ResourceStreamWriteException('Upstream producer failed.');
    try {
        FileWriter::writeAtomic($this->path, (static function () use ($producerFailure): Generator {
            yield 'prefix';
            throw $producerFailure;
        })());
        $this->fail('Expected the original producer failure.');
    } catch (\Componenta\Stdlib\Exception\ResourceStreamWriteException $failure) {
        expect($failure)->toBe($producerFailure);
    }
    expect(file_get_contents($this->path))->toBe('original');
    expect(glob($this->directory . '/.componenta-write-*'))->toBe([]);
});



it('preserves producer limit exceptions rather than translating them into file limits', function (): void {
    FileWriter::create($this->path, 'original');
    $producerFailure = new \Componenta\Stdlib\Exception\ResourceStreamWriteLimitException(7);
    try {
        FileWriter::writeAtomic($this->path, (static function () use ($producerFailure): Generator {
            yield 'prefix';
            throw $producerFailure;
        })());
        $this->fail('Expected the original producer failure.');
    } catch (\Componenta\Stdlib\Exception\ResourceStreamWriteLimitException $failure) {
        expect($failure)->toBe($producerFailure);
    }
    expect(file_get_contents($this->path))->toBe('original');
    expect(glob($this->directory . '/.componenta-write-*'))->toBe([]);
});

it('rejects every PHP wrapper scheme before inspecting or creating directories', function (string $scheme): void {
    expect(stream_wrapper_register($scheme, FileWriterWrapperProbe::class))->toBeTrue();
    FileWriterWrapperProbe::$calls = [];
    try {
        $path = $scheme . '://parent/file';
        $options = new FileWriteOptions(directoryPermissions: 0700);
        foreach (['write', 'append', 'appendWithRollback', 'writeAtomic', 'create'] as $operation) {
            expect(fn () => FileWriter::$operation($path, 'data', options: $options))
                ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class);
            expect(FileWriterWrapperProbe::$calls)->toBe([]);
        }
    } finally {
        stream_wrapper_unregister($scheme);
    }
})->with(['componentawriteprobe', '1componentawriteprobe', '+componentawriteprobe', '.componentawriteprobe', '-componentawriteprobe']);

final class FileWriterWrapperProbe
{
    public mixed $context;
    public static array $calls = [];

    public function url_stat(string $path, int $flags): array|false
    {
        self::$calls[] = 'url_stat';
        return false;
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        self::$calls[] = 'mkdir';
        return true;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$calls[] = 'stream_open';
        return false;
    }
}


it('exposes the actual file size after an unsuccessful replacement truncates the file', function (): void {
    FileWriter::create($this->path, 'original');
    $failure = new LogicException('Producer failed before yielding its first chunk.');
    $producer = (static function () use ($failure): Generator {
        throw $failure;
        yield '';
    })();
    expect(filesize($this->path))->toBe(8);
    try {
        FileWriter::write($this->path, $producer);
        $this->fail('Expected the original producer exception.');
    } catch (LogicException $caught) {
        expect($caught)->toBe($failure);
    }
    // Do not clear the cache here: the writer must invalidate metadata after
    // mutating the destination, including when the producer throws.
    expect(filesize($this->path))->toBe(0);
    expect(file_get_contents($this->path))->toBe('');
});

it('invalidates transient metadata cached by a producer after append rollback', function (): void {
    $path = $this->path;
    FileWriter::create($path, 'original');
    $failure = new LogicException('Producer failed after appending a prefix.');

    try {
        FileWriter::appendWithRollback($path, (static function () use ($path, $failure): Generator {
            yield 'abc';
            clearstatcache(true, $path);
            expect(filesize($path))->toBe(11);
            throw $failure;
        })());
        $this->fail('Expected the original producer exception.');
    } catch (LogicException $caught) {
        expect($caught)->toBe($failure);
    }

    expect(filesize($path))->toBe(8);
    expect(file_get_contents($path))->toBe('original');
});


it('rejects native data URIs without a scheme delimiter before consuming data or creating directories', function (string $operation, string $path): void {
    $previous = getcwd();
    expect($previous)->toBeString();
    expect(chdir($this->directory))->toBeTrue();
    $consumed = false;
    $producer = (static function () use (&$consumed): Generator {
        $consumed = true;
        yield 'wrong';
    })();
    try {
        expect(fn () => FileWriter::$operation($path, $producer, options: new FileWriteOptions(directoryPermissions: 0700)))
            ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class, 'Expected a local regular file path.');
        expect($consumed)->toBeFalse();
        expect(iterator_count(new FilesystemIterator('.', FilesystemIterator::SKIP_DOTS)))->toBe(0);
    } finally {
        chdir($previous);
    }
})->with(['write', 'append', 'appendWithRollback', 'create', 'writeAtomic', 'replaceAtomic'])
  ->with(['data:,payload', 'DATA:text/plain,payload', 'data:text/plain;base64,YQ==']);

it('accepts a caller-authorized POSIX basename starting with data colon when explicitly addressed as a file', function (): void {
    if (DIRECTORY_SEPARATOR !== '/') {
        $this->markTestSkipped('POSIX basename semantics are required.');
    }
    $path = $this->directory . '/data:,ordinary-file';
    FileWriter::create($path, 'ordinary');
    expect(file_get_contents($path))->toBe('ordinary');
});


it('rejects invalid Windows final names before creating requested parent directories', function (string $encodedName): void {
    if (DIRECTORY_SEPARATOR !== '\\') {
        $this->markTestSkipped('Windows path semantics are required.');
    }
    // JUnit XML must not contain raw legacy-code-page bytes or control characters.
    $name = hex2bin($encodedName);
    expect($name)->toBeString();
    $parent = $this->directory . '/must-not-create';
    $path = $parent . '/' . $name;
    $consumed = false;
    $producer = (static function () use (&$consumed): Generator {
        $consumed = true;
        yield 'wrong';
    })();
    expect(fn () => FileWriter::write($path, $producer, options: new FileWriteOptions(directoryPermissions: 0700)))
        ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class, 'Unsupported Windows file name or device path.');
    expect($consumed)->toBeFalse();
    expect(is_dir($parent))->toBeFalse();
})->with(array_map(bin2hex(...), [
    'colon:ads', 'bad<name', 'bad>name', 'bad"name', 'bad|name', 'bad?name', 'bad*name', "bad\x01name",
    'bad.', 'bad ', 'CON .txt', 'NUL', 'COM¹.txt', 'LPT².log', 'COM³', "COM\xB9.txt",
    "LPT\xB2.txt", "COM\xB3.txt",
]));

it('rejects malformed final components before filesystem creation', function (string $suffix): void {
    $parent = $this->directory . '/must-not-create';
    $path = $parent . $suffix;
    $consumed = false;
    $producer = (static function () use (&$consumed): Generator {
        $consumed = true;
        yield 'wrong';
    })();
    expect(fn () => FileWriter::writeAtomic($path, $producer, new FileWriteOptions(directoryPermissions: 0700)))
        ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class, 'Expected a local regular file path.');
    expect($consumed)->toBeFalse();
    expect(is_dir($parent))->toBeFalse();
})->with(['/', '/.', '/..']);

it('rejects mixed-case stream wrapper schemes before any wrapper call', function (): void {
    $scheme = 'componentawritercase';
    expect(stream_wrapper_register($scheme, FileWriterWrapperProbe::class))->toBeTrue();
    FileWriterWrapperProbe::$calls = [];
    try {
        expect(fn () => FileWriter::writeAtomic(strtoupper($scheme) . '://parent/file', 'wrong',
            new FileWriteOptions(directoryPermissions: 0700)))
            ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class, 'Expected a local regular file path.');
        expect(FileWriterWrapperProbe::$calls)->toBe([]);
    } finally {
        stream_wrapper_unregister($scheme);
    }
});

it('preserves POSIX backslash basenames and rejects trailing Windows separators before creation', function (): void {
    $path = $this->directory . '/name\\';
    if (DIRECTORY_SEPARATOR === '/') {
        FileWriter::create($path, 'literal');
        expect(file_get_contents($path))->toBe('literal');
    } else {
        expect(fn () => FileWriter::create($path, 'wrong', new FileWriteOptions(directoryPermissions: 0700)))
            ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class, 'Expected a local regular file path.');
        expect(is_dir($this->directory . '/name'))->toBeFalse();
    }
});

it('rejects explicit POSIX permissions on Windows before creating a missing parent', function (): void {
    if (DIRECTORY_SEPARATOR !== '\\') {
        $this->markTestSkipped('Windows permission semantics are required.');
    }
    $path = $this->directory . '/must-not-create/data.bin';
    expect(fn () => FileWriter::write($path, 'wrong', options: new FileWriteOptions(permissions: 0600, directoryPermissions: 0700)))
        ->toThrow(InvalidArgumentException::class, 'Explicit POSIX file permissions are unsupported on this platform.');
    expect(is_dir(dirname($path)))->toBeFalse();
});

it('rejects Windows namespace prefixes before resolving otherwise valid directory names', function (): void {
    if (DIRECTORY_SEPARATOR !== '\\') {
        $this->markTestSkipped('Windows path semantics are required.');
    }
    $ordinary = str_replace('/', '\\', $this->directory . '/must-not-create/data.bin');
    foreach (['\\\\?\\' . $ordinary, '\\\\.\\' . $ordinary] as $path) {
        expect(fn () => FileWriter::writeAtomic($path, 'wrong', new FileWriteOptions(directoryPermissions: 0700)))
            ->toThrow(\Componenta\Stdlib\Exception\FileWriteException::class, 'Unsupported Windows file name or device path.');
    }
    expect(is_dir($this->directory . '/must-not-create'))->toBeFalse();
});

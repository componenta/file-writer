<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriter;
use Componenta\Stdlib\ResourceStreamWriter;
use PhpBench\Attributes as Bench;

#[Bench\Revs(20)]
#[Bench\Iterations(5)]
#[Bench\BeforeMethods('verifyWrites')]
final class FileWriterBench
{
    public function verifyWrites(array $params): void
    {
        $size = $params['size'];
        $content = str_repeat('x', $size);
        foreach ([
            'atomic' => [false, static fn (string $path) => FileWriter::writeAtomic($path, $content)],
            'in-place' => [false, static fn (string $path) => FileWriter::write($path, $content)],
            'create' => [false, static fn (string $path) => FileWriter::create($path, $content)],
            'append' => [true, static fn (string $path) => FileWriter::append($path, $content)],
            'atomic chunks' => [false, static fn (string $path) => FileWriter::writeAtomic($path, self::chunks($size, 16384))],
            'append with rollback' => [true, static fn (string $path) => FileWriter::appendWithRollback($path, $content)],
            'native in-place' => [false, static fn (string $path) => file_put_contents($path, $content, LOCK_EX)],
            'native append' => [true, static fn (string $path) => file_put_contents($path, $content, FILE_APPEND | LOCK_EX)],
            'native atomic' => [false, static fn (string $path) => self::writeNativeAtomic($path, $content)],
            'atomic small chunks' => [false, static fn (string $path) => FileWriter::writeAtomic($path, self::chunks($size, 64))],
        ] as $subject => [$append, $write]) {
            $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
            try {
                if ($append) {
                    FileWriter::create($path, 'prefix');
                }
                $write($path);
                $expected = $append ? 'prefix' . $content : $content;
                if (file_get_contents($path) !== $expected) {
                    throw new RuntimeException("Unexpected file bytes after $subject.");
                }
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }

        foreach ([
            'repeated writes' => static fn ($stream) => self::writeSmallRepeatedly($stream, $size),
            'small chunks' => static fn ($stream) => ResourceStreamWriter::writeChunks($stream, self::chunks($size, 64)),
        ] as $subject => $write) {
            $stream = fopen('php://temp', 'w+b');
            try {
                $write($stream);
                if (ftell($stream) !== $size || !rewind($stream) || stream_get_contents($stream) !== $content) {
                    throw new RuntimeException("Unexpected stream bytes or cursor after $subject.");
                }
            } finally {
                fclose($stream);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchAtomic(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        try {
            FileWriter::writeAtomic($path, str_repeat('x', $params['size']));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchInPlace(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        try {
            FileWriter::write($path, str_repeat('x', $params['size']));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchCreate(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        try {
            FileWriter::create($path, str_repeat('x', $params['size']));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchAppend(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        FileWriter::create($path, 'prefix');
        try {
            FileWriter::append($path, str_repeat('x', $params['size']));
        } finally {
            unlink($path);
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchAtomicChunks(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        try {
            FileWriter::writeAtomic($path, self::chunks($params['size'], 16384));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchAppendWithRollback(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        FileWriter::create($path, 'prefix');
        try {
            FileWriter::appendWithRollback($path, str_repeat('x', $params['size']));
        } finally {
            unlink($path);
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchNativeInPlace(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        try {
            $content = str_repeat('x', $params['size']);
            if (file_put_contents($path, $content, LOCK_EX) !== strlen($content)) {
                throw new RuntimeException('Benchmark native write was incomplete.');
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchNativeAppend(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        FileWriter::create($path, 'prefix');
        try {
            $content = str_repeat('x', $params['size']);
            if (file_put_contents($path, $content, FILE_APPEND | LOCK_EX) !== strlen($content)) {
                throw new RuntimeException('Benchmark native append was incomplete.');
            }
        } finally {
            unlink($path);
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchNativeAtomic(array $params): void
    {
        $directory = sys_get_temp_dir();
        $path = $directory . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        try {
            self::writeNativeAtomic($path, str_repeat('x', $params['size']));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private static function writeNativeAtomic(string $path, string $content): void
    {
        $temporary = $path . '.tmp';
        $handle = fopen($temporary, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Benchmark temporary file could not be opened.');
        }
        try {
            try {
                if (fwrite($handle, $content) !== strlen($content) || !fflush($handle)) {
                    throw new RuntimeException('Benchmark temporary write was incomplete.');
                }
            } finally {
                fclose($handle);
            }
            if (!rename($temporary, $path)) {
                throw new RuntimeException('Benchmark publication failed.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchAtomicSmallChunks(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        try {
            FileWriter::writeAtomic($path, self::chunks($params['size'], 64));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchResourceRepeatedSmallWrites(array $params): void
    {
        $stream = fopen('php://temp', 'w+b');
        try {
            self::writeSmallRepeatedly($stream, $params['size']);
        } finally {
            fclose($stream);
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchResourceSmallChunks(array $params): void
    {
        $stream = fopen('php://temp', 'w+b');
        try {
            ResourceStreamWriter::writeChunks($stream, self::chunks($params['size'], 64));
        } finally {
            fclose($stream);
        }
    }

    public function sizes(): iterable
    {
        yield 'small' => ['size' => 128];
        yield 'large' => ['size' => 1048576];
    }

    private static function writeSmallRepeatedly(mixed $stream, int $remaining): void
    {
        while ($remaining > 0) {
            $size = min($remaining, 64);
            ResourceStreamWriter::write($stream, str_repeat('x', $size));
            $remaining -= $size;
        }
    }

    private static function chunks(int $remaining, int $chunkSize): Generator
    {
        while ($remaining > 0) {
            $size = min($remaining, $chunkSize);
            yield str_repeat('x', $size);
            $remaining -= $size;
        }
    }
}

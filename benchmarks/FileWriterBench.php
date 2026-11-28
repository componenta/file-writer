<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriter;
use PhpBench\Attributes as Bench;

#[Bench\Revs(20)]
#[Bench\Iterations(5)]
final class FileWriterBench
{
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
            FileWriter::writeAtomic($path, (static function () use ($params): Generator {
                for ($remaining = $params['size']; $remaining > 0;) {
                    $size = min($remaining, 16384);
                    yield str_repeat('x', $size);
                    $remaining -= $size;
                }
            })());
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
        $temporary = $path . '.tmp';
        $handle = fopen($temporary, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Benchmark temporary file could not be opened.');
        }
        try {
            try {
                $content = str_repeat('x', $params['size']);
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
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchAtomicSmallChunks(array $params): void
    {
        $path = sys_get_temp_dir() . '/componenta-writer-bench-' . bin2hex(random_bytes(12));
        try {
            FileWriter::writeAtomic($path, (static function () use ($params): Generator {
                for ($remaining = $params['size']; $remaining > 0;) {
                    $size = min($remaining, 64);
                    yield str_repeat('x', $size);
                    $remaining -= $size;
                }
            })());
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
            for ($remaining = $params['size']; $remaining > 0;) {
                $size = min($remaining, 64);
                \Componenta\Stdlib\ResourceStreamWriter::write($stream, str_repeat('x', $size));
                $remaining -= $size;
            }
        } finally {
            fclose($stream);
        }
    }

    #[Bench\ParamProviders('sizes')]
    public function benchResourceSmallChunks(array $params): void
    {
        $stream = fopen('php://temp', 'w+b');
        try {
            \Componenta\Stdlib\ResourceStreamWriter::writeChunks($stream, (static function () use ($params): Generator {
                for ($remaining = $params['size']; $remaining > 0;) {
                    $size = min($remaining, 64);
                    yield str_repeat('x', $size);
                    $remaining -= $size;
                }
            })());
        } finally {
            fclose($stream);
        }
    }

    public function sizes(): iterable
    {
        yield 'small' => ['size' => 128];
        yield 'large' => ['size' => 1048576];
    }
}

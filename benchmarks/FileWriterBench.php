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

    public function sizes(): iterable
    {
        yield 'small' => ['size' => 128];
        yield 'large' => ['size' => 1048576];
    }
}

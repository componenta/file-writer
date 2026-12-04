<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriter;
use PHPUnit\Framework\TestCase;

/** Only an AST discovery seed. The physical runner scores the full Pest suite. */
final class SeedTest extends TestCase
{
    public function testDiscoverySeed(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'file-writer-mutation-seed-');
        self::assertIsString($path);
        try {
            FileWriter::write($path, "a\0b");
            self::assertSame("a\0b", file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}

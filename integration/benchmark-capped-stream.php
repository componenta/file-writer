<?php

declare(strict_types=1);

use Psr\Http\Message\StreamInterface;

/** Independently capped reads and writes with ordinary concrete method dispatch. */
final class BenchmarkCappedStream implements StreamInterface
{
    public function __construct(
        private readonly StreamInterface $inner,
        private readonly int $capacity,
        private readonly ?int $readCapacity = null,
    ) {
        if ($capacity < 1) {
            throw new InvalidArgumentException('Benchmark write capacity must be positive.');
        }
        if ($readCapacity !== null && $readCapacity < 1) {
            throw new InvalidArgumentException('Benchmark read capacity must be positive.');
        }
    }

    public function write(string $string): int
    {
        return $this->inner->write(substr($string, 0, $this->capacity));
    }

    public function __toString(): string { return (string) $this->inner; }
    public function close(): void { $this->inner->close(); }
    public function detach(): mixed { return $this->inner->detach(); }
    public function getSize(): ?int { return $this->inner->getSize(); }
    public function tell(): int { return $this->inner->tell(); }
    public function eof(): bool { return $this->inner->eof(); }
    public function isSeekable(): bool { return $this->inner->isSeekable(); }
    public function seek(int $offset, int $whence = SEEK_SET): void { $this->inner->seek($offset, $whence); }
    public function rewind(): void { $this->inner->rewind(); }
    public function isWritable(): bool { return $this->inner->isWritable(); }
    public function isReadable(): bool { return $this->inner->isReadable(); }
    public function read(int $length): string
    {
        return $this->inner->read($this->readCapacity === null ? $length : min($length, $this->readCapacity));
    }
    public function getContents(): string { return $this->inner->getContents(); }
    public function getMetadata(?string $key = null): mixed { return $this->inner->getMetadata($key); }
}

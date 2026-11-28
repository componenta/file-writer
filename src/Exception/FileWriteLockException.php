<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Exception;

final class FileWriteLockException extends \RuntimeException implements FileWriteExceptionInterface
{
    public function __construct(public readonly bool $wouldBlock, ?\Throwable $previous = null)
    {
        parent::__construct(
            $wouldBlock ? 'File lock would block.' : 'Unable to acquire file lock.',
            previous: $previous,
        );
    }
}

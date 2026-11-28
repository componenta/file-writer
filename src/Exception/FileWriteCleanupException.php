<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Exception;

/** Both the primary operation and subsequent rollback or cleanup failed. */
final class FileWriteCleanupException extends \RuntimeException implements FileWriteExceptionInterface
{
    public function __construct(public readonly \Throwable $writeFailure, \Throwable $cleanupFailure)
    {
        parent::__construct('File write failed and cleanup could not be completed.', previous: $cleanupFailure);
    }
}

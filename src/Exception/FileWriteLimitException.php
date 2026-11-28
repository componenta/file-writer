<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Exception;

final class FileWriteLimitException extends \RuntimeException implements FileWriteExceptionInterface
{
    public function __construct(public readonly int $maxBytes)
    {
        parent::__construct(sprintf('Write exceeds the limit of %d bytes.', $maxBytes));
    }
}

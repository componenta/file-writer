<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use InvalidArgumentException;

/** Policies shared by the four file write operations. */
final readonly class FileWriteOptions
{
    /**
     * @param ?int $maxBytes Maximum new bytes, not final file size.
     * @param ?int $permissions POSIX permission bits (0000–0777), null for default policy.
     * @param ?int $directoryPermissions Create missing parent directories with this mode; null disables creation.
     * @param bool $sync Request synchronization of file data and metadata before closing.
     * @throws InvalidArgumentException
     */
    public function __construct(
        public ?int $maxBytes = null,
        public ?int $permissions = null,
        public ?int $directoryPermissions = null,
        public bool $sync = false,
    ) {
        if ($maxBytes !== null && $maxBytes < 0) {
            throw new InvalidArgumentException('Maximum bytes must be nonnegative.');
        }
        if ($permissions !== null && ($permissions < 0 || $permissions > 0o777)) {
            throw new InvalidArgumentException('File permissions must be between 0000 and 0777.');
        }
        if ($directoryPermissions !== null && ($directoryPermissions < 0 || $directoryPermissions > 0o777)) {
            throw new InvalidArgumentException('Directory permissions must be between 0000 and 0777.');
        }
    }
}

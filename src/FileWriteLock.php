<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

enum FileWriteLock
{
    case None;
    case Exclusive;
    case ExclusiveNonBlocking;
}

<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * What to print, and the exit code
 */
final readonly class Result
{
    public function __construct(public Status $status, public string $output)
    {
    }
}

<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Transport;

use OpenSolutions\Parley\Eapi\Exception\CommandException;

/**
 * How commands get to a device
 */
interface Transport
{
    /**
     * @param string $command For example: show version
     * @return array<string, mixed> Its output, from JSON
     * @throws CommandException If the device could not run it
     */
    public function run(string $command): array;
}

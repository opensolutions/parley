<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Eapi;

use OpenSolutions\Parley\Eapi\Exception\CommandException;
use OpenSolutions\Parley\Eapi\Transport\Transport;

final class FakeTransport implements Transport
{
    /** @var list<string> */
    public array $commands = [];

    /**
     * @param array<string, array<string, mixed>> $output By command
     */
    public function __construct(private readonly array $output)
    {
    }

    public function run(string $command): array
    {
        $this->commands[] = $command;

        return $this->output[$command] ?? throw new CommandException("$command: Invalid input");
    }
}

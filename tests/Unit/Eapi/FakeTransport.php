<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Eapi;

use Parley\Eapi\Exception\CommandException;
use Parley\Eapi\Transport\Transport;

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

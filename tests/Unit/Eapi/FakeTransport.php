<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Eapi;

use Parley\Eapi\Exception\CommandException;
use Parley\Eapi\Transport\Transport;
use Parley\Exception\AuthenticationException;

final class FakeTransport implements Transport
{
    /** @var list<string> */
    public array $commands = [];

    /**
     * @param array<string, array<string, mixed>> $output By command
     * @param list<string> $forbidden Commands which this user may not run
     */
    public function __construct(private readonly array $output, private readonly array $forbidden = [])
    {
    }

    public function run(string $command): array
    {
        $this->commands[] = $command;

        if (in_array($command, $this->forbidden, true)) {
            throw new AuthenticationException("This user may not run: $command");
        }

        return $this->output[$command] ?? throw new CommandException("$command: Invalid input");
    }
}

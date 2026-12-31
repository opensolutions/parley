<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp;

use OpenSolutions\Parley\Snmp\Type\EngineId;

/**
 * A device's SNMP agent. Anything that it does not have is null.
 */
final readonly class Engine
{
    /**
     * @param EngineId|null $id Unique to this agent
     * @param int|null $boots How many times the agent has started
     * @param int|null $time Seconds since the agent last started. Unlike the system uptime, this lasts 68 years.
     * @param int|null $maxMessageSize The largest message, in bytes, that the agent can send or receive
     */
    public function __construct(
        public ?EngineId $id,
        public ?int $boots,
        public ?int $time,
        public ?int $maxMessageSize,
    ) {
    }
}

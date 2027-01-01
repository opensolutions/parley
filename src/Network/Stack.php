<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * A number of switches which act as one: Juniper's Virtual Chassis, or Cisco's StackWise
 */
final readonly class Stack
{
    /**
     * @param array<int, StackMember> $members By ID
     * @param list<StackPort> $ports
     */
    public function __construct(public array $members, public array $ports = [])
    {
    }
}

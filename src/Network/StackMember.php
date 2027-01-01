<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * One of the switches in a stack. Anything that the device does not say is null.
 */
final readonly class StackMember
{
    /**
     * @param int $id Its number in the stack
     * @param bool|null $isReady Whether it is working as part of the stack. Null if the device does not say, which is likely to be as a member
     *                          which has been lost is no longer here.
     * @param string|null $status The vendor's own word for that. For example: verMismatch
     */
    public function __construct(
        public int $id,
        public ?StackRole $role,
        public ?bool $isReady = null,
        public ?string $status = null,
        public ?string $model = null,
        public ?string $serialNumber = null,
        public ?string $macAddress = null,
        public ?string $osVersion = null,
        public ?int $priority = null,
    ) {
    }
}

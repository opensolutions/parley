<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

final readonly class Temperature
{
    /**
     * @param string $name Where in the device this is
     * @param Reading $reading In C, with its status if the device has limits
     */
    public function __construct(public string $name, public Reading $reading)
    {
    }
}

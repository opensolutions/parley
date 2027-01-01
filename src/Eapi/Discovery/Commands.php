<?php

declare(strict_types=1);

namespace Parley\Eapi\Discovery;

use Parley\Eapi\Exception\CommandException;
use Parley\Eapi\Transport\Transport;
use Parley\Exception\AuthenticationException;

/**
 * The output of commands, each of which is only run once
 *
 * @internal
 */
final class Commands
{
    /** All of those that we use, for tools/record-eapi.php */
    public const array ALL = [
        'show version',
        'show hostname',
        'show inventory',
        'show interfaces',
        'show interfaces status',
        'show interfaces status errdisabled',
        'show interfaces switchport',
        'show interfaces transceiver detail',
        'show interfaces counters queue',
        'show snmp mib ifmib ifindex',
        'show port-channel detailed',
        'show lacp interface',
        'show lacp counters',
        'show lldp neighbors detail',
        'show vlan',
        'show mac address-table',
        'show spanning-tree',
        'show spanning-tree root detail',
        'show system environment all',
        'show processes top once',
        'show hardware capacity',
        'show ip arp vrf all',
        'show ipv6 neighbors vrf all',
        'show ipv6 interface',
        'show ip bgp summary vrf all',
        'show ipv6 bgp summary vrf all',
        'show bgp evpn summary',
        'show ip ospf',
        'show ip ospf neighbor',
        'show ospfv3 neighbor',
        'show isis summary',
        'show isis neighbors',
        'show bfd peers',
        'show vrrp',
        'show mlag',
        'show mlag interfaces',
        'show ip route summary',
        'show ipv6 route summary',
        'show file systems',
    ];

    /** @var array<string, array<string, mixed>> */
    private array $output = [];

    public function __construct(private readonly Transport $transport)
    {
    }

    /**
     * Empty if the device cannot run it, as that is also how it says that something is not in use
     *
     * @return array<string, mixed>
     */
    public function run(string $command): array
    {
        if (!isset($this->output[$command])) {
            try {
                $this->output[$command] = $this->transport->run($command);
            } catch (CommandException) {
                $this->output[$command] = [];
            }
        }

        return $this->output[$command];
    }

    /**
     * As run(), but also empty if this user may not run it. This is for what needs more rights than the rest of what it is with.
     *
     * @return array<string, mixed>
     */
    public function runIfAllowed(string $command): array
    {
        try {
            return $this->run($command);
        } catch (AuthenticationException) {
            return $this->output[$command] = [];
        }
    }
}

<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Tools;

use Parley\Tools\EapiAnonymiser;
use PHPUnit\Framework\TestCase;

final class EapiAnonymiserTest extends TestCase
{
    public function testNothingIdentifiableIsLeft(): void
    {
        $anonymiser = new EapiAnonymiser();

        self::assertNull($anonymiser->anonymise('show ip arp vrf all', ['vrfs' => []]));
        self::assertNull($anonymiser->anonymise('show running-config', ['cmds' => []]));
        self::assertSame(['hostname' => 'device01', 'fqdn' => 'device01'], $anonymiser->anonymise('show hostname', ['hostname' => 'secret', 'fqdn' => 'secret.net']));
        self::assertSame(['modelName' => 'DCS-7280', 'serialNumber' => 'SERIAL1'], $anonymiser->anonymise('show version', ['modelName' => 'DCS-7280', 'serialNumber' => 'SECRET', 'systemMacAddress' => '00:1c:73:aa:bb:cc', 'new' => 'secret', 'secret' => 1]));

        self::assertSame(['interfaces' => ['Ethernet1' => [
            'description' => 'Description of Ethernet1',
            'physicalAddress' => '02:00:00:00:00:01',
            'interfaceCounters' => ['inOctets' => 0, 'inDiscards' => 5],
        ]]], $anonymiser->anonymise('show interfaces', ['interfaces' => [
            'Ethernet1' => [
                'description' => 'secret customer',
                'physicalAddress' => '00:1c:73:aa:bb:cc',
                'interfaceAddress' => [['primaryIp' => ['address' => '10.1.2.3']]],
                'interfaceCounters' => ['inOctets' => 123456, 'inDiscards' => 5],
            ],
            'secret' => ['mtu' => 1500],
        ]]));

        // the same address is still the same one, in whichever format
        self::assertSame(['lldpNeighbors' => ['Ethernet1' => ['lldpNeighborInfo' => [[
            'chassisId' => '0200.0000.0001',
            'systemName' => 'neighbour1',
            'neighborInterfaceInfo' => ['interfaceId_v2' => 'Ethernet2', 'interfaceDescription' => 'Description'],
        ]]]]], $anonymiser->anonymise('show lldp neighbors detail', ['lldpNeighbors' => ['Ethernet1' => ['lldpNeighborInfo' => [[
            'chassisId' => '001c.73aa.bbcc',
            'systemName' => 'secret2.net',
            'systemDescription' => 'secret',
            'managementAddresses' => [['address' => '10.1.2.3']],
            'neighborInterfaceInfo' => ['interfaceId_v2' => 'Ethernet2', 'interfaceId' => '"secret"', 'interfaceDescription' => 'secret'],
        ]]]]]));

        self::assertSame(['vlans' => ['1' => ['name' => 'default'], '10' => ['name' => 'name10', 'interfaces' => ['Ethernet1' => []]]]], $anonymiser->anonymise('show vlan', [
            'vlans' => ['1' => ['name' => 'default'], '10' => ['name' => 'secret', 'interfaces' => ['Ethernet1' => ['x' => 'secret']]]],
        ]));
        self::assertSame(
            ['powerSupplySlots' => ['1' => ['name' => 'PWR-1', 'serialNum' => 'SERIAL2']], 'xcvrSlots' => ['1' => ['serialNum' => 'SERIAL1']]],
            $anonymiser->anonymise('show inventory', [
                'powerSupplySlots' => ['1' => ['name' => 'PWR-1', 'serialNum' => 'SECRET2']],
                'xcvrSlots' => ['1' => ['serialNum' => 'SECRET']],
                'storageSerials' => ['SECRET3' => ['serialNum' => 'SECRET3']],
            ]),
        );
        self::assertSame(['partnerSysId' => '8000,02-00-00-00-00-01'], $anonymiser->anonymise('show lacp interface', ['partnerSysId' => '8000,00-1c-73-aa-bb-cc']));
        self::assertStringNotContainsStringIgnoringCase('secret', implode(' ', array_keys($anonymiser->text)));
    }
}

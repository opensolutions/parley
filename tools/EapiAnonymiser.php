<?php

declare(strict_types=1);

namespace Parley\Tools;

/**
 * Removes anything identifiable from the output of eAPI commands so that it can be used as a test.
 *
 * This only keeps what it knows to be safe: anything which is not listed here is left out.
 */
final class EapiAnonymiser
{
    /** Those which are mostly IP addresses are not here, and so are left out */
    private const array COMMANDS = [
        'show version', 'show hostname', 'show inventory', 'show interfaces', 'show interfaces status', 'show interfaces status errdisabled',
        'show interfaces switchport', 'show interfaces transceiver detail', 'show interfaces counters queue', 'show snmp mib ifmib ifindex',
        'show port-channel detailed', 'show lacp interface', 'show lacp counters', 'show lldp neighbors detail', 'show vlan',
        'show mac address-table', 'show spanning-tree', 'show spanning-tree root detail', 'show system environment all',
        'show processes top once', 'show hardware capacity',
    ];

    /** What is in these is looked at too, and any numbers in these are kept */
    private const array KEYS = [
        // show version
        'uptime', 'bootupTimestamp', 'memTotal', 'memFree',
        // show inventory
        'xcvrSlots', 'systemInformation', 'numFans',
        // show interfaces
        'interfaces', 'bandwidth', 'mtu', 'lastStatusChangeTimestamp', 'interfaceCounters', 'inDiscards', 'outDiscards', 'lastClear',
        'linkStatusChanges', 'totalInErrors', 'totalOutErrors', 'inputErrorsDetail', 'outputErrorsDetail', 'runtFrames', 'giantFrames',
        'fcsErrors', 'alignmentErrors', 'symbolErrors', 'lateCollisions', 'counterRefreshTime',
        'interfaceStatuses', 'autoNegotiateActive', 'causes', 'ifIndex',
        'switchports', 'switchportInfo', 'accessVlanId', 'trunkingNativeVlanId',
        // show interfaces transceiver detail
        'temperature', 'voltage', 'txBias', 'txPower', 'rxPower', 'details', 'highAlarm', 'highWarn', 'lowAlarm', 'lowWarn',
        // show interfaces counters queue
        'ingressVoqCounters', 'egressQueueCounters', 'ucastQueues', 'mcastQueues', 'trafficClasses', 'dropPrecedences', 'droppedPackets',
        'droppedBytes',
        // LAGs
        'portChannels', 'activePorts', 'inactivePorts', 'partnerPortId', 'partnerPortState', 'actorPortState', 'activity', 'timeout',
        'aggregation', 'synchronization', 'collecting', 'distributing', 'defaulted', 'expired', 'lacpdusRxCount', 'lacpdusTxCount',
        // show lldp neighbors detail
        'lldpNeighbors', 'lldpNeighborInfo', 'systemCapabilities', 'neighborInterfaceInfo', 'bridge', 'router', 'repeater',
        'wlanAccessPoint', 'telephone', 'docsisCableDevice', 'stationOnly', 'other',
        // switching
        'vlans', 'unicastTable', 'tableEntries', 'vlanId', 'spanningTreeInstances', 'instances', 'rootBridge', 'priority',
        'systemIdExtension', 'cost',
        // show system environment all
        'tempSensors', 'cardSlots', 'powerSupplySlots', 'overheatThreshold', 'criticalThreshold', 'currentTemperature', 'cooling',
        'fanTraySlots', 'fans', 'maxSpeed', 'actualSpeed', 'extra', 'powerSupplies',
        // show processes top once
        'cpuInfo', '%Cpu(s)', 'idle',
        // show hardware capacity
        'tables', 'used', 'free', 'highWatermark',
    ];

    /** Each is replaced, and always by the same one */
    private const array SERIAL_NUMBERS = ['serialNumber', 'vendorSn', 'serialNum'];

    /** How busy it is */
    private const array TRAFFIC = [
        'inOctets', 'outOctets', 'inUcastPkts', 'outUcastPkts', 'inMulticastPkts', 'outMulticastPkts', 'inBroadcastPkts', 'outBroadcastPkts',
        'enqueuedPackets', 'enqueuedBytes',
    ];

    /** Text which is always EOS's own, or a vendor's */
    private const array TEXT = [
        'modelName', 'version', 'mfgName', 'lineProtocolStatus', 'interfaceStatus', 'hardware', 'duplex', 'interfaceType', 'mediaType', 'slot',
        'channel', 'causes', 'mode', 'chassisIdType', 'interfaceIdType', 'entryType', 'protocol', 'state', 'role', 'hwStatus', 'status',
        'label', 'relPos', 'table', 'feature', 'chip', 'partnerOperKey',
    ];

    /** Interfaces, and the numbers of slots, VLANs, spanning trees, queues, etc. */
    private const string SAFE_NAME = '~^(?:(?:Ethernet|Port-Channel|Management|Loopback|Vlan|Vxlan|Tunnel|Et|Po|Ma|Lo|Vl|Vx|Tu)\d+(?:/\d+)*(?:\.\d+)?|\d+(?:/\d+)*|MST\d+|VL\d+|RST\d+|TC\d+|DP[\d-]+)$~';

    private const string MAC = '~(?:[0-9a-f]{4}\.){2}[0-9a-f]{4}$|(?:[0-9a-f]{2}[:-]){5}[0-9a-f]{2}$~i';

    /** @var array<string, string> Fake MAC addresses by real one */
    private array $macs = [];

    /** @var array<string, string> */
    private array $neighbours = [];

    /** @var array<string, string> Fake serial numbers by real one */
    private array $serialNumbers = [];

    /** @var array<string, true> Text for a person to check */
    public private(set) array $text = [];

    /**
     * @param array<string, mixed> $output
     * @return array<string, mixed>|null Null if this should not be kept at all
     */
    public function anonymise(string $command, array $output): ?array
    {
        return in_array($command, self::COMMANDS, true) ? $this->values($output, $command, []) : null;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param list<string> $path
     * @return array<array-key, mixed>
     */
    private function values(array $values, string $command, array $path): array
    {
        $safe = [];
        foreach ($values as $key => $value) {
            // the items of a list are like the list
            $name = is_int($key) && array_is_list($values) ? end($path) : (string) $key;
            $isKnown = in_array($name, self::KEYS, true) || preg_match(self::SAFE_NAME, $name) === 1;

            $new = match (true) {
                is_array($value) => $isKnown || in_array($name, self::TEXT, true) ? $this->values($value, $command, [...$path, $name]) : null,
                in_array($name, self::TRAFFIC, true) => 0,
                is_string($value) => $this->string($name, $value, $command, $path),
                default => $isKnown ? $value : null,
            };

            if ($new !== null) {
                $safe[$key] = $new;
            }
        }

        return $safe;
    }

    /**
     * @param list<string> $path
     */
    private function string(string $key, string $value, string $command, array $path): ?string
    {
        if ($value === '') {
            return in_array($key, self::SERIAL_NUMBERS, true) ? null : '';
        }

        return match (true) {
            in_array($key, ['hostname', 'fqdn'], true) => 'device01',
            in_array($key, ['macAddress', 'physicalAddress', 'chassisId', 'partnerSysId'], true) => $this->mac($value),
            $key === 'systemName' => $this->neighbours[strtolower(explode('.', $value)[0])] ??= 'neighbour' . count($this->neighbours) + 1,
            in_array($key, self::SERIAL_NUMBERS, true) => trim($value) === 'N/A' ? $value : $this->serialNumbers[trim($value)] ??= 'SERIAL' . count($this->serialNumbers) + 1,
            $key === 'interfaceDescription' => 'Description',
            $command === 'show inventory' => match ($key) {
                'name', 'description', 'modelName', 'mfgName', 'hardwareRev' => $this->kept($value),
                default => null,
            },
            in_array($key, ['interfaceId', 'interfaceId_v2', 'interface'], true) => preg_match(self::SAFE_NAME, trim($value, '"')) === 1 ? $value : null,
            $key === 'description' && $command === 'show interfaces' => 'Description of ' . end($path),
            $key === 'description' && in_array('tempSensors', $path, true),
            $key === 'name' && in_array('tempSensors', $path, true) => $this->kept($value),
            $key === 'name' && $command === 'show vlan' => $value === 'default' ? $value : 'name' . end($path),
            in_array($key, self::TEXT, true) => $this->kept($value),
            default => null,
        };
    }

    private function kept(string $value): string
    {
        $this->text[$value] = true;

        return $value;
    }

    /** In the same format, and with any priority before it */
    private function mac(string $value): ?string
    {
        if (preg_match(self::MAC, $value, $m) !== 1) {
            return null;
        }
        $real = strtolower(preg_replace('/[^0-9a-f]/i', '', $m[0]));
        $fake = trim($real, '0') === '' ? $real : $this->macs[$real] ??= sprintf('0200%08x', count($this->macs) + 1);

        return substr($value, 0, -strlen($m[0])) . (str_contains($m[0], '.')
            ? implode('.', str_split($fake, 4))
            : implode($m[0][2], str_split($fake, 2)));
    }
}

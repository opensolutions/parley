<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Alarm;
use Parley\Network\Disk;
use Parley\Network\HardwarePart;
use Parley\Network\HardwareStatus;
use Parley\Network\HardwareTable;
use Parley\Network\Health;
use Parley\Network\Memory;
use Parley\Network\Processor;
use Parley\Network\Reading;
use Parley\Network\Severity;
use Parley\Network\Temperature;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\CiscoEntityFruControlMib\CefcFanTrayOperStatus;
use Parley\Snmp\Mib\CiscoEntityFruControlMib\PowerOperType;
use Parley\Snmp\Mib\CiscoEnvmonMib\CiscoEnvMonState;
use Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use Parley\Snmp\Mib\EntityStateMib\EntityOperState;
use Parley\Snmp\Mib\EntityStateMib\EntStateEntry;
use Parley\Snmp\Mib\ExtremeSystemMib\ExtremePowerSupplyStatus;
use Parley\Snmp\Mib\FoundrySnAgentMib\SnAgentTempEntry;
use Parley\Snmp\Mib\FoundrySnAgentMib\SnChasFan2OperStatus;
use Parley\Snmp\Mib\FoundrySnAgentMib\SnChasFanOperStatus;
use Parley\Snmp\Mib\FoundrySnAgentMib\SnChasPwrSupply2OperStatus;
use Parley\Snmp\Mib\FoundrySnAgentMib\SnChasPwrSupplyOperStatus;
use Parley\Snmp\Mib\HuaweiEntityExtentMib\HwEntityFanPresent;
use Parley\Snmp\Mib\HuaweiEntityExtentMib\HwEntityFanState;
use Parley\Snmp\Mib\HuaweiEntityExtentMib\HwEntityPwrPresent;
use Parley\Snmp\Mib\HuaweiEntityExtentMib\HwEntityPwrState;
use Parley\Snmp\Mib\JuniperAlarmMib;
use Parley\Snmp\Mib\JuniperAlarmMib\JnxRedAlarmState;
use Parley\Snmp\Mib\JuniperAlarmMib\JnxYellowAlarmState;
use Parley\Snmp\Mib\JuniperMib\JnxOperatingEntry;
use Parley\Snmp\Mib\JuniperMib\JnxOperatingState;
use Parley\Snmp\Mib\MikrotikMib;
use Parley\Snmp\Mib\MikrotikMib\BoolValue;
use Parley\Snmp\Mib\MikrotikMib\MtxrGaugeUnit;
use Parley\Snmp\Mib\Table;
use Parley\Snmp\Mib\TimetraChassisMib\TmnxHwClass;
use Parley\Snmp\Mib\TimetraChassisMib\TmnxHwOperState;

/**
 * Most vendors have their own MIBs for this. What theirs does not have, or if there is none for a vendor, is from ENTITY-MIB,
 * those which add to it, and HOST-RESOURCES-MIB.
 *
 * @internal
 */
final class HealthReport
{
    /** hrStorageRam */
    private const string RAM = '1.3.6.1.2.1.25.2.1.2';

    /** hrStorageFixedDisk and hrStorageFlashMemory */
    private const array DISKS = ['1.3.6.1.2.1.25.2.1.4', '1.3.6.1.2.1.25.2.1.9'];

    /** hrStorageVirtualMemory */
    private const string VIRTUAL = '1.3.6.1.2.1.25.2.1.3';

    /** What is always full, as nothing can be written to it: devices, and the parts of an operating system */
    private const string NOT_A_DISK = '~^(devfs|procfs|\w*procfs)\b|\.uzip\b|/packages/mnt/|/dev$|/proc$|\buswitchd\b|/dev/loop\d|/run/initramfs$|^/(sys|snap|media|mnt/air|run/credentials)\b|squashfs|cdrom~i';

    private const string TRANSCEIVER = '/\b(xcvr|transceiver|sfp|xfp|cfp|gbic|optic|dom)\b|sfp|\bmodule temperature\b/i';

    public static function find(Client $client, Discoverer $discoverer): Health
    {
        $health = match (true) {
            $discoverer->isFrom(Discoverer::JUNIPER) => self::juniper($client),
            $discoverer->isFrom(Discoverer::EXTREME) => self::extreme($client),
            $discoverer->isFrom(Discoverer::CISCO) => self::cisco($client, $discoverer->hardware()),
            $discoverer->isFrom(Discoverer::FOUNDRY) => self::foundry($client),
            $discoverer->isFrom(Discoverer::HUAWEI) => self::huawei($client, $discoverer->hardware()),
            $discoverer->isFrom(Discoverer::MIKROTIK) => self::mikrotik($client),
            $discoverer->isFrom(Discoverer::NOKIA) => self::nokia($client),
            default => new Health(),
        };

        $states = $client->mibs()->entityStateMib()->entStateTable();

        return new Health(
            $health->temperatures ?: self::sensors($discoverer),
            $health->fans ?: self::parts($client, $discoverer, $states, 'fan'),
            $health->powerSupplies ?: self::parts($client, $discoverer, $states, 'powerSupply'),
            $health->processors ?: self::processors($client),
            array_values(array_filter($health->memory ?: self::memory($discoverer), fn (Memory $memory) => $memory->total > 0)),
            $discoverer->isFrom(Discoverer::JUNIPER) ? self::juniperAlarms($client, $discoverer) : [],
            $discoverer->isFrom(Discoverer::ARISTA) ? self::aristaTables($client) : [],
            self::disks($discoverer),
        );
    }

    /**
     * @return list<HardwareTable>
     */
    private static function aristaTables(Client $client): array
    {
        $tables = [];
        foreach ($client->mibs()->aristaHardwareUtilizationMib()->aristaHardwareUtilizationTable()->valid('inUseEntries') as $row) {
            // the maximum is for if nothing else used it, and so is not the same as these two together
            if ($row->freeEntries !== null && $row->inUseEntries + $row->freeEntries > 0) {
                $tables[] = new HardwareTable(
                    $row->resource,
                    $row->feature === '' ? null : $row->feature,
                    $row->forwardingElement === '' ? null : $row->forwardingElement,
                    (int) $row->inUseEntries,
                    $row->freeEntries,
                    $row->highWatermark,
                );
            }
        }

        return $tables;
    }

    /**
     * Those which light up the front of it. What they are about is not in any MIB.
     *
     * @return list<Alarm>
     */
    private static function juniperAlarms(Client $client, Discoverer $discoverer): array
    {
        $mib = new JuniperAlarmMib($client->fetch(JuniperAlarmMib::OBJECTS));

        $alarms = [];
        if ($mib->jnxRedAlarmState() === JnxRedAlarmState::on) {
            $alarms[] = new Alarm(Severity::Critical, $mib->jnxRedAlarmCount(), $discoverer->time($mib->jnxRedAlarmLastChange()));
        }
        if ($mib->jnxYellowAlarmState() === JnxYellowAlarmState::on) {
            $alarms[] = new Alarm(Severity::Warning, $mib->jnxYellowAlarmCount(), $discoverer->time($mib->jnxYellowAlarmLastChange()));
        }

        return $alarms;
    }

    /**
     * Junos has one table of everything, with zero for whatever is not relevant to a part
     */
    private static function juniper(Client $client): Health
    {
        $temperatures = $fans = $supplies = $processors = $memory = [];
        foreach ($client->mibs()->juniperMib()->jnxOperatingTable() as $index => $row) {
            $name = Hardware::text($row->operatingDescr) ?? "Part $index";

            if (preg_match('/^(power supply|pem|psm|pdu|psu)\b/i', $name) === 1) {
                $supplies[] = new HardwarePart($name, self::juniperStatus($row));
            } elseif (preg_match('/\bfan\b|\bblower\b/i', $name) === 1) {
                $fans[] = new HardwarePart($name, self::juniperStatus($row));
            }

            if ($row->operatingTemp > 0) {
                $temperatures[] = new Temperature($name, new Reading($row->operatingTemp, 'C'));
            }

            // only those with their own memory have a processor
            $size = $row->operatingDRAMSize > 0 ? $row->operatingDRAMSize : ($row->operatingMemory ?? 0) * 1024 ** 2;
            if ($size > 0) {
                $processors[] = new Processor($name, $row->operatingCPU ?? 0);
                $memory[] = new Memory($name, (int) round($size * ($row->operatingBuffer ?? 0) / 100), $size);
            }
        }

        return new Health($temperatures, $fans, $supplies, $processors, $memory);
    }

    private static function juniperStatus(JnxOperatingEntry $row): ?HardwareStatus
    {
        return match ($row->operatingState) {
            JnxOperatingState::running, JnxOperatingState::ready, JnxOperatingState::standby => HardwareStatus::Ok,
            // the other fans have failed, or it is hot
            JnxOperatingState::runningAtFullSpeed => HardwareStatus::Warning,
            JnxOperatingState::down => HardwareStatus::Failed,
            default => null,
        };
    }

    private static function extreme(Client $client): Health
    {
        $system = $client->mibs()->extremeSystemMib();
        $monitor = $client->mibs()->extremeSoftwareMonitorMib();

        $degrees = $system->extremeCurrentTemperature();
        $isHot = $system->extremeOverTemperatureAlarm();

        $fans = $supplies = $processors = $memory = [];
        foreach ($system->extremeFanStatusTable() as $number => $row) {
            $fans[] = new HardwarePart("Fan $number", match (true) {
                $row->present === false => HardwareStatus::Absent,
                $row->operational === null => null,
                default => $row->operational ? HardwareStatus::Ok : HardwareStatus::Failed,
            }, $row->speed);
        }

        foreach ($system->extremePowerSupplyTable() as $number => $row) {
            $supplies[] = new HardwarePart("Power supply $number", match ($row->supplyStatus) {
                ExtremePowerSupplyStatus::presentOK => HardwareStatus::Ok,
                ExtremePowerSupplyStatus::presentNotOK => HardwareStatus::Failed,
                ExtremePowerSupplyStatus::presentPowerOff => HardwareStatus::Off,
                ExtremePowerSupplyStatus::notPresent => HardwareStatus::Absent,
                null => null,
            });
        }

        // numbers as text, and in KB
        foreach ($monitor->extremeCpuMonitorSystemTable() as $slot => $row) {
            if (is_numeric($row->utilization1min)) {
                $processors[] = new Processor("Slot $slot", (int) round((float) $row->utilization1min));
            }
        }
        foreach ($monitor->extremeMemoryMonitorSystemTable() as $slot => $row) {
            if ((int) $row->systemTotal > 0 && is_numeric($row->systemFree)) {
                $memory[] = new Memory("Slot $slot", ((int) $row->systemTotal - (int) $row->systemFree) * 1024, (int) $row->systemTotal * 1024);
            }
        }

        $total = $processors === [] ? $monitor->extremeCpuMonitorTotalUtilization() : null;

        return new Health(
            $degrees > 0 ? [new Temperature('System', new Reading($degrees, 'C', highAlarm: $isHot === true ? $degrees : null))] : [],
            $fans,
            $supplies,
            $total === null ? $processors : [new Processor('System', $total)],
            $memory,
        );
    }

    /**
     * IOS has CISCO-ENVMON-MIB, while NX-OS has CISCO-ENTITY-FRU-CONTROL-MIB. That is dealt with in parts().
     */
    private static function cisco(Client $client, Hardware $hardware): Health
    {
        $environment = $client->mibs()->ciscoEnvmonMib();
        $status = fn (?CiscoEnvMonState $state) => match ($state) {
            CiscoEnvMonState::normal => HardwareStatus::Ok,
            CiscoEnvMonState::warning => HardwareStatus::Warning,
            CiscoEnvMonState::critical, CiscoEnvMonState::shutdown, CiscoEnvMonState::notFunctioning => HardwareStatus::Failed,
            CiscoEnvMonState::notPresent => HardwareStatus::Absent,
            null => null,
        };

        $temperatures = $fans = $supplies = $processors = $memory = [];
        foreach ($environment->ciscoEnvMonTemperatureStatusTable() as $index => $row) {
            if ($row->statusValue > 0) {
                $temperatures[] = new Temperature(
                    Hardware::text($row->statusDescr) ?? "Sensor $index",
                    new Reading($row->statusValue, 'C', highAlarm: $row->threshold > 0 ? $row->threshold : null),
                );
            }
        }
        foreach ($environment->ciscoEnvMonFanStatusTable() as $index => $row) {
            $fans[] = new HardwarePart(Hardware::text($row->statusDescr) ?? "Fan $index", $status($row->state));
        }
        foreach ($environment->ciscoEnvMonSupplyStatusTable() as $index => $row) {
            $supplies[] = new HardwarePart(Hardware::text($row->statusDescr) ?? "Power supply $index", $status($row->state));
        }

        // the memory here is all that NX-OS has, and is in KB
        $system = [];
        foreach ($client->mibs()->ciscoProcessMib()->cpmCPUTotalTable() as $index => $row) {
            $part = $row->totalPhysicalIndex > 0 ? $hardware->parts->row($row->totalPhysicalIndex) : null;
            $name = Hardware::text($part?->name) ?? '';
            // the name of a switch can be just its number in the stack
            if ($name === '' || ctype_digit($name)) {
                $name = Hardware::text($part?->descr) ?? "Processor $index";
            }
            $load = $row->total1minRev ?? $row->total1min;
            if ($load !== null) {
                $processors[] = new Processor($name, $load);
            }
            if ($row->memoryUsed > 0 && $row->memoryFree !== null) {
                $used = (int) ($row->memoryHCUsed ?? $row->memoryUsed);
                $system[] = new Memory($name, $used * 1024, ($used + (int) ($row->memoryHCFree ?? $row->memoryFree)) * 1024);
            }
        }

        foreach ($client->mibs()->ciscoMemoryPoolMib()->ciscoMemoryPoolTable() as $index => $row) {
            if ($row->used !== null && $row->free !== null && $row->valid !== false) {
                $memory[] = new Memory(Hardware::text($row->name) ?? "Pool $index", $row->used, $row->used + $row->free);
            }
        }
        // the newer version, for which the older one can also be there but without some of the pools
        $newer = [];
        foreach ($client->mibs()->ciscoEnhancedMempoolMib()->cempMemPoolTable() as $index => $row) {
            $used = $row->hcUsed ?? $row->used;
            $free = $row->hcFree ?? $row->free;
            // IOS XR has the parts of its memory which are set aside for its software too, and those are always full
            $isFixed = $free === 0 && in_array($row->name, ['image', 'reserved'], true);
            if ($used !== null && $free !== null && $row->valid !== false && !$isFixed) {
                $newer[] = new Memory(Hardware::text($row->name) ?? "Pool $index", (int) $used, (int) $used + (int) $free);
            }
        }

        return new Health($temperatures, $fans, $supplies, $processors, $newer ?: $memory ?: $system);
    }

    /**
     * Brocade and Ruckus too. A stack has its own tables, with the number of the unit; the others are for just one device.
     */
    private static function foundry(Client $client): Health
    {
        $mib = $client->mibs()->foundrySnAgentMib();
        $status = fn (SnChasFanOperStatus|SnChasFan2OperStatus|SnChasPwrSupplyOperStatus|SnChasPwrSupply2OperStatus|null $state) => match ($state?->name) {
            'normal' => HardwareStatus::Ok,
            'failure' => HardwareStatus::Failed,
            default => null,
        };

        // all temperatures are in half degrees
        $temperatures = $fans = $supplies = $processors = $memory = [];
        foreach ($mib->snAgentTemp2Table()->valid('value') as $row) {
            if ($row->value !== null && $row->value !== 0) {
                $temperatures[] = new Temperature("Unit $row->unitNum slot $row->slotNum sensor $row->sensorId", new Reading($row->value / 2, 'C'));
            }
        }
        if ($temperatures === []) {
            $rows = iterator_to_array($mib->snAgentTempTable()->valid('value'));
            // some describe a few sensors with the same words
            $uses = array_count_values(array_map(fn (SnAgentTempEntry $row) => Hardware::text($row->sensorDescr) ?? '', $rows));
            foreach ($rows as $row) {
                if ($row->value !== null && $row->value !== 0) {
                    $name = Hardware::text($row->sensorDescr);
                    $temperatures[] = new Temperature(
                        $name !== null && $uses[$name] === 1 ? $name : "Slot $row->slotNum sensor $row->sensorId",
                        new Reading($row->value / 2, 'C'),
                    );
                }
            }
        }
        $degrees = $temperatures === [] ? $mib->snChasActualTemperature() : null;
        if ($degrees !== null && $degrees !== 0) {
            $limit = fn (?int $limit) => $limit > 0 ? $limit / 2 : null;
            $temperatures[] = new Temperature('Chassis', new Reading(
                $degrees / 2,
                'C',
                highWarning: $limit($mib->snChasWarningTemperature()),
                highAlarm: $limit($mib->snChasShutdownTemperature()),
            ));
        }

        // the descriptions are often empty, or all the same
        foreach ($mib->snChasFan2Table() as $row) {
            $fans[] = new HardwarePart("Fan $row->unit/$row->index", $status($row->operStatus));
        }
        if ($fans === []) {
            foreach ($mib->snChasFanTable() as $index => $row) {
                $fans[] = new HardwarePart("Fan $index", $status($row->operStatus));
            }
        }
        foreach ($mib->snChasPwrSupply2Table() as $row) {
            $supplies[] = new HardwarePart("Power supply $row->unit/$row->index", $status($row->operStatus));
        }
        if ($supplies === []) {
            foreach ($mib->snChasPwrSupplyTable() as $index => $row) {
                $supplies[] = new HardwarePart("Power supply $index", $status($row->operStatus));
            }
        }

        foreach ($mib->snAgentCpuUtilTable() as $row) {
            $load = $row->utilPercent ?? ($row->util100thPercent === null ? null : (int) round($row->util100thPercent / 100));
            // each is there for a few lengths of time, in seconds
            if ($row->utilInterval === 60 && $load !== null) {
                $processors[] = new Processor("Slot $row->utilSlotNum processor $row->utilCpuId", $load);
            }
        }
        $load = $processors === [] ? $mib->snAgGblCpuUtil1MinAvg() : null;
        if ($load !== null) {
            $processors[] = new Processor('System', $load);
        }

        foreach ($mib->snAgentBrdTable() as $index => $row) {
            if ($row->memoryTotal > 0 && $row->memoryAvailable !== null) {
                $name = Hardware::text($row->mainBrdDescription) ?? "Module $index";
                $memory[] = new Memory($name, (int) $row->memoryTotal - (int) $row->memoryAvailable, (int) $row->memoryTotal);
            }
        }
        if ($memory === []) {
            // the older objects also work above 2 GB, for which the newer ones are too small
            $total = $mib->snAgSystemDRAMTotal();
            $free = $mib->snAgSystemDRAMFree();
            if ($total === null || $total <= 0 || $free === null || $free < 0) {
                $total = $mib->snAgGblDynMemTotal();
                $free = $mib->snAgGblDynMemFree();
            }
            if ($total > 0 && $free !== null) {
                $memory[] = new Memory('System', $total - $free, $total);
            }
        }

        return new Health($temperatures, $fans, $supplies, $processors, $memory);
    }

    /**
     * What ENTITY-MIB has, with more about each part
     */
    private static function huawei(Client $client, Hardware $hardware): Health
    {
        $mib = $client->mibs()->huaweiEntityExtentMib();

        $temperatures = $fans = $supplies = $processors = $memory = [];
        foreach ($mib->hwEntityStateTable() as $index => $row) {
            $part = $hardware->parts->row($index);
            // the chassis can repeat what its main board has
            if ($part->class?->name === 'chassis') {
                continue;
            }
            $name = Hardware::text($part->name) ?? Hardware::text($part->descr) ?? "Part $index";

            // parts have zero, or a huge number, for what they do not have
            if ($row->entityTemperature > 0 && $row->entityTemperature < 200 && $part->class?->name !== 'port') {
                $limit = $row->entityTemperatureThreshold;
                $temperatures[] = new Temperature($name, new Reading($row->entityTemperature, 'C', highAlarm: $limit > 0 && $limit < 200 ? $limit : null));
            }
            if ($row->entityMemUsage > 0) {
                $processors[] = new Processor($name, $row->entityCpuUsage ?? 0);
                $size = $row->entityMemSizeMega > 0 ? $row->entityMemSizeMega * 1024 ** 2 : $row->entityMemSize ?? 0;
                $memory[] = new Memory($name, (int) round(max(0, $size) * $row->entityMemUsage / 100), max(0, $size));
            }
        }

        foreach ($mib->hwFanStatusTable()->valid() as $row) {
            $fans[] = new HardwarePart("Fan $row->slot/$row->sn", match (true) {
                $row->present === HwEntityFanPresent::absent => HardwareStatus::Absent,
                $row->state === HwEntityFanState::normal => HardwareStatus::Ok,
                $row->state === HwEntityFanState::abnormal => HardwareStatus::Failed,
                default => null,
            });
        }
        foreach ($mib->hwPwrStatusTable()->valid() as $row) {
            $supplies[] = new HardwarePart("Power supply $row->slot/$row->sn", match (true) {
                $row->present === HwEntityPwrPresent::absent => HardwareStatus::Absent,
                $row->state === HwEntityPwrState::supply => HardwareStatus::Ok,
                $row->state === HwEntityPwrState::notSupply, $row->state === HwEntityPwrState::sleep => HardwareStatus::Off,
                default => null,
            });
        }

        return new Health($temperatures, $fans, $supplies, $processors, $memory);
    }

    private static function mikrotik(Client $client): Health
    {
        $temperatures = $speeds = $supplies = [];
        $areFansOk = null;
        foreach ($client->mibs()->mikrotikMib()->mtxrGaugeTable()->valid('name') as $row) {
            $name = Hardware::text($row->name) ?? "Gauge $row->index";
            if ($row->value === null) {
                continue;
            }

            if ($row->unit === MtxrGaugeUnit::celsius) {
                $temperatures[] = new Temperature($name, new Reading($row->value, 'C'));
            } elseif ($row->unit === MtxrGaugeUnit::rpm) {
                $speeds[preg_replace('/-speed$/', '', $name)] = $row->value;
            } elseif ($row->unit === MtxrGaugeUnit::status && $name === 'fan-state') {
                $areFansOk = $row->value === 0;
            } elseif ($row->unit === MtxrGaugeUnit::status && str_starts_with($name, 'psu')) {
                $supplies[] = new HardwarePart(preg_replace('/-state$/', '', $name), $row->value === 0 ? HardwareStatus::Ok : HardwareStatus::Failed);
            }
        }

        // from before RouterOS had those, as tenths of a degree
        if ($temperatures === [] && $speeds === [] && $supplies === []) {
            $mib = new MikrotikMib($client->fetch(MikrotikMib::OBJECTS));
            foreach (['temperature' => $mib->mtxrHlTemperature(), 'cpu-temperature' => $mib->mtxrHlProcessorTemperature()] as $name => $value) {
                if ($value !== null) {
                    $temperatures[] = new Temperature($name, new Reading($value / 10, 'C'));
                }
            }
            $speeds = array_filter(['fan1' => $mib->mtxrHlFanSpeed1(), 'fan2' => $mib->mtxrHlFanSpeed2()], fn (?int $speed) => $speed !== null);
            foreach (['psu1' => $mib->mtxrHlPowerSupplyState(), 'psu2' => $mib->mtxrHlBackupPowerSupplyState()] as $name => $state) {
                if ($state !== null) {
                    $supplies[] = new HardwarePart($name, $state === BoolValue::true ? HardwareStatus::Ok : HardwareStatus::Failed);
                }
            }
        }

        $fans = [];
        foreach ($speeds as $name => $speed) {
            $fans[] = new HardwarePart($name, match ($areFansOk) {
                // it does not say, and those which are stopped can just not be needed
                null => null,
                true => HardwareStatus::Ok,
                // nor does it say which it is, unless one has stopped
                false => $speed === 0 || !in_array(0, $speeds, true) ? HardwareStatus::Failed : HardwareStatus::Ok,
            }, $speed);
        }

        return new Health($temperatures, $fans, $supplies);
    }

    private static function nokia(Client $client): Health
    {
        $temperatures = $fans = $supplies = [];
        foreach ($client->mibs()->timetraChassisMib()->tmnxHwTable()->valid() as $row) {
            $name = Hardware::text($row->name) ?? "Part $row->index";
            $status = match ($row->operState) {
                TmnxHwOperState::inService => HardwareStatus::Ok,
                TmnxHwOperState::failed => HardwareStatus::Failed,
                TmnxHwOperState::outOfService, TmnxHwOperState::powerSave => HardwareStatus::Off,
                TmnxHwOperState::empty, TmnxHwOperState::unprovisioned => HardwareStatus::Absent,
                default => null,
            };

            if (in_array($row->class, [TmnxHwClass::powerSupply, TmnxHwClass::pcm], true)) {
                $supplies[] = new HardwarePart($name, $status);
            } elseif ($row->class === TmnxHwClass::fan) {
                $fans[] = new HardwarePart($name, $status);
            }

            // it has -128 for those without a sensor
            if ($row->tempSensor === true && $row->temperature > -128 && $row->temperature !== 0) {
                $limit = $row->tempThreshold > 0 ? $row->tempThreshold : null;
                $temperatures[] = new Temperature($name, new Reading($row->temperature, 'C', highAlarm: $limit));
            }
        }

        $system = $client->mibs()->timetraSystemMib();
        $load = $system->sgiCpuUsage();
        $used = $system->sgiKbMemoryPoolAllocated();
        $free = $system->sgiKbMemoryAvailable();

        return new Health(
            $temperatures,
            $fans,
            $supplies,
            $load === null ? [] : [new Processor('System', $load)],
            $used === null || $free === null ? [] : [new Memory('System', (int) $used * 1024, ((int) $used + (int) $free) * 1024)],
        );
    }

    /**
     * Those which are not in transceivers
     *
     * @return list<Temperature>
     */
    private static function sensors(Discoverer $discoverer): array
    {
        $temperatures = [];
        foreach ($discoverer->sensors() as $index => $read) {
            $part = $discoverer->hardware()->parts->row($index);
            $name = Hardware::text($part->descr) ?? Hardware::text($part->name);

            if ($name !== null && preg_match(self::TRANSCEIVER, Hardware::describe($part)) !== 1) {
                $reading = $read('temperature');
                if ($reading !== null) {
                    $temperatures[] = new Temperature($name, $reading);
                }
            }
        }

        return $temperatures;
    }

    /**
     * Those that ENTITY-MIB lists, and whether they work if something else says
     *
     * @param Table<EntStateEntry> $states
     * @param string $class See PhysicalClass
     * @return list<HardwarePart>
     */
    private static function parts(Client $client, Discoverer $discoverer, Table $states, string $class): array
    {
        $parts = array_filter(
            iterator_to_array($discoverer->hardware()->parts),
            fn (EntPhysicalEntry $part) => $part->class?->name === $class,
        );
        if ($parts === []) {
            return [];
        }

        $cisco = $discoverer->isFrom(Discoverer::CISCO) ? self::ciscoStatus($client, $class) : null;
        $speeds = $class === 'fan' ? self::speeds($discoverer) : [];

        $found = [];
        foreach ($parts as $index => $part) {
            $status = match ($states->row($index)->oper) {
                EntityOperState::enabled => HardwareStatus::Ok,
                EntityOperState::disabled => HardwareStatus::Failed,
                default => null,
            };
            $found[] = new HardwarePart(
                Hardware::text($part->name) ?? Hardware::text($part->descr) ?? "$class $index",
                $status ?? ($cisco === null ? null : $cisco($index)),
                $speeds[$index] ?? null,
            );
        }

        return $found;
    }

    /**
     * @return \Closure(int): ?HardwareStatus By entPhysicalIndex
     */
    private static function ciscoStatus(Client $client, string $class): \Closure
    {
        $fans = $client->mibs()->ciscoEntityFruControlMib()->cefcFanTrayStatusTable();
        $supplies = $client->mibs()->ciscoEntityFruControlMib()->cefcFRUPowerStatusTable();

        return $class === 'fan'
            ? fn (int $index) => match ($fans->row($index)->operStatus) {
                CefcFanTrayOperStatus::up => HardwareStatus::Ok,
                CefcFanTrayOperStatus::warning => HardwareStatus::Warning,
                CefcFanTrayOperStatus::down => HardwareStatus::Failed,
                default => null,
            }
            : fn (int $index) => match ($supplies->row($index)->powerOperStatus) {
                PowerOperType::on => HardwareStatus::Ok,
                PowerOperType::onButFanFail, PowerOperType::onButInlinePowerFail => HardwareStatus::Warning,
                PowerOperType::failed => HardwareStatus::Failed,
                null => null,
                default => HardwareStatus::Off,
            };
    }

    /**
     * @return array<int, int> In RPM, by the entPhysicalIndex of the fan that the sensor is in
     */
    private static function speeds(Discoverer $discoverer): array
    {
        $speeds = [];
        foreach ($discoverer->sensorTable() as $index => $sensor) {
            $fan = $discoverer->hardware()->parts->row($index)->containedIn;
            if ($sensor->type?->name === 'rpm' && $sensor->value !== null && $sensor->operStatus?->name === 'ok' && $fan !== null) {
                $speeds[$fan] ??= $sensor->value;
            }
        }

        return $speeds;
    }

    /**
     * @return list<Processor>
     */
    private static function processors(Client $client): array
    {
        $processors = [];
        foreach ($client->mibs()->hostResourcesMib()->hrProcessorTable() as $row) {
            if ($row->load !== null) {
                $processors[] = new Processor('Processor ' . count($processors) + 1, $row->load);
            }
        }

        return $processors;
    }

    /**
     * @return list<Disk>
     */
    private static function disks(Discoverer $discoverer): array
    {
        // Arista has those which are in memory as another type. Others use that for swap.
        $types = $discoverer->isFrom(Discoverer::ARISTA) ? [...self::DISKS, self::VIRTUAL] : self::DISKS;

        $disks = [];
        foreach ($discoverer->storage() as $row) {
            $name = Hardware::text($row->descr) ?? '';
            if (!in_array($row->type, $types, true) || $row->size <= 0 || preg_match(self::NOT_A_DISK, $name) === 1) {
                continue;
            }

            // Junos has these as in: /dev/ad1s1f: var file system, mounted on: /var
            // and Junos Evolved as in: re0:/dev/sda5, mounted on /var
            if (preg_match('~^(re\d+:)?.*mounted on:? (?:/\.mount(?=/|$))?(.*)$~', $name, $m) === 1) {
                $name = $m[1] . ($m[2] === '' ? '/' : $m[2]);
            }
            $unit = $row->allocationUnits ?? 1;
            $disks[$name] ??= new Disk($name, ($row->used ?? 0) * $unit, $row->size * $unit);
        }

        return array_values($disks);
    }

    /**
     * @return list<Memory>
     */
    private static function memory(Discoverer $discoverer): array
    {
        $rows = [];
        foreach ($discoverer->storage() as $row) {
            $unit = $row->allocationUnits ?? 1;
            $rows[strtolower($row->descr ?? '')] = [$row->type, $row->descr ?? 'Memory', ($row->used ?? 0) * $unit, ($row->size ?? 0) * $unit];
        }

        $ram = array_filter($rows, fn (array $row) => $row[0] === self::RAM && $row[3] > 0);
        if (isset($ram['physical memory'])) {
            // with net-snmp the used memory includes caches, which Linux gives up when something needs it
            [, $name, $used, $total] = $ram['physical memory'];
            $available = $rows['available memory'][3] ?? null;
            $used = $available > 0 ? $total - $available : $used - ($rows['memory buffers'][2] ?? 0) - ($rows['cached memory'][2] ?? 0);

            return [new Memory($name, max(0, $used), $total)];
        }

        if (isset($ram['ram'], $rows['ram (cache)'])) {
            // likewise with EOS, which has what is not available in newer versions
            [, $name, $used, $total] = $ram['ram'];
            $used = $rows['ram (unavailable)'][2] ?? $used - ($rows['ram (buffers)'][2] ?? 0) - $rows['ram (cache)'][2];

            return [new Memory($name, max(0, $used), $total)];
        }

        return array_values(array_map(fn (array $row) => new Memory($row[1], $row[2], $row[3]), $ram));
    }
}

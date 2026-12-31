<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\Platform;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PlatformTest extends TestCase
{
    private const string SERIAL_CHASSIS = 'SN12345';

    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    /**
     * Just from the description. These are all from real devices, by way of OSS_SNMP.
     */
    #[DataProvider('descriptions')]
    public function testDescriptions(string $description, ?string $vendor, ?string $model, ?string $os, ?string $version, ?string $date = null): void
    {
        $platform = self::platform($description);

        self::assertSame(
            [$vendor, $model, $os, $version, $date],
            [$platform->vendor, $platform->model, $platform->os, $platform->osVersion, $platform->osDate?->format('Y-m-d H:i:s')],
        );
    }

    /**
     * @return iterable<array<string|null>> Description, vendor, model, OS, version and date
     */
    public static function descriptions(): iterable
    {
        yield ['Arista Networks EOS version 4.14.2F running on an Arista Networks DCS-7504', 'Arista', 'DCS-7504', 'EOS', '4.14.2F'];
        yield ['Arista Networks EOS version 4.17.3F running on an Arista Networks DCS-7050SX-96-SSD', 'Arista', 'DCS-7050SX-96-SSD', 'EOS', '4.17.3F'];

        yield ['Juniper Networks, Inc. ex4500-40f Ethernet Switch, kernel JUNOS 12.3R3.4, Build date: 2013-06-14 01:37:19 UTC Copyright (c) 1996-2013 Juniper Networks, Inc.', 'Juniper Networks', 'EX4500-40F', 'JUNOS', '12.3R3.4', '2013-06-14 01:37:19'];
        yield ['Juniper Networks EX3400 Ethernet Switch , Junos OS Release 15.1X53-D5x EX series', 'Juniper Networks', 'EX3400', 'JUNOS', '15.1X53-D5x'];

        yield ['ExtremeXOS (X460-48t) version 15.2.2.7 v1522b7-patch1-1 by release-manager on Tue Nov 20 17:14:11 EST 2012', 'Extreme Networks', 'X460-48t', 'ExtremeXOS', '15.2.2.7 v1522b7-patch1-1', '2012-11-20 22:14:11'];
        yield ['ExtremeXOS version 12.5.3.9 v1253b9 by release-manager on Tue Apr 26 20:36:04 PDT 2011', 'Extreme Networks', null, 'ExtremeXOS', '12.5.3.9 v1253b9', '2011-04-27 03:36:04'];
        yield ['ExtremeXOS (X670G2-48x-4q) version 31.7.2.28 31.7.2.28-patch1-75 by release-manager on Mon Jan 15 08:57:00 EST 2024', 'Extreme Networks', 'X670G2-48x-4q', 'ExtremeXOS', '31.7.2.28-patch1-75', '2024-01-15 13:57:00'];
        yield ['ExtremeXOS (X870-32c) version 31.7.3.37 31.7.3.37 by release-manager on Fri 23 Feb 2024 08:19:37 AM UTC', 'Extreme Networks', 'X870-32c', 'ExtremeXOS', '31.7.3.37', '2024-02-23 08:19:37'];
        yield ['ExtremeXOS (X695-48Y-8C) version 32.7.4.15 32.7.4.15 by release-manager on Tue Jun 2 05:03:57 PM EDT 2026', 'Extreme Networks', 'X695-48Y-8C', 'ExtremeXOS', '32.7.4.15', '2026-06-02 21:03:57'];
        yield ['Extreme BR-SLX9850-4 Router, SLX Operating System Version 18r.1.00a.', 'Extreme Networks', 'BR-SLX9850-4', 'SLX', '18r.1.00a'];

        yield ['Cisco IOS Software, s72033_rp Software (s72033_rp-ADVENTERPRISE_WAN-VM), Version 12.2(33)SXI5, RELEASE SOFTWARE (fc2)', 'Cisco Systems', 's72033_rp', 'IOS', '12.2(33)SXI5'];
        yield ['Cisco IOS Software [Everest], Catalyst L3 Switch Software (CAT3K_CAA-UNIVERSALK9-M), Version 16.6.2, RELEASE SOFTWARE (fc2)', 'Cisco Systems', 'Catalyst L3 Switch', 'IOS-XE', '16.6.2'];
        yield ['Cisco IOS Software, IOS-XE Software, Catalyst 4500 L3 Switch  Software (cat4500es8-UNIVERSAL-M), Version 03.08.02.E RELEASE SOFTWARE (fc2)', 'Cisco Systems', 'Catalyst 4500 L3 Switch', 'IOS-XE', '03.08.02.E'];
        yield ['Cisco IOS Software, IOS-XE Software, Catalyst L3 Switch Software (CAT3K_CAA-UNIVERSALK9-M), Version 03.06.06E RELEASE SOFTWARE (fc1)', 'Cisco Systems', 'Catalyst L3 Switch', 'IOS-XE', '03.06.06E'];
        yield ["Cisco Internetwork Operating System Software \r\nIOS (tm) C2950 Software (C2950-I6Q4L2-M), Version 12.1(13)EA1, RELEASE SOFTWARE (fc1)", 'Cisco Systems', 'C2950', 'IOS', '12.1(13)EA1'];
        yield ["Cisco IOS XR Software (Cisco ASR9K Series),  Version 4.3.2[Default]\r\nCopyright (c) 2013 by Cisco Systems, Inc.", 'Cisco Systems', 'ASR9K Series', 'IOS XR', '4.3.2'];
        yield ['Cisco IOS XR Software (NCS-5500), Version 7.3.2 Copyright (c) 2013-2021 by Cisco Systems, Inc.', 'Cisco Systems', 'NCS-5500', 'IOS XR', '7.3.2'];
        yield ['Cisco NX-OS(tm) n9000, Software (n9000-dk9), Version 6.1(2)I2(2b), RELEASE SOFTWARE Copyright (c) 2002-2013 by Cisco Systems, Inc. Compiled 8/7/2014 15:00:00', 'Cisco Systems', 'n9000', 'NX-OS', '6.1(2)I2(2b)', '2014-08-07 15:00:00'];
        yield ['Cisco NX-OS(tm) n3500, Software (n3500-uk9), Version 6.0(2)A1(1d), RELEASE SOFTWARE Copyright (c) 2002-2012 by Cisco Systems, Inc. Device Manager Version nms.sro not found,  Compiled 1/30/2014 9:00:00', 'Cisco Systems', 'n3500', 'NX-OS', '6.0(2)A1(1d)', '2014-01-30 09:00:00'];
        yield ['Cisco NX-OS(tm) nxos.7.0.3.I6.2.bin, Software (nxos), Version 7.0(3)I6(2), RELEASE SOFTWARE Copyright (c) 2002-2016 by Cisco Systems, Inc. Compiled 10/17/2017 18:00:00', 'Cisco Systems', null, 'NX-OS', '7.0(3)I6(2)', '2017-10-17 18:00:00'];

        yield ['Brocade Communications Systems, Inc. FESX624+2XG, IronWare Version 07.3.00cT3e1 Compiled on Apr 25 2012 at 17:01:00 labeled as SXS07300c', 'Brocade', 'FESX624+2XG', 'IronWare', '07.3.00cT3e1', '2012-04-25 17:01:00'];
        yield ['Brocade Communication Systems, Inc. TurboIron-X24, IronWare Version 04.2.00b Compiled on Oct 22 2010 at 15:15:36 labeled as TIS04200b', 'Brocade', 'TurboIron-X24', 'IronWare', '04.2.00b', '2010-10-22 15:15:36'];
        yield ['Brocade Communications Systems, Inc. Stacking System ICX7450-48, IronWare Version 08.0.30dT213 Compiled on Nov  3 2015 at 22:16:04 labeled as SPR08030d', 'Brocade', 'ICX7450-48', 'IronWare', '08.0.30dT213', '2015-11-03 22:16:04'];
        yield ['Brocade NetIron CES, IronWare Version V5.2.0cT183 Compiled on Oct 28 2011 at 02:58:44 labeled as V5.2.00c', 'Brocade', 'NetIron CES', 'IronWare', 'V5.2.0cT183', '2011-10-28 02:58:44'];
        yield ['Brocade MLXe (System Mode: MLX), IronWare Version V5.7.0dT163 Compiled on Sep 23 2015 at 09:35:50 labeled as V5.7.00db', 'Brocade', 'MLXe', 'IronWare', 'V5.7.0dT163', '2015-09-23 09:35:50'];
        yield ['Cisco NX-OS(tm) Nexus9000 C9999-X1, Software (NXOS 64-bit), Version 10.1(1), RELEASE SOFTWARE Copyright (c) 2002-2022 by Cisco Systems, Inc. Compiled 1/2/2022 3:00:00', 'Cisco Systems', 'C9999-X1', 'NX-OS', '10.1(1)', '2022-01-02 03:00:00'];
        yield ['Cisco NX-OS n6000, Software (n6000-uk9), Version 7.1(1)N1(1), RELEASE SOFTWARE', 'Cisco Systems', 'n6000', 'NX-OS', '7.1(1)N1(1)'];
        yield ['Brocade VDX9999 Switch (AAA1 BBB2), BR-VDX9999, Network Operating System Software Version 6.0.1.', 'Brocade', 'BR-VDX9999', 'NOS', '6.0.1'];
        yield ['Brocade-1, BR-VDX9999-24, Network Operating System Software Version 4.1.1a.', 'Brocade', 'BR-VDX9999-24', 'NOS', '4.1.1a'];
        yield ["Dell EMC Networking OS\nOperating System Version: 2.0\r\nApplication Software Version: 9.10(1.1)\r\nSeries: S9999-ON\r\nCopyright (c) 1999-2018 by Dell Inc.", 'Dell', 'S9999-ON', 'FTOS', '9.10(1.1)'];
        yield ['HP J9999A 9999-24G Switch, revision ZZ.16.02.0012, ROM ZZ.15.13 (/ws/build)', 'Hewlett-Packard', 'J9999A 9999-24G', 'ProCurve', 'ZZ.16.02.0012'];
        yield ['Allied Telesis router/switch, Software (AlliedWare Plus) Version 5.4.1-2.1', 'Allied Telesis', null, 'AW+', '5.4.1-2.1'];
        yield ['Brocade VDX Switch, BR-VDX6720-24, Network Operating System Software Version 4.1.3b.', 'Brocade', 'BR-VDX6720-24', 'NOS', '4.1.3b'];
        yield ['Foundry Networks, Inc. BigIron RX, IronWare Version V2.7.2aT143 Compiled on Sep 29 2009 at 17:15:24 labeled as V2.7.02a', 'Foundry Networks', 'BigIron RX', 'IronWare', 'V2.7.2aT143', '2009-09-29 17:15:24'];

        yield ['S6720-30C-EI-24S-AC Huawei Versatile Routing Platform Software VRP (R) software,Version 5.160 (S6720 V200R009C00SPC500) Copyright (C) 2007 Huawei Technologies Co., Ltd.', 'Huawei', 'S6720-30C-EI-24S-AC', 'VRP', 'V200R009C00SPC500'];
        yield ["S6720-54C-EI-48S-AC\nHuawei Versatile Routing Platform Software\nVRP (R) software,Version 5.170 (S6720 V200R010C00SPC600)\nCopyright (C) 2007 Huawei Technologies Co., Ltd.", 'Huawei', 'S6720-54C-EI-48S-AC', 'VRP', 'V200R010C00SPC600'];
        yield ["Huawei Versatile Routing Platform Software\nVRP (R) software, Version 8.150 (CE6870EI V200R002C50SPC800)\nCopyright (C) 2012-2017 Huawei Technologies Co., Ltd.\nHUAWEICE6870-24S6CQ-EI", 'Huawei', 'CE6870-24S6CQ-EI', 'VRP', 'V200R002C50SPC800'];
        yield ["Huawei Versatile Routing Platform Software\nVRP (R) software, Version 8.100 (CE6810LI V100R005C10SPC200)\nCopyright (C) 2012-2015 Huawei Technologies Co., Ltd.\nHUAWEI CE6810-48S4Q-LI uptime is 1497 days, 5 hours, 7 minutes", 'Huawei', 'CE6810-48S4Q-LI', 'VRP', 'V100R005C10SPC200'];
        yield ["Huawei Versatile Routing Platform Software \nVRP (R) software, Version 8.191 (CE6870EI V200R019C10SPC800) \nCopyright (C) 2012-2020 Huawei Technologies Co., Ltd. \nHUAWEI CE6870-48S6CQ-EI", 'Huawei', 'CE6870-48S6CQ-EI', 'VRP', 'V200R019C10SPC800'];
        yield ['Huawei Integrated Access Software', 'Huawei', null, null, null];
        yield ['HUAWEI TECH. INC. SNMP AGENT FOR MA5300', 'Huawei', null, null, null];

        yield ["Dell Force10 OS\r\nOperating System Version: 1.0\r\nApplication Software Version: 8.3.12.1\r\nSeries: S4810\r\nCopyright (c) 1999-2012 by Dell Inc. All Rights Reserved.\r\nBuild Time: Sun Nov 18 11:05:15 2012", 'Dell', 'S4810', 'FTOS', '8.3.12.1', '2012-11-18 11:05:15'];
        yield ['Dell Networking OS Operating System Version: 2.0 Application Software Version: 9.6(0.0) Series: S4810 Copyright (c) 1999-2014 by Dell Inc. All Rights Reserved. Build Time: Sun Sep 28 10:02:15 2014', 'Dell', 'S4810', 'FTOS', '9.6(0.0)', '2014-09-28 10:02:15'];
        yield ["FSOS software, S5850 software (S5850 48S6Q), Version 7.2.2\nCopyright (C) 2019 by FS.COM. All rights reserved.\nCompiled Dec 10 09:12:14 2019", 'FiberStore', 'S5850 48S6Q', 'FSOS', '7.2.2', '2019-12-10 09:12:14'];
        yield ['Allied Telesis router/switch, AW+ v5.4.7-2.5', 'Allied Telesis', null, 'AW+', '5.4.7-2.5'];
        yield ['Alcatel-Lucent OS9600/OS9700-CFM 6.4.3.520.R01 GA, April 08, 2010.', 'Alcatel-Lucent', 'OS9600', 'AOS', '6.4.3.520.R01', '2010-04-08 00:00:00'];
        yield ['Alcatel-Lucent OS6850-P24 6.4.3.520.R01 GA, April 08, 2010.', 'Alcatel-Lucent', 'OS6850-P24', 'AOS', '6.4.3.520.R01', '2010-04-08 00:00:00'];
        yield ['ProCurve J4903A Switch 2824, revision I.08.98, ROM I.08.07 (/sw/code/build/mako(ts_08_5))', 'Hewlett-Packard', 'J4903A Switch 2824', 'ProCurve', 'I.08.98'];
        yield ['H3C Comware software. H3C S9512E Product Version S9500E-CMW520-R1238P08. Copyright (c) 2004-2010 Hangzhou H3C Tech. Co., Ltd. All rights reserved.', 'H3C', 'S9512E', 'Comware', 'S9500E-CMW520-R1238P08'];
        yield ['H3C Comware Platform Software, Software Version 5.20 Release 2202P06 H3C S5120-28C-EI Copyright (c) 2004-2010 Hangzhou H3C Tech. Co., Ltd. All rights reserved.', 'H3C', 'S5120-28C-EI', 'Comware', '5.20 Release 2202P06'];
        yield ['H3C Switch E528 Software Version 5.20, Release 1103P01 Copyright(c) 2004-2010 Hangzhou H3C Tech. Co., Ltd. All rights reserved.', 'H3C', 'E528', null, '5.20, Release 1103P01'];
        yield ['Hitachi Cable Ethernet Switch Apresia15000-32XL-PSR Ver.8.22.03', 'Hitachi Cable', 'Apresia15000-32XL-PSR', null, '8.22.03'];
        yield ['LX Console Manager, s/w version=5.3.2', 'MRV', null, null, '5.3.2'];
        yield ['FASTPATH Switching', 'Quanta', null, 'VxWorks', null];
        yield ['FNS-SFP-24', 'IgniteNet', 'FNS-SFP-24', null, null];

        yield ['Cumulus-linux 5.10.1 (Linux Kernel 6.1.90-4+cl5.10.1u5)', 'Cumulus Networks', null, 'Cumulus Linux', '5.10.1'];
        yield ['Linux switch.example.com 3.2.46-1+deb7u1+cl1 #3.2.46-1+deb7u1+cl1 SMP Fri Feb 7 13:15:34 PST 2014 ppc', 'Cumulus Networks', null, 'Cumulus Linux', null];
        yield ['Linux server1 3.11.0-23-generic #40-Ubuntu SMP Wed Jun 4 21:05:23 UTC 2014 x86_64', 'Ubuntu', null, 'Linux', '3.11.0-23-generic', '2014-06-04 21:05:23'];
        yield ['Linux server1 6.8.0-1-generic #1-Ubuntu SMP PREEMPT_DYNAMIC Wed Jun 4 21:05:23 UTC 2025 x86_64', 'Ubuntu', null, 'Linux', '6.8.0-1-generic', '2025-06-04 21:05:23'];

        yield ['The switch in the corner', null, null, null, null];
        yield ['', null, null, null, null];
    }

    /**
     * Operators can change the description, and so the rest is from the object ID and the chassis
     */
    #[TestWith(['2636.1.1.1.2.109', 'Juniper EX4600-40F Switch', '650-049938', 'Juniper Networks', 'EX4600-40F', 'JUNOS'])]
    #[TestWith(['2636.1.1.1.2.144', 'Juniper JNP204 [MX204] Edge Router', '750-069579', 'Juniper Networks', 'MX204', 'JUNOS'])]
    #[TestWith(['1916.2.195', 'X670G2-48x-4q', '800546-00-06', 'Extreme Networks', 'X670G2-48x-4q', 'ExtremeXOS'])]
    #[TestWith(['30065.1.3011', '48x10GbE (SFP+) Ethernet Switch', 'DCS-7280SR-48C6', 'Arista', 'DCS-7280SR-48C6', 'EOS'])]
    #[TestWith(['9.1.1226', 'WS-C3560X-24', 'WS-C3560X-24T-L', 'Cisco Systems', 'WS-C3560X-24T-L', null])]
    #[TestWith(['40310.1', 'Edgecore x86_64-accton_as5812_54x-r0 5812-54X-O-AC-F Chassis', '', 'Cumulus Networks', 'Edgecore 5812-54X-O-AC-F', 'Cumulus Linux'])]
    #[TestWith(['6527.1.20.22', 'Chassis', '7220 IXR-D2', 'Nokia', '7220 IXR-D2', 'SR Linux'])]
    #[TestWith(['6527.1.3.4', 'Chassis', '7750 SR-7', 'Nokia', '7750 SR-7', 'SR OS'])]
    #[TestWith(['99999.1', 'Chassis', 'EX-1', 'Example', 'EX-1', null])]
    public function testWithoutAUsefulDescription(string $objectId, string $chassis, string $part, string $vendor, string $model, ?string $os): void
    {
        $platform = self::platform('switch1.example.com', $objectId, self::chassis(1, $chassis, $part));

        self::assertSame([$vendor, $model, $os], [$platform->vendor, $platform->model, $platform->os]);
        self::assertSame(['1.2.3', self::SERIAL_CHASSIS], [$platform->osVersion, $platform->serialNumber]);
        self::assertNull($platform->osDate);
    }

    public function testTheChassisIsUsedOverAFamily(): void
    {
        $platform = self::platform(
            'Cisco IOS Software [Everest], Catalyst L3 Switch Software (CAT3K_CAA-UNIVERSALK9-M), Version 16.6.2, RELEASE SOFTWARE (fc2)',
            '9.1.1745',
            // a stack, the first member of which is not the first part
            [EntPhysicalEntry::COLUMNS['class'] . '.1' => new Value(ValueType::Integer, 11)] + self::chassis(1000, 'c38xx', 'WS-C3850-24S') + self::chassis(2000, 'c38xx', 'WS-C3850-48T', 'OTHER'),
        );

        self::assertSame(['WS-C3850-24S', '16.6.2', self::SERIAL_CHASSIS], [$platform->model, $platform->osVersion, $platform->serialNumber]);
    }

    /**
     * By the name of the image, for those which do not say so
     */
    #[TestWith(['CAT3K_CAA-UNIVERSALK9-M', 'IOS-XE'])]
    #[TestWith(['X86_64_LINUX_IOSD-UNIVERSALK9-M', 'IOS-XE'])]
    #[TestWith(['C3560E-UNIVERSALK9-M', 'IOS'])]
    public function testCiscoImages(string $image, string $os): void
    {
        self::assertSame($os, self::platform("Cisco IOS Software, Some Software ($image), Version 15.2(4)E10, RELEASE SOFTWARE (fc2)")->os);
    }

    public function testObjectIdsWithAKnownModel(): void
    {
        self::assertSame('MA5603T', self::platform('Huawei Integrated Access Software', '2011.2.123')->model);
        self::assertSame('AT-28GTX', self::platform('Allied Telesis router/switch, AW+ v5.4.7-2.5', '207.1.14.118')->model);
    }

    public function testVendorsOwnMibsAreUsedIfThereIsNoChassis(): void
    {
        $string = fn (string $value) => new Value(ValueType::OctetString, $value);

        $juniper = self::platform('switch1', '2636.1.1.1.2.31', [
            '1.3.6.1.4.1.2636.3.1.2.0' => $string('Juniper EX4200-48T Switch'),
            '1.3.6.1.4.1.2636.3.1.3.0' => $string('BP123'),
        ]);
        self::assertSame(['EX4200-48T', null, 'BP123'], [$juniper->model, $juniper->osVersion, $juniper->serialNumber]);

        self::assertSame('F1', self::platform('', '1991.1.3', ['1.3.6.1.4.1.1991.1.1.1.1.2.0' => $string('F1')])->serialNumber);
        self::assertSame('H1', self::platform('', '11.2.3', ['1.3.6.1.4.1.11.2.36.1.1.2.9.0' => $string('H1')])->serialNumber);
        self::assertSame('V8', self::platform('', '2011.2.123', ['1.3.6.1.4.1.2011.6.3.1.3.0' => $string('V8')])->osVersion);
    }

    public function testSimilarEnterprisesAreNotConfused(): void
    {
        self::assertNull(self::platform('', '99.1')->vendor);
        self::assertNull(self::platform('', '20110.1')->vendor);
    }

    public function testDatesAreInTheDefaultTimezone(): void
    {
        date_default_timezone_set('Asia/Tokyo');

        $extreme = self::platform('ExtremeXOS (X870-32c) version 31.7.3.37 31.7.3.37 by release-manager on Fri 23 Feb 2024 08:19:37 AM UTC');
        self::assertSame('2024-02-23 17:19:37 Asia/Tokyo', $extreme->osDate?->format('Y-m-d H:i:s e'));

        // this does not say what timezone it is in
        $alcatel = self::platform('Alcatel-Lucent OS6850-P24 6.4.3.520.R01 GA, April 08, 2010.');
        self::assertSame('2010-04-08 00:00:00 Asia/Tokyo', $alcatel->osDate?->format('Y-m-d H:i:s e'));
    }

    public function testADateWhichIsNotOne(): void
    {
        $platform = self::platform('ExtremeXOS (X870-32c) version 31.7.3.37 31.7.3.37 by release-manager on Fri the 13th of never');

        self::assertSame('31.7.3.37', $platform->osVersion);
        self::assertNull($platform->osDate);
    }

    /**
     * @return array<string, Value>
     */
    private static function chassis(int $index, string $description, string $model, string $serial = self::SERIAL_CHASSIS): array
    {
        $values = [];
        $strings = ['descr' => $description, 'modelName' => $model, 'serialNum' => $serial, 'softwareRev' => '1.2.3', 'mfgName' => 'Example'];
        foreach ($strings as $column => $value) {
            $values[EntPhysicalEntry::COLUMNS[$column] . ".$index"] = new Value(ValueType::OctetString, $value);
        }

        return $values + [EntPhysicalEntry::COLUMNS['class'] . ".$index" => new Value(ValueType::Integer, 3)];
    }

    /**
     * @param string $objectId Less 1.3.6.1.4.1
     * @param array<string, Value> $values
     */
    private static function platform(string $description, string $objectId = '', array $values = []): Platform
    {
        $values['1.3.6.1.2.1.1.1.0'] = new Value(ValueType::OctetString, $description);
        if ($objectId !== '') {
            $values['1.3.6.1.2.1.1.2.0'] = new Value(ValueType::ObjectIdentifier, "1.3.6.1.4.1.$objectId");
        }

        return new Client(new ReplayTransport($values))->device()->platform;
    }
}

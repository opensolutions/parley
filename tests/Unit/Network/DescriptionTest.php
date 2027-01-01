<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Network;

use Parley\Network\Description;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DescriptionTest extends TestCase
{
    /**
     * @param list<string|null> $expected The type, name, speed, note and circuit
     */
    #[TestWith(['Transit: Example Provider (AS65000)', ['transit', 'Example Provider', null, 'AS65000', null]])]
    #[TestWith(['Cust: Example Customer [10Mbit] (T1 Telco Y CCID129031) {EXAMP0001}', ['cust', 'Example Customer', '10Mbit', 'T1 Telco Y CCID129031', 'EXAMP0001']])]
    #[TestWith(['cust:data{C1}[1Gb]', ['cust', 'data', '1Gb', null, 'C1']], 'in any order, and without spaces')]
    #[TestWith(['Core: to (north) router2 (spare)', ['core', 'to router2', null, 'north', null]], 'only the first of each')]
    #[TestWith(['Core: router2 port 1:5', ['core', 'router2 port 1:5', null, null, null]])]
    #[TestWith(['Core: router2 [10G', ['core', 'router2 [10G', null, null, null]], 'not closed')]
    #[TestWith(['my-ptp : { } ()', ['my-ptp', null, null, null, null]])]
    #[TestWith(["Cust: caf\xE9", ['cust', "caf\xE9", null, null, null]], 'not UTF-8')]
    public function testParse(string $text, array $expected): void
    {
        $description = Description::parse($text);

        self::assertNotNull($description);
        self::assertSame($expected, [$description->type, $description->name, $description->speed, $description->note, $description->circuit]);
    }

    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['router2'])]
    #[TestWith(['Link to core: router2'])]
    #[TestWith([': router2'])]
    public function testOthers(?string $text): void
    {
        self::assertNull(Description::parse($text));
    }
}

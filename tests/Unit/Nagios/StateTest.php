<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Nagios;

use Parley\Nagios\AsNames;
use Parley\Nagios\State;
use PHPUnit\Framework\TestCase;

/**
 * What is kept until the next time, and the names of ASes which use it
 */
final class StateTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/parley-test-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->directory/*") ?: []);
        is_dir($this->directory) && rmdir($this->directory);
    }

    public function testKeepsValues(): void
    {
        $state = State::in($this->directory);
        self::assertNull($state->read('errors-192.0.2.1'));

        $state->write('errors-2001:db8::1/x', ['time' => 1.0, 'name' => 'Zoë']);
        self::assertSame(['time' => 1.0, 'name' => 'Zoë'], State::in($this->directory)->read('errors-2001:db8::1/x'));
        self::assertSame(["$this->directory/errors-2001_db8_1_x.json"], glob("$this->directory/*"), 'And nothing else is left there');
        self::assertSame(0o700, fileperms($this->directory) & 0o777);
    }

    public function testADamagedFileIsAsIfThereWereNone(): void
    {
        $state = State::in($this->directory);
        file_put_contents("$this->directory/x.json", '{"time": 1');

        self::assertNull($state->read('x'));
    }

    public function testNowhereToKeepThem(): void
    {
        $this->expectException(\RuntimeException::class);
        State::in('/dev/null/parley');
    }

    public function testAsNames(): void
    {
        $asked = [];
        $lookup = function (string $name) use (&$asked): array {
            $asked[] = $name;

            return match ($name) {
                'AS32934.asn.cymru.com' => ['32934 | US | arin | 2004-08-24 | FACEBOOK - Meta Platforms, Inc., US'],
                'AS1213.asn.cymru.com' => ['1213 | IE | ripencc | 1991-01-01 | Example CLG | rm, IE'],
                default => [],
            };
        };
        $names = new AsNames(fn () => State::in($this->directory), $lookup);

        self::assertSame('Meta Platforms, Inc. (AS32934)', $names->describe(32934));
        self::assertSame('Example CLG / rm (AS1213)', $names->describe(1213));
        self::assertSame('AS399999', $names->describe(399999), 'It has no name');
        self::assertSame(['AS64500', 'AS65000', 'AS4200000000', 'unknown AS'], array_map($names->describe(...), [64500, 65000, 4_200_000_000, null]));
        self::assertSame(['AS32934.asn.cymru.com', 'AS1213.asn.cymru.com', 'AS399999.asn.cymru.com'], $asked, 'Not those which are private');

        $again = new AsNames(fn () => State::in($this->directory), fn () => self::fail('These are kept'));
        self::assertSame(['Meta Platforms, Inc. (AS32934)', 'AS399999'], array_map($again->describe(...), [32934, 399999]));
    }

    public function testAsNamesWithoutDns(): void
    {
        $asked = 0;
        $names = new AsNames(fn () => State::in('/dev/null/parley'), function () use (&$asked) {
            $asked++;

            return null;
        });

        self::assertSame(['AS32934', 'AS15169'], array_map($names->describe(...), [32934, 15169]));
        self::assertSame(1, $asked, 'The rest would take as long to fail');
    }

    public function testOldAsNamesAreAskedForAgain(): void
    {
        $month = 31 * 86400;
        State::in($this->directory)->write('as-names', ['32934' => ['Facebook', time() - $month], '15169' => ['Google', time() - $month], '1' => 'damaged']);
        $names = new AsNames(fn () => State::in($this->directory), fn (string $name) => $name === 'AS32934.asn.cymru.com' ? ['32934 | US | arin | 2004 | FACEBOOK - Meta, US'] : null);

        self::assertSame('Meta (AS32934)', $names->describe(32934));
        self::assertSame('Google (AS15169)', $names->describe(15169), 'An old name is better than none');
    }
}

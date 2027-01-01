<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Nagios;

use Parley\Nagios\Option;
use Parley\Nagios\Options;
use Parley\Nagios\UsageException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase
{
    /**
     * @param list<string> $arguments
     */
    #[TestWith([['--host=switch1', '--warning=-14:', '--verbose']])]
    #[TestWith([['--host', 'switch1', '--warning', '-14:', '--verbose']])]
    #[TestWith([['-H', 'switch1', '-w', '-14:', '-v']])]
    #[TestWith([['-Hswitch1', '-w-14:', '-v', '']])]
    public function testWaysToWriteThem(array $arguments): void
    {
        $options = self::parse($arguments);

        self::assertSame(['switch1', '-14:', true], [$options->get('host'), $options->get('warning'), $options->has('verbose')]);
        self::assertTrue($options->range('warning')?->alertsFor(-15));
    }

    public function testDefaults(): void
    {
        $options = self::parse([]);

        self::assertSame([null, '80', false], [$options->get('host'), $options->get('critical'), $options->has('critical')]);
        self::assertNull(self::parse(['--critical='])->get('critical'), 'To turn it off');
        self::assertSame('a=b', self::parse(['--host=a=b'])->get('host'));
    }

    public function testLists(): void
    {
        $options = self::parse(['--skip=fans, power', '--expect=power:2,fans:5']);

        self::assertSame(['fans', 'power'], $options->list('skip', ['fans', 'power', 'alarms']));
        self::assertSame(['power' => 2, 'fans' => 5], $options->counts('expect', ['fans', 'power']));
        self::assertSame([], self::parse([])->list('skip', ['fans']));
        self::assertSame([], self::parse([])->counts('expect', ['fans']));
    }

    /**
     * @param list<string> $arguments
     */
    #[TestWith([['--nothing'], 'There is no option --nothing'])]
    #[TestWith([['--nothing=secret'], 'There is no option --nothing here'])]
    #[TestWith([['-x'], 'There is no option -x'])]
    #[TestWith([['--host'], '--host needs a value'])]
    #[TestWith([['--host', '--verbose'], '--host needs a value'])]
    #[TestWith([['--verbose=1'], '--verbose does not have a value'])]
    #[TestWith([['switch1'], 'switch1'])]
    public function testMistakes(array $arguments, string $message): void
    {
        $this->expectException(UsageException::class);
        $this->expectExceptionMessage($message);
        self::parse($arguments);
    }

    public function testMistakesInValues(): void
    {
        $options = self::parse(['--skip=fan', '--expect=power', '--host=ten', '--ignore=(']);
        foreach ([
            fn () => $options->list('skip', ['fans']),
            fn () => $options->counts('expect', ['power']),
            fn () => $options->number('host'),
            fn () => $options->pattern('ignore'),
            fn () => $options->range('host'),
        ] as $mistake) {
            try {
                $mistake();
                self::fail('Expected an exception');
            } catch (UsageException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPatterns(): void
    {
        $pattern = self::parse(['--ignore=^xe-0/0/1$|core~1'])->pattern('ignore');

        self::assertTrue($pattern?->matches('xe-0/0/1'));
        self::assertTrue($pattern->matches(null, 'To CORE~1'));
        self::assertFalse($pattern->matches('xe-0/0/10', null));
        self::assertTrue($pattern->matches("core~1 \xFC"), 'Not valid UTF-8');
    }

    public function testFingerprint(): void
    {
        $of = fn (string ...$arguments) => self::parse(array_values($arguments))->fingerprint(['verbose']);

        self::assertSame($of('--host=a', '--ignore=b'), $of('--ignore=b', '-H', 'a', '-v'));
        self::assertNotSame($of('--host=a'), $of('--host=a', '--ignore=b'));
    }

    /**
     * @param list<string> $arguments
     */
    private static function parse(array $arguments): Options
    {
        return Options::parse($arguments, [
            new Option('host', 'HOST', '', short: 'H'),
            Option::warning(''),
            Option::critical('', '80'),
            Option::ignore('anything'),
            Option::skip(['fans']),
            Option::expect(['fans'], ''),
            new Option('verbose', null, '', short: 'v'),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The examples in the documentation do what it says that they do
 */
final class DocsTest extends TestCase
{
    private const string DOCS = __DIR__ . '/../../docs';

    /**
     * The output in the documentation is these text files
     */
    #[DataProvider('examples')]
    public function testExample(string $name): void
    {
        ob_start();
        try {
            (static fn (string $file) => require $file)(self::DOCS . "/examples/$name.php");
        } finally {
            $output = (string) ob_get_clean();
        }

        // these also have the names of regions, so that each part of the output can be beside the code that it is from
        $expected = preg_replace('~^// #(end)?region \w+\n~m', '', (string) file_get_contents(self::DOCS . "/examples/$name.txt"));
        self::assertSame($expected, $output);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function examples(): iterable
    {
        foreach (glob(self::DOCS . '/examples/*.php') ?: [] as $file) {
            $name = basename($file, '.php');

            // needs the SNMP extension, and so is in the integration tests
            if ($name !== 'connect') {
                yield $name => [$name];
            }
        }
    }

    /**
     * VitePress does not fail if one is missing
     */
    public function testPagesUseEveryExampleAndNoOthers(): void
    {
        $used = [];
        foreach (glob(self::DOCS . '/*/*.md') ?: [] as $page) {
            preg_match_all('/^<<< @\/(\S+?)(?:#(\w+))?(?:\{.*?\})?(?: \[.+\])?$/m', (string) file_get_contents($page), $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $file = self::DOCS . "/$match[1]";
                self::assertFileExists($file, basename($page));
                if (($match[2] ?? '') !== '') {
                    self::assertStringContainsString("// #region $match[2]\n", (string) file_get_contents($file), basename($page));
                }
                $used[] = basename($match[1]);
            }
        }

        $examples = array_map(basename(...), glob(self::DOCS . '/examples/*.*') ?: []);
        self::assertSame(['moving.txt'], array_values(array_diff($examples, $used)), 'Every example is on a page, less this output');
    }
}

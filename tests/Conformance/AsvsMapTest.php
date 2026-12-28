<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Conformance;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use SplFileInfo;

/**
 * The requirement map of SECURITY.md against OWASP ASVS 5.0.0 (KaririCode
 * Specification §22, §24.5): each level 1 and level 2 requirement has one
 * place, with its level, and each claim names a test or a composer script
 * that exists. It keeps the map complete when ASVS, a test or a control
 * changes; whether a test proves its requirement is for the reviewer.
 */
#[CoversNothing]
final class AsvsMapTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** ASVS 5.0.0 by section: the third digit of '1.2' is the level of V1.2.3. */
    private const array LEVELS = [
        '1.1' => '22', '1.2' => '1111122223', '1.3' => '112222222223', '1.4' => '222', '1.5' => '123',
        '2.1' => '122', '2.2' => '112', '2.3' => '12223', '2.4' => '23',
        '3.1' => '3', '3.2' => '113', '3.3' => '12223', '3.4' => '11222233', '3.5' => '11122333', '3.6' => '3', '3.7' => '22333',
        '4.1' => '12233', '4.2' => '23333', '4.3' => '22', '4.4' => '1222',
        '5.1' => '2', '5.2' => '112333', '5.3' => '113', '5.4' => '222',
        '6.1' => '122', '6.2' => '111111112222', '6.3' => '11223333', '6.4' => '112233', '6.5' => '22222333', '6.6' => '2223', '6.7' => '33', '6.8' => '2222',
        '7.1' => '222', '7.2' => '1111', '7.3' => '22', '7.4' => '11222', '7.5' => '223', '7.6' => '22',
        '8.1' => '1233', '8.2' => '1123', '8.3' => '133', '8.4' => '23',
        '9.1' => '111', '9.2' => '1222',
        '10.1' => '22', '10.2' => '223', '10.3' => '22223', '10.4' => '1111122222233333', '10.5' => '22222', '10.6' => '22', '10.7' => '222',
        '11.1' => '2233', '11.2' => '22233', '11.3' => '11233', '11.4' => '1222', '11.5' => '23', '11.6' => '23', '11.7' => '33',
        '12.1' => '12233', '12.2' => '11', '12.3' => '22223',
        '13.1' => '2333', '13.2' => '222223', '13.3' => '2233', '13.4' => '1222233',
        '14.1' => '22', '14.2' => '12223333', '14.3' => '122',
        '15.1' => '12233', '15.2' => '12233', '15.3' => '1222222', '15.4' => '3333',
        '16.1' => '2', '16.2' => '22222', '16.3' => '2222', '16.4' => '222', '16.5' => '2223',
        '17.1' => '23', '17.2' => '22223333', '17.3' => '22',
    ];

    private const string VERIFIED = 'Verified by the package';

    private const array NOT_CLAIMED = ['Left to the application', 'Left to the deployment', 'Not applicable'];

    #[Test]
    public function everyRequirementOfLevelsOneAndTwoHasOnePlace(): void
    {
        $placed = [];

        foreach ([self::VERIFIED, ...self::NOT_CLAIMED] as $table) {
            foreach (self::rows($table) as $cells) {
                array_push($placed, ...self::requirements($cells[0]));
            }
        }

        $expected = array_keys(self::levels());
        sort($placed);
        sort($expected);

        self::assertCount(253, $expected);
        self::assertSame($expected, $placed);
    }

    #[Test]
    public function everyVerifiedRequirementHasItsLevelAndEvidenceThatExists(): void
    {
        $levels = self::levels();
        $known = [...self::tests(), ...self::composerScripts()];

        foreach (self::rows(self::VERIFIED) as $cells) {
            $stated = array_unique(array_map(static fn(string $requirement): int => $levels[$requirement] ?? 3, self::requirements($cells[0])));
            sort($stated);
            preg_match_all('/`([^`]+)`/', $cells[4], $evidence);

            self::assertSame(implode(', ', $stated), $cells[1], $cells[0]);
            self::assertNotSame([], $evidence[1], $cells[0]);
            self::assertSame([], array_values(array_diff($evidence[1], $known)), $cells[0]);
        }
    }

    #[Test]
    public function everyTestThePolicyNamesExists(): void
    {
        preg_match_all('/`(\w+Test::\w+)`/', self::policy(), $named);

        self::assertNotSame([], $named[1]);
        self::assertSame([], array_values(array_diff(array_unique($named[1]), self::tests())));
    }

    #[Test]
    public function theRemediationTargetsNameATimeForEachRisk(): void
    {
        preg_match('/^## Remediation$(.+?)(?=^## |\z)/ms', self::policy(), $section);
        preg_match_all('/^\| ([^|]+) \| (\d+) days \|$/m', $section[1] ?? '', $targets);
        $days = array_map(intval(...), $targets[2]);
        $growing = $days;
        sort($growing);

        self::assertSame(['Exploited or critical', 'High', 'Medium', 'Low, and updates without an advisory'], $targets[1]);
        self::assertSame($growing, $days, 'the higher the risk, the shorter the time');
    }

    /**
     * The requirements a cell names: V1.2.3, the range V1.2.4–V1.2.8, the section V5.4 or the chapter V7.
     *
     * @return list<string>
     */
    private static function requirements(string $cell): array
    {
        preg_match_all('/V(\d+(?:\.\d+)*)(?:–V\d+\.\d+\.(\d+))?/u', $cell, $named, PREG_SET_ORDER);
        $found = [];

        foreach ($named as $match) {
            $parts = explode('.', $match[1]);
            array_push($found, ...count($parts) === 3 ? self::between($parts, (int) ($match[2] ?? $parts[2])) : self::within('V' . $match[1] . '.'));
        }

        return $found;
    }

    /**
     * @param list<string> $first chapter, section and number
     *
     * @return list<string> every number up to the last one, also one that ASVS does not have
     */
    private static function between(array $first, int $last): array
    {
        return array_map(static fn(int $number): string => 'V' . $first[0] . '.' . $first[1] . '.' . $number, range((int) $first[2], $last));
    }

    /**
     * @return list<string> the requirements of levels 1 and 2 under a chapter or a section
     */
    private static function within(string $prefix): array
    {
        return array_values(array_filter(array_keys(self::levels()), static fn(string $requirement): bool => str_starts_with($requirement, $prefix)));
    }

    /**
     * @return array<string, int> each requirement of levels 1 and 2 with its level
     */
    private static function levels(): array
    {
        $levels = [];

        foreach (self::LEVELS as $section => $digits) {
            foreach (str_split($digits) as $index => $level) {
                if ($level !== '3') {
                    $levels['V' . $section . '.' . ($index + 1)] = (int) $level;
                }
            }
        }

        return $levels;
    }

    /**
     * @return list<list<string>> the cells of each row of the table under a heading, without its header
     */
    private static function rows(string $heading): array
    {
        preg_match('/^### ' . preg_quote($heading, '/') . '$(.+?)(?=^##|\z)/ms', self::policy(), $section);
        preg_match_all('/^\| (V\d.+) \|$/m', $section[1] ?? '', $lines);
        self::assertNotSame([], $lines[1], $heading);

        return array_map(static fn(string $line): array => explode(' | ', $line), $lines[1]);
    }

    /**
     * @return list<string> every test, as Class::method
     */
    private static function tests(): array
    {
        $tests = [];
        $root = self::ROOT . '/tests/';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof SplFileInfo || !str_ends_with($file->getFilename(), 'Test.php')) {
                continue;
            }

            /** @var class-string $class */
            $class = 'KaririCode\Http\Tests\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($root), -4));
            $methods = array_filter((new ReflectionClass($class))->getMethods(), static fn(ReflectionMethod $method): bool => $method->getAttributes(Test::class) !== []);
            array_push($tests, ...array_map(static fn(ReflectionMethod $method): string => $file->getBasename('.php') . '::' . $method->getName(), array_values($methods)));
        }

        return $tests;
    }

    /**
     * @return list<string>
     */
    private static function composerScripts(): array
    {
        /** @var array{scripts: array<string, mixed>} $composer */
        $composer = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

        return array_map(static fn(string $script): string => 'composer ' . $script, array_keys($composer['scripts']));
    }

    private static function policy(): string
    {
        return (string) file_get_contents(self::ROOT . '/SECURITY.md');
    }
}

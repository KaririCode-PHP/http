<?php

declare(strict_types=1);

namespace KaririCode\Http\Tests\Conformance;

use DirectoryIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The project structure of the KaririCode Specification (§31), measured
 * over the folders rather than asserted in prose: src/ holds only the
 * roles of the structure, tests/ only the three suites and what they
 * share, and the archive composer installs no other folder than src/ and
 * no development file (OWASP ASVS 5.0 V15.2.3). A folder outside the lists
 * fails here.
 */
#[CoversNothing]
final class ProjectStructureTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** §31: the roles of src/, plus Enum and Attribute for the enums and the attributes. */
    private const array SOURCE = ['Attribute', 'Configuration', 'Contract', 'Core', 'Enum', 'Event', 'Exception', 'Integration', 'Provider', 'ValueObject'];

    /** §31: the three suites; Documentation holds the prelude kcode runs the examples with, Fixture and Support what the suites share. */
    private const array TESTS = ['Conformance', 'Documentation', 'Fixture', 'Integration', 'Support', 'Unit'];

    /** The files at the root that only the development of the package reads. */
    private const array DEVELOPMENT = ['.gitattributes', '.github', '.gitignore', '.php-cs-fixer.dist.php', 'composer.lock', 'devkit.lock', 'devkit.php', 'infection.json5', 'phpstan.neon', 'phpunit.xml.dist', 'psalm.xml'];

    #[Test]
    public function sourceHoldsOnlyTheRolesOfTheStructure(): void
    {
        self::assertSame([], array_values(array_diff(self::folders('src'), self::SOURCE)));
    }

    #[Test]
    public function theTestsHoldOnlyTheSuitesAndWhatTheyShare(): void
    {
        self::assertSame([], array_values(array_diff(self::folders('tests'), self::TESTS)));
    }

    #[Test]
    public function theArchiveLeavesOutTestsToolsAndDevelopmentFiles(): void
    {
        preg_match_all('#^/(\S+)\s+export-ignore$#m', (string) file_get_contents(self::ROOT . '/.gitattributes'), $leftOut);
        preg_match_all('#^/?([^/\s]+)/$#m', (string) file_get_contents(self::ROOT . '/.gitignore'), $neverCommitted);
        $visible = array_filter(self::folders('.'), static fn(string $folder): bool => !str_starts_with($folder, '.'));

        self::assertSame(['src'], array_values(array_diff($visible, $leftOut[1], $neverCommitted[1])), 'the only folder composer installs');
        self::assertSame([], array_values(array_diff(self::DEVELOPMENT, $leftOut[1])));
    }

    /**
     * @return list<string> the folders directly under the directory, sorted
     */
    private static function folders(string $directory): array
    {
        $folders = [];

        foreach (new DirectoryIterator(self::ROOT . '/' . $directory) as $entry) {
            if ($entry->isDir() && !$entry->isDot()) {
                $folders[] = $entry->getFilename();
            }
        }

        sort($folders);

        return $folders;
    }
}

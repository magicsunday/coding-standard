<?php

/**
 * This file is part of the package magicsunday/webtrees-<name>.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\ModuleName\Test\Release;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_diff;
use function array_filter;
use function array_key_exists;
use function array_slice;
use function array_values;
use function chmod;
use function count;
use function dirname;
use function explode;
use function file_put_contents;
use function function_exists;
use function implode;
use function is_dir;
use function json_encode;
use function mkdir;
use function posix_geteuid;
use function rtrim;
use function sprintf;
use function str_repeat;
use function strpos;
use function substr;
use function substr_count;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function unlink;

use const FILE_APPEND;
use const JSON_THROW_ON_ERROR;

/**
 * Tests the dist-smoke target of Make/release.mk against small archives built for each case.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-<name>/
 */
#[CoversNothing]
final class DistSmokeTest extends TestCase
{
    /**
     * The directory of the bundled module base inside the archive, with the trailing slash.
     */
    private const string BASE = 'vendor/magicsunday/webtrees-module-base/';

    /**
     * The directory of the shared views inside the bundled module base, with the trailing slash.
     */
    private const string BASE_VIEWS = self::BASE . 'resources/views/';

    /**
     * The directory of the PHP sources inside the bundled module base, with the trailing slash.
     */
    private const string BASE_SOURCES = self::BASE . 'src/';

    /**
     * The list of the bundled packages inside the archive.
     */
    private const string VERSIONS = 'vendor/versions.json';

    /**
     * The directory that the dist target installs the runtime dependencies into, inside the scratch copy.
     */
    private const string BUILD_VENDOR = '.build/dist/.build/vendor/';

    /**
     * Runs the commands of the scratch copy.
     */
    private ProcessRunner $processRunner;

    /**
     * The package name of the module, read from its parameter file.
     */
    private string $moduleName = '';

    private string $workDir = '';

    protected function setUp(): void
    {
        $this->processRunner = new ProcessRunner();
        $this->moduleName    = ModuleParameters::moduleName();

        $base = tempnam(sys_get_temp_dir(), 'dist-smoke-');
        self::assertIsString($base);

        unlink($base);

        $this->workDir = $base;

        mkdir($this->workDir . '/module', 0o777, true);
        mkdir($this->workDir . '/stage', 0o777, true);

        $root = dirname(__DIR__, 2);

        $this->processRunner->execute(['cp', '-R', $root . '/Makefile', $root . '/Make', $this->workDir . '/module/'], $this->workDir);

        $this->requireChartLibrary(true);

        // The part of webtrees that the start of a module needs.
        $this->writeFile(
            $this->workDir . '/module/' . self::BUILD_VENDOR . 'autoload.php',
            "<?php\n\nnamespace Fisharebest\\Webtrees\\Module { interface ModuleCustomInterface {} }\n\n"
            . "namespace Fisharebest\\Webtrees { class Webtrees { public function bootstrap(): void { define('BOOTSTRAPPED', true); } } }\n"
        );
    }

    protected function tearDown(): void
    {
        $this->processRunner->execute(['rm', '-rf', $this->workDir], sys_get_temp_dir());
    }

    /**
     * A well-formed archive passes, so the failing cases below are caused by their change alone.
     */
    #[Test]
    public function acceptsAWellFormedArchive(): void
    {
        $this->buildArchive();

        [$status, $output] = $this->smoke();

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('dist-smoke passed', $output);
    }

    /**
     * A TypeScript configuration in the archive fails the smoke test, at the root and in a subdirectory.
     */
    #[Test]
    #[DataProvider('typeScriptConfigurations')]
    public function rejectsAnArchiveWithATypeScriptConfiguration(string $path): void
    {
        $this->buildArchive([$path => "{}\n"]);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: tsconfig.json found in zip', $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * A shared view that is missing from the file list of the archive fails the smoke test.
     */
    #[Test]
    #[DataProvider('sharedViews')]
    public function rejectsAnArchiveWithoutASharedView(string $view): void
    {
        $this->skipWithoutSharedViews($view);

        $this->buildArchive([], [self::BASE_VIEWS . $view . '.phtml']);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString(
            'Error: required prefix has no entries in zip: ' . self::BASE_VIEWS . $view . '.phtml',
            $output
        );
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * The dist target bundles the shared views that the module names and no other view of the module base.
     */
    #[Test]
    public function bundlesOnlyTheConfiguredSharedViews(): void
    {
        $configured = ModuleParameters::sharedViews();

        if ($configured === []) {
            self::markTestSkipped('The module bundles no shared module-base views.');
        }

        $bundled   = array_slice($configured, 0, 2);
        $unbundled = array_diff([...$configured, 'unlisted-view'], $bundled);

        [$status, $output] = $this->dist(implode(' ', $bundled), [...$configured, 'unlisted-view']);

        self::assertSame(0, $status, $output);

        $paths = $this->archivePaths();

        foreach ($bundled as $view) {
            self::assertContains(self::BASE_VIEWS . $view . '.phtml', $paths);
        }

        foreach ($unbundled as $view) {
            self::assertNotContains(self::BASE_VIEWS . $view . '.phtml', $paths);
        }
    }

    /**
     * The dist target stops when a configured shared view is missing from the module base, instead of building an
     * archive that the smoke test would reject afterwards.
     */
    #[Test]
    public function refusesToBundleASharedViewThatTheModuleBaseLacks(): void
    {
        $configured = ModuleParameters::sharedViews();

        if ($configured === []) {
            self::markTestSkipped('The module bundles no shared module-base views.');
        }

        [$status, $output] = $this->dist(implode(' ', [...$configured, 'absent-view']), $configured);

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: shared view absent-view is missing from', $output);
        self::assertFileDoesNotExist($this->workDir . '/module/' . $this->moduleName . '.zip');
    }

    /**
     * The dist target stops when the copy of a shared view fails, also when the views named after it copy fine, so
     * that no archive without that view is built.
     */
    #[Test]
    public function refusesToBuildWhenTheCopyOfANonLastSharedViewFails(): void
    {
        $configured = ModuleParameters::sharedViews();

        if (count($configured) < 2) {
            self::markTestSkipped('The module bundles fewer than two shared module-base views.');
        }

        if (!function_exists('posix_geteuid')) {
            self::markTestSkipped('The posix extension is missing, so the process user cannot be determined.');
        }

        if (posix_geteuid() === 0) {
            self::markTestSkipped('A file mode does not block reading as root.');
        }

        [$status, $output] = $this->dist(implode(' ', $configured), $configured, [$configured[0]]);

        self::assertNotSame(0, $status, $output);
        self::assertStringContainsString($configured[0] . '.phtml', $output);
        self::assertFileDoesNotExist($this->workDir . '/module/' . $this->moduleName . '.zip');
    }

    /**
     * An archive without the commit that it was built on fails the smoke test, because the publish step could not
     * tell which commit the archive belongs to.
     */
    #[Test]
    public function rejectsAnArchiveWithoutTheBuildCommit(): void
    {
        $this->buildArchive([], [], false);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: the zip carries no build commit', $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * A stamp that is not a full commit id fails the smoke test, whether it is short, not hexadecimal, in capitals
     * or too long.
     */
    #[Test]
    #[DataProvider('malformedBuildCommits')]
    public function rejectsAnArchiveWithAMalformedBuildCommit(string $stampText): void
    {
        $this->buildArchive([], [], true, $stampText);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: the zip carries no build commit', $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * The stamp target writes the commit of the commit file into the comment of the archive and removes the file,
     * and the archive passes the smoke test afterwards.
     */
    #[Test]
    public function stampsTheArchiveWithTheCommitOfTheCommitFile(): void
    {
        $commit = str_repeat('b', 40);

        $this->buildArchive([], [], false);
        file_put_contents($this->workDir . '/module/' . $this->moduleName . '.commit', $commit . "\n");

        [$status, $output] = $this->processRunner->execute(['make', 'dist-stamp'], $this->workDir . '/module');

        self::assertSame(0, $status, $output);
        self::assertFileDoesNotExist($this->workDir . '/module/' . $this->moduleName . '.commit');

        [$status, $comment] = $this->processRunner->execute(
            ['unzip', '-z', $this->workDir . '/module/' . $this->moduleName . '.zip'],
            $this->workDir . '/module'
        );

        self::assertSame(0, $status, $comment);
        self::assertSame($commit, substr(trim($comment), -40));

        [$status, $output] = $this->smoke();

        self::assertSame(0, $status, $output);
    }

    /**
     * The dist target resolves the commit once, archives that commit and stamps the same one, in this order. The
     * dry run lists the commands, so a recipe that resolves HEAD again for the stamp turns the test red.
     */
    #[Test]
    public function archivesAndStampsTheCommitThatWasResolvedFirst(): void
    {
        [$status, $output] = $this->processRunner->execute(['make', '-n', 'dist'], $this->workDir . '/module');

        self::assertSame(0, $status, $output);

        $resolved = strpos($output, 'git rev-parse HEAD > ' . $this->moduleName . '.commit');
        $archived = strpos($output, 'git archive --prefix=' . $this->moduleName . '/ "$(cat ' . $this->moduleName . '.commit)"');
        $stamped  = strpos($output, 'zip --quiet -z ' . $this->moduleName . '.zip < ' . $this->moduleName . '.commit');

        self::assertNotFalse($resolved, $output);
        self::assertNotFalse($archived, $output);
        self::assertNotFalse($stamped, $output);
        self::assertLessThan($archived, $resolved);
        self::assertLessThan($stamped, $archived);
        self::assertSame(1, substr_count($output, 'git rev-parse HEAD'), $output);
    }

    /**
     * A list that does not name a release version and a commit for every bundled package fails the smoke test, because
     * the archive would not say what it carries.
     */
    #[Test]
    #[DataProvider('incompleteVersionLists')]
    public function rejectsAnArchiveWithAnIncompleteVersionList(string $list): void
    {
        $this->buildArchive([self::VERSIONS => $list]);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('does not name a release version and a commit', $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * A module without the chart library lists the module base alone, and a list that names the library is wrong there.
     */
    #[Test]
    public function acceptsTheModuleBaseAloneWithoutAChartLibrary(): void
    {
        $this->requireChartLibrary(false);
        $this->buildArchive([self::VERSIONS => self::moduleBaseList()]);

        [$status, $output] = $this->smoke();

        self::assertSame(0, $status, $output);

        $this->buildArchive();

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('does not name a release version and a commit', $output);
    }

    /**
     * A release version passes the smoke test, with or without a pre-release suffix or a tag prefix.
     */
    #[Test]
    #[DataProvider('releaseVersions')]
    public function acceptsAnArchiveWithAReleaseVersion(string $version): void
    {
        $this->buildArchive([self::VERSIONS => self::versionList(baseVersion: $version)]);

        [$status, $output] = $this->smoke();

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('dist-smoke passed', $output);
    }

    /**
     * A module that webtrees cannot load fails the smoke test, although every file of the archive is in place.
     */
    #[Test]
    #[DataProvider('modulesThatDoNotStart')]
    public function rejectsAnArchiveWithAModuleThatDoesNotStart(string $body): void
    {
        $this->buildArchive(['module.php' => self::moduleFile($body)]);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: the extracted module does not start', $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * Without the dependencies that the dist target installs there is no webtrees to start the module with, so the
     * smoke test stops instead of passing without the start.
     */
    #[Test]
    public function stopsWithoutTheDependenciesOfTheBuild(): void
    {
        $this->buildArchive();

        unlink($this->workDir . '/module/' . self::BUILD_VENDOR . 'autoload.php');

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString("autoload.php not found, run 'make dist' first", $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * The archive lists the module base and the chart library with the version and the commit of the build, and none of
     * the other packages.
     */
    #[Test]
    public function listsTheBundledPackagesInTheArchive(): void
    {
        [$status, $output] = $this->dist('', []);

        self::assertSame(0, $status, $output);
        self::assertJsonStringEqualsJsonString(self::versionList(), $this->archivedVersions());
    }

    /**
     * The list names the chart library of the build commit, since the bundle in the archive comes from that commit. A
     * lock file that was changed afterwards does not count.
     */
    #[Test]
    public function listsTheChartLibraryOfTheBuildCommit(): void
    {
        [$status, $output] = $this->dist('', [], changedLock: true);

        self::assertSame(0, $status, $output);
        self::assertJsonStringEqualsJsonString(self::versionList(), $this->archivedVersions());
    }

    /**
     * A module without the chart library builds an archive that lists the module base alone.
     */
    #[Test]
    public function listsTheModuleBaseAloneWithoutAChartLibrary(): void
    {
        $this->requireChartLibrary(false);

        [$status, $output] = $this->dist('', [], lockedChart: false);

        self::assertSame(0, $status, $output);
        self::assertJsonStringEqualsJsonString(self::moduleBaseList(), $this->archivedVersions());
    }

    /**
     * The dist target stops when package.json requires the chart library and package-lock.json does not lock it.
     */
    #[Test]
    public function refusesToBuildWithoutTheLockedChartLibrary(): void
    {
        [$status, $output] = $this->dist('', [], lockedChart: false);

        self::assertNotSame(0, $status);
        self::assertStringContainsString('does not name a release version and a commit', $output);
        self::assertFileDoesNotExist($this->workDir . '/module/' . $this->moduleName . '.zip');
    }

    /**
     * The dist target stops before it installs anything when a locked package has a security advisory that the module
     * does not ignore.
     */
    #[Test]
    public function refusesToBundleAPackageWithAnAdvisory(): void
    {
        [$status, $output] = $this->dist('', [], hasAdvisory: true);

        self::assertNotSame(0, $status);
        self::assertStringContainsString('stubbed composer: audit --locked --no-dev', $output);
        self::assertStringNotContainsString('stubbed composer: install', $output);
        self::assertFileDoesNotExist($this->workDir . '/module/' . $this->moduleName . '.zip');
    }

    /**
     * The dist target stops when the lock file names no release version of the module base, so no archive is built
     * from a branch.
     */
    #[Test]
    public function refusesToBundleABranchOfTheModuleBase(): void
    {
        [$status, $output] = $this->dist('', [], baseVersion: 'dev-main');

        self::assertNotSame(0, $status);
        self::assertStringContainsString('does not name a release version and a commit', $output);
        self::assertFileDoesNotExist($this->workDir . '/module/' . $this->moduleName . '.zip');
    }

    /**
     * The dist target installs what the lock file names and leaves the vendor directory of the checkout alone, which
     * holds the development tools.
     */
    #[Test]
    public function installsTheLockedVersionsBesideTheVendorDirectory(): void
    {
        [$status, $output] = $this->dist('', []);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('stubbed composer: install --no-dev', $output);
        self::assertFileExists($this->workDir . '/module/.build/vendor/tool.php');
        self::assertFileExists($this->workDir . '/module/.build/dist/composer.lock');

        // Left over from an earlier build, see setUp().
        self::assertFileDoesNotExist($this->workDir . '/module/' . self::BUILD_VENDOR . 'autoload.php');
    }

    /**
     * The dist target stops when the module base of the lock file is not the one in the vendor directory, because the
     * tests ran against the latter.
     */
    #[Test]
    public function refusesToBundleAnotherModuleBaseThanTheTestedOne(): void
    {
        [$status, $output] = $this->dist('', [], edited: 'src/Contract/Entry.php');

        self::assertNotSame(0, $status);
        self::assertStringContainsString('is not the module base that composer.lock names', $output);
        self::assertFileDoesNotExist($this->workDir . '/module/' . $this->moduleName . '.zip');
    }

    /**
     * A shared view that differs from the tested one stops the dist target as well.
     */
    #[Test]
    #[DataProvider('sharedViews')]
    public function refusesToBundleAnotherSharedViewThanTheTestedOne(string $view): void
    {
        $this->skipWithoutSharedViews($view);

        [$status, $output] = $this->dist($view, [$view], edited: 'resources/views/' . $view . '.phtml');

        self::assertNotSame(0, $status);
        self::assertStringContainsString('is not the module base that composer.lock names', $output);
        self::assertFileDoesNotExist($this->workDir . '/module/' . $this->moduleName . '.zip');
    }

    /**
     * The dist target stops without a lock file and without installed dependencies, since nothing says then which
     * versions were tested.
     *
     * @param string $path The path that is missing, inside the checkout.
     */
    #[Test]
    #[DataProvider('piecesOfATestedCheckout')]
    public function refusesToBuildFromAnUntestedCheckout(string $path): void
    {
        [$status, $output] = $this->dist('', [], missing: $path);

        self::assertNotSame(0, $status);
        self::assertStringContainsString("Run 'composer install' and the tests before 'make dist'", $output);
        self::assertStringNotContainsString('stubbed composer', $output);
    }

    /**
     * A required file that is missing from the file list of the archive fails the smoke test.
     */
    #[Test]
    #[DataProvider('requiredFiles')]
    public function rejectsAnArchiveWithoutARequiredFile(string $file): void
    {
        $this->buildArchive([], [$file]);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: required file missing from zip: ' . $file, $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * A required prefix without any entry in the archive fails the smoke test with the message of the prefix.
     */
    #[Test]
    #[DataProvider('requiredPrefixes')]
    public function rejectsAnArchiveWithoutARequiredPrefix(string $entry, string $prefix): void
    {
        $this->buildArchive([], [$entry]);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: required prefix has no entries in zip: ' . $prefix, $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * An empty shared view fails the smoke test after the extraction.
     */
    #[Test]
    #[DataProvider('sharedViews')]
    public function rejectsAnArchiveWithAnEmptySharedView(string $view): void
    {
        $this->skipWithoutSharedViews($view);

        $this->buildArchive([self::BASE_VIEWS . $view . '.phtml' => '']);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString(
            'Error: bundled module-base view ' . $view . ' is missing or empty in extracted zip',
            $output
        );
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * An entry that the archive must not carry fails the smoke test with the message of its own check.
     */
    #[Test]
    #[DataProvider('forbiddenEntries')]
    public function rejectsAnArchiveWithAForbiddenEntry(string $path, string $message): void
    {
        $this->buildArchive([$path => "content\n"]);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString($message, $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * An entry that only resembles a forbidden one passes, so the checks reject exactly their own paths.
     */
    #[Test]
    #[DataProvider('lookalikeEntries')]
    public function acceptsAnEntryThatOnlyLooksForbidden(string $path): void
    {
        $this->buildArchive([$path => "content\n"]);

        [$status, $output] = $this->smoke();

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('dist-smoke passed', $output);
    }

    /**
     * The unprefixed module-base namespace in module.php fails the smoke test in either spelling.
     */
    #[Test]
    #[DataProvider('unprefixedNamespaces')]
    public function rejectsAnArchiveWithAnUnprefixedNamespace(string $namespace): void
    {
        $this->buildArchive([
            'module.php' => "<?php\n\n// MagicSunday\\\\" . ModuleParameters::scopeNamespace() . "\\\\Webtrees\\\\ModuleBase\n// " . $namespace . "\n",
        ]);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: module.php in zip still contains unprefixed', $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * A module.php without the scoped module-base namespace fails the smoke test.
     */
    #[Test]
    public function rejectsAnArchiveWithoutTheScopedNamespace(): void
    {
        $this->buildArchive(['module.php' => "<?php\n"]);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Error: module.php in zip is missing prefixed namespace', $output);
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * A bundled module-base source directory without a PHP file fails the smoke test after the extraction.
     */
    #[Test]
    #[DataProvider('sourceDirectories')]
    public function rejectsAnArchiveWithASourceDirectoryWithoutPhpFiles(string $directory): void
    {
        $sources = self::BASE_SOURCES . $directory . '/';

        $this->buildArchive([$sources . 'README.md' => "text\n"], [$sources . 'Entry.php']);

        [$status, $output] = $this->smoke();

        self::assertNotSame(0, $status);
        self::assertStringContainsString(
            'Error: bundled module-base src/' . $directory . ' has no PHP files in extracted zip',
            $output
        );
        self::assertStringNotContainsString('dist-smoke passed', $output);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function typeScriptConfigurations(): array
    {
        return [
            'root'         => ['tsconfig.json'],
            'subdirectory' => ['resources/tsconfig.json'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedBuildCommits(): array
    {
        return [
            'short'     => ['c0ffee'],
            'not hex'   => [str_repeat('g', 40)],
            'uppercase' => [str_repeat('A', 40)],
            'too long'  => [str_repeat('a', 41)],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function incompleteVersionLists(): array
    {
        $lists = [
            'no JSON'           => ["latest\n"],
            'empty file'        => [''],
            'no package'        => ['[]'],
            'one package'       => [self::moduleBaseList()],
            'no base commit'    => [self::versionList(baseReference: null)],
            'short base commit' => [self::versionList(baseReference: 'bbbbbbb')],
            'no chart commit'   => [self::versionList(chartReference: null)],
            'no chart version'  => [self::versionList(chartVersion: null)],
        ];

        foreach (
            [
                'branch'          => 'dev-main',
                'prefixed branch' => 'dev-fix-1.2.3',
                'short'           => '3.4',
                'empty'           => '',
                'padded'          => '3.4.0 ',
                'zero major'      => '03.4.0',
                'zero minor'      => '3.04.0',
                'zero patch'      => '3.4.00',
                'empty part'      => '3.4.0-..',
                'empty mid part'  => '3.4.0-rc..1',
                'bare suffix'     => '3.4.0-',
            ] as $name => $version
        ) {
            $lists[$name] = [self::versionList(baseVersion: $version)];
        }

        return $lists;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function releaseVersions(): array
    {
        return [
            'release'     => ['3.4.0'],
            'pre-release' => ['3.4.0-rc.1'],
            'tag prefix'  => ['v3.4.0'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function modulesThatDoNotStart(): array
    {
        return [
            'missing class' => ['return new \\MagicSunday\\Missing();'],
            'no module'     => ['return new \\stdClass();'],
            'nothing'       => [''],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function piecesOfATestedCheckout(): array
    {
        return [
            'lock file'   => ['composer.lock'],
            'module base' => ['.build/vendor/magicsunday/webtrees-module-base'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requiredFiles(): array
    {
        return [
            'module entry point' => ['module.php'],
            'license'            => ['LICENSE'],
            'version list'       => [self::VERSIONS],
        ];
    }

    /**
     * Provides the one entry whose omission leaves a required prefix without entries, with the prefix that the
     * check names.
     *
     * @return array<string, array{string, string}>
     */
    public static function requiredPrefixes(): array
    {
        return [
            'versioned bundle' => [
                'resources/js/' . ModuleParameters::scriptName() . '-1.min.js',
                'resources/js/' . ModuleParameters::scriptName() . '-[0-9]',
            ],
            'contracts'  => [self::BASE_SOURCES . 'Contract/Entry.php', self::BASE_SOURCES . 'Contract/'],
            'models'     => [self::BASE_SOURCES . 'Model/Entry.php', self::BASE_SOURCES . 'Model/'],
            'modules'    => [self::BASE_SOURCES . 'Module/Entry.php', self::BASE_SOURCES . 'Module/'],
            'processors' => [self::BASE_SOURCES . 'Processor/Entry.php', self::BASE_SOURCES . 'Processor/'],
        ];
    }

    /**
     * The shared views that the module bundles, by name. A module without shared views gets one row with an empty
     * name, so that the cases that need a view are reported as skipped and not as an empty data provider.
     *
     * @return array<string, array{string}>
     */
    public static function sharedViews(): array
    {
        $views = [];

        foreach (ModuleParameters::sharedViews() as $view) {
            $views[$view] = [$view];
        }

        return $views === [] ? ['no shared views' => ['']] : $views;
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function forbiddenEntries(): array
    {
        return [
            'composer manifest'        => ['composer.json', 'Error: composer.json found in zip'],
            'nested composer manifest' => ['resources/composer.json', 'Error: composer.json found in zip'],
            'assets directory'         => ['assets/logo.png', 'Error: assets/ found in zip'],
            'dev directory'            => ['dev/tool.sh', 'Error: dev/ found in zip'],
            'git hooks'                => ['.githooks/pre-commit', 'Error: .githooks/ found in zip'],
            'deptrac yaml'             => ['deptrac.yaml', 'Error: deptrac.yaml found in zip'],
            'deptrac short yaml'       => ['deptrac.yml', 'Error: deptrac.yaml found in zip'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function lookalikeEntries(): array
    {
        return [
            'character before git hooks' => ['agithooks/pre-commit'],
            'nested git hooks'           => ['resources/.githooks/pre-commit'],
            'nested dev directory'       => ['resources/dev/tool.sh'],
            'nested assets directory'    => ['resources/assets/logo.png'],
            'character in composer file' => ['composerxjson'],
            'nested deptrac file'        => ['resources/deptrac.yaml'],
            'text after deptrac file'    => ['deptrac.yaml.dist'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function sourceDirectories(): array
    {
        return [
            'contracts'  => ['Contract'],
            'models'     => ['Model'],
            'modules'    => ['Module'],
            'processors' => ['Processor'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unprefixedNamespaces(): array
    {
        return [
            'doubled backslashes' => ['MagicSunday\\\\Webtrees\\\\ModuleBase'],
            'single backslashes'  => ['MagicSunday\\Webtrees\\ModuleBase'],
        ];
    }

    /**
     * Builds an archive that satisfies every check of the smoke test, with the given changes.
     *
     * @param array<string, string> $overrides Entries to add or to replace, by path.
     * @param list<string>          $omitted   Entries to leave out of the archive.
     * @param bool                  $stamp     Whether the archive carries the commit that it was built on.
     * @param string|null           $stampText The text of the stamp, or null for a well-formed commit.
     */
    private function buildArchive(
        array $overrides = [],
        array $omitted = [],
        bool $stamp = true,
        ?string $stampText = null,
    ): void {
        $base = self::BASE;

        $files = [
            'module.php'                                                   => self::moduleFile('BOOTSTRAPPED; return new class implements \Fisharebest\Webtrees\Module\ModuleCustomInterface {};'),
            'LICENSE'                                                      => "license\n",
            'resources/js/' . ModuleParameters::scriptName() . '-1.min.js' => "bundle\n",
            $base . 'src/Contract/Entry.php'                               => "<?php\n",
            $base . 'src/Model/Entry.php'                                  => "<?php\n",
            $base . 'src/Module/Entry.php'                                 => "<?php\n",
            $base . 'src/Processor/Entry.php'                              => "<?php\n",
            self::VERSIONS                                                 => self::versionList(),
        ];

        if (ModuleParameters::sharedViews() !== []) {
            $files[$base . 'src/View/SharedViews.php'] = "<?php\n\n// '" . ModuleParameters::scopeViewNamespace() . "'\n";

            foreach (ModuleParameters::sharedViews() as $view) {
                $files[self::BASE_VIEWS . $view . '.phtml'] = "view\n";
            }
        }

        foreach ($overrides as $path => $content) {
            $files[$path] = $content;
        }

        foreach ($omitted as $path) {
            self::assertTrue(array_key_exists($path, $files), $path);

            unset($files[$path]);
        }

        foreach ($files as $path => $content) {
            $this->writeFile($this->workDir . '/stage/' . $path, $content);
        }

        [$status, $output] = $this->processRunner->execute(
            ['zip', '-qr', $this->workDir . '/module/' . $this->moduleName . '.zip', '.'],
            $this->workDir . '/stage'
        );

        self::assertSame(0, $status, $output);

        if (!$stamp) {
            return;
        }

        [$status, $output] = $this->processRunner->execute(
            [
                'sh',
                '-c',
                'printf "%s\n" "$0" | zip -q -z "$1"',
                $stampText ?? str_repeat('a', 40),
                $this->workDir . '/module/' . $this->moduleName . '.zip',
            ],
            $this->workDir . '/stage'
        );

        self::assertSame(0, $status, $output);
    }

    /**
     * Returns the text of a module.php that names the scoped namespace of the bundled module base.
     *
     * @param string $body The statement after the comment with the namespace.
     */
    private static function moduleFile(string $body): string
    {
        return "<?php\n\n// MagicSunday\\\\" . ModuleParameters::scopeNamespace() . "\\\\Webtrees\\\\ModuleBase\n\n" . $body . "\n";
    }

    /**
     * Returns the list of a module that bundles the module base alone.
     */
    private static function moduleBaseList(): string
    {
        return '[{"name": "magicsunday/webtrees-module-base", "version": "3.4.0", "reference": "' . str_repeat('b', 40) . '"}]';
    }

    /**
     * Returns a list of the bundled packages. A value of null leaves the entry of the package without that field.
     */
    private static function versionList(
        string $baseVersion = '3.4.0',
        ?string $baseReference = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
        ?string $chartVersion = '1.2.3',
        ?string $chartReference = 'cccccccccccccccccccccccccccccccccccccccc',
    ): string {
        $isSet = static fn (?string $value): bool => $value !== null;

        return json_encode(
            [
                array_filter(
                    [
                        'name'      => 'magicsunday/webtrees-module-base',
                        'version'   => $baseVersion,
                        'reference' => $baseReference,
                    ],
                    $isSet
                ),
                array_filter(
                    [
                        'name'      => '@magicsunday/webtrees-chart-lib',
                        'version'   => $chartVersion,
                        'reference' => $chartReference,
                    ],
                    $isSet
                ),
            ],
            JSON_THROW_ON_ERROR
        );
    }

    /**
     * Runs the dist target for a module whose build tools are stubbed. The module base that the stubbed composer
     * installs holds the given views, and SHARED_VIEWS names the views that the module configures for this build.
     *
     * @param string       $sharedViews The value of SHARED_VIEWS for this build.
     * @param list<string> $baseViews   The views that the module base ships, by name without extension.
     * @param list<string> $unreadable  The views that the stubbed composer makes unreadable after it installed them.
     * @param string       $baseVersion The version of the module base that the stubbed composer installs.
     * @param string|null  $missing     The path to take away from the checkout before the build.
     * @param string|null  $edited      The file of the tested module base that differs from the locked one.
     * @param bool         $hasAdvisory Whether the audit of the stubbed composer reports an advisory.
     * @param bool         $changedLock Whether package-lock.json loses its packages after the build commit.
     * @param bool         $lockedChart Whether package-lock.json of the build commit holds the chart library.
     *
     * @return array{int, string} The exit status and the output of the dist target.
     */
    private function dist(
        string $sharedViews,
        array $baseViews,
        array $unreadable = [],
        string $baseVersion = '3.4.0',
        ?string $missing = null,
        ?string $edited = null,
        bool $hasAdvisory = false,
        bool $changedLock = false,
        bool $lockedChart = true,
    ): array {
        $fixture = $this->workDir . '/base-fixture';
        $stubs   = $this->workDir . '/stubs';
        $module  = $this->workDir . '/module';

        foreach (['Contract', 'Model', 'Module', 'Processor'] as $directory) {
            $this->writeFile($fixture . '/src/' . $directory . '/Entry.php', "<?php\n");
        }

        $this->writeFile($fixture . '/src/View/SharedViews.php', "<?php\n\n// 'webtrees-module-base'\n");
        $this->writeFile($fixture . '/LICENSE', "license\n");

        foreach ($baseViews as $view) {
            $this->writeFile($fixture . '/resources/views/' . $view . '.phtml', "view\n");
        }

        $this->writeFile(
            $stubs . '/composer',
            sprintf(
                "#!/bin/sh\nset -e\necho \"stubbed composer: $*\"\n[ \"$1\" != audit ] || exit %d\n"
                . "mkdir -p .build/vendor/composer .build/vendor/magicsunday\n"
                . "cp -R '%s' .build/" . rtrim(self::BASE, '/') . "\n"
                . "printf '%%s' '%s' > .build/vendor/composer/installed.json\n",
                $hasAdvisory ? 1 : 0,
                $fixture,
                json_encode(
                    [
                        'packages' => [
                            ['name' => 'psr/log', 'version' => '9.9.9'],
                            [
                                'name'    => 'magicsunday/webtrees-module-base',
                                'version' => $baseVersion,
                                'dist'    => ['reference' => str_repeat('b', 40)],
                            ],
                        ],
                    ],
                    JSON_THROW_ON_ERROR
                )
            )
        );

        // The checkout after the tests, with the lock files and the installed development tools.
        $this->writeFile($module . '/composer.json', "{}\n");
        $this->writeFile($module . '/composer.lock', "{}\n");
        $this->writeFile($module . '/.build/vendor/tool.php', "<?php\n");
        $this->writeFile(
            $module . '/package-lock.json',
            json_encode(
                [
                    'packages' => $lockedChart
                        ? [
                            'node_modules/@magicsunday/webtrees-chart-lib' => [
                                'version'  => '1.2.3',
                                'resolved' => 'git+ssh://git@example.invalid/chart-lib.git#' . str_repeat('c', 40),
                            ],
                        ]
                        : ['' => ['name' => 'module']],
                ],
                JSON_THROW_ON_ERROR
            )
        );

        $tested = $module . '/.build/vendor/magicsunday/webtrees-module-base';

        [$status, $output] = $this->processRunner->execute(
            ['sh', '-c', 'mkdir -p "$0" && cp -R "$1/." "$0/"', $tested, $fixture],
            $module
        );

        self::assertSame(0, $status, $output);

        if ($edited !== null) {
            $this->writeFile($tested . '/' . $edited, "edited\n");
        }

        if ($missing !== null) {
            $this->processRunner->execute(['rm', '-r', $module . '/' . $missing], $module);
        }

        foreach ($unreadable as $view) {
            file_put_contents(
                $stubs . '/composer',
                sprintf("chmod 000 '.build/%s%s.phtml'\n", self::BASE_VIEWS, $view),
                FILE_APPEND
            );
        }

        chmod($stubs . '/composer', 0o755);

        $environment = [
            'PATH' => $stubs . ':/usr/local/bin:/usr/bin:/bin',
            'HOME' => $this->workDir,
        ];

        foreach (
            [
                ['git', 'init', '-q'],
                ['git', 'add', 'Makefile', 'Make', 'package-lock.json'],
                [
                    'git',
                    '-c',
                    'user.name=Test',
                    '-c',
                    'user.email=test@example.invalid',
                    '-c',
                    'commit.gpgsign=false',
                    'commit',
                    '-q',
                    '-m',
                    'Module',
                ],
            ] as $command
        ) {
            [$status, $output] = $this->processRunner->execute($command, $module, $environment);

            self::assertSame(0, $status, $output);
        }

        if ($changedLock) {
            $this->writeFile($module . '/package-lock.json', "{\"packages\": {}}\n");
        }

        return $this->processRunner->execute(['make', 'dist', 'SHARED_VIEWS=' . $sharedViews], $module, $environment);
    }

    /**
     * Writes the package.json of the module.
     *
     * @param bool $isRequired Whether the module depends on the chart library.
     */
    private function requireChartLibrary(bool $isRequired): void
    {
        $this->writeFile(
            $this->workDir . '/module/package.json',
            $isRequired ? '{"dependencies": {"@magicsunday/webtrees-chart-lib": "1.2.3"}}' : '{"name": "module"}'
        );
    }

    /**
     * Returns the list of the bundled packages in the archive that the dist target built.
     */
    private function archivedVersions(): string
    {
        [$status, $list] = $this->processRunner->execute(
            ['unzip', '-p', $this->workDir . '/module/' . $this->moduleName . '.zip', self::VERSIONS],
            $this->workDir
        );

        self::assertSame(0, $status, $list);

        return $list;
    }

    /**
     * Lists the entries of the archive that the dist target built.
     *
     * @return list<string>
     */
    private function archivePaths(): array
    {
        [$status, $output] = $this->processRunner->execute(
            ['unzip', '-Z1', $this->workDir . '/module/' . $this->moduleName . '.zip'],
            $this->workDir . '/module'
        );

        self::assertSame(0, $status, $output);

        return array_values(array_filter(explode("\n", $output), static fn (string $path): bool => $path !== ''));
    }

    /**
     * Writes a file and creates its directory.
     */
    private function writeFile(string $path, string $content): void
    {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o777, true);
        }

        file_put_contents($path, $content);
    }

    /**
     * Skips the case when the module bundles no shared views, which the data provider reports as an empty view name.
     */
    private function skipWithoutSharedViews(string $view): void
    {
        if ($view === '') {
            self::markTestSkipped('The module bundles no shared module-base views.');
        }
    }

    /**
     * @return array{int, string}
     */
    private function smoke(): array
    {
        return $this->processRunner->execute(['make', 'dist-smoke'], $this->workDir . '/module');
    }
}

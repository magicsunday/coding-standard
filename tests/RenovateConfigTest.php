<?php

/**
 * This file is part of the package magicsunday/coding-standard.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\CodingStandard\Test;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_values;
use function dirname;
use function file_get_contents;
use function in_array;
use function is_array;
use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * Pins the package rules of renovate.json that let the regex-managed npm
 * updates merge by themselves.
 *
 * The regex managers of this repository report the Biome version in the
 * schema URL and the tool versions of the README as their own manager, so the
 * automerge rule that the shared preset gives the npm manager does not reach
 * them. A pull request that mixes the pin in package.json with such an update
 * is then not merged by Renovate, although every check is green.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/MIT
 * @link    https://github.com/magicsunday/coding-standard/
 */
#[CoversNothing]
final class RenovateConfigTest extends TestCase
{
    /**
     * Exactly one package rule lets patch and minor updates of the regex managers with
     * the npm datasource merge by themselves.
     */
    #[Test]
    public function regexManagedNpmPatchAndMinorUpdatesMergeAutomatically(): void
    {
        $rules = array_filter(
            $this->packageRules(),
            static fn (array $rule): bool => (($rule['matchManagers'] ?? null) === ['custom.regex'])
                && (($rule['matchDatasources'] ?? null) === ['npm'])
                && (($rule['matchUpdateTypes'] ?? null) === ['patch', 'minor'])
                && (($rule['automerge'] ?? null) === true),
        );

        self::assertCount(1, $rules, 'Exactly one automerge rule for regex-managed npm patch and minor updates is expected.');
    }

    /**
     * Every regex manager of the repository declares the npm datasource, because that rule
     * merges only updates of this datasource and the updates of any other regex manager
     * would stay without an automerge rule.
     */
    #[Test]
    public function everyRegexManagerReportsAnNpmPackage(): void
    {
        $managers = $this->config()['customManagers'] ?? null;

        self::assertIsArray($managers);
        self::assertNotSame([], $managers);

        foreach ($managers as $manager) {
            self::assertIsArray($manager);
            self::assertSame('npm', $manager['datasourceTemplate'] ?? null);
        }
    }

    /**
     * No rule that merges regex-managed updates leaves the datasource open, because such
     * a rule would also merge the git tag pins that stay with a person.
     */
    #[Test]
    public function noRuleMergesRegexUpdatesWithoutNamingTheDatasource(): void
    {
        $rules = array_filter(
            $this->packageRules(),
            static fn (array $rule): bool => (($rule['automerge'] ?? null) === true)
                && is_array($rule['matchManagers'] ?? null)
                && in_array('custom.regex', $rule['matchManagers'], true)
                && (($rule['matchDatasources'] ?? []) === []),
        );

        self::assertSame([], array_values($rules));
    }

    /**
     * Reads the Renovate configuration of this repository.
     *
     * @return array<string, mixed>
     */
    private function config(): array
    {
        $json = file_get_contents(dirname(__DIR__) . '/renovate.json');

        self::assertIsString($json);

        $config = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($config);

        return $config;
    }

    /**
     * Returns the package rules that are objects, so a caller can index them safely.
     *
     * @return list<array<string, mixed>>
     */
    private function packageRules(): array
    {
        $rules = $this->config()['packageRules'] ?? null;

        self::assertIsArray($rules);

        return array_values(array_filter($rules, is_array(...)));
    }
}

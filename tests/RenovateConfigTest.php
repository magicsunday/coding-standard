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
    #[Test]
    public function regexManagedNpmPatchAndMinorUpdatesMergeAutomatically(): void
    {
        $rules = array_filter(
            $this->packageRules(),
            static fn (array $rule): bool => ($rule['matchManagers'] ?? null) === ['custom.regex']
                && ($rule['matchDatasources'] ?? null) === ['npm']
                && ($rule['matchUpdateTypes'] ?? null) === ['patch', 'minor']
                && ($rule['automerge'] ?? null) === true,
        );

        self::assertCount(1, $rules);
    }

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

    #[Test]
    public function noRuleMergesRegexUpdatesWithoutNamingTheDatasource(): void
    {
        $rules = array_filter(
            $this->packageRules(),
            static fn (array $rule): bool => ($rule['automerge'] ?? null) === true
                && is_array($rule['matchManagers'] ?? null)
                && in_array('custom.regex', $rule['matchManagers'], true)
                && ($rule['matchDatasources'] ?? []) === [],
        );

        self::assertSame([], array_values($rules));
    }

    /**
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
     * @return list<array<string, mixed>>
     */
    private function packageRules(): array
    {
        $rules = $this->config()['packageRules'] ?? null;

        self::assertIsArray($rules);

        return array_values(array_filter($rules, is_array(...)));
    }
}

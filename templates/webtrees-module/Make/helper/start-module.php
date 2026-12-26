<?php

/**
 * This file is part of the package magicsunday/webtrees-<name>.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Webtrees;

/**
 * Loads a module the way webtrees does, by including its module.php, and fails when that yields no module.
 *
 * Usage: php start-module.php AUTOLOAD_FILE MODULE_FILE
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-<name>/
 */

[, $autoloadFile, $moduleFile] = $argv;

require $autoloadFile;

(new Webtrees())->bootstrap();

$module = include $moduleFile;

if (!$module instanceof ModuleCustomInterface) {
    fwrite(STDERR, $moduleFile . " returns no webtrees module\n");

    exit(1);
}

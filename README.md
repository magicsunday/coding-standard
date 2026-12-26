# magicsunday/coding-standard

Shared coding-standard, static-analysis, test and CI configuration for the
`magicsunday/*` projects. One source of truth for the PHP and JS/TS toolchain so
the individual repositories stop carrying near-identical config copies that drift.

The PHP configs are consumed through **Composer** (Packagist). The Biome/TypeScript
configs are consumed as a **GitHub git dependency** — the package is never published
to the npm registry, exactly like `webtrees-chart-lib`.

## Installation

```shell
composer require --dev magicsunday/coding-standard
```

This single dev dependency pulls in the whole PHP toolchain transitively —
php-cs-fixer, PHPStan and its rule packs, Rector, phplint **and PHPUnit**
(`^12.1 || ^13.0`). A consumer on the **base** tier therefore declares nothing
else in `require-dev`; the runner and every analysis tool are version-pinned
here, in one place, and bumped once for all repositories. The opt-in strict
PHPStan tier (`phpstan/strict.neon`), the opt-in phpat preset (`phpstan/phpat.neon`)
and Infection are the exception — they need the extra packages listed under
`suggest`, added directly by the repositories that adopt them.

For the JS/TS configs, add a GitHub git dependency (no npm-registry account needed —
the same mechanism `webtrees-chart-lib` uses):

```shell
npm install --save-dev github:magicsunday/coding-standard#3.14.0
```

which records in `package.json`:

```json
{
    "devDependencies": {
        "@magicsunday/coding-standard": "github:magicsunday/coding-standard#3.14.0"
    }
}
```

**The npm side is not the mirror image of the Composer side.** The Composer package
delivers the whole PHP toolchain transitively; the npm package ships the two shared
config directories with no tooling of their own, so it installs no `biome`/
`typescript` tooling — each consumer adds those itself (`bin/check-js-config.mjs`
is a deliberate, separate exception, further down):

```shell
npm install --save-dev @biomejs/biome@^2.5.0 typescript@^7.0.2
```

The versions the shared configs are proven against are declared as **optional**
`peerDependencies` — `@biomejs/biome ^2.5.0` and `typescript ^7.0.2`. Optional, because
a repository adopting only the Biome config should not be warned about a missing
TypeScript, and vice versa; npm still validates the range of whichever one is
installed.

**The ranges track the current major, they are not a compatibility promise.** A tool
release is adopted here and the floor moves up with it, rather than accumulating old
majors a green CI never exercises — so a consumer on an older Biome or TypeScript
updates its tools together with this package, not independently of it. That is the
same bargain as the PHP side, where the toolchain versions are pinned here once for
every repository; only the mechanism differs, because npm cannot deliver the tools.

The root `devDependencies` pin the exact versions CI proves (`@biomejs/biome 2.6.11`,
`typescript 7.0.2`, `jscpd 5.4.3`) and are what the dependency bot bumps, so the pins are the moving part and the ranges are
widened once a bump is green.

`devEngines` declares **Node >= 24**, the house floor. It is deliberately higher than
what the tools themselves demand — derive them rather than trusting these numbers:
`node -p "require('@biomejs/biome/package.json').engines.node"` and the same for
`typescript` (14.21.3 and 16.20.0 as of 2026-08-26): those floors are years behind the maintained release lines, so meeting
them says nothing about a repository being current.

`devEngines` and `engines` point at two different audiences and do not move
together. `devEngines` (**Node >= 24**) constrains this repository's own
development/CI toolchain — the floor is real here, but npm cannot rely on it
alone: it is honoured only by npm >= 10.9, which with `onFail: "error"`
hard-fails the `install`, `ci` or `run` it precedes, and ignored entirely by
older versions (npm/cli PR 7766, shipped in v10.9.0 — re-derive with
`curl -s https://api.github.com/repos/npm/cli/releases/tags/v10.9.0 | grep -c 4d57928`).
`tests/CheckJsConfigsManifestTest.php` is the backstop: it fails outright on an older
Node, and the CI job pins `node-version: 24` rather than the floating `lts/*`
alias, which would move up a major on its own every October.

`engines` (**Node >= 20**) is the separate, consumer-facing constraint added
for `bin/check-js-config.mjs`: npm evaluates it on every install of this
package and prints `EBADENGINE` in the *consumer's* log. Unlike the
importable `biome/`/`tsconfig/` JSON, that script is real code that runs on a
consumer's Node — why >=20 specifically, and exactly when `EBADENGINE` is a
hard failure rather than a warning, are both on the `sourceContainsLoneSurrogate`
docblock in `bin/check-js-config.mjs`, not restated here. A consumer below
that floor gets an uncaught crash instead of a clean
gate report if nothing declares the requirement. `tests/CheckJsConfigsManifestTest.php`
enforces this floor too, independently of the devEngines one: it rejects a
`package.json` whose `engines.node` is anything other than a single, literal
`>=X[.Y[.Z]]` lower bound at or above what the shipped script needs — absent,
unparseable, too low, and any shape it does not fully evaluate (an OR-range,
a caret/tilde/`.x` range, a bare version, `*`) all reject, because a shape it
cannot verify could state a floor npm actually reads as looser than it looks
— the OR-range example and its semver verification are on the check itself
in `tests/CheckJsConfigsManifestTest.php`, not restated here. Bumping `devEngines` to
track a newer toolchain does not raise
`engines`, and the reverse — the two are reasoned about, and checked,
separately.

## Layout

The directory a file lives in states how it is meant to be consumed:

| Location | Kind | How a consumer uses it |
|---|---|---|
| `php-cs-fixer/`, `phpstan/`, `rector/`, `biome/`, `tsconfig/` | **importable** | referenced straight out of the Composer vendor directory or `node_modules/` — `includes:`, `require`, `extends` |
| `templates/` | **copy-and-adapt** | copied into the consumer's own repository; these formats (PHPUnit, phplint, Infection, jscpd, editorconfig) cannot be imported, their tools expect the file at the repo root; the phpat rule class is copied because it carries the consumer's own namespace and rules. The release flow templates in `templates/webtrees-module/` are copied into `Make/` and `tests/Release/` of a webtrees module |
| repository root | **this package's own dev config** | `.phplint.yml`, `phpstan.neon` (`composer ci:test:php:analyse` — level 6 plus `phpstan/disallowed-function-calls.neon`'s case-folding bans over the PHP files under `bin/` and `tests/`), `.php-cs-fixer.dist.php` (`composer ci:test:php:cgl` — the shared `php-cs-fixer/base.php` ruleset over `bin/`, `tests/` excluding `tests/consumer`, and `php-cs-fixer/` itself, GH-83), `.github/`, `tests/`, `phpunit.xml.dist` (`composer ci:test:phpunit`, GH-77) — all `export-ignore`d, so a consumer never receives them. `package.json` is the exception and stays in the archive: a `github:` dependency is served from it. The package lints itself with its own template. |

Every include path below is written as `.build/vendor/…`, the house layout: the
`magicsunday/*` repositories set `config.vendor-dir` to `.build/vendor` and
`config.bin-dir` to `.build/bin`, so that generated dependencies sit with every other
build artefact instead of in a second top-level directory. This package and its CI
fixture use the same layout. **The prefix is the consumer's own `vendor-dir`** — a
repository left on Composer's default substitutes `vendor/` throughout. Nothing in the
shipped configs depends on the choice; `base.neon`'s relative includes resolve from the
package's own position either way.

## PHP configs

### php-cs-fixer — `php-cs-fixer/base.php`

A factory that returns a configured `PhpCsFixer\Config`; the consumer supplies its
own file header and finder.

```php
// .php-cs-fixer.dist.php
$factory = require __DIR__ . '/.build/vendor/magicsunday/coding-standard/php-cs-fixer/base.php';

return $factory(<<<EOF
    This file is part of the package magicsunday/<repo>.

    For the full copyright and license information, please read the
    LICENSE file that was distributed with this source code.
    EOF)
    ->setCacheFile(__DIR__ . '/.build/cache/.php-cs-fixer.cache')
    ->setFinder(
        PhpCsFixer\Finder::create()
            ->exclude(['.build', 'node_modules'])
            ->in([__DIR__ . '/src/', __DIR__ . '/tests/'])
    );
```

A repository that lints PHTML views appends `->name('*.php')->name('*.phtml')` to
its finder.

### PHPStan — `phpstan/base.neon`, `phpstan/strict.neon`

`base.neon` sets `level: max`, `treatPhpDocTypesAsCertain: false`, and pulls in the
rule extensions (phpstan-strict-rules, deprecation-rules, phpstan-phpunit)
through explicit relative `includes`. That is deliberate: `phpstan/extension-installer`
does not reach Rector's bundled PHPStan, so a base relying on it for its rule packs
loses them silently there instead of failing — the opt-in `disallowed-calls.neon`
sets an extension-owned parameter (`disallowedFunctionCalls`) and would instead fail
loudly with an unknown-parameter error, since that parameter has no meaning without
its own explicit `includes`.

The three `require`d rule packages `base.neon` includes (`phpstan/phpstan-strict-rules`,
`phpstan/phpstan-deprecation-rules`, `phpstan/phpstan-phpunit`) are pinned `^2.0` each.
`tests/consumer/composer.lock` is itself `.gitignore`d, so most CI jobs resolve it
fresh with Composer's normal (not `--prefer-lowest`) resolver, which lands well above
the floor. The "Prefer-lowest floor check" job in `.github/workflows/ci.yml` is the
one job that exercises the actual `^2.0` constraint: `phpstan/phpstan` itself cannot
resolve below `2.3.0` there — this package's own `^2.3` floor (see the "Checked
exceptions" section below) makes any lower `phpstan/phpstan` unsatisfiable for a
consumer of this package — so the three rule packages' floors are only ever exercised
paired with `phpstan/phpstan` 2.3.0+.

```neon
# phpstan.neon
includes:
    - .build/vendor/magicsunday/coding-standard/phpstan/base.neon

parameters:
    phpVersion:
        min: 80300
        max: 80500
    paths:
        - src
        - tests
```

State `phpVersion` as a **`min`/`max` range** whenever the repository supports a
span of PHP versions: set `min` to *that repository's own* supported floor and
`max` to its ceiling. The `80300`/`80500` above are only an example (the chart
modules' `8.3 - 8.5` support window); each repository substitutes its own
bounds. A repository pinned to a single PHP version — and only then — keeps
the scalar form.

A range does **not** widen the feature/deprecation rules themselves: PHPStan
resolves `min`/`max` down to the floor and hands that single value to the
rules that flag a feature newer than it or a symbol deprecated as of it, so
`min: 80300, max: 80500` reports the same set as a scalar `phpVersion: 80300`
for those rules — a deprecation introduced above the floor is missed either
way (re-derive: `grep -a -B4 -A2 "phpVersion\['min'\]"
.build/vendor/phpstan/phpstan/phpstan.phar`). What the range does change is the
version-conditioned surface — `PHP_VERSION_ID`-style constants and
`version_compare()` become ranges instead of fixed values, each through its
own consumer of the configured range (re-derive: `grep -a -n --
"->getVersionRange()" .build/vendor/phpstan/phpstan/phpstan.phar`, which hits
both the constant resolver and the `version_compare()` extension) — so an
always-true/false finding on a version-conditioned branch is reported only
where it holds across the whole span, instead of being asserted from the floor
alone. That is the reason to prefer the range on a multi-version repository;
it does not extend deprecation coverage to the ceiling.

A real runtime deprecation is generally caught separately from the PHPStan
pin: `templates/phpunit.xml.dist` sets `failOnDeprecation="true"` and
`bin/consumer-checks/check-phpunit-xml.php` requires it (re-derive: `grep -n
"failOnDeprecation" templates/phpunit.xml.dist
bin/consumer-checks/check-phpunit-xml.php`), so a deprecated call a test executes
normally fails the build, on a CI leg whose interpreter is new enough to
trigger it. That is independent of what the PHPStan pin targets — including
a deprecation introduced above the floor, which PHPStan's own deprecation
rule misses per the range explanation above (it resolves to the floor
either way).

PHPStan's `chr()` stub illustrates a risk in the OPPOSITE direction, gated by
the SAME floor resolution as the deprecation rule above: its `ascii`
PARAMETER narrows to `int<0, 255>` only once the resolved floor itself
reaches 8.5, plain `int` below it — the return type stays `non-empty-string`
at both (re-derive: `grep -a -B2 "'chr' => \['non-empty-string',
'ascii'=>'int" .build/vendor/phpstan/phpstan/phpstan.phar`, which also
prints one unrelated, unlabelled base-map entry ahead of the labelled
`'new'`/8.5 and `'old'`/pre-8.5 ones). Below a floor of 8.5 — including the
`80300`/`80500` range example above it, whose floor is 8.3 — PHPStan applies
no narrowing and stays silent on a `chr()` call regardless of the argument's
real value. At a floor of 8.5 or above, PHP 8.5.0 itself deprecates passing
`chr()` an out-of-range integer (observed against a real `php:8.5-cli`
interpreter: `php -r 'chr(300);'` emits `Deprecated: chr(): Providing a
value not in-between 0 and 255 is deprecated …`; a `php:8.4-cli` interpreter
emits nothing), so the narrowing tracks a real behaviour change, but
PHPStan applies it without checking whether the actual value can
ever leave the safe range — so it can also flag a call whose argument is
provably in range by construction, e.g. `hexdec()` over a regex-guaranteed
two-hex-digit capture, which can only produce 0-255, even though no
deprecation could ever fire for that specific call: a static-only false
positive to triage on its own merits, not evidence that the pin is missing
something.

### The two tiers

`base.neon` is the **floor** — every repository runs it, no exceptions.

`strict.neon` (which includes `base.neon`) is the **target** — the tier every
repository is expected to reach, not a permanent alternative. It adds the
shipmonk/symplify rule packs, the case-folding bans from `disallowed-calls.neon`,
and the extra-strict report parameters — checked-exceptions enforcement (see
"Checked exceptions" below) lives in `base.neon` itself since GH-144, so every
consumer gets it, strict tier or not. The reason strict.neon is staged rather
than folded into the base is cost, not preference: turning it on surfaces real
findings that need triaging per repository, so forcing it into the base would
block every adoption on an unrelated backlog.

To keep that staging from becoming drift, **a repository that runs only `base.neon`
carries an open issue for reaching `strict.neon`**. The gap stays visible and
terminated instead of quietly permanent.

```shell
composer require --dev shipmonk/phpstan-rules symplify/phpstan-rules spaze/phpstan-disallowed-calls
```

Adopt via the `adopt-strict-phpstan-ruleset` workflow, triaging each finding.

### Case folding — `phpstan/disallowed-calls.neon`

`strtoupper()`, `strtolower()`, `ucfirst()`, `lcfirst()` and `ucwords()` fold ASCII A–Z only and
leave every multi-byte character untouched, so on UTF-8 text they return a
half-folded string:

```php
strtolower('GEBÜRTIGE')       // 'gebÜrtige' — never matches 'gebürtige'
strtoupper('über')            // 'üBER'
ucfirst('über')               // 'über' — silently does nothing
ucwords("anna\u{00A0}maria")  // "Anna\u{00A0}maria" — no split, "maria" stays lower-case
```

The damage is a fold-then-compare lookup that quietly stops matching, or a
"capitalise the first letter" that is a no-op — and a genealogy domain is full of
the names and places this hits. No other gate here catches it: phpstan-strict-rules,
php-cs-fixer and rector all pass it through.

**This is not a locale problem.** PHP 8.2 made these functions locale-independent,
so the historical Turkish dotted-I bug (`strtoupper('i')` not yielding `'I'` under
`tr_TR`) cannot occur on any supported PHP version (8.3 and later). Verified by
folding under an active `tr_TR.UTF-8` locale on 8.1, 8.3 and 8.5: only 8.1 still
leaves `'i'` unfolded. The multi-byte behaviour above is what remains, and it is
version-independent.

This file bans the five calls. It is included by `strict.neon`, so a repository
reaching that tier gets it automatically, and it can also be included on its own by
a repository that wants the gate earlier:

```neon
# phpstan.neon
includes:
    - .build/vendor/magicsunday/coding-standard/phpstan/base.neon
    - .build/vendor/magicsunday/coding-standard/phpstan/disallowed-calls.neon
```

The replacement depends on what the call is for. Matching a tag, enum case or
keyword should compare case-insensitively or map explicitly, rather than fold at
all; folding whole text uses `mb_strtoupper()` / `mb_strtolower()` /
`mb_convert_case()` with an explicit `'UTF-8'` encoding argument. Folding only the
*first* character has no direct replacement below PHP 8.4 (`mb_convert_case()` has no
such mode, `mb_ucfirst()` needs 8.4), so it is spelled out:
`mb_strtoupper(mb_substr($v, 0, 1), 'UTF-8') . mb_substr($v, 1, null, 'UTF-8')`.

`mb_convert_case()` with `MB_CASE_TITLE` is **not** a drop-in for `ucwords()`, which is
why the ban's message qualifies it. `ucwords()` only touches each word's first
character and leaves the rest alone; `MB_CASE_TITLE` normalises the whole word and
also treats `-` as a separator:

```php
ucwords('McDONALD anna-maria')                          // 'McDONALD Anna-maria'
mb_convert_case('McDONALD anna-maria', MB_CASE_TITLE)   // 'Mcdonald Anna-Maria'
```

For a display-name normalisation that is usually the better result. For input whose
interior capitals must survive — an acronym, a `McDONALD`-style name kept as entered —
it silently rewrites the data, so upper-case each word initial explicitly instead.

Not every hit is a defect — a fold on known-ASCII input (a hex digest, a
`strtolower()` on an already-validated enum value) is harmless, and the rule cannot
tell the two apart. Re-allow such a site deliberately with `allowIn`, which takes
`fnmatch()` patterns resolved against the working directory:

```neon
parameters:
    disallowedFunctionCalls:
        -
            function: 'strtoupper()'
            message: 'it is byte-wise'
            allowIn:
                - src/Formatter/LabelFormatter.php
```

Such an entry **replaces** the shipped one rather than merging into it, so an
override restates the `message` it wants to keep. When PHPStan does not run from
the repository root, set `filesRootDir` so the `allowIn` paths still resolve.

### Checked exceptions — `phpstan/base.neon`

`base.neon` enforces `@throws` contracts through PHPStan's native checked-exceptions
extension: a method that throws a checked exception must document it, and a `@throws`
tag must name something the body can actually raise. Promoted here from the opt-in
`strict.neon` tier by GH-144 (originally added by GH-139) — every consumer of this
package gets it now, strict tier or not.

```neon
checkTooWideThrowTypesInProtectedAndPublicMethods: true
exceptions:
    check:
        missingCheckedExceptionInThrows: true
    checkedExceptionRegexes:
        - '#^MagicSunday\\#'
    uncheckedExceptionClasses:
        - 'LogicException'
```

`checkedExceptionRegexes` scopes what counts as "checked" to the `MagicSunday\`
namespace — an SPL or third-party exception is unchecked purely by not matching that
regex; PHPStan has no separate "third-party" concept. `uncheckedExceptionClasses`
matches **by inheritance**, so `LogicException` alone also exempts
`InvalidArgumentException`, `DomainException`, `OutOfRangeException` and every other
`LogicException` SPL subclass — no need to enumerate them individually.
`RuntimeException` and its own subclasses (`OutOfBoundsException`,
`UnexpectedValueException`, …) are unchecked here too, but for the unrelated reason
of not matching `checkedExceptionRegexes` in the first place — they do not descend
from `LogicException`, so this inheritance clause does not reach them.

**Two diagnostics, two directions — only one of which this config actually enables:**

- Undocumented throw (`missingCheckedExceptionInThrows`) → identifier
  `missingType.checkedException`. This is the direction this config genuinely
  turns on: PHPStan defaults it to `false`. Applies unconditionally, to every
  method regardless of visibility or class finality.
- Stale or wrong `@throws` → identifier `throws.unusedType` — **not** a
  `tooWideThrowType` identifier; that string never appears as a diagnostic, only
  as the config flag it names. **PHPStan already enables this check by default**
  (`exceptions.check.tooWideThrowType: true` out of the box), independently of
  `checkedExceptionRegexes`/`uncheckedExceptionClasses` — a stale `@throws` on a
  `final` class or method is flagged even without any of the config above, on
  PHPStan's own defaults alone. What this config genuinely adds for this
  direction is only `checkTooWideThrowTypesInProtectedAndPublicMethods` (a
  separate **top-level** parameter, not nested under `exceptions.check`,
  defaulting to `false`), which extends the check to non-final methods that
  **override** a base/interface declaration — a non-final class's own
  first-declared public or protected method still stays uncheckable for this
  direction regardless of the flag. This is a known, accepted gap: the
  undocumented-throw direction above has no such restriction and is where most
  of the value is. `checkTooWideThrowTypesInProtectedAndPublicMethods`
  itself requires `phpstan/phpstan` **2.1.31+** (observed 2026-09-03 in that
  release's own changelog: `curl -s
  https://api.github.com/repos/phpstan/phpstan/releases/tags/2.1.31` lists it
  under "New config parameter") — this package's own `composer.json` pins
  `^2.3` (2.1.31 is the first release with the parameter, 2.3 the first that
  the strict tier's `symplify/phpstan-rules` 14.19 accepts), and that floor is
  exercised on every push/PR by the "Prefer-lowest floor check" job in
  `.github/workflows/ci.yml`: its `composer update --with-all-dependencies
  --prefer-lowest` in `tests/consumer` resolves `phpstan/phpstan` to its `2.3`
  floor, and the same job's checked-exceptions self-test passes against it. A consumer that separately pins an older `phpstan/phpstan` gets a
  hard "Unexpected item" config-load error on this key.

  The same failure shape separately hit `symplify/phpstan-rules` during GH-139's
  original bisection — that package is `strict.neon`-only, not part of this
  base.neon config, but the floor problem was discovered in the same
  investigation: `symplify/phpstan-rules`' `config/symfony-config-rules.neon`
  (included by `strict.neon`) first appears at 14.5.0, but 14.5.0/14.6.0 against
  `phpstan/phpstan` 2.2.0 fail with an unrelated internal error ("Too few
  arguments to function `PHPStan\DependencyInjection\NeonAdapter::__construct()`")
  — an incompatibility bisected the same way, install-and-test, not source-read.
  **14.7.0** is the first version that installs and passes clean; this package's
  own `suggest` block was raised from the previously-untested `^14.0` to `^14.7`
  for that reason. `^14.7` itself resolves to a DIFFERENT `symplify/phpstan-rules`
  minor per PHP version, not one uniform release: `symplify/phpstan-rules`
  raised its own floor to `php: ^8.4` at 14.11.0 (observed 2026-09-03 via
  `curl -s https://repo.packagist.org/p2/symplify/phpstan-rules.json`), so a
  PHP 8.3 consumer's resolver was capped at 14.10.x while PHP 8.4/8.5 got the
  newest 14.x for a `^14.7` constraint. This repository's own CI matrix
  (8.3/8.4/8.5) exercised both lines. That was the situation until 14.18.0 and
  is history for the `^14.19` floor, see the 14.19.0 paragraph below.

  From **14.16.0** on, `symplify/phpstan-rules` switches each rule file on
  through a `%symplify.<set>%` parameter (`symplify.complexity`,
  `symplify.naming`, …) declared only in its own
  `config/phpstan-extensions.neon`, and every 14.16+ install of `strict.neon`
  failed to load with `Missing parameter 'symplify.complexity'` (observed
  2026-09-26, 14.16.0 and 14.17.0). At that time the file could not simply be
  included: it does not exist before 14.16, and the PHP 8.3 line above never
  reached it. `strict.neon` therefore declares the parameters for the rule files it
  includes itself, with a permissive `arrayOf(bool())` schema — symplify's own
  fixed `structure()` would reject the keys the other one sets whenever a
  consumer also loads symplify's file (e.g. via `phpstan/extension-installer`).
  Verified, before the floor moved to 14.19, by installing 14.7.0, 14.10.0,
  14.15.0, 14.16.0 and 14.17.0 into `tests/consumer` and checking that a `symplify.noDynamicName` finding is
  reported through `strict.neon` on each. The same finding is also reported
  with symplify's own file loaded before `strict.neon`, and on 14.17.0 with it
  loaded after. The one combination that does not load is 14.16.0 with
  symplify's file loaded AFTER `strict.neon`: 14.16.0 does not know the
  `symfonyConfig` key yet, and its schema then wins.

  From **14.19.0** on, the trait and reference rules (`symplify.forbiddenTrait`,
  `symplify.noReference`) and further rules moved out of the other rule
  files into a `modern` group with its own
  `config/modern-rules.neon`, switched on by `symplify.modern`. A strict tier that
  knows nothing of the group still loads, but stops reporting those rules without a
  message, and a consumer that ignores them on purpose then fails on the unmatched
  ignore (GH-243). `strict.neon` therefore includes the file and declares the switch,
  and the `suggest` floor for `symplify/phpstan-rules` is `^14.19`, because the
  include does not resolve below it. Since 14.18.0 the package no longer requires
  PHP 8.4 (re-derive with the Packagist query above), so a PHP 8.3 consumer is not
  capped at 14.10 for `^14.19`. `CheckSymplifyModernRulesTest` proves the
  group is on by requiring a trait use and a by-reference parameter to be reported
  through the strict tier.

A `@throws` naming an ANCESTOR of what's actually thrown (e.g. `@throws
\RuntimeException` where the body throws a subclass) is accepted as correct, not
flagged as "too wide" — PHPStan treats a supertype `@throws` as valid. A `catch`
fully absorbs a callee's checked-exception obligation: a method that catches and
rethrows a different, documented exception type needs no `@throws` for the caught
one. A `throw` inside a closure is attributed to the **enclosing method**, not
hidden from its contract — but `@throws` documentation does not silence it fully:
`shipmonk/phpstan-rules`' `ForbidCheckedExceptionInCallableRule` (included via
`strict.neon`, not this base.neon config — the shipmonk rule pack itself stays
strict-tier-only) separately and unconditionally forbids throwing a checked
exception inside a closure or arrow function, regardless of documentation on the
enclosing method. That is a different diagnostic
(`shipmonk.checkedExceptionInCallable`) with no override via `@throws`, only via
`@param-immediately-invoked-callable` or by not using a closure, and it only
applies to a consumer of the strict tier.

Verified against a running phpstan/phpstan 2.2.12, shipmonk/phpstan-rules 4.x and
symplify/phpstan-rules 14.x in a throwaway fixture (2026-09-02), and re-verified
directly against the one real strict-tier consumer at the time of the GH-144
promotion (`magicsunday/webtrees-statistics`, 2026-09-03) — not assumed from
docs; re-verify against the pins actually installed if any of the above stops
holding after a version bump.

### Rector — `rector/base.php`

The factory takes the target PHP floor as its second argument and both sets it on
the config and applies the matching version level set (`80300` → `UP_TO_PHP_83`,
… `80600` → `UP_TO_PHP_86`), so a repository above 8.3 gets that version's
modernizations rather than being pinned to 8.3. State the floor once — the
consumer no longer calls `phpVersion()` itself.

The base does not list `SetList::EARLY_RETURN` and `SetList::INSTANCEOF`. Rector
deprecates both, and from the `rector/rector` floor this package requires, the rules
they once held live in the code-quality, type-declaration and dead-code sets the base
already applies. The early-return rules that Rector deprecated outright
(`ChangeNestedIfsToEarlyReturnRector`, `ChangeNestedForeachIfsToEarlyContinueRector`,
`ChangeOrIfContinueToMultiContinueRector`, `ReturnBinaryOrToEarlyReturnRector`) are in
none of those sets, so the base does not apply them. A repository that copied those
two sets into its own config carries the same deprecation and can drop them.

```php
// rector.php
use Rector\Config\RectorConfig;

return static function (RectorConfig $config): void {
    $config->paths([__DIR__ . '/src/', __DIR__ . '/tests/']);
    $config->phpstanConfig(__DIR__ . '/phpstan.neon');

    (require __DIR__ . '/.build/vendor/magicsunday/coding-standard/rector/base.php')($config, 80300);
};
```

### Backward-compatibility check — `roave/backward-compatibility-check`

A public-API break — most often a new constructor parameter inserted *before* the
existing ones instead of appended, which breaks every positional caller — is the one
defect class none of the gates here catch. PHPStan analyses a single revision, so it
has nothing to compare against. `roave/backward-compatibility-check` diffs the public
API against the last tag and reports the break mechanically.

**Never `composer require --dev` it into the root manifest.** The tool requires
`php: ~8.4.0 || ~8.5.0` from 8.20.0 on, and a root `require` writes it into the root
`composer.lock`. Every *other* job of the same matrix then runs `composer install`
against that lock and aborts on the 8.3 leg with *"Your lock file does not contain a
compatible set of packages"* — verified: a `^8.3` library with the tool required at the
root fails `composer install` with exit 2 under PHP 8.3. That hits exactly the
repositories this section is for, the ones with a `^8.3` floor and an 8.3/8.4/8.5
matrix. A single-leg job does not help, because the poisoned lock is shared.

Give the tool **its own manifest** instead, so it never enters the root resolution
(it resolves the analysed project's dependencies internally and does not share the
root `vendor/`) — `tools/backward-compatibility/composer.json`:

```json
{
    "require": {
        "roave/backward-compatibility-check": "^8.21"
    },
    "config": {
        "bin-dir": ".build/bin",
        "vendor-dir": ".build/vendor"
    }
}
```

The `bin-dir`/`vendor-dir` overrides keep this in step with the house layout the
modules use, so the tool's own dependencies land under `.build/` like every other
generated artefact rather than in a second top-level `vendor/`.

**Then wire it as a single-leg CI job, never a matrix job.** The check compares API
signatures against the previous tag and is runtime-independent, so running it once per
PHP version buys nothing — and a matrix job would have to pin `8.19.*` to stay
installable on 8.3. Even pinned that does not hold: `roave/better-reflection` then
resolves to 6.69.0 on 8.3 but 6.71.0 on 8.4/8.5 (6.70+ require `~8.4.1 || ~8.5.0`), so
a lock written on 8.5 is not installable on 8.3. One 8.4 or 8.5 job avoids all of it
and tracks the current release:

```yaml
    backward-compatibility:
        name: Backward compatibility
        runs-on: ubuntu-latest

        permissions:
            contents: read

        steps:
            - uses: actions/checkout@9c091bb21b7c1c1d1991bb908d89e4e9dddfe3e0 # v7.0.0
              with:
                  fetch-depth: 0
                  persist-credentials: false

            - uses: shivammathur/setup-php@f3e473d116dcccaddc5834248c87452386958240 # 2.37.2
              with:
                  php-version: '8.4'
                  extensions: intl
                  tools: composer:v2

            - run: composer install --prefer-dist --no-interaction --no-progress --working-dir=tools/backward-compatibility
            - run: tools/backward-compatibility/.build/bin/roave-backward-compatibility-check
```

Three details are easy to miss:

- **`ext-intl`** is required transitively (via `php-standard-library/date-time` and
  `/locale`) — resolved and confirmed against the 8.21 tree. `ext-bcmath` is *not*:
  it came from `azjezz/psl`, which the 8.20+ releases no longer depend on. Declaring
  `intl` is belt-and-braces, since setup-php already installs it by default, but it
  documents a hard requirement.
- **`fetch-depth: 0`** plus tags, or there is no previous release to compare against.
- **At least one tag must exist.** A library adopting the job before its first release
  gets an uncaught `Could not detect any released versions for the given repository`,
  which reads like a tool bug rather than a missing precondition. Adopt the job with,
  or after, the first tag.

**Adding the job does not make it gate.** A new job's status context is not
automatically a required status check, so a detected break reports red and the PR
still merges. Register it in the same change:

```shell
# Read the existing entries and append the new one in the same step. `checks` REPLACES
# the whole list, so an entry left out is silently un-required — and each entry's
# `app_id` pins WHICH integration may satisfy that check, so rebuilding entries from
# their `context` alone would quietly widen them to "any app". Passing the returned
# objects through verbatim avoids both. `strict` is optional and stays untouched when
# the body does not mention it.
gh api "repos/<owner>/<repo>/branches/main/protection/required_status_checks" \
    --jq '{checks: (.checks + [{context: "Backward compatibility"}])}' > checks.json

gh api -X PATCH "repos/<owner>/<repo>/branches/main/protection/required_status_checks" \
    --input checks.json
```

Note the interaction with the house rule on first-party libraries: where every consumer
of a library is one of our own repositories, an obsolete API is removed outright rather
than deprecated. The check reports that removal as a break — which is the point. It
turns "did anyone think about the major bump?" into an answer the build gives you.

### Deptrac — architecture layers — `deptrac/layers.yaml`

The canonical layered architecture every module is expected to follow, enforced
by [Deptrac](https://github.com/deptrac/deptrac) (pulled in by this package's
`require`, so a consumer declares nothing extra). One shared ruleset lives here;
each consumer copies `templates/deptrac.dist.yaml` to `deptrac.yaml`, which
`imports` this file and only declares its own `paths`.

Layers are matched by **namespace segment** through a `directory` collector
(`.*/Repository/.*`, …), not by the repository root, so the same ruleset ports
across every module **without renaming anything** — a class under `<any>/Repository/`
lands in the `Repository` layer wherever the module lives. A `directory` collector
matches only the analysed `src` files, so a referenced third-party class (which
Deptrac never analyses and has no path for) falls to *uncovered* naturally — the
reason the collector is path-based and not a `classNameRegex`, which would also
match vendor FQCNs carrying a canonical segment (`Illuminate\Support\…`) and file
them into a layer. The canonical layers are `Enum`, `Model`, `Contract`,
`Configuration`, `Support`, `Repository`, `Adapter`, `Service`, `Facade` and `Module`.

```yaml
# deptrac.yaml
imports:
    - .build/vendor/magicsunday/coding-standard/deptrac/layers.yaml

deptrac:
    paths:
        - src
```

Wire it as a consumer `ci:test:php:deptrac` script, rolled out the same
script-first way:

```json
"scripts": {
    "ci:test:php:deptrac": [
        "deptrac analyse --no-progress",
        "deptrac debug:unassigned"
    ]
}
```

`deptrac analyse` reports a dependency the ruleset forbids — but only between two
classes that are both IN a layer. A class in no layer is never checked at all, so a
whole namespace that no collector matches drops out of the architecture check
without a word. `--fail-on-uncovered` cannot close that gap: it reds on every
dependency on a class outside every layer, and every vendor dependency is one.
`deptrac debug:unassigned` asks the question directly — it lists every analysed
token that belongs to no layer and exits 2 when there is one, 0 (`There are no
unassigned tokens.`) when there is none (verified against deptrac 4.7.2). A
repository that still has unassigned classes adds the command once they are
assigned, the same staging as every other gate here. Once the repository's own
layer graph is acyclic, the script grows the cycle gate described in *Layer-cycle
gate* below.
Dependencies on classes outside every
layer (the framework, webtrees core) are reported as "uncovered" but do not fail
the run; `--fail-on-uncovered` is left off because every external dependency is
uncovered.

#### The ruleset: strict and acyclic

Deptrac **unites** the rulesets of every imported file: a rule a consumer declares
for a shared layer is added to the shared one, never substituted for it (verified
against deptrac 4.7.2: the shared ruleset reports a `Model`→`Module` edge, and a local
`Model: [Module]` makes the report disappear). A consumer can therefore widen a shared
layer but never narrow one — so the shared ruleset is the **strictest common
denominator**, and every edge a module needs beyond it is an explicit, commented
widening in its own `deptrac.yaml`. The layers form one total order, and a layer may
depend only on layers below it:

```
Support < Enum < Model, Configuration < Contract < Repository, Adapter, Service < Facade < Module
```

| Layer | May depend on | Principle |
|---|---|---|
| `Support` | — | Generic, domain-agnostic helpers (as in `Illuminate\Support`). A helper that needs a domain type is domain logic and belongs above the core. |
| `Enum` | Support | The domain vocabulary. |
| `Model`, `Configuration` | Support, Enum | Data in that vocabulary. A model does not implement a port: an interface a model implements belongs with the model (Stable Abstractions Principle). |
| `Contract` | Support, Enum, Model, Configuration | Ports speak the domain types; nothing in the core depends back on them. |
| `Repository`, `Adapter` | the core | Adapters implement the ports. |
| `Service` | the core | Application logic depends on ports only, never on a concrete repository or adapter (Dependency Inversion, Ports & Adapters). |
| `Facade` | everything below | A library's public entry point doubles as its composition root, so it may reach the adapters it wires. |
| `Module` | everything below | The webtrees entry point and composition root. |

The order makes the shared graph a DAG by construction (Acyclic Dependencies
Principle). `tests/CheckDeptracLayersTest.php` runs the real Deptrac over one fixture
class per ordered layer pair and requires exactly this table's verdict for all 90
pairs, plus the table's acyclicity — a drift in either direction reds.

Until 3.0.0 the ruleset was permissive (the domain core mutually permissive,
`Support` above the core, `Service` allowed to reach concrete repositories). Measured
against every adopter, the strict one reports nothing in most and a handful of real
design findings in the rest — a model implementing a port, a model holding parser
interfaces, domain logic filed under `Support`. A consumer moving to 3.x either fixes
those edges or records them as a Deptrac baseline and tracks burning it down:

```shell
deptrac analyse --formatter=baseline --output=deptrac.baseline.yaml
```

```yaml
# deptrac.yaml
imports:
    - .build/vendor/magicsunday/coding-standard/deptrac/layers.yaml
    - deptrac.baseline.yaml
```

A baseline pins the exact class pairs that exist today, so a NEW edge of the same
kind still fails — unlike a widened ruleset, which permits every future one too.
Deptrac rejects a baseline entry that no longer matches, so the file only shrinks.

#### Module-specific boundaries in Deptrac

Every layer-dependency rule a module needs is expressible in Deptrac, including the
two that look like they are not. Deptrac checks a class against **every** layer it
belongs to (verified against deptrac 4.7.2), which gives two techniques:

- **Narrow a subset** — an *overlay layer*. Collect the subset a second time (with a
  `bool` collector: `must` the parent, `must_not` the exceptions) and give that layer
  a shorter allow-list. Example: database access confined to `*Repository` classes —
  an overlay over everything except `#Repository$#` whose allow-list omits the
  `Database` layer. A probe `DB::` call outside a repository is reported; the
  repositories stay green.
- **Grant one sub-namespace an extra edge** — widen the layer, then narrow the rest
  with an overlay. Example: only `Support\Database` may use the database manager —
  `Support: [Database]` plus an overlay over `.*/Support/.*` minus
  `.*/Support/Database/.*` whose allow-list omits `Database` (a probe in
  `Support\Gedcom` is reported, `Support\Database` is not). For a package-local layer,
  a negative lookahead in its own collector (`src/Exif/(?!Model/).*`) carves the
  sub-namespace out directly.

Prefer, in this order:

1. **Restrict the target.** "Only X may use Y" is often expressible without any
   overlap: give Y its own layer and list it only in X's allow-list. Every class stays
   in exactly one layer. Example (webtrees-module-updater): the discovery service in a
   layer only the composition root lists, so no provider can reach it.
2. **Partition.** Carve the subset out of its package-local layer (a `bool` or
   negative-lookahead collector) so it becomes a layer of its own.
3. **Overlay** — only when the subset belongs to a SHARED layer (which a consumer
   cannot carve), or the partition would split classes that legitimately reference
   each other.

Three details of overlay layers: each overlapping layer needs **itself** (and its
twin) in its allow-list (`Webtrees: [Webtrees, NonRepository, …]`), or Deptrac
reports the edges between its members, because it skips an intra-layer edge only
when the two classes share every layer; Deptrac warns "in more than one layer" for
each overlapped class — a warning, not a failure (exit 0); and an overlay and its
twin always depend on each other at layer level, which the layer-cycle gate below
would report as a cycle. List every overlay — and only overlays — under
`formatters.graphviz.hidden_layers`: each overlay member is also a member of a
normal layer, so every real edge still appears on that layer and a real cycle still
shows.

### Layer-cycle gate — `bin/check-deptrac-cycles.php`

The [Acyclic Dependencies Principle](https://en.wikipedia.org/wiki/Acyclic_dependencies_principle)
says the dependency graph between layers has no cycle: two layers that depend on each
other are one layer in practice, and neither can be changed, tested or extracted
without the other. Deptrac does not check it. Its only cycle detection covers the
transitive `+Layer` references inside the ruleset; the dependencies a ruleset
ALLOWS can still form a cycle whenever a consumer's local widenings permit both
directions (`Model: [Contract]` next to `Contract: [Model]`), and `deptrac analyse`
stays green. This gate checks the ACTUAL layer graph Deptrac measured, not the
allow-list: it reads the `graphviz-dot` output and reports every strongly connected
component of more than one layer, with the edges that hold it together.

A composer `bin` of this package, so it is on every consumer's bin path. Two more
commands at the end of the `ci:test:php:deptrac` script:

```json
"scripts": {
    "ci:test:php:deptrac": [
        "deptrac analyse --no-progress",
        "deptrac debug:unassigned",
        "@php -r \"is_dir('.build') || mkdir('.build', 0777, true);\"",
        "deptrac analyse --no-progress --formatter=graphviz-dot --output=.build/deptrac-layers.dot",
        "check-deptrac-cycles.php .build/deptrac-layers.dot"
    ]
}
```

The first `analyse` is not redundant: the `graphviz-dot` run exits 1 on a violation
too and writes the dot file all the same, but prints nothing but `Script dumped to
…`, so the console run is the one that says WHICH dependency is forbidden. The
second run reuses Deptrac's cache. The `mkdir` step makes sure the dot file's
directory exists: given a missing directory, deptrac 4.7.2 prints a PHP warning,
writes nothing and still exits 0 — the gate then refuses the missing file. On the
house `.build/vendor` layout `.build/` already exists and the step is a no-op; it is
there for a repository on another `vendor-dir`.

```
check-deptrac-cycles: 1 layer cycle(s) in .build/deptrac-layers.dot — the layer graph must be acyclic:
  - Io, Mapping, Parser
      via Io -> Parser, Mapping -> Io, Parser -> Mapping
```

Exit 0 means the layer graph is acyclic (`OK — N layer(s), M layer dependency(ies),
no cycle.`); 1 is at least one cycle, every one reported; 2 is a run that could not
happen — no or an extra argument, a missing, unreadable or oversized file (1 MiB), a
document outside the DOT subset Deptrac's formatter writes, or a graph with no layer
at all (vacuous: an empty `paths:` proves nothing). The parser **fails closed**: a
comment, an HTML label, a port, an undirected graph or an unbalanced brace is refused
rather than skipped, because a skipped statement could be the edge that closes a
cycle. A violating edge (drawn red) counts like any other — it is a real dependency.
A layer's dependency on itself is not a cycle between layers and is ignored. Groups
(`formatters.graphviz.groups`) are fine. `formatters.graphviz.hidden_layers` drops a
layer from the dot output together with every edge touching it, so a cycle through
it is invisible to the gate: hide overlay layers only (see *Module-specific
boundaries in Deptrac* above), never a layer whose classes belong to no other layer. Layer names pass through the same
report scrubbing as the other gates.

**Rollout is script-first**, the same staging rule as the template gate: wire the two
commands once the repository's own cycles are fixed, never before — a consumer on an
open cycle gets a red build it cannot fix in the same change. Its fixture-driven
self-test is `tests/CheckDeptracCyclesTest.php`, run by `composer ci:test:phpunit`,
including two end-to-end cases that run the real `deptrac` against a tiny project
and feed its dot output to the gate.

### phpat — opt-in preset — `phpstan/phpat.neon`

**Deptrac for dependencies, phpat for structure.** Deptrac models "who may depend
on whom" — including module-specific narrowings and sub-namespace grants (see
*Module-specific boundaries in Deptrac* above). What it cannot see are **structural
invariants** of a class: "every class in X is `final`", "every abstract class is
named `Abstract*`", "every DTO implements `JsonSerializable`", "every `*Provider`
implements the catalog contract". These are class properties, not dependencies:
Deptrac's collectors have no notion of a modifier or a name, and a ruleset can forbid
a dependency but never require one. phpat also never analyses a trait on its own, so
a dependency rule written in phpat silently skips every trait — Deptrac does not.

phpat covers these, as PHPStan rules. It is **not** delivered by this package's
`require` — only listed under `suggest` — so a repository with no such rule never
installs it. A repository that has one requires phpat itself and includes the
preset next to the base:

```shell
composer require --dev phpat/phpat
```

```neon
# phpstan.neon
includes:
    - .build/vendor/magicsunday/coding-standard/phpstan/base.neon
    - .build/vendor/magicsunday/coding-standard/phpstan/phpat.neon

services:
    -
        class: Vendor\Package\Test\Architecture\ArchitectureTest
        tags:
            - phpat.test
```

The preset loads phpat's extension by a path relative to itself — like `base.neon`'s
rule packs, and for the same reason: it stays valid in Rector's `phpstanConfig`
context, which `phpstan/extension-installer` does not reach — and turns on
`phpat.show_rule_names`, so every finding names the rule that fired.
`templates/ArchitectureTest.php` is the starting point for the rule class: the two
house-wide structural rules (`Abstract*` naming, final leaf classes). Keep it under `tests/Architecture/`, which the
shipped `phpunit.xml.dist` excludes from the PHPUnit suite — a phpat rule class is
not a PHPUnit test.

Two rules for what goes into it:

- **Every rule is a structural invariant.** A dependency rule written in phpat —
  "X must not depend on Y", however narrow its subject — is the drift this split
  exists to prevent; it belongs in `deptrac.yaml`, as a layer or an overlay layer.
- **Every rule subject must match a class.** A rule whose subject matches nothing
  enforces nothing while PHPStan stays green — a `Selector::inNamespace()` on a
  namespace holding only traits is the known case, since phpat resolves subjects
  through PHPStan's `InClassNode`, which never fires for a trait. Wire the
  subject-liveness guard below, which reds exactly that.

`composer ci:test:phpat-preset` (`tests/CheckPhpatPresetTest.php`) proves the preset
against the installed CI fixture: a registered rule reports a non-final class under
its rule name, stays quiet on its final sibling and reports nothing else, and the
same rule class registered against `base.neon` alone reports nothing — phpat is
loaded by the preset only.

### phpat subject-liveness guard — `bin/check-phpat-subjects.php`

A composer `bin` of this package, so it is on every consumer's bin path — but it is
only worth wiring in a repository that **adopts the phpat preset**. Like the template
lockstep gate, it rolls out script-first: a repository adds the script, then runs it
in its own CI; a step in the shared `php-quality` workflow comes last, and only once
every repository on that workflow carries the script (see AGENTS):

```json
"scripts": {
    "ci:test:php:phpat-subjects": ["check-phpat-subjects.php ."]
}
```

It parses the consumer's `tests/Architecture/ArchitectureTest.php` (or
`tests/ArchitectureTest.php`), reads each rule method's subject — the argument(s) of
the first `->classes(…)` before `->should()`/`->shouldNot()` — evaluates it to the
**set** of `src/` declarations it selects, and asserts that set is not empty. phpat
finds a rule method two ways, a `#[TestRule]` attribute (under any import alias or
casing) or a public method named `test*`, and the guard recognises both; a
non-public method is a rule under neither.

A subject is a selector **expression** (GH-190), and the guard evaluates each
selector the way phpat's own `matches()` does — verified against phpat itself, one
throwaway rule per selector:

| Selector | Selects from `src/` |
|---|---|
| `inNamespace(NS)` | declarations whose **namespace** is `NS` or below it, compared on whole segments, case-sensitively — a class is not "in" a namespace named after itself |
| `inNamespace('/re/', true)` | declarations whose namespace (not FQCN) matches the pattern |
| `classname(FQCN)` | that one declaration, case-sensitively |
| `classname('/re/', true)` | declarations whose FQCN — without a leading `\` — matches; `/^Foo$/` matches no namespaced class |
| `implements(X)` | declarations having interface `X` **transitively**: through parent classes and interface inheritance, including an interface extending `X` (never `X` itself, never a class name). An enum also has `UnitEnum`, a backed one `BackedEnum` |
| `extends(X)` | descendants of class `X`, transitively |
| `isInterface()`, `isAbstract()`, `isEnum()` | that kind (`isAbstract()` never matches an interface) |
| `isTrait()`, `all()` | nothing, and everything: phpat never visits a trait at all |
| `AllOf(…)`, `AnyOf(…)`, `NoneOf(…)`, `Not(x)` | intersection, union, and complement against every class-like but a trait — nested freely, up to 32 levels |

A trait never counts anywhere: phpat resolves a subject through PHPStan's
`InClassNode`, which never fires for a trait, so a trait-only namespace is the
manifested vacuous rule. `phpat`'s `->classes()` is variadic and makes every argument
a rule of its own, so the guard checks each argument on its own and names a vacuous
one by position. Two things are deliberately **not** checked, because an empty
result there is a conditional guard rather than a bug: a bare top-level
`Selector::isAbstract()` subject (empty until the first abstract class lands —
inside a composite it is an ordinary set), and `->excluding(…)`, which is not
evaluated at all (`inNamespace(Contract)->excluding(isInterface())` is empty until
the first abstract contract class exists).

An argument may be a single-quoted literal, `self::NAMESPACE_ROOT` (a single-quoted
class constant), `Foo::class` — resolved through the ArchitectureTest's own `use`
imports and namespace, as PHP binds it — any `.`-concatenation of those, and `true`/
`false` for the regex flag. The guard is **static** — it does not run PHPStan — and
it **fails closed**: any other selector (`OneOf`, `AtLeastCountOf`, `isFinal`,
`withFilepath`, …), any other argument shape (a variable, another constant, a
double-quoted string, a named argument), a regex PHP cannot compile, a malformed or
over-nested expression, and a rule method with no recognisable subject red the run
rather than pass unexamined. Its approximations all err towards a false red, never a
false green: it sees `src/` only, and a supertype declared outside `src/` is known by
name only, so `implements()`/`extends()` reaching a class solely through a vendor type
reports "matches no class". Exit 0 means every checked subject is live (or there is
no ArchitectureTest to check); 1 is a vacuous or unparseable subject, or a `src/` file
it could not read; 2 is a run that could not happen at all (no `src/`, an unreadable
or oversized ArchitectureTest). Every consumer-controlled value it echoes passes
through the same report scrubbing as the lockstep gate. Only the one ArchitectureTest
file is read: a rule method inherited from a base class or a `use`d trait is
invisible to it. Its fixture-driven self-test is the
`tests/CheckPhpatSubjects*Test.php` group, run by `composer ci:test:phpunit`.

## Templates (copy-and-adapt)

Files under `templates/` are not importable — copy them into the consumer and
adjust the paths. The `check-consumer-config.php` lockstep gate below keeps them
from drifting from this package, except for the release flow templates, which have
no gate (see *Release flow templates* below).

| Template | Copy to | Notes |
|---|---|---|
| `templates/phpunit.xml.dist` | `phpunit.xml.dist` | strict flag set (the `failOn*` set and `beStrictAboutOutputDuringTests`). `requireCoverageMetadata` and `beStrictAboutCoverageMetadata` are optional and not in the template, a repository with a hard coverage percentage may add them. PHPUnit itself is provided by the package `require`, so it stays out of the consumer's `require-dev`. Test ordering is `executionOrder="defects"`, and dependency resolution stays on as PHPUnit's default. PHPUnit 13.4 dropped the `depends` order from its schema, so on PHPUnit 13.4 and later a copy still carrying `depends,defects` fails every run under `failOnPhpunitDeprecation`. Update older copies. `tests/PhpunitConfigSchemaTest.php` validates the template against the schema of the PHPUnit version each CI leg installs |
| `templates/infection.json5` | `infection.json5` | `timeoutsAsEscaped: true` and no minimum score. The gate runs on the changed lines, see the next section |
| `templates/editorconfig` | `.editorconfig` | 4-space, tab for Makefiles |
| `templates/gitattributes` | `.gitattributes` | `export-ignore` dist hygiene. Registry npm ignores it and goes by `files` in `package.json` — but a `github:` git dependency does NOT: pacote fetches GitHub's codeload archive, which has `export-ignore` applied, so anything removed here is removed from what such a consumer receives |
| `templates/phplint.yml` | `.phplint.yml` | the `ci:test:php:lint` gate the reusable workflow invokes — path-driven, never a hand-kept file list |
| `templates/jscpd.json` | `.jscpd.json` | zero-tolerance copy-paste gate, PHP **and** JS/TS — use jscpd's format names (`php`, `javascript`, `typescript`, `jsx`, `tsx`), never the extensions `js`/`ts`: an unknown name is not an error, it silently scans nothing. The lockstep gate rejects the extension spellings for that reason. The copy brings the jscpd install contract with it, see *jscpd install contract* below |
| `templates/deptrac.dist.yaml` | `deptrac.yaml` | `imports` the shared `deptrac/layers.yaml` + declares `paths`; see the Deptrac section above |
| `templates/testing-policy.vN.md` | the block inside `AGENTS.md` | the testing policy text, copied between `<!-- testing-policy:begin vN -->` and `<!-- testing-policy:end -->`. The lockstep gate compares the text between the markers with the template of the version named in the begin marker. Text outside the markers is the repository's own. Every released version stays in `templates/`, so a repository moves to a new version when it chooses to |
| `templates/ArchitectureTest.php` | `tests/Architecture/ArchitectureTest.php` | only with the opt-in phpat preset: the structural rules `Abstract*` naming + final leaves; see the phpat section above |
| `templates/webtrees-module/Makefile`, `templates/webtrees-module/Make/*.mk`, `templates/webtrees-module/Make/helper/*` | the same path in the module | the shared Make setup of a module that ships a ZIP: the `Makefile`, the release pipeline `release.mk`, the fragments it relies on (`node.mk`, `lint.mk`, `dev.mk`, `lang.mk`) and the helpers. Copied by `bin/sync-webtrees-module.php`, see *Release flow templates* below |
| `templates/webtrees-module/tests/Release/*.php` | `tests/Release/` | the release tests and their helpers. Copied by `bin/sync-webtrees-module.php`, see *Release flow templates* below |
| `templates/webtrees-module/module.mk.example` | `Make/module.mk` | the parameter file, the only file of the setup that holds the values of one module. Written by hand and never touched by the sync script |

### Stale advisory ignore check (`bin/check-stale-advisory-ignores.php`)

A composer `bin` of this package for a repository that ignores advisories by id under
`config.policy.advisories.ignore-id`. It fails when an ignored id is missing from the
ignored advisories of a `composer audit --format=json` report, so that an entry that
has become removable is noticed. The consumer writes the report and passes both files:

```json
"scripts": {
    "ci:test:php:advisories": [
        "composer audit --format=json > .build/composer-audit.json",
        "check-stale-advisory-ignores.php composer.json .build/composer-audit.json"
    ]
}
```

An entry has to be an advisory id (`PKSA-...`), because the check compares the keys of
`ignore-id`, or the values of a plain list, with the `advisoryId` values of the report.
An id counts as applying when the report lists its advisory as ignored, whichever rule suppressed it. An
entry keyed by a CVE or a remote id never matches and is reported as stale. Only an id with a reason text,
or a plain list of ids, is supported. An entry in the object form, with an `on-audit` or `on-block` setting,
is refused with status 2.

Exit status 0 means every ignored id still applies, 1 means at least one is stale and
is named in the report, and 2 means a file cannot be read, is not valid JSON, holds JSON
that is neither an object nor an array, holds an object-form entry, or the call has the wrong
number of arguments. Each id is scrubbed before it is printed, because it comes from the
repository.

`composer audit` itself exits with a failure status while it finds advisories that are not
ignored, so in the example the exit status of the first line decides whether the second
line runs. A repository that wants the check on every run lists it as its own step.

### Release flow templates

The magicsunday modules that ship a ZIP (the webtrees chart modules, the statistics module and the theme) release with the same Make pipeline. `release.mk` runs the checks, bumps the version, builds the bundle and the archive, which carries the commit it was built on as its comment and the list of the bundled packages in `vendor/versions.json`, smoke-tests the archive, tags, publishes and bumps to the next development version. `dist` bundles what the tests ran against. It copies `composer.json` and `composer.lock` to `.build/dist` and runs `composer install` there, so the vendor directory of the checkout keeps its development tools. It stops without a `composer.lock` or an installed module base, and it stops when the sources of the module base in the vendor directory differ from the locked ones. The list names the module base and, when the `dependencies` of the module's `package.json` hold it, the chart library, each with its version and commit. The modules do not track `composer.lock`, so two builds of the same commit can bundle different module base versions, and the list is what tells them apart. The packages that the chart library brings along are fixed by the tracked `package-lock.json` of the build commit. `dist` and `dist-smoke` reject a list that does not name a release version and a full commit hash for each of these packages. `dist-smoke` also loads the extracted module with the webtrees release of `.build/dist` through `Make/helper/start-module.php`, so it needs the directory that `dist` left behind. In front of the installation `dist` runs `composer audit` on the locked runtime packages, because `composer install` does not look at advisories when it installs from a lock file. When the audit fails because an advisory is held back by the exact requirement of webtrees, name the advisory and add an entry for that one advisory id, with its reason, to the advisory ignore list of the module (`config.policy.advisories.ignore-id` in its `composer.json`), and do not take the audit out of the build. `release-check`, the publish step and the bump step refuse a version that is not three numbers, so a `v` prefix or a suffix stops them, and all three share one pattern and one message in `release.mk`. The publish step checks the version before anything is pushed or created. The publish step refuses an archive whose commit is not the tagged one. The push steps send the branch and, in the publish step, the release tag, and no other local tag. When the release creation fails after the push, the same target is run again, and it removes the draft release that an interrupted upload leaves behind before it creates the release. The fragments next to it provide the build (`node.mk`), the JavaScript checks (`lint.mk`), the local links to sibling clones (`dev.mk`) and the translation pipeline (`lang.mk`). The tests run the real targets in a copy of the module, `ReleasePublishTest.php` for the check, the publish and the bump step, where the push cases run the real `git` against a bare remote and everything else stubs it, `DistSmokeTest.php` for `dist-smoke`, `LangLoopTest.php` for the locale loops of `lang.mk`, `NodeUserTest.php` for the user of the npm targets and `LinkChartLibTest.php` for `link-chart-lib` and `unlink-chart-lib` of `dev.mk`.

These templates are specific to webtrees modules and sit in `templates/webtrees-module/`, apart from the generic templates in `templates/`. The directory mirrors the layout of a module, so every file in it maps to the same path in the module, except `module.mk.example`. The files are the shared files of all modules. They hold no value of one module, and a module keeps its values in one parameter file, `Make/module.mk`. Nothing runs the copy automatically and no gate compares a module with the template. The script that copies is a tool for the person who updates a module.

#### The parameter file

The `Makefile` reads `Make/module.mk` before every fragment, so the shared files may read its values whatever the order of the file names, and a module without the file stops make with a message. The `Makefile` also stops when one of `MODULE_NAME`, `SCOPE_NS`, `WEBTREES_CONSTRAINT`, `CHART_LIB_MARKER` and `SHARED_VIEWS` is missing, or empty except `SHARED_VIEWS`. It does not check `MODULE_NS`, because make never reads it. Only the sync script reads and checks that one, and it refuses a module whose `Make/module.mk` lacks it. Make, the sync script and the release tests read the file the same way. A line is an assignment with `=`, `:=` or `::=`, optionally indented with spaces. The last one of a name wins, `?=` sets a name only when no line before it did, and a value carries no comment after it and stays on its line, so a line continuation with a backslash is not used. The sync script and the release tests do not see a value that is set on the command line or in the environment of make. `tests/ModuleParameterGrammarTest.php` pins this against real make. `module.mk.example` carries a value for each parameter and a comment that says what it is for.

| Parameter | Meaning | Required |
|---|---|---|
| `MODULE_NAME` | the package name of `composer.json` without the vendor, for example the name of the archive. The name of the versioned JavaScript bundle and the view namespace of the shared views derive from it | yes |
| `MODULE_NS` | the segment of the PHP namespace between `MagicSunday\Webtrees\` and `Test\`. Only `bin/sync-webtrees-module.php` reads it, for the namespace line of the PHP files under `tests/Release/`. The statistics module writes `Statistic` while its scope prefix is spelled `StatisticsVendor`, so the two are separate parameters | yes |
| `SCOPE_NS` | the prefix injected into the bundled module-base classes at `dist` time, unique per module | yes |
| `WEBTREES_CONSTRAINT` | the constraint that `release-prepare` and `release-bump` write to `composer.json`. A module that derives it from `CORE_RELEASES` writes it with `=`, so that it expands when it is used | yes |
| `CHART_LIB_MARKER` | the file name in `node_modules/@magicsunday/webtrees-chart-lib/dist/` that marks a finished chart library build. `release-bootstrap` runs `npm ci` when it is missing | yes |
| `SHARED_VIEWS` | the shared module-base views the archive bundles, by name without extension. `dist` copies exactly the `.phtml` file of each name, one by one, and stops with a message when the module base lacks one, so a view that is not named is not in the archive. A module without shared views defines it empty. It has to be defined, so that having none is a decision | yes, may be empty |
| `CORE_RELEASES` | the webtrees core releases whose catalogues define the texts that core owns, see `lang.mk`. A module that keeps no such list leaves it out | no |

The release tests read `MODULE_NAME`, `SCOPE_NS` and `SHARED_VIEWS` from this file at run time. The identity lines of a PHP file, the package name of the file header, the link tag and the namespace, are the only place where a module value is written into a shared file, because the header comment and the namespace of a PHP file belong to the module and its own code style gate and autoload enforce them. The sync script renders those lines from `MODULE_NAME` and `MODULE_NS`, and the template holds the placeholders `webtrees-<name>` and `ModuleName` there, which keep the files parseable.

#### Updating a module

1. Change the file in `templates/webtrees-module/` and release this package.
2. In each module run `php .build/vendor/magicsunday/coding-standard/bin/sync-webtrees-module.php .` from the module root. A module that sits next to a checkout of this repository can pass the path of that checkout instead. The script lists every file it created or updated. `--check` lists them without writing and exits with 1 when a file differs.
3. Review `git diff` in the module, run its release tests, build the archive with `make dist` and check it with `make dist-smoke`, which needs that archive.
4. Open one pull request per module.

The script copies every file of the template to the same path, leaves `Make/module.mk` and every other file of the module alone, deletes nothing and writes a file only when its content differs, so a second run changes nothing. It reads local files only. It refuses a module without `Make/module.mk`, a required parameter that is missing or empty, and an identity parameter or a view name of the wrong shape, and it does so before it writes anything. For a new module copy `module.mk.example` to `Make/module.mk`, set the values and run the script.

These differences between modules are intended:

- A module without the shared module-base views (the statistics module) defines `SHARED_VIEWS` empty. Its archive then bundles the module-base source only, `dist` does not scope a view namespace, `dist-smoke` checks no view, and the cases of `DistSmokeTest.php` that need a view are reported as skipped.
- A module without the chart library (the theme) does not name it in the `dependencies` of its `package.json`. The list in its archive then holds the module base alone.
- A module that keeps the list of texts that webtrees core already owns (the statistics module) sets `CORE_RELEASES` in `Make/module.mk` and derives `WEBTREES_CONSTRAINT` from it. `lang.mk` is the same in every module and ignores the list when it is not set.
- The chart library marker is `webtrees-chart-lib-infra.es.js` in the chart modules and `webtrees-chart-lib-widgets.es.js` in the statistics module, a parameter of each module.
- The modules may carry more files under `tests/Release/` or elsewhere than the template provides, for example tests of their own. The script never deletes a file.
- A module that is not a ZIP module does not use these templates. The chart library, for example, is an npm library without an archive and has its own release recipe.

### Mutation testing gate on the changed lines

The Infection template sets no `minMsi` and no `minCoveredMsi`. A fixed minimum over the whole tree rewards tests that only kill a mutant in a getter, a literal, a default or a call order, so the full-tree run only reports its score. The gate runs on the lines a pull request changes. The consumer wires it as a composer script that leaves the base to the caller:

```json
"scripts": {
    "ci:test:php:infection:changed": [
        "XDEBUG_MODE=coverage GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=diff.renames GIT_CONFIG_VALUE_0=false infection --threads=max --no-progress --no-interaction --git-diff-lines --min-covered-msi=80 --ignore-msi-with-no-mutations"
    ]
}
```

On a pull request the consumer's own CI workflow checks out the full history and calls the script with `--git-diff-base="origin/${BASE_REF}"`, where `BASE_REF` comes from the base branch through an `env` variable and not through an expression inside `run`. Every other event runs the full-tree script `ci:test:php:infection` and only reports.

Things to know before relying on it:

- By default Infection mutates only code that a test executes, and the covered score that the gate uses leaves untested mutants out in any case. New code that no test reaches therefore passes the gate, so reaching it stays a matter of test coverage. Only the plain score of `--min-msi` counts untested mutants, and together with `--with-uncovered` it would block legitimate seams, for example a wrapper around a global helper whose body no test reaches.
- `--git-diff-lines` applies Infection's own filter for added and modified files and cannot be combined with `--git-diff-filter`. With Git's rename detection a renamed and changed file is listed as renamed and would be skipped, hence the `GIT_CONFIG_*` variables. A renamed file then counts as added and is checked in full, a pure move included.
- The floor in the example is a starting point and not a rule for other repositories. Measure the covered score of the changed lines on recent merges before picking a value.

### Lockstep gate — `bin/check-consumer-config.php`

The importable configs are consumed by reference, so their rule content cannot
drift. The copy-and-adapt templates have no include-from-vendor mechanism, so each
consumer keeps a physical copy — and that copy is where the house standard silently
drifts loose (a `phpunit.xml` that quietly drops `failOnRisky`, a jscpd
config left on the removed v4 reporter name). This gate asserts the **stable region**
of each copy it covers (the release flow templates are not among them) — the strict flags and the uniform `src`/`tests` layout every module
shares — while ignoring the genuinely per-repo parts (the vendor-dir-dependent path
prefixes, the per-repo `format`/`path`/`ignore` lists). It is assertion-based, not a
byte-diff, so a consumer that legitimately scans an extra JS directory is not flagged,
but a loosened strictness flag is.

A repository that has an `AGENTS.md` carries the testing policy block in it. The gate reports a missing, repeated, unclosed, reversed or edited block, a version it has no template for, and an unreadable or oversized file. It never prints text it read from the file. A marker is a whole line of its own with no leading or trailing character and a version of at most four digits. A line like that counts as a marker wherever it stands, inside a fenced code block included, so a file that documents the markers quotes them inside a sentence.

The package `require` places it on the consumer's bin path, so wire it as a
`ci:test:php:templates` script (vendor-dir-independent) in the consumer's
`composer.json`:

```json
"scripts": {
    "ci:test:php:templates": ["check-consumer-config.php ."]
}
```

Add that step to the reusable `php-quality` workflow so it gates in CI (see AGENTS —
every consumer needs the script before the shared step is added, or the step reds the
repos that lack it). A missing optional file (a PHP-only repo has no `.jscpd.json`) is
skipped; the strict PHPUnit config is required — the gate accepts it as either
`phpunit.xml` or `phpunit.xml.dist`.

The gate also covers `biome.json` (or `biome.jsonc`) and `tsconfig.json`, on a
narrower contract, and only for a repository that **declares the npm dependency**
(`@magicsunday/coding-standard` in `dependencies` / `devDependencies` /
`optionalDependencies` / `peerDependencies`). That gate on adoption is not politeness: a consumer cannot pin
an npm tag before the tag exists, so a check that demanded the link the moment the file
existed would red every repository that ships a `biome.json` today — on the very update
that first delivers the check, for a link they never claimed to have. Align first,
enforce second, exactly as the template gate itself was staged.

Four reports do **not** wait for adoption, each because it names a defect on the
file's own terms rather than a missing link:

- a `"//"` key in the Biome config — it makes the file unloadable for Biome whether or
  not it extends anything, so a repository writing its own config is just as broken by it;
- a `biome.json`/`biome.jsonc` or `tsconfig.json` that **cannot be opened** — no reader
  tolerance is in play there, the file simply is not readable, and that is true whoever
  wrote it;
- a `package.json` that cannot be read or does not parse, **in a repository that has a
  `biome.json` or `tsconfig.json` at all** — that file *is* the adoption probe, so
  treating a broken one as "has not adopted" would switch the whole JS/TS contract off
  precisely when the repository's own tooling is in an unknown state;
- a `biome.json`/`biome.jsonc` or `tsconfig.json` past the size this gate reads — the
  file is not scanned at all, so nothing downstream of it was checked, and that is
  true whoever wrote it. A repository with
  neither config is not probed for the JS/TS contract in the first place, so nothing is
  reported there.

A JSON(C) **parse** failure of a Biome or TypeScript config, by contrast, is gated on
adoption: this reader is not Biome's, it can reject a file the real tool accepts, and
reporting that to a repository which never claimed the link is the failure mode the
adoption gate exists to prevent.

Once the dependency is declared, the files are treated as one-line `extends` stubs, so
their rule content genuinely cannot drift — the **link** can. What is asserted, with
`bin/consumer-checks/check-biome-tsconfig.php` as the list rather than this paragraph: the
shared config is actually extended (a look-alike package name does not count), none of
`linter`, `formatter` and `assist` is switched off — Biome offers those
toggles in three nested
places and they combine: the document, every `overrides` entry, and a per-language block
inside either of those, so `javascript.linter.enabled: false` silences the shared
standard for every JS/TS file while the top-level key still reads `true`; `files.includes`
carries at least one positive pattern, since an all-negative list checks nothing while
every `enabled` still reads `true`; the
strict flags are not overridden back to `false` underneath the `extends` link
(the nine options `strict` switches on as a group — TypeScript treats a specific one
written back as an override of the umbrella, so pinning only `strict` pins nothing —
plus the flags the shared base sets itself — `noUncheckedIndexedAccess`,
`exactOptionalPropertyTypes`, `noImplicitOverride`, `forceConsistentCasingInFileNames`,
`isolatedModules`, `verbatimModuleSyntax`, `erasableSyntaxOnly`,
`noUncheckedSideEffectImports`, `noImplicitReturns`, `noFallthroughCasesInSwitch` and
`noUnusedLocals`; `$pinnedFlags` in `bin/consumer-checks/check-biome-tsconfig.php` is the
list), and `allowUnreachableCode`/`allowUnusedLabels` are not switched back to `true`
(the base sets both to `false`, which makes unreachable code and an unused label an
error; `$pinnedOffFlags` is that list), no `jsconfig.json` is present (see *`jsconfig.json` is
rejected* below),
`biome.json` carries no `"//"` key — Biome rejects unknown keys and refuses the whole
config, so that one key makes a file that is valid JSON completely unloadable — and
the recommended rule floor is still on. That last one is checked everywhere Biome
offers it, which is more places than it first appears: two spellings (the
`recommended` boolean deprecated in 2.5, and `preset`), on `linter.rules` **and on
every rule group beneath it**, and again inside **every `overrides` entry**. Each
combination reaches the same end: `linter.rules.suspicious.preset: "none"` lets a
`debugger` statement through while every top-level key still reads as it should. A
narrower check would close the front door and leave those open. Legitimate
`overrides` use — relaxing a single rule for one path — stays untouched.
Ergonomics flags stay free: turning `skipLibCheck` off is stricter, not drift, and
`module`/`target`/`lib`/`jsx`/`paths` are per-repository by design. Both files are
parsed as JSONC, because `tsconfig.json` is JSONC by specification — comments and
trailing commas are accepted, and a `//` inside a string value is not mistaken for
one.

**The `extends` chain is resolved, not just read.** The gate does not stop at the
document's own top level — it folds every entry the document's `extends` list names
into the EFFECTIVE configuration, in the order a real tool applies it, and asserts
against that. Four consequences, all measured against Biome 2.5.5 and tsc 7.0.2
rather than reasoned about:

- A **local** file named after the shared entry is read and merged. With
  `["@magicsunday/coding-standard/biome/base.json", "./biome.loose.json"]` and
  `{"linter": {"enabled": false}}` in the second file, the gate reports the drift the
  disable introduces. Order is honoured in both directions: the shared entry is a
  layer too, substituted with this package's own bundled content wherever the
  document lists it — so a shared entry placed AFTER a local override wins the fold
  and correctly leaves the consumer un-flagged, exactly as Biome and tsc themselves
  resolve it. The same order-sensitivity applies to `tsconfig.json`: a local entry
  setting `noUncheckedIndexedAccess: false` is caught when it is the
  highest-precedence value in the resolved chain (listed after the shared entry, or
  as the document's own setting), and correctly left un-flagged when the shared
  entry follows it and wins the fold instead.
- A single rule switched off by name — `"noDoubleEquals": "off"`, in either the bare
  string or the `{"level": "off"}` shape — is reported too. The rule names are derived
  from this package's own `biome/base.json` at runtime rather than hand-copied — unlike
  `$pinnedFlags` (the list below, checked against `tsconfig/base.json`), which is a
  hand-written literal a separate test keeps in lockstep — so a rule added to or
  dropped from the shared config needs no matching edit here, while a new strict flag
  in `tsconfig/base.json` still does.
- A `"//"` key hiding inside a local `extends` target is reported too, not only one on
  the document itself — a local file Biome loads as part of the same chain is refused
  on exactly the same grounds. Unlike the document-level `"//"` check below, this one
  only runs once the npm dependency is declared: resolving a local target at all
  requires the chain to be folded, which happens only inside that adoption gate.
- A local `extends` target past the size this gate reads is reported too, rather than
  silently treated the same as an unresolved one. The byte cap is this gate's own
  defensive bound against a quadratic comment-strip scan, not a real limit either tool
  enforces — Biome and tsc load and apply such a file without complaint — so treating
  it as absent would let a deliberately padded local target smuggle a real weakening
  of the shared config past the gate undetected.

What remains a **drift detector, not a bypass guard**: resolution is one hop deep — a
local target's own `extends` chain is not followed transitively — and a specifier
reaching outside the repository (a `../` chain) or naming a package this repository
never installed is not followed at all, the same answer this gate already gives an
unmet contract elsewhere: not in the repository, nothing to read. A repository
willing to point `extends` at such a target can equally drop the gate from its CI.

### jscpd install contract

jscpd is a Node tool, so the Composer package cannot deliver it the way it delivers the
PHP toolchain. Every repository that carries a `.jscpd.json` installs and runs it the
same way (GH-219):

1. **One pin, where the dependency bot reads it.** `package.json` declares jscpd in
   `devDependencies` with one exact version (`"jscpd": "5.4.2"`, not `^5.4.2`), and the
   lockfile `package-lock.json` is present (by that name: the shared cpd workflow
   requires it, so an `npm-shrinkwrap.json` alone does not count). The version
   lives nowhere else, not in another dependency section and not in a Composer script, so
   the npm manager of the dependency bot is the one thing that moves it. The gate reads
   `package.json` and `composer.json`, not workflow files.
2. **Installed explicitly, never from a Composer event.** CI runs `npm ci` in its own
   step after `setup-node` (the reusable
   `magicsunday/.github/.github/workflows/cpd.yml` does exactly that, then runs the scan); locally the install target (`make install` or the
   repository's equivalent) runs `npm ci` next to `composer install`. A `post-install-cmd`
   or `post-update-cmd` that runs npm makes every `composer install` reach the network.
3. **Run offline from `node_modules`.** The cpd script runs the installed binary, with
   the scan paths in `.jscpd.json` rather than on the command line:

   ```json
   "scripts": {
       "ci:test:php:cpd": "node_modules/.bin/jscpd --config .jscpd.json --skip-comments --no-tips --fail-on-empty"
   }
   ```

   This is the command line the shared cpd workflow runs. `--fail-on-empty` makes a scan
   over no files fail instead of passing as a clean run, and needs jscpd 5.2.1 or newer.

   The gate reports `npx jscpd` and `jscpd@<version>` in a Composer script, so the
   binary the pin installs is the one that runs, and it holds a Composer command
   whose first word is the program to exactly this command line wherever the scan below
   recognises the run, so a recognised run uses the command text CI uses.

The lockstep gate enforces what follows wherever a `.jscpd.json` is present, from
`bin/consumer-checks/check-jscpd-install.php`: package.json pins jscpd to one exact SemVer
version in `devDependencies` (a range, a tag, a `v` or `=` prefix, a git or alias spec
are reported, and so is jscpd declared under another section), a lockfile exists, no
Composer event runs `npm` or `npx` — directly or through the `@script` references it
follows, including `@composer` commands that name a script and arguments appended to a
reference — and no Composer script runs jscpd through `npx` or with `jscpd@` in the
command. A Composer command whose first word is `jscpd` or a path ending in `/jscpd` must be `node_modules/.bin/jscpd`
with `--config .jscpd.json`, `--skip-comments`, `--no-tips` and `--fail-on-empty`, in any
order and nothing else: a scan path, another flag, the `--config=` spelling or another
program path, or a flag given twice is reported with the part that differs. Each unquoted
`;`, `&`, `|` or newline starts a new command segment, so a `jscpd` after a `&&` or on the
next line is held to it too. One pass tracks quotes, backslash escapes (a backslash before a
newline is a line continuation and joins the lines) and comments, so a path that only ends in
jscpd (`npx foo node_modules/.bin/jscpd`) is not a run, and neither is text inside quotes
or a comment. A redirection is one more word, so `2>&1` after the command is reported (as `2>`), and
a redirection word before the program (`>x node_modules/.bin/jscpd`), or one glued after the program word, hides the run, while one glued before it (`>node_modules/.bin/jscpd`) is reported. A spelling that differs from the
documented one is reported on purpose, whatever its effect on the scan: a quoted flag or value,
`"$@"`, a `./` before the program and a group or substitution opener glued to a program word ending in
`/jscpd` (`(`, `$(`, `x=$(`, a backtick or a redirection glued before it, while a bare `(jscpd` is not seen), since
every consumer runs the documented line as it stands. A program word under an environment prefix,
a quote, a Windows spelling of the program (`jscpd.cmd`, backslash paths), a wrapper (`@php`, `node`, `sh -c`, `pnpm dlx`, `bunx`, `yarn`), a shell keyword such as
`then`, a group or a command substitution before a bare `jscpd` is
not seen either, and neither is shell grammar a one-pass scan cannot follow (`$'...'` quoting,
`${...}` containing a `#` after whitespace, quotes in a command substitution, an escaped letter in the program word, or a heredoc body, whose lines are
read as commands and so reported when one starts with the program). Nothing checks that the exit status survives, so `|| true` or
`| tee` after the documented command passes. This detects drift and does not guarantee the text. The `npx` check
above splits at the same separators and joins continuations, but ignores quotes and comments on purpose, so an `npx` inside a quoted
string still counts. `$composerEvents` in that file lists the Composer events that count for the
npm and npx rule above, so a hook under any of them counts. npm in a script no event runs (a `tools:install` a contributor calls by hand) is
left alone. The gate follows `@name` references and `@composer` commands and nothing else,
so a script reached through a plain `composer run-script`, a `scripts-aliases` entry or
`composer exec` is not followed: it detects drift and does not guarantee that no Composer
event can reach npm. A chain of references deeper than a fixed limit is not followed
and is reported as such, and only the repository's own `composer.json` is read, so a
script in another manifest reached through `@composer --working-dir` is not seen. A repository without
`composer.json` owes the package.json pin and the lockfile only, and one without
`.jscpd.json` owes nothing. The gate does not require a cpd script to exist, it holds a
script that runs jscpd to the command above. `package.json` scripts are not read, so a
repository without a `composer.json` is not held to the command.

Unlike the `extends` link above, this check is **keyed on the file, not on an adoption
marker**, because every part of it can be put in place before the release that ships
the check: align the consumers first, then cut that release, so its update reds no
repository that has not migrated.

### Node-only front end — `bin/check-js-config.mjs`

`bin/check-consumer-config.php` is a Composer-installed entry point, so it only ever
runs in a repository that consumes the PHP side too — which excludes exactly the
repositories whose whole toolchain **is** the shared Biome/TypeScript setup (a pure-JS
module with no `composer.json`). `bin/check-js-config.mjs` is that same
`biome.json`/`tsconfig.json` contract — the adoption gate, the `"//"` guard, the
`linter`/`formatter`/`assist` walk across the document/`overrides`/per-language scopes,
the `files.includes` no-positive-pattern check, the recommended/preset floor at every
scope, the `extends` link check, and the pinned strict-flag list — run against a path
argument instead, with no PHP or Composer involved. It is a second front end for the
SAME rule, not a second rule: every `biome.json`/`tsconfig.json` case in the
`tests/CheckConsumerConfig*Test.php` classes also runs this gate against the identical
fixture directory and requires the identical verdict (through the `assertBoth*()`
helpers of their shared base, `tests/Support/AbstractConsumerConfigTestCase.php`), so
the two cannot silently drift
apart the way two independently maintained fixture lists could.

Shipped as an npm `bin` entry, so a consumer wires it as a plain npm script:

```json
"scripts": {
    "ci:test:js:config": "check-js-config ."
}
```

or invokes it directly: `node node_modules/@magicsunday/coding-standard/bin/check-js-config.mjs .`.
Exit code 0 means every present config matches the shared standard, 1 means at least
one drift, 2 means the path argument is not a directory. A repository with neither
`biome.json`/`biome.jsonc` nor `tsconfig.json` is not probed at all, exactly as on the
PHP side.

Everything the section above says about `bin/check-consumer-config.php` — the
resolved `extends` chain, the per-rule check, and the remaining one-hop /
no-escape limits — applies here identically, since it is the same contract.

## Releasing this package

The version this package ships lives in three places: the git tag, `package.json`'s
`version`, and every `github:magicsunday/coding-standard#<tag>` pin written in this
README. Nothing links them, so a release that bumps the manifest and forgets a
README pin documents an install command for a tag that does not exist — and a
consumer following it silently gets the older code.

`composer ci:test:version` re-derives every documented pin from the README and
compares it against `package.json`. A pin that is not a version tag, a pin that
disagrees with the manifest, and a README that documents no pin at all are each a
finding; the last one matters because a gate with nothing to compare would
otherwise pass vacuously. `tests/CheckVersionLockstepTest.php`, run as part of
`composer ci:test:phpunit`, is its fixture-driven self-test, which drives the gate
into each of those states on purpose.

Unlike the consumer gates in this README, this one is not shipped for anyone else to
run — it guards this repository's own release hygiene. Bump `package.json` and every
README pin in the same commit as the tag.

`composer ci:test:version` can only compare two copies that both live inside this
repository, so it stays green the instant a release edits them together — it cannot
see whether the tag they now agree on actually exists on GitHub, or exists but names a
commit that never became part of this repository's own history (a tag cut from an
orphaned branch, a rewritten commit, or a plain mistake). The first is what a
consumer's `npm install` hits in the gap between the version-bump commit and the tag
push that follows it, and fails loudly for them when it happens; the second is silent
— `npm install` succeeds and installs whatever that commit contains.
`composer ci:test:release-tag` closes the second shape: it resolves the tag
`package.json`'s `version` names against the real `origin` and, once that tag exists,
asserts it is an ancestor of `HEAD` — i.e. that this branch's own history actually
contains it. No tag yet is not a violation — the first shape already fails loudly for
a consumer, so nothing here needs to fail loudly a second time for the same reason. It
never runs on a pull request, since the release PR is the one place the tag
legitimately does not exist yet.

Two workflow triggers call it, for two different reasons. `.github/workflows/ci.yml`
runs it on every ordinary push to `main`, as a continuous safety net. That alone is not
enough: `git tag`/`git push --tags` is a separate command from `git push origin main`
and does not trigger a `push: branches:` workflow at all, so a wrong or orphaned tag
would otherwise go unchecked from the moment it is created until whatever unrelated
commit next lands on `main` — during which a consumer could install it.
`.github/workflows/release-tag-lockstep.yml` closes that window: it runs the same gate
on every `push: tags:`, checked out against `main`'s own tip rather than the tag
itself (checking out the tag would make the ancestry check compare the tag against
itself and prove nothing).

An earlier version of this gate compared the tag's tree to `HEAD`'s directly instead of
checking ancestry, and shipped briefly before an adversarial review caught it against
this repository's own history: `package.json`'s `version` is bumped only at release
time, and the tag is routinely cut from a LATER commit than the one that bumped it — so
on every ordinary commit between two releases, `HEAD` keeps moving while the tag does
not, and a tree-equality check reports that routine, healthy gap as a violation.
Ancestry survives exactly the case tree-equality does not: once a tag is cut, every
ordinary commit that follows keeps it as an ancestor for the life of the branch.
`tests/CheckReleaseTagLockstepTest.php` is its fixture-driven self-test, run against
disposable local git repositories rather than the real network — as part of
`composer ci:test:phpunit`, so on every pull request, unlike the gate itself.

## Self-check: .gitattributes lockstep

`templates/gitattributes` is shipped for consumers to copy, and this package applies
it to itself too — repository root is this package's own dev config, all
`export-ignore`d, so a consumer never receives it. Nothing enforced that until GH-38:
this repository's own `.gitattributes` had never mirrored `/.build`, present in
`templates/gitattributes` since that file's first commit. `/.build` is also
gitignored here, so the gap never leaked into an actual dist archive — the value of
the gate is closing it before a future template addition is one that would.

`composer ci:test:gitattributes` re-derives, from `templates/gitattributes`, every
path this repository actually has and asserts its own `.gitattributes` export-ignores
it too. A template entry naming a path this package does not have (`rector.php`,
`infection.json5` — this package ships the `rector/` directory and templates those
files, it keeps no root copy of its own) is silently not applicable, the same
asymmetry `bin/check-consumer-config.php` uses for its own optional configs; a
commented-out template directive (`biome.json`/`tsconfig.json`/`biome.jsonc`, kept
inactive on purpose — see that file's own header) is likewise never a requirement.
`tests/CheckGitattributesLockstepTest.php`, run by `composer ci:test:phpunit`, is its
fixture-driven self-test.

Unlike the consumer gates in this README, this one is not shipped for anyone else to
run — it guards this repository's own dist hygiene.

## JS/TS configs

```jsonc
// biome.json
{ "extends": ["@magicsunday/coding-standard/biome/base.json"] }
```

```jsonc
// tsconfig.json
{ "extends": "@magicsunday/coding-standard/tsconfig/base.json" }
```

Lint with `biome ci --error-on-warnings` so every warning is CI-fatal. The TypeScript
base carries no `module`/`target`/`lib`/`jsx` and no `paths`; those are per-repository
and belong in the consumer's own `compilerOptions`.

Beyond `strict`, the TypeScript base sets `noUncheckedIndexedAccess`,
`exactOptionalPropertyTypes`, `noImplicitOverride`, `forceConsistentCasingInFileNames`,
`isolatedModules`, `verbatimModuleSyntax`, `erasableSyntaxOnly`,
`noUncheckedSideEffectImports`, `noImplicitReturns`, `noFallthroughCasesInSwitch` and
`noUnusedLocals`, and turns `allowUnreachableCode` and `allowUnusedLabels` off. Each one
is proven to bite through the packed tarball by its own `tsc` diagnostic. What a
consumer meets:

- `verbatimModuleSyntax` requires `import type` for an import used only as a type, so
  a bundler and `tsc` erase the same imports.
- `erasableSyntaxOnly` rejects `enum`, constructor parameter properties and runtime
  `namespace` — the syntax Node's native type stripping cannot run.
- `noUncheckedSideEffectImports` is already `tsc` 7's default; the base states it so
  the gate can pin it.
- `noUnusedLocals` does **not** exempt a `_`-prefixed name, unlike Biome's
  `noUnusedVariables`. Delete dead code instead of renaming it.

Two strictness options are deliberately left out. `noUnusedParameters` duplicates
Biome's `noUnusedFunctionParameters`, which the Biome base already enables.
`noPropertyAccessFromIndexSignature` demands `obj["key"]` where Biome's recommended
`useLiteralKeys` demands `obj.key` — measured against both tools, no spelling
satisfies the pair.

### `jsconfig.json` is rejected

`tsc -p jsconfig.json` type-checks exactly like `tsc -p tsconfig.json`, so a repository
could keep `strict: false` in a `jsconfig.json` and never meet the pinned flags above —
five adopters did, and passed the gate, until they renamed the file during the rollout
(GH-200). Once the npm dependency is declared, the lockstep gate therefore reports any
`jsconfig.json`, alone or next to a `tsconfig.json`. A repository that has not adopted
keeps its `jsconfig.json` untouched.

**A plain rename is not enough.** The two names share one format, but `tsc` gives
`jsconfig.json` defaults that `tsconfig.json` does not have — measured with
`tsc --showConfig` on 7.0.2:

| Option | implied by `jsconfig.json` | implied by `tsconfig.json` |
|---|---|---|
| `allowJs` | `true` | off |
| `noEmit` | `true` | off |
| `skipLibCheck` | `true` | off |
| `maxNodeModuleJsDepth` | `2` | `0` |

Without `allowJs` a `tsconfig.json` includes no `.js` file at all. A pure-JS repository
notices, because `tsc` stops with TS18003 (*No inputs were found*); a repository with at
least one `.ts` file does not, because `tsc` checks that file, skips every `.js` file
and exits 0. Set `allowJs` (and `checkJs`) explicitly when moving the settings over.
`maxNodeModuleJsDepth` falling to `0` means types are no longer inferred from untyped
JavaScript packages in `node_modules`; set it back to `2` if the type check relied on
that.

The gate reads configuration, not file lists: it cannot tell whether `tsc` still finds
the `.js` files, and it does not see which file a script hands to `tsc -p`. A build-only
config such as a `tsconfig.dts.json` that emits declarations is not a type check and is
not inspected.

`useImportExtensions` runs with an `extensionMappings` table (`ts`/`tsx` → `js`,
`mts` → `mjs`, `cts` → `cjs`), so a local ESM import spells the extension `.js` in
TypeScript sources too — which is what TS ESM emits and what `tsc` resolves. Without
it the two tools contradict each other and no spelling satisfies both: Biome demands
`./bar.ts`, which `tsc` then rejects with TS5097 unless `allowImportingTsExtensions`
is on, while the house spelling `./bar.js` is reported as a violation.

The blunter `forceJsExtensions: true` settles the same conflict and was tried first.
It is wrong for a shared base, because it rewrites the suggestion for **every**
extension rather than the TypeScript ones: measured against Biome 2.5.5,
`import "./theme.css"` and `import palette from "./palette.json"` are both reported,
each carrying a *Safe* fix that rewrites the specifier to a `.js` path that does not
exist — so a plain `biome check --write` or an editor save-action silently breaks a
consumer that imports a stylesheet or a JSON asset. `extensionMappings` buys the
TypeScript case and leaves the rest alone. The smoke asserts both directions plus the
asset imports, so neither the rule the base exists to settle nor the regression that
option class invites is left for a consumer to discover.

The base carries **no `vcs` block** on purpose. `useIgnoreFile: true` would look like
the obvious way to keep a consumer's gitignored build output out of the lint run, but
Biome then aborts with `couldn't find an ignore file` in any repository that has none
beside its config — a configuration error rather than a finding, so the whole run
dies. Excluding build output stays a consumer decision, made where the build output is
known.

The Biome base turns the recommended rule set on through `linter.rules.preset`, not
the `recommended` boolean, which Biome's configuration reference marks deprecated in
favour of it. Both spellings still enable the same rules on 2.5, so nothing lints
differently — but the choice is **not** free, and the cost is a version floor rather
than behaviour: `preset` does not exist before Biome 2.5, and Biome refuses a config
carrying an unknown key outright rather than ignoring it. Measured against 2.4.11,
the shared base answers `Found an unknown key 'preset'` and the whole run dies. So a
repository extending this base needs **Biome 2.5 or newer** — the same floor the
`^2.5.0` peer declares, stated here because an optional peer is not consulted when
Biome is installed at a workspace root, run through `npx`, or installed globally.

A consumer overriding either spelling to its off value (`preset: "none"`,
`recommended: false`) is reported by the lockstep gate.

**Do not reach for `biome migrate --write` to make that move.** Measured against
2.5.0 and 2.5.5, it rewrites `linter.rules.recommended` to `preset: "none"` — the
OFF value — and it does so for `true` and `false` alike, discarding the distinction
rather than translating it. A repository that follows the tool's own migration path
therefore ends up with every recommended rule silently disabled. The gate rejects
exactly that, so the failure surfaces as a lockstep violation on a config the
consumer believes it just migrated correctly; the fix is to write
`"preset": "recommended"` by hand.

### The `"//"` note key is decided per tool, not banned

JSON has no comments, so a note is conventionally smuggled in as a `"//"` key. Whether
that works is a property of the reader, and the three readers here disagree — so this
package uses the key in some shipped files and forbids it in others. That looks like a
contradiction until the measurements are written down, so here they are:

| File | `"//"` | Because |
|---|---|---|
| `tsconfig/base.json` | **yes** | `tsc` ignores unknown top-level keys — verified against 7.0.2, the config loads and compiles |
| `templates/jscpd.json` | **yes** | jscpd reads strict JSON — `"//"` is a legal string key, not JSON5 tolerance; verified against 5.2.1, a `//` line comment or a trailing comma is rejected outright — the smoke runs the template verbatim, note key and all |
| `biome/base.json` | **no** | Biome's deserializer rejects unknown keys and refuses the WHOLE config |

The gate follows the same split: it reports a `"//"` key in a consumer's
`biome.json`/`biome.jsonc` and says nothing about one in `tsconfig.json`. The
document-level check is one of the few that does not wait for adoption, because the
file is unloadable however it was written. A second, narrower report — a `"//"` key
hiding inside a LOCAL `extends` target rather than the document itself — does wait for
adoption, because resolving that target at all requires the extends chain to be
folded, which only happens once the npm dependency is declared (see "The `extends`
chain is resolved" above).

The Biome case is not hypothetical — this package shipped a `biome/base.json` carrying
one, and it was dead config for every consumer that extended it while `ci:test:json`
reported the file as perfectly valid JSON. That is what the JS smoke exists for.

`tests/CheckJsConfigsConsumerSmokeTest.php` guards this — it packs the package as npm
ships it (through `tests/Support/AbstractJsConfigsTestCase.php`), installs it into a
throwaway consumer, and runs Biome and `tsc` against the shared configs, with controls
proving a `==` comparison and an unchecked array index are actually rejected. The `build` job's PHPUnit step runs it on every pull request and
on every push to `main`.

## License

MIT — see [LICENSE](LICENSE).

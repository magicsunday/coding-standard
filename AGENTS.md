# AGENTS.md — magicsunday/coding-standard

Single source of truth for the shared PHP and JS/TS tooling configuration of the
`magicsunday/*` projects. This repository ships **configuration only** — no runtime
library code is distributed to consumers. It does carry its own `require-dev`-only
PHPUnit suite (`phpunit.xml.dist`, `composer ci:test:phpunit`) for first-party
test-support classes under `tests/` (GH-77) — a repository-internal concern, kept out
of the distributed package via `.gitattributes` `export-ignore`, not something a
consumer installs. Its correctness is proven two ways: by *consumer
adoption* (a repo wires the configs and its own `composer ci:test` stays green), and
by the fixture-driven gates under `tests/`, each of which drives the thing it certifies
against inputs that must produce a finding — including the `tests/CheckJsConfigs*Test.php`
suites (built on `tests/Support/AbstractJsConfigsTestCase.php`), which run the real Biome,
`tsc` and jscpd against the shared configs and the shipped `templates/jscpd.json`. A gate that cannot be
shown to fail proves nothing, so a gate here is not trusted without its failure
path — every first-party gate has one. `ci:test:php:lint` is a third-party syntax
check with no first-party logic of its own to drive, which is why it is not
counted here. `ci:test:php:analyse` (a parameterised PHPStan run over the PHP
files under `bin/` and `tests/`) DOES carry a first-party piece — the
`disallowedFunctionCalls` ban list `/phpstan.neon` includes — so it gets its own
failure path too: `tests/CheckPhpAnalyseTest.php`, run by `ci:test:phpunit`.

<!-- testing-policy:begin v2 -->
## Testing policy

Tests protect behavior whose regression would be materially incorrect, unsafe,
destructive or hard to notice before release. They are not a coverage target and
they are not a mutation-score target.

This block decides which behavior needs testing, even when a repository rule
requires tests for every change. Repository rules about test-first work or
positive and negative tests still apply when this block requires a test, but
they do not require tests excluded by the "Do not add tests whose only content
is" list.

Protect these with durable tests:
- security and privacy boundaries, including untrusted data reaching a path,
  archive member, URL, header, query, command or DOM sink
- confidentiality outside access checks (secrets or personal data in logs,
  exceptions, temporary files, caches, exports, URLs)
- data integrity across import, export, update and migration
- lifecycle and failure semantics: atomic writes, rollback, cleanup, idempotency,
  retries, partial failure, and ordering where the order is the protocol
- calculation and decision rules, including their boundaries
- compatibility boundaries: public API, serialized formats, extension interfaces,
  persisted configuration keys, producer and consumer contracts
- every fixed behavioral bug (some test must fail on the old behavior). A bug
  that is only a wrong label, CSS class or default is not behavioral unless a
  named consumer breaks on it or it breaks a security, privacy or accessibility
  property.

For side effects, assert the observable result and the identity of the affected
resource. For external calls, assert the destination and the relevant payload,
not only that a collaborator was called.

Do not add tests whose only content is:
- a getter, setter, constructor that only stores values, DTO, enum or constant,
  unless it carries a persisted key or a serialized format from the list above
- a CSS class list, a label or message text, or a default value, unless the exact
  value is a documented interface that a named consumer breaks on or it encodes a
  security, privacy or accessibility property. Prefer testing
  the consuming behavior over the producer literal and pin only the minimum literal.
- transparent delegation that adds no argument selection, ordering, error
  translation or security context
- the text of source files instead of the behavior they produce

Order and default assertions are fine when they encode a safety property, for
example authorize before the side effect, write before rename, private unless
made public.

A test that a reviewer, human or agent, questions must show the observable
behavior or invariant it protects, a plausible faulty change it rejects, and for
a pinned literal the consumer that would break. Mutating the code or reverting
the fix and watching the test fail is the way to show it.
<!-- testing-policy:end -->

## Layout

| Path | Kind | Consumed by |
|---|---|---|
| `php-cs-fixer/base.php` | importable | a factory returning a `PhpCsFixer\Config`; the consumer adds header + finder |
| `phpstan/base.neon` | importable | `includes:` — `level: max`, wires the strict/deprecation/phpunit rule packs via explicit relative includes, and checked exceptions (GH-139, promoted here from the opt-in strict tier by GH-144: two genuinely new flags, `exceptions.check.missingCheckedExceptionInThrows` for the undocumented-throw direction, and the top-level `checkTooWideThrowTypesInProtectedAndPublicMethods` for the stale-throw direction — `tooWideThrowType` itself is already PHPStan's own default and deliberately not restated; see the README section of the same name for the diagnostic-identifier mismatch and the non-final-first-declaration gap) |
| `phpstan/strict.neon` | importable | opt-in tier — shipmonk + symplify packs + `disallowed-calls.neon` + extra-strict report params on top of `base.neon` (checked exceptions itself lives in `base.neon` since GH-144, not here) |
| `phpstan/phpat.neon` | importable | opt-in phpat preset (GH-183) — loads `../../../phpat/phpat/extension.neon` by a relative include (valid in Rector's `phpstanConfig` context too, same reason as `base.neon`'s packs) and sets `phpat.show_rule_names`; included NEXT TO `base.neon`, never by it — `phpat/phpat` is a `suggest`, not a `require`. For structural invariants only (a modifier, a name, a required interface) — every dependency rule, including a sub-namespace boundary or a per-module narrowing, is Deptrac's; see the *Deptrac for dependencies* convention below. Its subject-liveness guard is the separate `bin/check-phpat-subjects.php` row below (#184) |
| `phpstan/disallowed-calls.neon` | importable | the case-folding bans (`strtoupper`/`strtolower`/`ucfirst`/`lcfirst`/`ucwords`, byte-wise on UTF-8) via `spaze/phpstan-disallowed-calls`; included by `strict.neon`, also includable on its own; a verified-safe site is re-allowed per entry with `allowIn`; carries the public-facing documentation, the actual ban list lives in `phpstan/disallowed-function-calls.neon` (below) |
| `phpstan/disallowed-function-calls.neon` | `includes:`d by `phpstan/disallowed-calls.neon` AND by `/phpstan.neon` | the `disallowedFunctionCalls` entries (re-derive the count rather than trusting a number here: `grep -c "function:" phpstan/disallowed-function-calls.neon`) as a plain parameters-only fragment with no relative `includes:` of its own — one source both a consumer's vendor-nested install and this repository's own root-level self-analysis can include unchanged, rather than either restating the list |
| `rector/base.php` | importable | applies the shared rule sets/skips to a `RectorConfig`; 2nd arg is the target PHP floor (`80300`–`80600`, or null to keep the caller's) and derives the matching `UP_TO_PHP_8x` set. It deliberately lists neither `SetList::EARLY_RETURN` nor `SetList::INSTANCEOF`, which Rector deprecates, and the `rector/rector` floor is the first release where both sets are empty (re-derive: `grep -c 'Rector::class' .build/vendor/rector/rector/config/set/early-return.php .build/vendor/rector/rector/config/set/instanceof.php` prints 0 for both there) and every mapped `UP_TO_PHP_8x` set exists (re-derive: `grep -c 'UP_TO_PHP_86' .build/vendor/rector/rector/src/Set/ValueObject/LevelSetList.php` prints a non-zero count for the newest mapped set) |
| `deptrac/layers.yaml` | importable (`imports:`) | the canonical layered-architecture ruleset (Deptrac); layers matched by namespace segment via a `directory` collector (`.*/Repository/.*`), which matches only analysed `src` classes so a referenced vendor class like `Illuminate\Support\…` falls to uncovered naturally (a `classNameRegex` cannot, because Deptrac has no path for a referenced class to exclude it); ports across repos without renaming; STRICT and acyclic since 3.0.0 (#191): one total order `Support < Enum < Model, Configuration < Contract < Repository, Adapter, Service < Facade < Module`, a layer depends only on layers below it, because Deptrac unites imported rulesets so the shared one must be the strictest common denominator — a module widens it locally or baselines existing edges, never the reverse; proven pair by pair by `tests/CheckDeptracLayersTest.php`; pulled in by `require` (`deptrac/deptrac ^4.2`, 8.2+) |
| `templates/*` | copy-and-adapt | `phpunit.xml.dist`, `infection.json5`, `phplint.yml`, `editorconfig`, `gitattributes`, `jscpd.json` (PHP + JS/TS formats), `deptrac.dist.yaml` (`imports` the shared layers.yaml + declares `paths`), `ArchitectureTest.php` (the phpat rule class for the opt-in preset, `Abstract*` naming + final leaves. It was restored from #45's removal, the deprecated `shouldBeFinal()` replaced by `should()->beFinal()`. Its former commented sub-layer-boundary example was dropped by #191, since that boundary is a Deptrac overlay layer), `testing-policy.vN.md` (the versioned testing policy text that a consumer's `AGENTS.md` carries between `<!-- testing-policy:begin vN -->` and `<!-- testing-policy:end -->`, verified by `check-agents-md.php`. Every released version stays so a consumer on an older one still passes), and the folder `webtrees-module/` (the release flow of the ZIP-shipped webtrees modules. It mirrors the layout of a module: `Makefile`, `Make/*.mk`, `Make/helper/` and `tests/Release/`, all byte-identical in every module except the identity lines of the PHP files, plus `module.mk.example`, the parameter file `Make/module.mk` that holds every value of one module. `bin/sync-webtrees-module.php` copies the files into a module, nothing runs it and no lockstep gate compares a module with the template, see the README section *Release flow templates*) |
| `/phpunit.xml.dist` | root dev config, `export-ignore`d | this repository's OWN PHPUnit run (`composer ci:test:phpunit`), not a consumer-facing template. It diverges from `templates/phpunit.xml.dist` as listed here, re-derive rather than trust this row (`diff templates/phpunit.xml.dist phpunit.xml.dist`): (1) its `bootstrap`/`xsi:noNamespaceSchemaLocation` point at `.build/vendor` because this repo's own `composer.json` overrides `config.vendor-dir` to `.build/vendor` (and `bin-dir` to `.build/bin`); (2) `<source><include>` covers `tests/Support`, `tests/GateTestCase.php` and `bin/support/merge-config-layer.php` instead of `src`, because this repo ships no `src/` of its own, only test infrastructure and one shared PHP helper worth coverage-checking, with a matching `<source><exclude>` dropping `tests/Support`'s own `*Test.php` files, which need no `#[CoversClass]` of their own; (3) the testsuite `<exclude>` names `tests/consumer` (its own fixture project, not `tests/Architecture`, which this repo has no equivalent of, because nothing here defines PHPStan rule classes to exclude from a PHPUnit run); (4) it sets `requireCoverageMetadata` and `beStrictAboutCoverageMetadata`, which the template does not carry and the consumer gate does not require. This repo's CI coverage legs exist to make the second one evaluate, so dropping them here would also retire those legs. Running the shipped consumer-template gate against this repo's own root config therefore correctly reports a `<source><include>` violation (it expects `src`). This row explains why that divergence is intentional, not a defect to "fix" |
| `/phpstan.neon` | root dev config, `export-ignore`d | this repository's OWN PHPStan run (`composer ci:test:php:analyse`) over the PHP files under `bin/` and `tests/` (`tests/consumer` excluded — its own fixture project, covered by the "Consumer smoke" CI steps instead), level 6 plus `phpstan/disallowed-function-calls.neon`'s case-folding bans (see that row — not a restated copy); cannot `includes: - phpstan/disallowed-calls.neon` the way a consumer does, see the file's own comment for why. Its own include of the ban list is proven live by `tests/CheckPhpAnalyseTest.php` (run by `composer ci:test:phpunit`; migrated off `tests/check-php-analyse-cases.sh`, #71) — a link `CheckDisallowedCallsTest` cannot cover, since that one only ever runs through `tests/consumer`'s installed copy |
| `/.php-cs-fixer.dist.php` | root dev config, `export-ignore`d | this repository's OWN CGL run (`composer ci:test:php:cgl`, GH-83) over `bin/`, `php-cs-fixer/` and `tests/` (`tests/consumer` excluded). A single Finder with three `in()` roots and one slashless `exclude('consumer')` would prune ANY directory named `consumer` under any of the three roots (Symfony Finder matches a slashless exclude name against the bare basename regardless of which `in()` root it came from), so `tests/` gets its own dedicated Finder appended into the main one — but a bare `exclude('consumer')` on even that scoped Finder still matches any nested `consumer`-named directory under `tests/`, not only the top-level fixture, so it uses an anchored `notPath('#^consumer(/|$)#')` instead (matched against the path relative to `tests/`). Requires `php-cs-fixer/base.php` directly rather than through the vendor-nested path a consumer uses, same constraint as `/phpstan.neon`'s own row above. Before this gate existed, this package's own first-party PHP was style-checked only incidentally, by the "Consumer smoke" step running against the INSTALLED `tests/consumer` fixture, which never sees `bin/` or `tests/` itself. Proven live by `tests/CheckPhpCsFixerTest.php` (run by `composer ci:test:phpunit`; migrated off `tests/check-php-cs-fixer-cases.sh`, #71), which drives the real Finder (no explicit path override) against throwaway probes under `bin/consumer/`, `tests/Support/consumer/` and `tests/consumer/` to prove the scoping itself, alongside a CONTROL/POSITIVE pair mirroring `tests/CheckPhpAnalyseTest.php` |
| `biome/base.json`, `tsconfig/base.json` | importable (`extends`) | the JS/TS repos |
| `bin/check-consumer-config.php` | executable (composer `bin`) | the template lockstep gate's thin orchestrator (#48; split once the file crossed 1000 lines) — defines `MAX_JSONC_BYTES`/`MAX_TEXT_BYTES`, resolves `$repoRoot`/`$packageRoot`, `require_once`s the shared support files and every `bin/consumer-checks/check-*.php` below, calls each `checkXxx($violations, …)` in turn, then prints the final report. Asserts each consumer copy's stable region (strict phpunit flags, jscpd/phplint/editorconfig invariants, the jscpd install a `.jscpd.json` requires, the `deptrac.yaml` shared import, uniform `src`/`tests`), ignores per-repo paths; also covers `biome.json`/`biome.jsonc`/`tsconfig.json` on the narrower extends-stub contract (and rejects a `jsconfig.json`, GH-200), keyed on the consumer declaring the npm dependency (the `"//"` guard, an unopenable Biome/TypeScript config, one past the size cap and a broken `package.json` probe do not wait for adoption — the probe itself runs only where a `biome.json`, `biome.jsonc` or `tsconfig.json` exists), parsed as JSONC |
| `bin/consumer-checks/helpers.php` | `require`d by `bin/check-consumer-config.php` alone, before any sibling `check-*.php` below is required or called — none of those `check-*.php` files require it themselves, they just call its functions as ordinary already-declared globals (PHP functions are global regardless of which file declared them, so no scope-inheritance trick is needed) | shared helpers scoped to this gate rather than `bin/support/`, which holds primitives shared with OTHER scripts: `fail()`, `tooLargeDetail()`, `stripBom()`, `yamlBlock()` (shared by `.phplint.yml` and `deptrac.yaml`), `readBounded()` (wraps `readCapped()` from `bin/support/read-quietly.php`, self-reporting an oversize read — the differently-shaped sibling that row's own note cross-references), `readJsonManifest()` (reads package.json and composer.json as strict JSON through `readBounded()`, shared by the jscpd install check and the biome/tsconfig adoption probe); NOT a `bin` entry point |
| `bin/consumer-checks/check-phpunit-xml.php` | `require`d by `bin/check-consumer-config.php` | `checkPhpunitXml($violations, $repoRoot)` — the REQUIRED phpunit.xml contract: the strict-flag set (`$requiredRootFlags`) plus the uniform `src`/`tests` layout; NOT a `bin` entry point |
| `bin/consumer-checks/check-jscpd-json.php` | `require`d by `bin/check-consumer-config.php` | `checkJscpdJson($violations, $repoRoot)` — the optional `.jscpd.json` contract: the zero-tolerance thresholds and the `$extensionSpellings` deny-list; NOT a `bin` entry point |
| `bin/consumer-checks/check-jscpd-install.php` | `require`d by `bin/check-consumer-config.php` | `checkJscpdInstall($violations, $repoRoot)` — the jscpd install contract a `.jscpd.json` brings with it (GH-219): jscpd pinned to one exact SemVer version in package.json's `devDependencies`, a `package-lock.json` present (by name, as the shared `cpd.yml` workflow in `magicsunday/.github` requires it), no `npm`/`npx` from any Composer event (`$composerEvents`, following `@script` references, `@composer` commands that name a script and arguments appended to a reference, but not a plain `composer` command or `scripts-aliases`, and a chain deeper than a fixed limit is reported instead of followed), no Composer script running jscpd through `npx` or with `jscpd@` in the command, and every Composer command segment whose first word is `jscpd` or a path ending in `/jscpd` carrying exactly the documented command line (GH-223: the program `node_modules/.bin/jscpd`, `--config .jscpd.json`, `--skip-comments`, `--no-tips`, `--fail-on-empty`, in any order, none given twice, no scan path and no other flag, one report per script with an `npx` or `jscpd@` finding first; command segments found by one pass over quotes, escapes and comments, see the README for what it does not see; a script that runs no jscpd owes nothing). Keyed on `.jscpd.json` being present, not on an adoption marker — see the *keys on ADOPTION* convention below for why that is the exception; NOT a `bin` entry point |
| `bin/consumer-checks/check-phplint-yml.php` | `require`d by `bin/check-consumer-config.php` | `checkPhplintYml($violations, $repoRoot)` — the optional `.phplint.yml` contract: the `extensions:` block must list `- php`; NOT a `bin` entry point |
| `bin/consumer-checks/check-agents-md.php` | `require`d by `bin/check-consumer-config.php` | `checkAgentsMd($violations, $repoRoot, $packageRoot)`, the optional `AGENTS.md` contract. An existing file carries the testing policy block exactly once, between versioned markers, with the text of the template of that version. Text outside the markers is free. A marker is a whole line of its own, a line inside a fenced code block included. No report line carries text read from the file. NOT a `bin` entry point |
| `bin/consumer-checks/check-editorconfig.php` | `require`d by `bin/check-consumer-config.php` | `checkEditorconfig($violations, $repoRoot)` — the optional `.editorconfig` contract: the 4-space house indent plus the Makefile tab override; NOT a `bin` entry point |
| `bin/consumer-checks/check-deptrac-yaml.php` | `require`d by `bin/check-consumer-config.php` | `checkDeptracYaml($violations, $repoRoot)` — the optional `deptrac.yaml` contract: the shared layer ruleset must be imported; NOT a `bin` entry point |
| `bin/consumer-checks/check-biome-tsconfig.php` | `require`d by `bin/check-consumer-config.php` | `checkBiomeTsconfig($violations, $repoRoot, $packageRoot)` — by far the largest split (re-derive the current size rather than trusting a number here: `wc -l bin/consumer-checks/check-biome-tsconfig.php`; the biome.json/tsconfig.json contract was already past 1000 lines as one section before the split), covering the optional `biome.json`/`biome.jsonc`/`tsconfig.json` `extends`-stub contract: the JSONC decode pipeline (`$stripJsonc`, `$loadJsonc`), the `extends`-chain resolution (GH-36: `$resolveExtendsLayers`, `$foldExtendsChain`), the adoption gate (`$npmDependencyDeclared`), and the per-rule/per-flag walk (`$sharedBiomeRules`, `$pinnedFlags`, and `$pinnedOffFlags` for the `allow*` options the base sets to `false`), plus the rejection of a `jsconfig.json` once adopted (GH-200 — `tsc` type-checks through it exactly as through `tsconfig.json`, and it counts as a JS/TS config for the adoption probe). These closures stay LOCAL to this one file — unlike `helpers.php`'s functions, nothing outside this file calls them; NOT a `bin` entry point |
| `bin/check-phpat-subjects.php` | executable (composer `bin`) | the phpat subject-liveness guard (#184, restored from `da192b4^` after #45 removed it) — for a repository adopting the opt-in `phpstan/phpat.neon` preset only, wired as its `ci:test:php:phpat-subjects` script (`["check-phpat-subjects.php ."]`), rolled out script-first like `ci:test:php:templates`. Parses the consumer's `ArchitectureTest`, evaluates each rule subject as a selector EXPRESSION to the set of `src/` classes it selects, and asserts that set is non-empty (a trait-only namespace subject, the manifested vacuous-rule bug, reds); since GH-190 that covers `inNamespace`/`classname`/`implements`/`extends` (each also as a regex), `isInterface`/`isAbstract`/`isEnum`/`isTrait`/`all`, composed with `AllOf`/`AnyOf`/`NoneOf`/`Not`, over literals, `self::NAMESPACE_ROOT` and `Foo::class` resolved through the test file's imports, each replicating phpat's own `matches()` as measured against phpat in `tests/consumer` (`implements`/`extends` transitive through `src/`, `Not` the complement over every non-trait class), with every argument of a variadic `->classes(a, b)` checked on its own; recognises both of phpat's rule-discovery paths, the `#[TestRule]` attribute under any import alias/casing and a public `test*`-named method (GH-58); a bare top-level `isAbstract()` subject and `->excluding(…)` are not liveness-checked (conditional guards); any other selector or argument shape fails closed; static (never runs PHPStan), fails closed, reads through `readCapped()` and reports through `safeReportValue()`. Reads subjects only, so it does not depend on phpat's builder API (`should()->beFinal()` vs. the deprecated `shouldBeFinal()`) |
| `bin/check-stale-advisory-ignores.php` | executable (composer `bin`) | the stale advisory ignore check, for a repository that ignores advisories by id under `config.policy.advisories.ignore-id`. Takes `<composer.json> <audit.json>`, the second being the output of `composer audit --format=json`, and fails with the ids of every ignored entry that is missing from the `ignored-advisories` of the report (exit 1), or with exit 2 for an unreadable or invalid file or a wrong call. Requires `bin/support/safe-report-value.php` and scrubs every id it prints, because the ids come from the repository. An `ignore-id` entry in the object form is refused with exit 2. Its test is `tests/CheckStaleAdvisoryIgnoresTest.php` |
| `bin/check-deptrac-cycles.php` | executable (composer `bin`) | the layer-cycle gate (GH-192) — `check-deptrac-cycles.php <dot-file>` reads the layer graph `deptrac analyse --formatter=graphviz-dot --output=<dot-file>` writes (Deptrac 4.7.x, phpdocumentor/graphviz syntax: quoted IDs, multi-line attribute lists, `subgraph "cluster_<group>"` blocks when `formatters.graphviz.groups` is set, a violating edge only styled `color="red"`) and reports every strongly connected component of more than one layer (iterative Tarjan; self-loops ignored; every edge counted, violating or not — the Acyclic Dependencies Principle is about the ACTUAL dependencies, and Deptrac itself only detects cycles among the ruleset's transitive `+Layer` references). Exit 1 on a cycle, 2 on no/extra argument, a missing/unreadable/oversize file (`MAX_DOT_BYTES`, via `readCapped()`), anything outside the formatter's DOT subset (fails closed: comments, HTML strings, ports, undirected graphs, subgraph nesting past `MAX_SUBGRAPH_DEPTH`) and a graph with no node at all (vacuous). Layer names reach the report through `safeReportValue()`. Blind spot, documented in the README: `formatters.graphviz.hidden_layers` drops a layer and its edges from the dot file, so only overlay layers (every member also in a visible layer) may be hidden, see the README's *Module-specific boundaries in Deptrac*. Rolled out script-first as the tail of a consumer's `ci:test:php:deptrac` script, next to `deptrac debug:unassigned` (exits 2 while an analysed token is in no layer, 0 otherwise — verified against 4.7.2); see the README's *Layer-cycle gate* section |
| `bin/sync-webtrees-module.php` | maintenance tool, run by hand as `php bin/sync-webtrees-module.php [--check] <module-directory>` (GH-344), not a gate and not a composer `bin` entry | copies every file of `templates/webtrees-module/` to the same path in the module, except `module.mk.example`. The module keeps its values in `Make/module.mk`, which the script reads for `MODULE_NAME`, `MODULE_NS`, `SCOPE_NS`, `WEBTREES_CONSTRAINT`, `CHART_LIB_MARKER` and `SHARED_VIEWS` and never writes. The copy is byte for byte except the identity lines of the PHP files (`webtrees-<name>` and `Webtrees\ModuleName\`), which it renders from `MODULE_NAME` and `MODULE_NS`. Make never reads `MODULE_NS`, so the script is the only reader that checks it. A file is written (through a temporary file and a rename) only when its content differs, so a second run changes nothing, and nothing is deleted. It refuses before it writes a module without the parameter file, with a missing or empty required parameter or with an identity parameter of the wrong shape (exit 2). `--check` writes nothing and exits 1 when a file differs. It reads local files only. Update procedure: change the template, run the script per module, review the diff, one pull request per module |
| `tests/SyncWebtreesModuleTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | fixture-driven cases for `bin/sync-webtrees-module.php`, extending `GateTestCase` for its fixture directory: the copy, the byte-identity of the files that are not PHP, the rendered identity lines, the unchanged second run (by the inode of a file), the replaced file, the refusals (no parameter file, each parameter missing, empty and malformed) and `--check`. It also holds the check that the shared template files carry no literal of a module, no namespace prefix, no webtrees constraint and no chart library marker (`theSharedTemplateFilesHoldNoModuleLiteral`), the search the shared files have to survive |
| `bin/support/read-module-parameters.php` | `require_once`d by `bin/sync-webtrees-module.php` | `readModuleParameters()`, the reader of `Make/module.mk`. Its header holds the grammar that make, this reader and `ModuleParameters.php` of the release tests share. The last `=`, `:=` or `::=` of a name wins, `?=` sets a name only when no line before it did, spaces before the name and a carriage return at the line end are ignored, every other line is ignored and a value carries no comment. `tests/ModuleParameterGrammarTest.php` runs one set of fixtures through this reader, the template reader and real make |
| `tests/ModuleParameterGrammarTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | extends `GateTestCase` for its fixture directory. Each case is a `Make/module.mk` with the values it must yield. The cases cover doubled assignments, a later `?=`, a lone `?=`, indentation, comment lines and carriage returns. Each case runs through `readModuleParameters()`, through the copy of `ModuleParameters.php` from the template in a subprocess and through `make`, so a reader that drifts from make turns a case red |
| `bin/check-js-config.mjs` | executable (npm `bin`, `check-js-config`) | the node-only front end for the SAME `biome.json`/`biome.jsonc`/`tsconfig.json` contract `bin/consumer-checks/check-biome-tsconfig.php` covers — for a repository with no `composer.json` at all (#32). Not a reimplementation kept in step by hand: every biome/tsconfig case in the `tests/CheckConsumerConfig*Test.php` classes also runs this gate against the identical fixture directory and requires the identical verdict (the `assertBoth*()` helpers of their shared base, `tests/Support/AbstractConsumerConfigTestCase.php`), so the two contracts cannot silently drift apart |
| `bin/support/bounded-reader.mjs` | `import`ed by `bin/check-js-config.mjs` and `bin/support/jsonc.mjs` (`grep -rln "from '\./support/bounded-reader.mjs'\|from '\./bounded-reader.mjs'" bin`) | `tooLargeDetail()`, `isFile()`, `isDirectory()`, `readBoundedBytes()` — extracted out of `bin/check-js-config.mjs` (#74) once that file crossed 1000 lines. Self-reporting stays with the caller: `readBounded()` (which calls `fail()`/`violations`) was deliberately NOT moved here, mirroring `bin/consumer-checks/helpers.php`'s own `readBounded()` function staying out of `bin/support/read-quietly.php` for the same reason (see that row's own note); NOT a `bin` entry point, so it needs no `"bin"` row in package.json but must stay inside the npm tarball |
| `bin/support/jsonc.mjs` | `import`ed by `bin/check-js-config.mjs` (`grep -rln "from '\./support/jsonc.mjs'" bin`) | the byte-level JSONC-to-JSON decode pipeline mirroring PHP's `json_decode()` (BOM strip, comment/trailing-comma strip, depth cap, strict UTF-8, lone-surrogate rejection) — extracted out of `bin/check-js-config.mjs` (#74) once that file crossed 1000 lines. Exports only `stripBomBytes()`, `decodeJsonLikePhp()` and `loadJsonc(path, maxBytes)` — the three call sites `bin/check-js-config.mjs` uses directly; the rest of the pipeline stays module-private, called only internally. `bin/consumer-checks/check-biome-tsconfig.php` carries the equivalent logic inline (`$stripJsonc`, `$loadJsonc`, …) rather than in its own `bin/support/*.php` file, so there is no PHP-side counterpart to cross-reference the way `merge-config-layer.php`/`.mjs` do; NOT a `bin` entry point, so it needs no `"bin"` row in package.json but must stay inside the npm tarball |
| `bin/support/safe-report-value.php`, `bin/support/safe-report-value.mjs` | `require`d / `import`ed by the gates that echo a value read out of a repository file (`grep -rln "^require_once .*safe-report-value" bin tests` for the PHP requirers — anchored on the statement, since the bare path also matches files that only mention it — and `grep -rl "from '\./support/safe-report-value.mjs'" bin` for the one node requirer, `bin/check-js-config.mjs`) | scrubs C0/DEL and breaks the legacy `##[` workflow-command prefix on any such value, and caps it at 64 bytes — the `bin/` gates run in the consumer's CI over pull-request content and this repository's own gate over its own, and the runner scans both STDERR and STDOUT for workflow commands; NOT a `bin` entry point, so it needs no `"bin"` row in composer.json/package.json but must stay inside the dist archive/npm tarball. The PHP file additionally exports `scrubReportControlBytes()`, the uncapped control-byte-strip-plus-`##[`-break core `safeReportValue()` itself wraps with its 64-byte cap — also called directly by `scrubbedForDiagnostic()` in `tests/Support/ScrubbedDiagnostics.php` (used by `tests/GateTestCase.php` and `tests/Support/AbstractConsumerPhpstanGateTestCase.php`, so inherited by every suite extending either, the `tests/CheckJsConfigs*Test.php` suites included), which layers a further `::`-breaking step on top for its own uncapped developer-diagnostic messages. This is a PHP/JS asymmetry: the `.mjs` sibling was not split the same way and still only exposes the combined, capped `safeReportValue()` |
| `bin/support/merge-config-layer.php`, `bin/support/merge-config-layer.mjs` | `require`d / `import`ed by the gates that fold an `extends` chain into an effective config (GH-36); `grep -rln "^require_once .*merge-config-layer" bin` for the one PHP requirer (`bin/check-consumer-config.php`), `grep -rl "from '\./support/merge-config-layer.mjs'" bin` for the one node requirer (`bin/check-js-config.mjs`); extracted out of both gates (GH-116) so a test can decode a base + overlay pair and assert on the merged structure directly, rather than only through the gates' accept/reject CLI interface — see `tests/MergeConfigLayerTest.php` and `tests/merge-config-layer.test.mjs` | `mergeConfigLayer()` deep-merges two decoded JSON/JSONC documents the way a real tool folds an `extends` chain (nested objects merge key-by-key, `overrides` arrays concatenate, everything else replaces outright) — see the function's own docblock for the Biome 2.5.5 measurements behind that split and the residual PHP/JS asymmetries it documents (re-derive the count rather than trusting a number here: `grep -c "residual asymmetry" bin/support/merge-config-layer.php`); the `.mjs` copy also exports `isArrayLike()`, the PHP `is_array()`-equivalent shape check `bin/check-js-config.mjs` needs elsewhere too; NOT a `bin` entry point, so it needs no `"bin"` row in composer.json/package.json but must stay inside the dist archive/npm tarball |
| `bin/support/read-quietly.php` | `require`d by every PHP gate that reads a repository file whose size a pull request can influence (`grep -rln "^require_once .*read-quietly" bin tests`: `bin/check-consumer-config.php`, `bin/check-deptrac-cycles.php`, `bin/check-phpat-subjects.php`, `tests/lint-json.php`, `tests/check-version-lockstep.php`, `tests/check-gitattributes-lockstep.php`, `tests/check-release-tag-lockstep.php`, `tests/check-consumer-suggest-lockstep.php`) — extracted at the same three-copy duplication threshold `safe-report-value.php` above was | `readQuietly(string $path, int $maxBytes): string\|false` suppresses PHP's own unsuppressed E_WARNING on an unreadable file via a scoped `set_error_handler`, capping the read at `$maxBytes` so an oversize file cannot exhaust memory before the gate gets to report it; `readCapped(string $path, int $maxBytes): string\|false\|null` wraps it with the true/false/null "content, unreadable, or too large" split every caller's own oversize message needs — not named `readBounded()`, which is `bin/consumer-checks/helpers.php`'s own pre-existing, differently-shaped self-reporting function; NOT a `bin` entry point, so it needs no `"bin"` row in composer.json but must stay inside the dist archive |
| `bin/support/read-capped-json.php` | `require`d by every PHP gate/support file that needs a JSON file's decoded top-level object and nothing else — no per-key extraction (`grep -rln "^require_once .*read-capped-json" bin tests`: `tests/check-version-lockstep.php`, `tests/check-release-tag-lockstep.php`, `tests/check-consumer-suggest-lockstep.php`) — extracted out of `read-package-json-version.php`'s own read-decode-validate prefix once `tests/check-consumer-suggest-lockstep.php` (#57) needed the identical three steps a second time, for a `suggest`/`require-dev` section rather than a single `version` string; depends on `readCapped()` from `read-quietly.php` above, which a caller `require_once`s itself, in the same order | `readCappedJsonObject(string $path, int $maxBytes): array<string, mixed>` reads `$path` and returns its decoded JSON object, or `exit(2)`s with one of three diagnoses (oversize, unreadable, not valid JSON) a caller cannot usefully recover from itself; NOT a `bin` entry point |
| `bin/support/read-package-json-version.php` | `require`d by every PHP gate that needs package.json's `version` and nothing else from it (`grep -rln "^require_once .*read-package-json-version" tests`: `tests/check-version-lockstep.php`, `tests/check-release-tag-lockstep.php`) — extracted out of `tests/check-version-lockstep.php` once GH-42 needed the identical read-parse-validate sequence a second time; its own read-decode-validate prefix now delegates to `readCappedJsonObject()` from `read-capped-json.php` above (#57), so a caller needs both that file and `read-quietly.php` `require_once`d, in that order | `readPackageJsonVersion(string $root, int $maxBytes): string` reads `$root/package.json` and returns its `version`, or `exit(2)`s with one of four distinct diagnoses (oversize, unreadable, not valid JSON, no string `version`) a caller cannot usefully recover from itself; NOT a `bin` entry point |
| `bin/support/version-tag-shape.php` | `require`d by every PHP gate that decides whether a token could name a `git tag` this package cuts (`grep -rln "^require_once .*version-tag-shape" tests`: `tests/check-version-lockstep.php`, `tests/check-release-tag-lockstep.php`) — extracted out of `tests/check-version-lockstep.php`'s own README-pin shape check once GH-42 needed the identical check against package.json's `version` itself, before it becomes part of a `refs/tags/<version>` argument handed to `git` | `isVersionTagShaped(string $token): bool`; NOT a `bin` entry point |
| `tests/GateTestCase.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | abstract base class (`MagicSunday\CodingStandard\Test\GateTestCase`) for suites migrated off `tests/harness.sh` (#71) — the `assertGateAccepts`/`assertGateRejects`/`assertGateUsageError`/`assertGateReportIsInert`/`assertGateReportsOnce`/`assertGateReportOmits` decisions (`assertGateReportIsInert()` takes an appended, defaulted expected exit code — the drift verdict, 1, unless a caller declares otherwise — ported from `harness_report_is_inert`'s 5th argument for a gate whose forge-prone value is refused at exit 2) plus `fixture()` and `root()` (this repository's own checkout root), ported from `harness.sh`'s `harness_decide_*` functions; consumed by its own meta-suite `tests/GateTestCaseTest.php` (`grep -c '#\[Test\]' tests/GateTestCaseTest.php`) today, `tests/CheckVersionLockstepTest.php` (#80), the `tests/CheckConsumerConfig*Test.php` classes (#78, via `tests/Support/AbstractConsumerConfigTestCase.php` since GH-52), `tests/CheckJsConfigsManifestTest.php` and `tests/Support/AbstractJsConfigsTestCase.php` (#79, split into four suites by #75), `tests/CheckReleaseTagLockstepTest.php` (#71), the `tests/CheckPhpatSubjects*Test.php` classes (#184, via `tests/Support/AbstractPhpatSubjectsTestCase.php`), and the base for every remaining suite in #82 that runs one of this package's OWN gate scripts with the accept/reject/usage-error exit-code contract (see that issue for current migration status; #81 is the one exception — see the `tests/CheckDisallowedCallsTest.php` row below). Deliberately exempt from the `Abstract*` naming rule (see the class's own docblock): it plays the same role as PHPUnit's own `TestCase`, itself abstract and unprefixed — every future suite extends it the same way it extends `TestCase`. Also gets `scrubbedForDiagnostic()` through the `ScrubbedDiagnostics` trait (its own row below) rather than declaring it, and every concrete subclass (the `tests/CheckJsConfigs*Test.php` suites and `tests/CheckJsConfigsManifestTest.php`'s own `assertManifestRejects()`/`assertManifestReportsValue()` included) reuses it rather than growing its own copy: `assertGateReportIsInert()`, `assertReportCarries()` and `runAndAssertVerdict()` (the shared precondition every `assertGate*()` decision calls first) fail via a manual condition + `self::fail()` rather than PHPUnit's own string-containment/regex assertions, because `$result->output` is exactly the value a poisoned fixture (e.g. a `##[error]forged` devDependency name) can carry, and PHPUnit's own `Constraint::fail()`/`failureDescription()` mechanism unconditionally re-embeds the full, raw haystack into a failed assertion's own message — a real failure there would forge, in PHPUnit's own failure output, the very CI workflow-command annotation these checks exist to prove is prevented. The trait's other message helpers compose `scrubbedForDiagnostic()` into `self::fail()`-ready messages and are among the most heavily reused members of the suite (`grep -rc '::diagnosticMessage(' tests/*.php tests/Support/*.php` re-derives the current call count rather than trusting a number frozen here): `diagnosticMessage(label, output)` always composes `label . "\n" . scrubbedForDiagnostic(output)`; `messageOrDefault(message, default, output)` returns `message` verbatim with no scrub applied when non-empty, otherwise falls back to `diagnosticMessage(default, output)`; `messageWithOutput(message, default, output)` picks `message` when non-empty else `default` the same way, but — unlike `messageOrDefault()` — always appends the scrubbed `output` regardless, by delegating to `diagnosticMessage(message !== '' ? message : default, output)`. Also exposes `protected static assertThrows(callable $invoke, string $exceptionClass, string $rejectedMessage): Throwable`, collapsing the repeated `try { $invoke(); } catch (...) { $thrown = $exception; } self::assertNotNull($thrown, ...)` shape used across the suite (`grep -rn "self::assert[T]hrows(" tests/` re-derives the current call sites rather than trusting a number frozen here) into one call; it rethrows a caught exception that is not an instance of `$exceptionClass` uncaught rather than swallowing a wrong exception type as "not thrown" |
| `tests/Support/GateResult.php`, `tests/Support/GateProcess.php`, `tests/Support/FixtureDirectory.php` | `require-dev`-only PHPUnit infrastructure, not `bin` entry points | the collaborators `GateTestCase` composes (namespace `MagicSunday\CodingStandard\Test\Support`) — `GateProcess::run()` invokes a gate as a real subprocess (array argv, combined stdout+stderr in best-effort arrival order, an optional working-directory override) and returns a `GateResult` (`output`, `exitCode`, `isDegraded()`); `GateProcess::runRaw()` is the generalised body `run()` itself delegates to, for a caller whose invocation does not fit `run()`'s fixed `<command...> <fixtureDir>` argv shape (no fixture-directory argument appended, plus an optional `$env` merged onto the inherited environment and an optional `$timeout`) — its own real second consumer, besides `run()`, is `tests/Support/AbstractJsConfigsTestCase.php`'s `runCommand()`, for the arbitrary git/npm/tar/biome/tsc/jscpd invocations of the suites extending it, and `tests/CheckJsConfigsManifestTest.php`'s `ROOT`-environment-variable invocation of `manifest_check()`; `FixtureDirectory` is the per-test throwaway fixture root (`path()`, `writeJson()`, `cleanup()`); not consumed by any gate/`bin` script directly — used via `GateTestCase` composition and, since GH-139, via `AbstractConsumerPhpstanGateTestCase::runPhpstan()` (its `run()`'s optional working-directory argument is what that method needs) — and each also has its own dedicated unit-test suite (`GateResultTest.php`, `GateProcessTest.php`, `FixtureDirectoryTest.php`, all extending `PHPUnit\Framework\TestCase` directly, not `GateTestCase`) |
| `tests/Support/AbstractConsumerPhpstanGateTestCase.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | shared base (GH-139) for a self-test that proves a shared PHPStan config fires by running the real, installed `tests/consumer` `phpstan` binary against a fixture — extracted out of `CheckDisallowedCallsTest.php` once `CheckCheckedExceptionsTest.php` needed the identical shape (`root()`/`consumer()`/`phpstanBinary()`/`runPhpstan(string $config, string $fixturePath)`/the self-skip `setUp()`/`assertResultIsNotDegraded()`). Not `GateTestCase`: that class's accept/reject/usage-error exit-code contract is for this package's OWN `bin/check-*.php` gate scripts, not a third-party binary's PHPStan findings — both consumers extend this class directly, not `TestCase`. What the two lineages DO share is the failure-message hygiene, through the `ScrubbedDiagnostics` trait: a PHPStan report is built from fixture content, so both consumers assert on it via `assertOutputContains()`/`assertOutputDoesNotContain()` and build any message that carries the report with `diagnosticMessage()`, never a raw `$result->output` (GH-160) |
| `tests/Support/ScrubbedDiagnostics.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | the failure-message half of a gate suite's PR-content hygiene, shared by the two test-case lineages that assert on a subprocess report — `GateTestCase` and `AbstractConsumerPhpstanGateTestCase` (`grep -rn "^    use ScrubbedDiagnostics;" tests/` re-derives the users). Holds the message helpers `scrubbedForDiagnostic()`/`diagnosticMessage()`/`messageOrDefault()`/`messageWithOutput()` and the two containment assertions `assertOutputContains()`/`assertOutputDoesNotContain()`, each a manual `str_contains()` + `self::fail()` because PHPUnit's own string-containment constraints re-embed the whole raw haystack into the exception message. Requires `bin/support/safe-report-value.php` itself. Covered through `#[CoversTrait]` on `tests/GateTestCaseTest.php`, which is where the failure-message behaviour of both assertions is proven with a poisoned report |
| `tests/CheckDisallowedCallsTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | migrated off `tests/check-disallowed-calls-cases.sh` (#81); since GH-139 extends `AbstractConsumerPhpstanGateTestCase` (previously `TestCase` directly) — see that row for the shared self-skip/`runPhpstan()` shape now common to both consumers. It verifies `phpstan/disallowed-function-calls.neon`'s own behaviour through the real `phpstan` binary, not one of this package's own `bin/check-*.php` gate scripts, so `GateTestCase`'s accept/reject exit-code contract does not apply. `composer ci:test:disallowed-calls`'s description has the CI-step ordering this self-skip depends on |
| `tests/CheckCheckedExceptionsTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | same shape as `CheckDisallowedCallsTest.php` above (both extend `AbstractConsumerPhpstanGateTestCase`; same later-positioned `composer ci:test:checked-exceptions` CI step): proves `phpstan/base.neon`'s checked-exceptions config (GH-139, promoted from `strict.neon` by GH-144) fires on an undocumented throws annotation in `tests/consumer/checked-exceptions/CheckedExceptionsFixture.php`, stays quiet on the correctly documented sibling method, stays quiet on a plain unchecked programmer-error exception (`uncheckedProgrammerError()`, outside `checkedExceptionRegexes` entirely), separately stays quiet on a checked-namespace exception exempted only by `LogicException` inheritance (`uncheckedByInheritanceOnly()`, `uncheckedExceptionClasses`), and reports a stale throws annotation both unconditionally on a `final` class (`staleThrows()`) and, via the second fixture `CheckedExceptionsOverrideFixture.php`, only through `checkTooWideThrowTypesInProtectedAndPublicMethods` on a non-final method's override (`overriddenStaleThrows()`) — through base.neon as installed, not a hand-rebuilt config, plus one additional test proving the strict tier (which includes base.neon) still inherits the check. Matches on message text (`--error-format=raw` carries no diagnostic identifiers), not on `missingType.checkedException`/`throws.unusedType` directly |
| `tests/CheckPhpatPresetTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | same shape as `CheckCheckedExceptionsTest.php` above (extends `AbstractConsumerPhpstanGateTestCase`; later-positioned `composer ci:test:phpat-preset` CI step, in both the `build` and `prefer-lowest` jobs): proves `phpstan/phpat.neon` (GH-183) through `tests/consumer/phpstan-phpat.neon` — the rule class `tests/consumer/phpat/PhpatFixtureRules.php` (autoloaded via the fixture's `autoload-dev`, as a real consumer's rule class is) reports the non-final `Leaf\OpenLeaf` under its rule name (the `show_rule_names` prefix), stays quiet on `Leaf\FinalLeaf` and reports nothing else under `phpat/`; and, through `tests/consumer/phpstan-phpat-base-only.neon` (the same rule class registered against `base.neon` WITHOUT the preset), that `base.neon` never loads phpat. The registration in that contrast config is what makes it discriminate — without it no rule runs whether phpat is loaded or not |
| `tests/Support/AbstractPhpatSubjectsTestCase.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | abstract base (namespace `MagicSunday\CodingStandard\Test\Support`, extending `GateTestCase`) of the `bin/check-phpat-subjects.php` suite, ported from the bash `tests/check-phpat-subjects-cases.sh` #45 removed (#184): the gate command (plus `gateFromInside()`, which runs it against `.` so a poisoned file NAME survives `safeReportValue()`'s 64-byte cap), byte-for-byte ports of the bash fixture writers and the shared rule-method bodies. Its class docblock maps each part of the gate to the class a new case belongs in |
| `tests/CheckPhpatSubjectsTest.php`, `tests/CheckPhpatSubjectsTokenWalkTest.php`, `tests/CheckPhpatSubjectsReportTest.php`, `tests/CheckPhpatSubjectsDiscoveryTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | one `final` class per section seam of the bash original, each extending `AbstractPhpatSubjectsTestCase`: the liveness arms (the GH-190 selector expressions included: composites, regex, `implements`/`extends`, `Foo::class`, multi-selector `->classes()`), fail-closed reports, read arms and usage errors (…`Test`, also the shipped `templates/ArchitectureTest.php` accepted/rejected as copied); the token walk, class inventory (its `extends`/`implements` resolution through a `src/` file's own imports included), `NAMESPACE_ROOT` resolution and linear-time cases (…`TokenWalkTest`); the report-is-inert cases (…`ReportTest`); the `test*`-name discovery path, visibility/nesting and import-alias tracking (…`DiscoveryTest`). Every bash case is ported, the import-alias cluster as two data providers (so `grep -c '#\[Test\]'` counts methods, not cases); the three mode-`000` cases self-skip under uid 0. Need no installed consumer fixture and run as part of the plain `composer ci:test:phpunit` step |
| `tests/CheckDeptracLayersTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | the failure path of `deptrac/layers.yaml` (#191), extending `GateTestCase` for its fixture directory and scrubbed-message helpers: runs this repository's OWN `.build/bin/deptrac` against a config importing the shipped file over one fixture class per ordered pair of canonical layers (90 pairs), and requires exactly its own `ALLOWED` decision table's verdict for each — reported both ways, so a ruleset that widens or narrows silently reds — plus the table's acyclicity and that it names exactly the layers the YAML defines. The table is kept in the test, not read from the YAML, so the test does not restate the file it checks. Needs no installed consumer fixture and runs as part of the plain `composer ci:test:phpunit` step |
| `tests/CheckDeptracCyclesTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | fixture-driven cases for `bin/check-deptrac-cycles.php` (GH-192), extending `GateTestCase`; the dot file's path rides in the `$fixtureDir` slot, which `GateProcess::run()` appends as the gate's one argument. Hand-written graphs in the formatter's exact byte shape (acyclic, grouped, self-loop, two- and three-layer cycles, two disjoint cycles each reported once, an edge chain, a cycle closed inside a subgraph, escaped and numeric layer names), the usage errors (no/extra argument, missing file, directory, mode-`000` self-skipping under uid 0, both sides of `MAX_DOT_BYTES`, vacuous graphs, a data provider of inputs outside the DOT subset, nesting past the bound), a report-is-inert case with a poisoned layer name, and two END-TO-END cases running this repository's own `.build/bin/deptrac` against a throwaway three-layer project (cyclic: deptrac exits 1 and still writes the dot file; acyclic with `groups`/`point_to_groups`) — a missing deptrac binary fails rather than skips, same as `CheckPhpAnalyseTest`. Listed in `ScrubbedDiagnosticGuardTest::guardedFiles()`. Runs as part of the plain `composer ci:test:phpunit` step |
| `tests/CheckPhpAnalyseTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | migrated off `tests/check-php-analyse-cases.sh` (#71), extending `GateTestCase` for its fixture directory and scrubbed-message helpers: a CONTROL/POSITIVE pair running this repository's OWN `.build/bin/phpstan` against the root `/phpstan.neon` on a throwaway probe outside `paths`, proving the config's include of `phpstan/disallowed-function-calls.neon` fires (`Calling strtolower() is forbidden`) and that a clean probe stays clean. Needs no installed consumer fixture and runs as part of the plain `composer ci:test:phpunit` step; a missing root phpstan binary fails rather than skips, since that step runs after `composer install` |
| `tests/CheckPhpCsFixerTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | migrated off `tests/check-php-cs-fixer-cases.sh` (#71), extending `GateTestCase`: a CONTROL/POSITIVE pair running this repository's OWN `.build/bin/php-cs-fixer` against the root `/.php-cs-fixer.dist.php` on a throwaway probe, a FINDER SCOPE case driving the real Finder (no explicit path) over uniquely named probes under `bin/consumer/`, `tests/Support/consumer/` and `tests/consumer/`, and four PRESERVATION cases pinning the ownership contract of its `mkdirOwned()`/`rmdirIfOwned()` cleanup (a probe directory is removed only when this run created it and it is still empty, and a refused rmdir raises nothing). Needs no installed consumer fixture and runs as part of the plain `composer ci:test:phpunit` step |
| `tests/CheckVersionLockstepTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | migrated off `tests/check-version-lockstep-cases.sh` (#80), extending `GateTestCase`: it drives `tests/check-version-lockstep.php` itself, one of this package's own gate scripts, so the accept/reject/usage-error/report-is-inert exit-code contract applies directly. Needs no installed consumer fixture — unlike `CheckDisallowedCallsTest`, it has no `setUp()` self-skip and no dedicated later-positioned `ci:test:*` step; it runs as part of the plain `composer ci:test:phpunit` step |
| `tests/LintJsonTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | migrated off `tests/lint-json-cases.sh` (#71), extending `GateTestCase`: it drives `tests/lint-json.php` (`composer ci:test:json`) itself, so the accept/reject/report-is-inert exit-code contract applies directly — the vacuity guard reached both ways (no `*.json` at all, every discovered file excluded), `INVALID`/`MISSING`/`UNREADABLE`/`TOO LARGE`/`Could not scan`/`Not a directory` each driven, the `PRUNED_DIRECTORY_NAMES` entries one data-provider case apiece, both `EXCLUDED_JSON_FILES` entries, a live leaf symlink refused and a symlinked directory never descended into, and both `MAX_SCAN_DEPTH`/`MAX_JSON_LINT_BYTES` bounds pinned on both sides of the limit. Carries one decision `GateTestCase` does not, `assertGateAcceptsWithInertReport()`: this gate echoes a PR-controlled file name on its ACCEPT path too, which `assertGateReportIsInert()` (reject-only) cannot cover. The three mode-`000` cases self-skip under uid 0, the same as the `CheckConsumerConfig*Test` classes'. Needs no installed consumer fixture and runs as part of the plain `composer ci:test:phpunit` step |
| `tests/CheckGitattributesLockstepTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | migrated off `tests/check-gitattributes-lockstep-cases.sh` (#71), extending `GateTestCase`: it drives `tests/check-gitattributes-lockstep.php` (`composer ci:test:gitattributes`, GH-38) itself, so the accept/reject/usage-error/report-is-inert exit-code contract applies directly. Each case builds its repository under a `case/` subdirectory of the fixture directory, leaving the fixture root as the OUTSIDE location its `..`-traversal cases point at. Its at-the-size-cap fixtures use `GateTestCase::padTextToCap()`, moved there from `tests/CheckVersionLockstepTest.php`'s private copy once this became the second caller. Needs no installed consumer fixture and runs as part of the plain `composer ci:test:phpunit` step |
| `tests/CheckReleaseTagLockstepTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | migrated off `tests/check-release-tag-lockstep-cases.sh` (#71), extending `GateTestCase`: it drives `tests/check-release-tag-lockstep.php` (GH-42) itself, so the accept/reject/usage-error/report-is-inert exit-code contract applies directly. Each case builds real, disposable local git repositories under its own fixture directory — a bare origin, a working clone, and where needed an unrelated or deliberately corrupted seed history — and hands the gate its remote through an `env CHECK_RELEASE_TAG_REMOTE=…` command prefix (`env -u` for the default-`origin` cases), never the real network. Needs no installed consumer fixture and runs as part of the plain `composer ci:test:phpunit` step — on every pull_request, unlike the gate itself (`composer ci:test:release-tag`), which only runs on a push to `main` or a tag push |
| `tests/check-consumer-suggest-lockstep.php` | `composer ci:test:consumer-suggest-lockstep` | keeps `tests/consumer/composer.json`'s `require-dev` pin for each opt-in strict-tier package (`shipmonk/phpstan-rules`, `spaze/phpstan-disallowed-calls`, `symplify/phpstan-rules`) in step with the version constraint `composer.json`'s own `suggest` block documents for the same package (#57); the packages checked are the OVERLAP between the two, derived at runtime, never a hand-kept list of those three names |
| `tests/CheckConsumerSuggestLockstepTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | fixture-driven cases for `tests/check-consumer-suggest-lockstep.php` (#57), extending `GateTestCase`. Needs no installed consumer fixture and runs as part of the plain `composer ci:test:phpunit` step |
| `tests/Support/AbstractConsumerConfigTestCase.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | the shared base (GH-52, #75) of the consumer-config suite — migrated off `tests/check-consumer-config-cases.sh` (#78) as one class, split per contract once it crossed 4000 lines so the test layout mirrors the gate's own `bin/consumer-checks/check-*.php` split (#48). Abstract, extends `GateTestCase`, namespace `MagicSunday\CodingStandard\Test\Support` (the `AbstractConsumerPhpstanGateTestCase` precedent). Holds everything the per-contract classes below share: the gate paths (`phpGate()`/`nodeGate()`/`canon()`), the shared fixture builders (`mkCase()`/`mkJsCase()`/…), the `MAX_JSONC_BYTES`/`MAX_TEXT_BYTES` mirrors, the gate-source extractors (`gateSource()`/`extractQuotedList()`) and — the one thing that must never be copied into a subclass — the `assertBoth*()` helpers that run BOTH `bin/check-consumer-config.php` and `bin/check-js-config.mjs` against the same fixture with the same expected verdict: the only DIFFERENTIAL suite, so the differential property keeps a single definition however many classes carry cases (#75). A helper or constant only one contract uses lives in that contract's classes instead, or in this base once several classes of one contract share it. Its class docblock maps each `check-*.php` file to the class a new case belongs in |
| `tests/CheckConsumerConfigTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | the orchestrator-level cases of `bin/check-consumer-config.php`, extending `AbstractConsumerConfigTestCase`: what belongs to no single contract — the canon fixture, the full shipped template set, the plain-text `MAX_TEXT_BYTES` cap and unreadable-file handling every plain-text reader shares through `helpers.php`'s `readBounded()`, and the not-a-directory usage error. Every class in this group, base included, needs no installed consumer fixture and runs as part of the plain `composer ci:test:phpunit` step, the same as `CheckVersionLockstepTest` |
| `tests/CheckConsumerConfigPhpunitXmlTest.php`, `tests/CheckConsumerConfigJscpdJsonTest.php`, `tests/CheckConsumerConfigJscpdInstallTest.php`, `tests/CheckConsumerConfigJscpdScriptTest.php`, `tests/CheckConsumerConfigPhplintYmlTest.php`, `tests/CheckConsumerConfigEditorconfigTest.php`, `tests/CheckConsumerConfigDeptracYamlTest.php`, `tests/CheckConsumerConfigAgentsMdTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | one `final` class per PHP-only contract, each extending `AbstractConsumerConfigTestCase` and named after the `bin/consumer-checks/check-*.php` file it drives, and a further contract of the same file gets its own class named for that contract (the PHP gate alone — `bin/check-js-config.mjs` has no counterpart for `phpunit.xml`, `.jscpd.json` and its install, `.phplint.yml`, `.editorconfig` or `deptrac.yaml`). The `$requiredRootFlags`/`$extensionSpellings`/`$composerEvents` lockstep tables are each read from the split that declares them (mirroring `CheckDisallowedCallsTest`'s banned-function extraction) rather than hand-copied, and proven in both directions against an independent list the class drives a case for |
| `tests/CheckConsumerConfigBiomeTsconfigTest.php`, `tests/CheckConsumerConfigBiomeTsconfigExtendsChainTest.php`, `tests/CheckConsumerConfigBiomeTsconfigJsoncTest.php`, `tests/CheckConsumerConfigBiomeTsconfigAdoptionTest.php`, `tests/CheckConsumerConfigBiomeTsconfigPinnedFlagsTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | the `bin/consumer-checks/check-biome-tsconfig.php` contract, split further along that file's own seams because it alone was past 2000 lines of cases: the `extends` specifier and effective-config toggle/per-language walk (…`Test`), the GH-36 extends-chain fold (…`ExtendsChainTest`), the JSONC decode pipeline with its size caps and report scrubbing (…`JsoncTest`), the npm-dependency adoption gate, the checks that do not wait for it and the `jsconfig.json` rejection (…`AdoptionTest`), and the `$pinnedFlags`/`$pinnedOffFlags` tables derived from `tsconfig/base.json` (…`PinnedFlagsTest`). Every case runs BOTH gates through the base's `assertBoth*()` helpers |
| `tests/CheckJsConfigsManifestTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | migrated off `tests/check-js-configs.sh`'s `manifest_check()` (#79), extending `GateTestCase`: a repository-hygiene gate defined INLINE in the bash original (no separate `bin/` source, unlike `bin/check-consumer-config.php`/`bin/check-js-config.mjs`), proving this package's OWN `package.json` against its own conventions — the `devEngines.runtime.version` floor, the `engines.node` floor `bin/check-js-config.mjs` needs, the `peerDependencies`-vs-`devDependencies` caret-range lockstep the smoke installs, and `biome/base.json`'s `$schema` URL version against the same pin — via `MANIFEST_CHECK_SCRIPT`, a byte-for-byte copy of the bash original's `node -e '...'` body. It takes a plain directory and reads `package.json` plus `biome/base.json` from it, no packaging pipeline involved, so every case uses an ordinary fresh per-test `fixture()` directory rather than the shared packaged consumer `AbstractJsConfigsTestCase` builds. Needs no installed consumer fixture; `#[Group('js-packaging')]` marks it PHP-version-invariant, so the `build` job's PHPUnit step runs it on only the `php == '8.3'` floor leg, `--exclude-group js-packaging` on the other legs |
| `tests/Support/AbstractJsConfigsTestCase.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | abstract base (namespace `MagicSunday\CodingStandard\Test\Support`, extending `GateTestCase`) for the four suites split out of the former single `tests/CheckJsConfigsTest.php` (#75/#52, along that file's own section banners), which was migrated off the rest of `tests/check-js-configs.sh` (#79) — everything except `manifest_check()`. Holds what the four share: `packagedConsumer()`, which packs this package the way npm ships it (`git write-tree` + `git archive` of the committed tree, `.gitattributes` export-ignore applied, then `npm pack --ignore-scripts`) and installs the tarball into ONE throwaway npm project, plus `runCommand()`, `mutateConsumerFile()` (with the `tearDown()` that restores every mutation), `makeTempDir()`, the `requirePackedTarball()`/`requireSuccessfulInit()`/`requireSuccessfulInstall()` throw sites, `buildToolsFromDevDependencies()` (`BUILD_TOOLS_SCRIPT`), `archiveIndexInto()`/`pathsMissingFromArchive()` and `assertMessageDoesNotForgeWorkflowCommand()`. The `packagedConsumer()` cache is a static property declared HERE ONLY, so every subclass shares one storage and the expensive `npm install` runs once per PHPUnit process, whichever suite asks first and in whatever order they run; for the same reason its directories are removed by a `register_shutdown_function()` registered on the first build, not by a `tearDownAfterClass()`, which fires once per subclass and would force every later suite to reinstall. Needs real `git`/`npm`/`tar` and network access for that `npm install`, unlike every suite outside this family |
| `tests/CheckJsConfigsConsumerSmokeTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | extends `AbstractJsConfigsTestCase`: the packaged-consumer smoke — real Biome/`tsc`/jscpd against the shared configs as installed from the tarball: the accept smoke, the controls proving the shared rules actually bite (each asserting the diagnostic, not the bare exit status — one `tsc` row per flag `tsconfig/base.json` adds beyond `strict`, #33), the `extensionMappings`/jscpd format-name bijections and `templates/jscpd.json`'s format names against jscpd itself. `#[Group('js-packaging')]`, like every suite in this family |
| `tests/CheckJsConfigsPackagingTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | extends `AbstractJsConfigsTestCase`: the packaging controls — `--ignore-scripts` enforcement on both `npm pack` and `npm install`, the installed npm bin-entry smoke (`check-js-config`), the `files` allow-list vs. the tarball, and the `.gitattributes` export-ignore completeness sweep with its `archiveIndexInto()`/`pathsMissingFromArchive()` failure-path fixtures (#100). `#[Group('js-packaging')]` |
| `tests/CheckJsConfigsToolPinsTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | extends `AbstractJsConfigsTestCase`: the two concerns needing no packaging at all — `build_tools_from_devdependencies()`'s own accept/reject fixtures and the README tool-version-pin lockstep. Never calls `packagedConsumer()`, but keeps `#[Group('js-packaging')]` with the rest of the family (it still drives `node`) |
| `tests/CheckJsConfigsHarnessTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | extends `AbstractJsConfigsTestCase`: the regression tests for that base's own harness — `tearDown()`'s restore-failure handling and cache invalidation (which reinstates the intact consumer afterwards, so the invalidation it proves does not cost a second install), `makeTempDir()`'s mkdir()-failure branch, the scrubbing at the real npm pack/init/install throw sites, `assertMessageDoesNotForgeWorkflowCommand()`'s true-positive branch, and the shared `scrubReportControlBytes()`/`scrubbedForDiagnostic()` scrub core driven directly. `#[Group('js-packaging')]` — `.github/workflows/ci.yml`'s `build` job runs that group on only the `php == '8.3'` floor leg, `--exclude-group js-packaging` on the other legs |
| `tests/ScrubbedDiagnosticGuardTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | a structural regression guard, extending `GateTestCase`, added alongside the #79 migration: walks the `token_get_all()` output of the files its own `guardedFiles()` lists looking for any `assert*()` call or `fail()` (`GUARDED_CALL_PATTERN`, a pattern rather than a hand-kept name list since #164) whose argument still carries a raw, unscrubbed subprocess-output/PR-editable-content access instead of routing through one of the `ScrubbedDiagnostics` scrub helpers (this class's own `SAFE_WRAP_CALLS` maps each name to the one argument it scrubs, so a wrap's label/message arguments stay in the scan) — the exact class of leak that would forge a CI workflow-command annotation on a genuine test failure. Its own class docblock documents several accepted, non-manifesting detection gaps (curly-brace dynamic access, a bare namespaced function call with no `::`, a double-quoted array-key form) rather than chasing them further. The `tests/CheckConsumerConfig*Test.php` classes and their base are deliberately not listed: what they must keep out of a failure message is a repository file's content held in a local variable, a shape the guard's pattern cannot see, so its one live instance is pinned by a regression test of its own instead (`CheckConsumerConfigPhpunitXmlTest::aFailedCanonFlagCheckDoesNotEmbedTheCanonContentInItsMessage()`) |
| `tests/PhpunitConfigSchemaTest.php` | `require-dev`-only PHPUnit infrastructure, not a `bin` entry point | validates `/phpunit.xml.dist`, `templates/phpunit.xml.dist` and `tests/consumer/phpunit.xml` against the `phpunit.xsd` of the PHPUnit version actually installed (GH-207). Only the first is ever loaded by a PHPUnit run here, so without it a template gone stale against a new PHPUnit release surfaced first in a consumer's build, where the strict template turns the schema failure red. Not in the `js-packaging` group on purpose: each CI leg resolves its own PHPUnit version, and each must check against the schema it installed |

**Layout rule:** the directory states the consumption mode — a tool-named directory
(`php-cs-fixer/`, `phpstan/`, `rector/`, `biome/`, `tsconfig/`) holds an **importable**
config; `templates/` holds **copy-and-adapt** files whose tools require the file at the
consumer's repo root and therefore cannot be imported, and its folder `webtrees-module/`
holds the release flow files that `bin/sync-webtrees-module.php` copies into a webtrees module, at the same relative path. The repository root holds only
this package's **own** dev config, all of it `export-ignore`d — except
`/package.json`, which a `github:` consumer must receive. This repository tracks no
lock file; a repository that DOES commit `/package-lock.json` has the same exception
for that specific file, and the header of
`templates/gitattributes` is where that is stated. Put a new config in the
directory that matches how it is consumed, never at the root for convenience.

## How it is consumed

- **PHP:** `composer require --dev magicsunday/coding-standard` (Packagist). The
  importable configs are `require`d / `includes:`d from `vendor/`; the templates are
  copied and adapted, with a lockstep check keeping them from drifting (except the release flow
  templates, which have no gate). The package
  `require` delivers the entire PHP toolchain transitively — php-cs-fixer, PHPStan +
  rule packs, Rector, phplint **and PHPUnit** (`^12.1 || ^13.0`) — so a
  **base-tier** consumer's `require-dev` is just this one entry; the PHPUnit
  constraint is pinned here and bumped once for every repository, never per-repo.
  The floor is the lowest release whose schema accepts every attribute the shipped
  `phpunit.xml.dist` sets, so adding a newer attribute to the template means raising
  this floor in the same change. Re-derive it for a release `<version>` by validating
  the template against that release's schema:
  `xsd=$(mktemp) && curl -fsSL https://raw.githubusercontent.com/sebastianbergmann/phpunit/<version>/phpunit.xsd -o "$xsd" && xmllint --noout --schema "$xsd" templates/phpunit.xml.dist`.
  The opt-in strict PHPStan tier, the opt-in phpat preset and Infection are the
  exception: they pull the `suggest`ed shipmonk/symplify/spaze/phpat/infection packs,
  added directly by the adopting repository.
- **JS/TS:** a GitHub **git dependency** — `github:magicsunday/coding-standard#<tag>`
  (never published to the npm registry, like `webtrees-chart-lib`). `biome.json` and
  `tsconfig.json` `extends` the shared files from `node_modules`. **The npm side is
  deliberately not the mirror image of the Composer side:** the two shared config
  directories carry no tooling of their own, so `package.json` does NOT deliver a
  `biome`/`typescript` toolchain the way `require` does for PHP — each consumer
  installs `@biomejs/biome` and `typescript` itself. (`bin/check-js-config.mjs` is
  a deliberate, separate exception — see the Node-floor bullet below.)
  **Node tool versions track the current major — always pin forward.** The peer
  ranges never span a major CI does not exercise — read them rather than trusting a
  copy here (`jq -r '.peerDependencies' package.json`), and note that
  `tests/CheckJsConfigsManifestTest.php` asserts each against the exact pin it installs;
  moving one means bumping the pin and the range in the SAME edit, then letting
  `tests/CheckJsConfigsManifestTest.php` vet both — the gate is a lockstep check BETWEEN the two
  fields, so it cannot vet one of them alone. Bumping the pin first and widening
  afterwards was written here and reds the gate on exactly the case this bullet sets
  up: verified, pin `3.0.0` against a still-`^2.5.0` range exits 1 with `a
  peerDependencies range is not satisfied by the pin the smoke proves`. An agent
  following that order reads the red as "the new version fails the smoke" and reverts
  a good bump. **Two independent Node floors, do not conflate them:** `devEngines`
  (`node >= 24`) governs developing this repository; `engines` (`node >= 20`, added
  for `bin/check-js-config.mjs`, #32) is the separate, consumer-facing floor npm
  enforces on install. Bumping one is not a reason to bump the other. CI
  pins `node-version: 24` — do not put the floating `lts/*` back, it changes major on
  its own schedule. The dependency bot bumps the pinned
  `devDependencies`, which is why the pins are the moving part. The reasoning behind each of these — why the peers are optional, why the
  ranges are a policy rather than a compatibility promise, and what a consumer below
  them actually hits — is in the README under *The npm side is not the mirror image of
  the Composer side*; keep it in one place.

## Conventions

- **This repo DEFINES the house style.** The universal rules the `*-reviewer` agents
  enforce (php-cs-fixer ruleset, phpstan level/params, the `Abstract*` naming and
  `final` structural rules) live here. Changing a rule here is a normative change —
  run the `spec-first-rule-change` discipline first (a verified decision table before
  the edit), and remember every consumer inherits it on its next version bump.
- **`base.neon` is the floor, `strict.neon` is the target — not two equal options.**
  Every repository runs the base; the strict tier is staged only because enabling it
  surfaces findings that need per-repo triage. A repository still on the base carries
  an **open issue** for reaching the strict tier, so the gap is visible and finite
  instead of becoming the next drift. Never present the two tiers as a free choice.
- **Deptrac for dependencies, phpat for structure.** Every "who may depend on whom"
  rule is Deptrac's (`deptrac/layers.yaml` plus the consumer's `deptrac.yaml`),
  including the two that once looked out of its reach. Deptrac checks a class against
  EVERY layer it belongs to, so an *overlay layer* (a `bool` collector re-collecting a
  subset, with a shorter allow-list) narrows that subset, and "widen the layer, then
  narrow the rest with an overlay" grants one sub-namespace an extra edge — both
  verified against deptrac 4.7.2 with probes that are reported and controls that stay
  green (#191; overlapping layers need a self-entry in their allow-lists). phpat,
  through the opt-in `phpstan/phpat.neon`, is for structural invariants only: a
  modifier, a name, a required interface — Deptrac can forbid a dependency but not
  require one or inspect a modifier. A dependency rule in phpat is doubly wrong: it
  splits one concern across two tools, and phpat never analyses a trait on its own,
  so the rule silently skips every trait. Of the Deptrac techniques, prefer restricting the target (its own layer, listed only where it may be used), then a partition of a package-local layer, and an overlay only for a subset of a shared layer; overlays go under `formatters.graphviz.hidden_layers`, since an overlay and its twin always depend on each other and would otherwise read as a cycle to `bin/check-deptrac-cycles.php`. Never move phpat back into `base.neon` (#45 took it out;
  `CheckPhpatPresetTest::baseAloneDoesNotLoadPhpat()` reds if it returns) and never
  into `require` — a repository without such a rule must not install it.
- **Making the base stricter is a change to every consumer.** Verify it against at
  least one real adopter before releasing, and ship it as its own version — a
  consumer on `^1.0` picks a stricter base up on its next update, and a red build
  they did not ask for is the failure mode to avoid.
- **Never put a `"//"` note key in `biome/base.json`.** Biome's config deserializer is
  strict about unknown keys and refuses the whole file (`Found an unknown key "//"`),
  so a config that is perfectly valid JSON is still unloadable for every consumer —
  which is exactly what shipped once. `tsconfig/base.json` and `templates/jscpd.json`
  tolerate the key and keep it — measured, not assumed, and the mixture is therefore
  not an inconsistency to tidy up. The gate follows the same split: it reports a `"//"`
  key in a consumer's `biome.json`/`biome.jsonc` and says nothing about one in
  `tsconfig.json`. A new shipped config gets the key only after its tool has been run
  against a copy carrying it. Biome's documentation belongs in the README instead.
  `composer ci:test:json` cannot catch this class of break (it only proves the file
  parses); only `tests/CheckJsConfigsConsumerSmokeTest.php`, which loads the config with
  the real tool, can. Any new shipped config gets a guard that runs its actual tool, not a
  syntax check.
- **The importable PHP configs must stay valid in Rector's `phpstanConfig` context**,
  not only the main PHPStan run: the rule extensions are pulled in by explicit
  relative `includes` in `base.neon` (not `phpstan/extension-installer`, which does
  not reach Rector's bundled PHPStan). Do not reintroduce extension-installer here.
- **`rector/base.php` selects the PHP level through `LevelSetList`, not through Rector's
  builder API (decision of GH-239).** Rector marks the `SetList::PHP_*` constants
  deprecated in favour of `withPhpSets()` and `withPhpLevel()`, but the
  `LevelSetList::UP_TO_PHP_8x` sets the factory maps to are not marked, and Rector's own
  level files still build on the deprecated constants. The builder methods belong to
  `RectorConfigBuilder`, not to the `RectorConfig` the factory receives, and they take a
  flag per version of which only one may be set (`withPhpSets()`, callable once per
  builder, and reading the PHP version from the consumer's `composer.json` when called
  without a flag) or a rule index (`withPhpLevel()`) instead of a `PHP_VERSION_ID`. A move
  would change the factory contract and the explicit failure for an unsupported version,
  and an explicitly picked version acts as a ceiling there. Revisit when Rector marks
  `LevelSetList` deprecated or a consumer reports a deprecation notice that comes from
  the base. While this decision holds, the following command prints 0:
  `grep -c '@deprecated' .build/vendor/rector/rector/src/Set/ValueObject/LevelSetList.php`
- **A multi-version consumer sets `phpVersion` as a `min`/`max` range**, not a
  single value: `min` = floor, `max` = ceiling. The range narrows only the
  version-conditioned surface (`PHP_VERSION_ID`-style constants,
  `version_compare()`) — it does **not** extend the feature/deprecation rules
  to the ceiling — see the README's `phpVersion` explanation for the mechanism,
  the re-derive commands, what actually catches a real runtime deprecation, and
  a narrowed-stub-type case where PHPStan can false-positive in the opposite
  direction. A single-PHP repository keeps the single value.
- **The template lockstep gate rolls out script-first, workflow-step-last.** The
  reusable `php-quality` workflow runs a FIXED list of `composer ci:test:php:*` steps,
  so adding a `Templates` step that runs `ci:test:php:templates` reds EVERY consumer
  that lacks that script — not just the chart modules but every PHP repo on the shared
  workflow. So the order is: (1) ship `bin/check-consumer-config.php` here, (2) add the
  `ci:test:php:templates` script to every consumer and align its template copies to the
  canon, (3) only then add the step to the reusable workflow. Never add the workflow
  step before all consumers carry the script.
- **`bin/check-consumer-config.php` alone does not reach a repository without
  Composer.** It is a Composer-installed entry point a consumer runs from
  `ci:test:php:templates`, so it only ever sees repositories that consume the PHP
  side too — the pure-JS repositories have no `composer.json` and are therefore
  unreachable through it. `bin/check-js-config.mjs` (#32) is the node-only front end
  for the same `biome.json`/`biome.jsonc`/`tsconfig.json` contract, wired as an npm
  `bin` entry instead, and does reach them — but SHIPPING the gate is not the same as
  a given repository ADOPTING it: a pure-JS repository still needs the npm script
  wired into its own CI. Re-derive which repositories have a JS/TS config but no
  `composer.json` — the rollout candidates for that wiring — rather than trusting a
  list here:

  Save it and run it; do not paste it into an interactive shell, since both guards
  `exit`:

  ```
  #!/usr/bin/env bash
  repos="$(gh repo list magicsunday --limit 1000 --no-archived --json name --jq '.[].name')" \
      || { echo 'gh failed — RESULT UNKNOWN, not clean' >&2; exit 1; }
  [ -n "$repos" ] || { echo 'no repositories listed — RESULT UNKNOWN' >&2; exit 1; }

  for r in $repos; do
      for f in biome.json biome.jsonc tsconfig.json; do
          status="$(gh api --include "repos/magicsunday/$r/contents/$f" 2>/dev/null | head -1)"
          case "$status" in
              HTTP*' 404 '*) continue ;;
              HTTP*' 200 '*) ;;
              *) echo "RESULT UNKNOWN for $r/$f: ${status:-no response}" >&2; continue ;;
          esac
          gh api "repos/magicsunday/$r/contents/composer.json" >/dev/null 2>&1 || echo "$r"
          break
      done
  done
  ```

  The first two lines are the point, not boilerplate: without them an unauthenticated
  or rate-limited `gh` yields an empty word list, the loop never runs, and the block
  exits 0 printing NOTHING — byte-identical to "every JS/TS repository also has a
  composer.json". Measured with `gh` stubbed to fail. That is the shape this file
  forbids below (*a gate that aborts must not read as a gate that
  passed*), so the recipe has to carry the third state itself.

  All three spellings, because the gate covers all three and a `biome.json`-only
  probe halves the answer. The per-file probe reads the actual HTTP status line
  instead of the exit code, because `gh api` exits 1 for a genuine 404 AND for a
  403/rate-limit alike (verified 2026-08-30 against a real 404 on
  octocat/Hello-World) — a bare `|| continue` cannot tell them apart, so it would
  drop a throttled repository from the answer without a word. A `404` on one
  spelling only means try the next one in the inner loop; a `200` moves on to the
  composer.json probe; anything else — a 403, a rate limit, an empty response —
  prints `RESULT UNKNOWN for <repo>/<file>: <status>` to stderr and continues, so a
  repository appearing here after an unexplained `gh` error is visible and worth
  re-running before acting on. Only once all three spellings come back `404` does a
  repository fall out of the loop with no output at all — silently, and correctly,
  since it genuinely has none of the three configs.

  Note that the composer.json probe still writes to `/dev/null 2>&1`, so an error
  there is not visible. Let its stderr through if you need to see one, since its
  `|| echo` turns a 403 into a FALSE POSITIVE rather than a silent drop.

  Do not read a green run as "every consumer's JS config is checked" — it means no
  candidate for the `bin/check-js-config.mjs` rollout was found among currently
  reachable repositories, not that every one already runs the gate.
- **A gate over a shared link keys on ADOPTION, never on the file being present.**
  The JS/TS half of the lockstep gate asserts that `biome.json`, `biome.jsonc` and `tsconfig.json` extend
  the shared configs — but only once the repository declares the npm dependency. Keyed
  on the file instead, it reds every consumer that ships a `biome.json` and has not
  adopted, on the update that first delivers the gate; verified against the four real
  consumers, each of which went to exit 1 on a link they never claimed. And they could
  not have pre-empted it: a consumer cannot pin an npm tag that does not exist yet, so
  "align first, enforce second" is the only order the dependency direction allows. Same
  staging rule as the workflow step, one layer down. The exceptions are the checks that
  cannot be answered, or are a defect however the file was written: the `"//"` key
  (which makes a Biome config unloadable whoever wrote it), an unreadable file, one
  past the size cap, and a `package.json` the probe cannot parse. Those four stay
  unconditional; the row in the Layout table above lists the same set.
  The jscpd install contract (`bin/consumer-checks/check-jscpd-install.php`, GH-219) is
  keyed on `.jscpd.json` instead, and that is not a contradiction: the rule exists
  because a consumer cannot pin a tag before it exists, while every part of the install
  contract (an exact pin, a lockfile, hooks without npm) can be put in place before the
  release that ships the check. The staging rule still applies, one step earlier:
  migrate the consumers that carry a `.jscpd.json` first, then cut the release. The
  command text of the cpd script (GH-223) is staged the same way, and its release
  notes must name the tightening.
- **A stricter template is a change to every consumer, same as a stricter base.** The
  canonical `templates/*` are the house standard, not a starting point to loosen: a
  consumer copy must not drop a strict flag. When tightening a template, verify the
  aligned consumers stay green (the chart modules' suites already pass under the full
  strict `phpunit.xml` — proven via the buildbox) before the gate is wired.
- **Generated dependencies live under `.build/`, here as much as in the modules.** Both
  manifests (root and `tests/consumer`) set `config.vendor-dir` to `.build/vendor` and
  `config.bin-dir` to `.build/bin`, matching the sibling repositories — a repo that
  defines the house layout and then ignores it teaches the wrong path to everyone
  copying from it. Documentation examples use the `.build/vendor/…` prefix for the same
  reason, with the note that the prefix is the consumer's own `vendor-dir`. No shipped
  config may depend on the choice: `base.neon` reaches its sibling rule packs with
  `../../../`, resolved from the package's own position, so both layouts work and the
  fixture proves it.
- **The consumer fixture runs against an installed copy of this package.**
  `tests/consumer` takes the package from a path repository with `symlink: false`, so
  `tests/consumer/.build/vendor/magicsunday/coding-standard` is a copy. A change to
  `phpstan/*.neon` or another shared config reaches a fixture run only after that copy
  is installed again, and a "red before the change" run against a stale copy looks
  exactly like a config that does nothing. Refresh the copy with
  Composer's `reinstall` command for `magicsunday/coding-standard`, run inside
  `tests/consumer`, after such a change (a plain `update` leaves it as it was) and
  check that the edit shows up in the installed file. Run a multi-version matrix in an isolated copy of the
  repository, never in the checkout that other tools share.
- **Raising a floor in the fixture or in `suggest` can move other floors.** A newer
  rule pack can require a newer `phpstan/phpstan`, and then the prefer-lowest job no
  longer resolves the floor this package declares. After such a change read the versions
  the prefer-lowest run resolves, adjust the declared floor to what that job exercises,
  and rework in the same commit every README paragraph that names the same floor or the
  same version history, so that no older paragraph contradicts the new one.
- **Every gate invoked as a single command has exactly one definition, and CI invokes
  that one.** The manifest declaring the gate is the definition — `composer.json` for
  the PHP gates, `package.json` for the JS one, since the `js` job runs without PHP. A
  workflow step that repeats the inner command instead is a second definition that
  drifts silently: a composer script can grow a second command — an array entry, or a
  string promoted to one — and that command would never run in CI, which keeps passing
  the first command alone. It also decides where a gate is discoverable, and locally
  reproducible: run `composer ci:test:<name>` and `npm run ci:test:js`, not the script
  paths, which is how CI runs them.

  The exceptions, by step name rather than by a criterion that selects the wrong set
  (`grep -c 'working-directory: tests/consumer' .github/workflows/ci.yml` answers 6,
  because the fixture's own install carries it too, and the `prefer-lowest` job
  repeats the install-then-phpstan pair under its own working directory):

  | step | why it is not a manifest script |
  |---|---|
  | *Validate composer.json* | runs BEFORE `composer install` and against a manifest that may not parse, so a script in that manifest cannot be its home |
  | *Consumer smoke - install the package (as a consumer would / at its lowest resolvable floor)* | a `composer install`/`composer update --prefer-lowest` bootstrapping the fixture; the thing a script would live in does not exist yet |
  | *Consumer smoke - phpstan / php-cs-fixer / rector* | run under `working-directory: tests/consumer`, whose manifest declares no `scripts` block |

  The root `composer install` at the top of the build job is the same shape as the
  `composer install` half of the second row. Enumerating both manifests therefore
  does NOT give full local coverage. Reproduce the excluded class directly:

  ```shell
  composer install --working-dir=tests/consumer
  cd tests/consumer && .build/bin/phpstan analyse && .build/bin/php-cs-fixer check && .build/bin/rector process --dry-run
  ```

  The row's other half (`composer update --prefer-lowest`, the `prefer-lowest` job)
  reproduces the same way, substituting the update for the install, then returning
  to the root for the two self-tests that job also runs:

  ```shell
  composer install
  cd tests/consumer && composer update --with-all-dependencies --prefer-lowest
  .build/bin/phpstan analyse --configuration phpstan.neon --memory-limit=-1
  cd - && composer ci:test:disallowed-calls && composer ci:test:checked-exceptions
  ```

  Declaring those three as `ci:test:*` scripts in `tests/consumer/composer.json` and
  having `ci.yml` call them would remove the exception rather than document it — the
  better fix, and not this branch's scope.
- **Indentation is 4 spaces in every file** (YAML, JSON, PHP, neon).
- **A tool with a PHP constraint narrower than the consumer's matrix gets its OWN
  manifest, never a root `require --dev`.** The case that forced the rule is
  `roave/backward-compatibility-check` (`php: ~8.4.0 || ~8.5.0` from 8.20.0 on): required
  at the root of an `^8.3` library it writes itself into the root `composer.lock`, and
  every other leg of the 8.3/8.4/8.5 matrix then aborts `composer install` with *"Your
  lock file does not contain a compatible set of packages"* — verified, exit 2. A
  single-leg CI job does not help, because the poisoned lock is shared. Give it
  `tools/<name>/composer.json` with `bin-dir: .build/bin` / `vendor-dir: .build/vendor`
  (the house `.build/` layout) and install it with `--working-dir`. This repository only
  DOCUMENTS the tool for consumers — it declares it under `suggest`, and the adoption
  recipe (single-leg job, `fetch-depth: 0`, `ext-intl`, at least one existing tag, and
  registering the status context as required) lives in the README's
  *Backward-compatibility check* section.
- **README.md and this file ship in the same change** as any layout/config/consumer
  claim they describe.
- **Versioning:** the Composer package is tag-versioned (Packagist); tag `X.Y.Z` and
  keep `package.json`'s `version` in step for the npm git-dependency pin. The README
  writes that tag out a third time in its install instructions, so
  `composer ci:test:version` asserts that the manifest and every README pin agree —
  it reads no git, so the TAG is kept in step by bumping all of them in the same
  commit as the tag, not by the gate. The gate fails closed if the README documents no pin at all, so deleting
  the instructions cannot make it pass vacuously.
  **`ci:test:version` cannot see the git side it deliberately reads no git for** (GH-42):
  it is green the moment package.json and every README pin agree with EACH OTHER, even
  when the tag they now agree on does not exist yet on GitHub, or exists but names a
  commit this repository's own history never contains. `composer ci:test:release-tag`
  closes the second shape — the first already fails loudly for a consumer trying the pin
  too early, so it is deliberately not this gate's concern either. It runs
  `git ls-remote`/`git fetch` against the real `origin`, on TWO triggers — an ordinary
  push to `main` (`.github/workflows/ci.yml`, a continuous safety net) and every
  `push: tags:` (`.github/workflows/release-tag-lockstep.yml`, checked out against
  `main`'s own tip, closing the window a tag push alone would otherwise leave unchecked
  between tag creation and the next ordinary commit — `git push --tags` is a separate
  command from `git push origin main` and triggers no `push: branches:` workflow at
  all) — never on the release PR, where the tag legitimately does not exist yet. **It checks
  ancestry (`git merge-base --is-ancestor <tag-commit> HEAD`), not tree equality against
  `HEAD`** — a tree-equality design shipped first and briefly, and an adversarial review
  caught it live against this repository's own history before it reached `main`:
  `package.json`'s `version` is bumped only at release time, and the tag is routinely
  cut from a LATER commit than the one that bumped it, so `HEAD` keeps moving on every
  ordinary post-release commit while the tag does not — a tree-equality check reports
  that routine gap as the drift violation on every single one of them. Ancestry does
  not: once cut, a tag stays an ancestor of `HEAD` for the life of the branch, and the
  same reasoning is why this never runs on `release: published` either (that event
  checks out the tag itself as `HEAD`, making an ancestry check trivially true and
  proving nothing). Detail: tests/check-release-tag-lockstep.php's own docblock and the
  README's "Releasing this package" section.
  **Narrowing an npm peer range ships as a MINOR, and the release notes say so.** In
  the npm ecosystem a raised peer floor is the canonical breaking change — npm 7+
  answers a conflict with a hard `ERESOLVE`, not a warning — so the reflex is to call
  it MAJOR. Here it is not, because one tag serves both halves and they want opposite
  answers: the npm side is consumed by an exact `#<tag>` pin, where the number carries
  no mechanical force at all, while the Composer consumers sit on a caret range that a
  peer bump does not touch. Forcing a major would push a `^2.0` migration onto every
  Composer consumer for a change that cannot reach them. Invert this the day the npm
  side moves to a caret range. Raising the shared Biome base's own floor — a key that
  does not exist in the older tool, which Biome rejects wholesale — falls under the
  same rule and the same obligation to name it in the notes.
- **This repository's own `.gitattributes` is kept in step with `templates/gitattributes`
  by `composer ci:test:gitattributes` (GH-38), not by hand.** The template is shipped
  for consumers to copy AND applied to this package itself (the README says so). The
  gate requires an entry only for a template path this repository actually HAS
  (proven under the repository root, not by string surgery on the parsed path) — a
  path a CONSUMER has that this package does not (`rector.php`, `infection.json5`) is
  silently not applicable, and a commented-out template directive
  (`biome.json`/`tsconfig.json`/`biome.jsonc`, inactive on purpose) is never a
  requirement either. `tests/CheckGitattributesLockstepTest.php` (run by
  `composer ci:test:phpunit`) is its fixture-driven self-test; run against this
  repository alone the gate only ever takes the happy path. Detail and the real gap it once found (`/.build`, present in the template
  since its first commit): the gate's own docblock and README's "Self-check:
  .gitattributes lockstep" section.
- **A gate that aborts must not read as a gate that passed.** These harnesses report
  their results line by line, so a run that dies before its first assertion prints no
  failure marker at all — and anything judging the run by grepping its output for one
  reads the abort as a clean pass. That is not hypothetical: an apostrophe inside a
  comment within an embedded `node -e '…'` block closed the surrounding single quote,
  bash died at that line having run nothing, and a `grep -E '^FAILED'` check reported
  green. The rule that follows: **judge a run by its exit code, never by the absence of a
  string in its output** — the string is missing for both outcomes. That rule is free
  and closes the class outright: every harness is invoked by exactly one CI step that
  judges its exit code, and bash exits 2 on a syntax error. A `bash -n` gate over the
  same files was written and removed again — it could not see a defect the harness's
  own step does not already red, and cost 347 lines to say so a second time.
- **A no-op config is worse than a missing one, and tool names are where they hide.**
  Two shipped configs looked active while enforcing nothing: a `"//"` key made
  `biome/base.json` unloadable, and jscpd's `format` takes FORMAT names, so the
  plausible `"ts"`/`"js"` scan nothing at all and report a clean run. Neither errors —
  both go green. When adding or editing a shipped config, run its real tool against a
  fixture that MUST produce a finding, and only trust the config once that finding
  appears.
- **A shipped config uses the tool's current spelling, and a gate over it covers
  every spelling.** `linter.rules.recommended` still works, but Biome's configuration
  reference marks it deprecated in favour of `preset` — a shared config left on a
  deprecated key hands its eventual removal to every consumer at once. (Say only that:
  no announcement of a removal *version* exists, and claiming one made the migration
  read as urgent for a reason that could not be checked.) Two consequences,
  and the second is the one that gets missed: the deprecation surfaces only inside
  Biome's `biome migrate` advisory (which appears when `$schema` and CLI version
  differ), so a repo with a matching `$schema` never sees the notice; and while the
  old spelling survives, the gate must reject BOTH off values, since the new one is
  otherwise an unguarded way to drop the same rules.

## CI and security

The reusable `magicsunday/.github` workflows provide code-scanning, zizmor,
scorecard, dependency-review, yamllint, commit-convention and label-sync.
`renovate.json` extends the shared preset of the account and adds regex managers.
They update the Biome version in the `$schema` URL of `biome/base.json` and the tool
versions in the README sentence about the root pins, and a package rule puts those
updates into the same grouped pull request as the pin in `package.json`, because
tests compare both places with that pin. A second package rule lets the patch and
minor updates of those regex managers merge by themselves, because the automerge rule
of the preset names only the npm manager and a grouped pull request that carries a
regex update would otherwise stay open. `tests/RenovateConfigTest.php` pins that rule.
`tests/consumer/composer.json` is not meant to be bumped by a dependency bot. It
is a `path`-repository fixture with `minimum-stability: dev` that installs this
package from the working tree, so a bump would either fail to resolve or offer
to raise a requirement that is not a real upstream dependency.
`tests/check-consumer-suggest-lockstep.php` keeps its opt-in strict-tier copies in
step with `composer.json`'s `suggest` block instead. The
own `ci.yml` adds a `js` job running the native `node:test` suite over
`bin/support/merge-config-layer.mjs` — the packaging/consumer-smoke half (packing
the package as npm ships it, installing it into a throwaway consumer, running
Biome/tsc/jscpd against the shared configs) moved to the `tests/CheckJsConfigs*Test.php`
suites (`tests/CheckJsConfigsManifestTest.php` plus the four built on
`tests/Support/AbstractJsConfigsTestCase.php`), run by the `build` job's PHPUnit step
instead — every one of those classes carries `#[Group('js-packaging')]`, so that step runs the
group on only the `php == '8.3'` floor leg (`--exclude-group js-packaging` on the
other two legs), not once per matrix leg. **The `js` job publishes the status context `JS/TS configs` — no
spaces around the slash, and no matrix suffix — and it must be registered in the
branch's `required_status_checks`.** Read the setting rather than trusting this
sentence about it:
`gh api repos/magicsunday/coding-standard/branches/main/protection --jq '.required_status_checks'`.

Nothing enforces an order here — the API accepts any context string, registered or
reported or not, and this one is registered although the job has never run on `main`.
What decides whether a PR is stuck is its OWN head: protection evaluates the checks on
the head SHA, and a `pull_request` run takes its workflow files from that PR's merge
ref. So the PR that introduces the job reports the context and merges; every PR
branched before it does not, and sits BLOCKED with all visible checks green. Merging
the job does NOT release them, because no `pull_request` event fires when the base
moves — each needs a rebase or a synchronise first. Adding a matrix dimension to that
job later would rewrite the context and desync the setting silently, the same way a
`Build (8.x)` leg does. Community
health files (`SECURITY.md`, `CODE_OF_CONDUCT.md`, `CONTRIBUTING.md`) are inherited
from `magicsunday/.github`.

## License

MIT — tooling/config, deliberately permissive so both the GPL webtrees modules and
the MIT standalone libraries can consume it without friction.

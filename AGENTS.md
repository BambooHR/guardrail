# AGENTS.md

Instructions for coding agents (and humans) working in this repository. `CLAUDE.md` imports this file.

Guardrail is a static analysis engine for PHP. It indexes a code base (every class, function and
constant), then analyzes each file against that index. It is built on
[nikic/php-parser](https://github.com/nikic/PHP-Parser) and published on Packagist as
`bamboohr/guardrail`.

## This is a public, open source project

Guardrail is Apache-2.0 licensed and public. Everything you write here is published: code,
comments, tests, commit messages, PR titles and bodies, and `CHANGELOG.md` (generated from merged
PR titles).

- Do not reference internal teams, people, products, services, private repositories, ticket or
  issue keys from a private tracker, internal URLs, hostnames, account IDs or Slack channels.
- Do not paste code from private code bases into tests or test data. Write a minimal example that
  reproduces the pattern instead.
- Do not commit secrets, tokens or credentials of any kind.
- Explain *why* a change is needed in terms any outside contributor can follow.

## PR titles must follow Conventional Commits

The `Semantic PR Titles` check fails any PR whose title does not match:

```text
<type>(<optional scope>): <subject>
```

Allowed types: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`,
`revert`. A scope is optional.

- Good: `fix: report undefined variables inside arrow functions`
- Good: `ci(release): build the phar on PHP 8.3`
- Bad: `Fix undefined variables` (no type), `[ABC-123] fix: ...` (prefix before the type)

The title is also what release-please reads to choose the next version and write the changelog:

- `feat` bumps the minor version, `fix` and `perf` bump the patch version.
- Add `!` after the type (`feat!: ...`) or a `BREAKING CHANGE:` footer for a major version. The
  project is still on 0.x, so that means 1.0.0: use it only on purpose.
- Other types do not cut a release on their own.

Use the same format for commit messages, since squash merges use the PR title as the commit.

## Commands

```bash
make setup    # composer install
make test     # unit tests, phpcs, then Guardrail analyzing its own source
make units    # PHPUnit only
make lint     # PHP_CodeSniffer on src/
make index    # Guardrail indexes its own source (self.json)
make analyze  # Guardrail analyzes its own source
```

Run `make test` before calling a change done. CI (`.github/workflows/ci.yaml`) runs the same steps
on PHP 8.3, the minimum supported version, so do not use syntax or functions newer than 8.3.

Every PHP and PHPUnit warning, notice and deprecation fails the build. PHPUnit fails on them
(`tests/phpunit.xml`). `make index` / `make analyze` set `GUARDRAIL_STRICT_ERRORS=1`, which makes
`CommandLineRunner` report every PHP error type on stderr instead of only warnings and errors, and the
Makefile fails if anything reaches stderr. Without that variable (for example, users running the phar)
Guardrail still reports only warnings and errors. Fix the cause; do not lower `error_reporting`,
suppress with `@`, or add a baseline.

## Code layout

- `src/Checks/`: one class per check, each extending `BaseCheck` and reporting with
  `emitError(...)`. Error type names live in `src/Checks/ErrorConstants.php`.
- `src/NodeVisitors/StaticAnalyzer.php`: registers the checks that run during analysis. A new check
  must be added here.
- `src/Phases/`: the index and analyze phases.
- `src/SymbolTable/`: the symbol index built during the index phase.
- `src/Output/`: output formats (console, XUnit, CSV, counts, socket).
- `src/bin/guardrail.php`: CLI entry point. `src/bin/Build.sh` builds `guardrail.phar` for releases.

## Tests

- PHPUnit 10.5, configured in `tests/phpunit.xml`. `failOnWarning` is on, so a deprecation or
  warning fails the suite.
- Tests live under `tests/units/`, mirroring `src/`. Extend `TestSuiteSetup`.
- A test's PHP fixtures go in the `TestData/` folder next to it, named `<TestClassName>.<n>.inc`
  (for example `TestData/TestBreakCheck.1.inc`). The `.inc` extension keeps Guardrail and phpcs from
  treating them as source.
- Every new check or bug fix needs a test that fails without the change.
- A test that needs an optional extension (for example `ast`) must skip itself when the extension
  is missing.

## Code style

- PSR-12 with the exceptions in `.phpcs.xml`: indent with tabs, and put opening braces on the same
  line as the class or function.
- `make lint` must pass. Do not add `phpcs:ignore` comments to get around a sniff.
- Guardrail analyzes its own code (`make index analyze`), so new code must pass Guardrail too.

## Releases

release-please owns versioning. Do not edit `CHANGELOG.md`, `.release-please-manifest.json` or the
version by hand; they update when the release PR merges, and the release workflow then builds and
uploads `guardrail.phar` with its SHA-256 checksum.

## Dependencies

- Keep `composer.lock` committed and in sync with `composer.json`.
- The runtime requires the `pcntl` and `sockets` extensions.
- Prefer no new runtime dependencies. Guardrail ships as a single phar into other projects, so each
  dependency adds weight and a chance of conflict.

# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Composer plugin (`type: composer-plugin`, package `masgeek/windows-ext-ignorer`) that, on Windows only, injects fake `platform` entries (default `ext-pcntl` and `ext-posix` at `1.0.0`) into Composer's runtime config so missing-extension requirements don't block installs. Users add more via `extra.ignored-extensions` in their own `composer.json`. Dev-only; not for production/CI.

## Commands

```bash
composer install
composer test                                   # PHPUnit, no coverage (phpunit.xml.dist)
composer test:coverage                          # needs Xdebug/PCOV; writes coverage/clover.xml and coverage/html
vendor/bin/phpunit --filter testDefaultsAppliedOnWindows   # single test
bash .github/scripts/e2e.sh                     # real-Composer end-to-end check (needs `composer` on PATH)
php .github/scripts/coverage-summary.php coverage/clover.xml 80   # the Markdown table CI puts in the job summary
```

Project is at 100% line coverage; CI fails below 80%.

To try the plugin for real, install it into a separate project via a path repository and run any Composer command with `-v`.

## Architecture

PSR-4 `Masgeek\` → `src/`; entry point `extra.class` = `Plugin`.

- `ExtensionResolver` — pure decision logic. Takes global `extra`, project `extra`, root requires and existing `config.platform`; returns `{enabled, disabledReason, entries[], warnings[]}`. Precedence: defaults < global (`~/.composer/composer.json`) < project. Handles `ignored-extensions` (map/list/`false` removal), `windows-ext-ignorer` options (`enabled`, `only-missing`, `strict-root`, `guard`), the `WINDOWS_EXT_IGNORER_DISABLE` env var and production guard. Inputs that touch the runtime (loaded extensions, env, argv) are injected via the constructor, so it is fully unit-testable.
- `Plugin` — subscribes to `PluginEvents::INIT`; on Windows calls the resolver and applies results with `Config::merge(['config' => ['platform' => ...]])` (in memory only; existing keys are never overwritten). Implements `Capable` to register the command. Tracks keys it injected in a static so the command can ignore them. Protected seams for tests: `isWindows()`, `createResolver()`, `globalExtra()`.
- `CommandProvider` / `IgnoredExtensionsCommand` — `composer ignored-extensions` table. The command test overrides `initialize()` (and sets a Composer `Application`) because `BaseCommand::initialize()` boots a real Composer.

Tests: `tests/` — resolver logic (`ExtensionResolverTest`), plugin wiring via anonymous subclass seams (`PluginTest`), command output via `CommandTester`. Use `createStub` unless the test sets expectations (PHPUnit 13 reports notices otherwise).

Diagnostics use `writeError` at `VERBOSE` level (stdout stays clean); only warnings are always shown.

Gotcha when testing end to end: a published copy of this plugin may be installed in the user's global Composer home and will also run; set `COMPOSER_HOME` to an empty dir. Path-repo installs are not refreshed on uncommitted changes; delete `vendor` first.

## CI / releases (`.github/workflows`)

- `unit-test.yml` (UnitTests): concurrency group per branch/PR (cancel-in-progress except on develop/main, whose completed runs trigger the release workflows); matrix PHP 8.2–8.5 on Ubuntu plus Windows (8.2 and 8.5; the plugin's real OS), an `e2e` job that calls `e2e.yml` after all unit-test jobs pass, the coverage threshold check is Linux-only (Docker action), `composer test:coverage` on every version, 80% threshold, per-file Markdown summary (`.github/scripts/coverage-summary.php`), HTML report artifact per version.
- `e2e.yml` (reusable via `workflow_call`, also manual): Windows only. `.github/scripts/e2e.sh` installs a fixture package needing ext-pcntl/posix; the baseline must fail because of those missing extensions (Composer error shown in the job summary) and the install with the plugin must pass. The plugin must be installed in a separate step before the fixture. Because it runs inside the UnitTests run, release workflows are gated on it too. No `concurrency` block in this file (it would deadlock with the caller's).
- `next-release.yml`: after UnitTests succeeds on a push to `develop`, opens/updates a "Next release" PR to `main` using a GitHub App token and `.github/PULL_REQUEST_TEMPLATE/release.md`.
- `bump-and-tag.yml`: after UnitTests succeeds on `main`, tags (no prefix, annotated, via `masgeek/github-tag-action`) and creates a GitHub release.
- `pr-automation.yml`: auto-approves the PR after a successful UnitTests push run, using the GitHub App token.
- Dependency updates: Renovate (`renovate.json`) and Dependabot for GitHub Actions (`.github/dependabot.yml`). `.editorconfig` governs formatting.

Branch flow: work on feature branches → PR to `develop` → `develop` → `main` release PR.

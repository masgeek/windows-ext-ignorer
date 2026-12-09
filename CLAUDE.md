# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Composer plugin (`type: composer-plugin`, package `masgeek/windows-ext-ignorer`) that, on Windows only, injects fake `platform` entries (default `ext-pcntl` and `ext-posix` at `1.0.0`) into Composer's runtime config so missing-extension requirements don't block installs. Users add more via `extra.ignored-extensions` in their own `composer.json`. Dev-only; not for production/CI.

## Commands

```bash
composer install
composer test                                   # PHPUnit (phpunit.xml.dist)
vendor/bin/phpunit --filter testDefaultsAppliedOnWindows   # single test
```

To try the plugin for real, install it into a separate project via a path repository and run any Composer command with `-v`.

## Architecture

PSR-4 `Masgeek\` → `src/`; entry point `extra.class` = `Plugin`.

- `ExtensionResolver` — pure decision logic. Takes global `extra`, project `extra`, root requires and existing `config.platform`; returns `{enabled, disabledReason, entries[], warnings[]}`. Precedence: defaults < global (`~/.composer/composer.json`) < project. Handles `ignored-extensions` (map/list/`false` removal), `windows-ext-ignorer` options (`enabled`, `only-missing`, `strict-root`, `guard`), the `WINDOWS_EXT_IGNORER_DISABLE` env var and production guard. Inputs that touch the runtime (loaded extensions, env, argv) are injected via the constructor, so it is fully unit-testable.
- `Plugin` — subscribes to `PluginEvents::INIT`; on Windows calls the resolver and applies results with `Config::merge(['config' => ['platform' => ...]])` (in memory only; existing keys are never overwritten). Implements `Capable` to register the command. Tracks keys it injected in a static so the command can ignore them. Protected seams for tests: `isWindows()`, `createResolver()`, `globalExtra()`.
- `CommandProvider` / `IgnoredExtensionsCommand` — `composer ignored-extensions` table; excluded from coverage.

Diagnostics use `writeError` at `VERBOSE` level (stdout stays clean); only warnings are always shown.

Gotcha when testing end to end: a published copy of this plugin may be installed in the user's global Composer home and will also run; set `COMPOSER_HOME` to an empty dir. Path-repo installs are not refreshed on uncommitted changes; delete `vendor` first.

## CI / releases (`.github/workflows`)

CI (`unit-test.yml`) runs `composer test:coverage` with an 80% threshold on every PHP version in the 8.2–8.5 matrix. Branch flow: work on `develop` → push triggers `next-release.yml`, which opens a "Next release" PR to `main` → push to `main` triggers `bump-and-tag.yml`, which auto-tags (no prefix, annotated, via `masgeek/github-tag-action`) and creates a GitHub release. Dependency updates come from Renovate (`renovate.json`). `.editorconfig` governs formatting.

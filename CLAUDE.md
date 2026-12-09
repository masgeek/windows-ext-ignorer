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

All logic is in `src/Plugin.php` (PSR-4 `Masgeek\` → `src/`, entry point `extra.class`). It implements `PluginInterface` and `EventSubscriberInterface` and subscribes to `PluginEvents::INIT`. `activate()` only stores the Composer/IO instances; `onInit()` does the work on Windows: reads and validates `extra.ignored-extensions` (merged over `defaultIgnoredExtensions`, invalid entries warned and skipped) and applies them via `Config::merge(['config' => ['platform' => ...]])`. Overrides are in memory only; existing `platform` keys (including `false`) are never overwritten and `composer.json` is never written.

Diagnostics go through `writeError` at `VERBOSE` level so stdout stays clean for machine-readable commands. `isWindows()` is `protected` so tests (`tests/PluginTest.php`) override it via an anonymous subclass.

## CI / releases (`.github/workflows`)

Branch flow: work on `develop` → push triggers `next-release.yml`, which opens a "Next release" PR to `main` → push to `main` triggers `bump-and-tag.yml`, which auto-tags (no prefix, annotated, via `masgeek/github-tag-action`) and creates a GitHub release. All actions are pinned to commit SHAs (version in a trailing comment); the bump/tag job uses `cancel-in-progress: false`. Dependency updates come from Renovate (`renovate.json`). `.editorconfig` governs formatting.

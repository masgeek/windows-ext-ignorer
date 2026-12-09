# Changelog

All notable changes to this project are documented in this file.

## [Unreleased]

_No notable changes._

## [0.1.6] - 2026-09-23

_No notable changes._

## [0.1.5] - 2026-05-23

_No notable changes._

## [0.1.4] - 2026-02-16

### ♻️ Refactoring

- **plugin:** improve clarity and type safety (9506839)

## [0.1.3] - 2025-10-08

### Other changes

- Update next-release.yml (68cc7ac)

## [0.1.2] - 2025-04-17

### Other changes

- Update CommandProvider.php (f78bad8)

## [0.1.1] - 2025-03-24

### 🐛 Bug fixes

- **plugin:** update event handling for improved initialization (eea763a)
- **plugin:** rename event handler from onPreCommandRun to onInit (9fbcb27)
- **plugin:** change event type in onPreCommandRun method (f5591cb)
- **plugin:** changed event to `INIT` in `getSubscribedEvents` (ea9ec12)
- **plugin:** apply platform overrides on deactivate and uninstall (5fb9660)

## [0.1.0] - 2025-03-24

### ✨ Features

- **Plugin:** implement platform overrides for Windows extensions 🆕 (93e719d)
- **Plugin:** implement event handling for command execution and update activation methods 🆕 (2b9a7f6)
- **CommandProvider:** implement CommandProvider class with getCommands method 🆕 (d5fc744)
- add CommandProvider class (412badd)

### 🐛 Bug fixes

- **Plugin:** update event type in onPreCommandRun method 🐛 (ce70637)

### ♻️ Refactoring

- merged ignored extensions with composer.json config (b1ea976)
- **Plugin:** rename WindowsExtIgnorerPlugin class to Plugin (512f3f9)
- **Plugin:** remove empty return statement in getSubscribedEvents method (822d948)
- **Plugin:** return an empty array in getSubscribedEvents method (56d1542)
- Consolidated doc comments in `Plugin.php` (5af570c)
- Made `Plugin` class final and improved method comments (58dcce3)

### 📝 Documentation

- **README:** enhance clarity and structure of documentation (2a5fb00)

## [0.0.1] - 2025-03-24

### 📝 Documentation

- update README to reflect new Composer plugin functionality (2f4980d)

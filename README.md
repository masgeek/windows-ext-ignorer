# Windows Extension Ignorer for Composer

A Composer plugin that automatically ignores platform requirements like `ext-pcntl` and `ext-posix` on Windows systems.

---

## 🚧 The Problem

Many PHP packages require extensions such as `ext-pcntl` and `ext-posix`—extensions that are **not available** on Windows. As a Windows developer, you're often forced to:

1. Add the `--ignore-platform-reqs` flag to every Composer command  
2. Set up custom command aliases  
3. Modify `composer.json` manually to workaround the missing extensions  

---

## ✅ The Solution

This plugin **automatically** detects when you're on a Windows system and **spoofs** the required extensions for you—no flags, no aliases, no extra steps.

It works **out of the box** with sensible defaults (ignoring `ext-pcntl` and `ext-posix`), and you can also **customize** which extensions you want to ignore via `composer.json`!

---

## ⚠️ Production Environment Disclaimer

> **Important:**  
> This plugin is designed for **development environments on Windows** only.  
> It should **not** be used in production environments, staging servers, or CI pipelines that require accurate platform checks.  
>  
> Ignoring required PHP extensions may cause runtime errors or unexpected behavior in your application. Always ensure your production environment meets the actual extension requirements of your packages.

---

## ⚙️ Installation

It’s recommended to install the plugin as a **development dependency**, since it’s only useful in development environments:

```bash
composer require --dev masgeek/windows-ext-ignorer
```

---

## 🚀 Usage

Once installed, the plugin **just works** on Windows.

When running any Composer command:
1. The plugin detects that you're on Windows  
2. It automatically **injects** the specified extensions into Composer’s platform config  
3. Composer proceeds without showing errors about missing extensions  

---

## 🔧 Customizing Ignored Extensions

By default the plugin spoofs `ext-pcntl` and `ext-posix` (version `1.0.0`). Configure more under `extra` in your `composer.json`:

```json
{
  "extra": {
    "ignored-extensions": {
      "ext-sockets": "2.0.0",
      "ext-posix": false
    },
    "windows-ext-ignorer": {
      "only-missing": true,
      "strict-root": false,
      "guard": "warn"
    }
  }
}
```

### `ignored-extensions`
- **Map form:** `"ext-name": "version"` adds or overrides an extension.
- **List form:** `["sockets", "ext-gd"]` uses version `1.0.0`; the `ext-` prefix is added if missing (`lib-*` names are kept as is).
- **Remove a default:** `"ext-posix": false`.

### `windows-ext-ignorer` options
| Option | Default | Effect |
|---|---|---|
| `enabled` | `true` | `false` turns the plugin off for this project. |
| `only-missing` | `true` | Skip extensions that are actually loaded in PHP, so a real `ext-sockets` is never faked. |
| `strict-root` | `false` | Never spoof extensions your own root `composer.json` requires; only extensions required by dependencies are spoofed. Composer's `platform` config is global, so this is the closest to per-package scoping. |
| `guard` | `"warn"` | What to do in production-like environments (`APP_ENV=production/prod/staging`, `COMPOSER_NO_DEV`, `--no-dev`, `CI`): `"warn"`, `"disable"` the plugin, or `"off"` to stay silent. |

Set the environment variable `WINDOWS_EXT_IGNORER_DISABLE=1` to turn the plugin off for a single run, for example on a Windows CI runner.

Existing `config.platform` entries (including `false`) are never overwritten.

---

## 🌍 Global Install

To cover every project without a per-project dev dependency:

```bash
composer global require masgeek/windows-ext-ignorer
```

The same `extra` settings can also be placed in the global `composer.json` (in Composer's home directory). Precedence is: built-in defaults, then global, then the project's `composer.json`.

---

## 🔍 Inspecting the Configuration

```bash
composer ignored-extensions
```

Prints a table of the extensions the plugin would spoof, where each setting came from (`default`, `global`, `project`), and why any entry is skipped. It works on any OS, although the plugin only acts on Windows.

---

## 🖥️ Verbose Output

The plugin is silent by default. Its diagnostics go to **stderr** and only appear with Composer's `-v` flag, so machine-readable stdout (for example `composer show --format=json`) is never affected:

```bash
composer require some/package -v
```

Example output:

```
➡️  Initializing Windows extension overrides
🔧 Found ignored-extensions in composer.json: {"ext-sockets":"1.0.0"}
🛠️  Spoofing missing extension: ext-pcntl=1.0.0
🛠️  Spoofing missing extension: ext-posix=1.0.0
🛠️  Spoofing missing extension: ext-sockets=1.0.0
✅ Platform config updated successfully.
```

Invalid configuration entries are skipped with a warning that is always shown.

---

## ⚙️ How It Works

1. Subscribes to Composer's `init` plugin event
2. Does nothing unless the OS is Windows (`PHP_OS_FAMILY === 'Windows'`)
3. Merges the default extensions with `extra.ignored-extensions` from the root `composer.json`
4. Adds them to Composer's in-memory `config.platform`; entries you already set there (including `false`) are never overwritten
5. Nothing is written to disk, so the overrides last only for that Composer process

---

## 🧪 Development

```bash
composer install
composer test
```

---

## ❓ FAQ

**Q:** Will this modify my `composer.json`?  
**A:** No. It temporarily adjusts Composer’s internal configuration and does **not** write to your `composer.json` file.

**Q:** Can I use this on Linux or Mac?  
**A:** No. The plugin only activates on Windows (`PHP_OS_FAMILY === 'Windows'`). On other operating systems, it does nothing.

---

## 📝 License

MIT License  
Author: Sammy Barasa  

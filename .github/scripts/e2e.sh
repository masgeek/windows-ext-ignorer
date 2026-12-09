#!/usr/bin/env bash
# End-to-end check of the real plugin against a real Composer run.
#
# A fixture package requires ext-pcntl and ext-posix.
#   1. Baseline (no plugin): must FAIL where those extensions are missing (Windows) and PASS where they exist (Linux).
#   2. With the plugin installed: must PASS everywhere. On Windows the output must show the extensions being spoofed.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

if command -v composer >/dev/null 2>&1; then COMPOSER=composer; elif command -v composer.bat >/dev/null 2>&1; then COMPOSER=composer.bat; else echo "composer not found"; exit 2; fi

native() { if command -v cygpath >/dev/null 2>&1; then cygpath -m "$1"; else printf '%s' "$1"; fi; }

# Isolate from any globally installed copy of the plugin.
export COMPOSER_HOME="$WORK/home" COMPOSER_NO_INTERACTION=1 COMPOSER_ROOT_VERSION=1.0.0
mkdir -p "$COMPOSER_HOME" "$WORK/fixture" "$WORK/baseline" "$WORK/with-plugin"

cat > "$WORK/fixture/composer.json" <<'JSON'
{ "name": "fixture/needs-pcntl", "version": "1.0.0", "require": { "ext-pcntl": "*", "ext-posix": "*" } }
JSON

FIXTURE="$(native "$WORK/fixture")"
PLUGIN="$(native "$ROOT")"

cat > "$WORK/baseline/composer.json" <<JSON
{
  "name": "demo/baseline",
  "repositories": [ { "type": "path", "url": "$FIXTURE", "options": { "symlink": false } } ],
  "require": { "fixture/needs-pcntl": "*" }
}
JSON

cat > "$WORK/with-plugin/composer.json" <<JSON
{
  "name": "demo/with-plugin",
  "repositories": [
    { "type": "path", "url": "$FIXTURE", "options": { "symlink": false } },
    { "type": "path", "url": "$PLUGIN", "options": { "symlink": false } }
  ],
  "minimum-stability": "dev",
  "require-dev": { "masgeek/windows-ext-ignorer": "*@dev" },
  "config": { "allow-plugins": { "masgeek/windows-ext-ignorer": true } }
}
JSON

if php -r 'exit(extension_loaded("pcntl") && extension_loaded("posix") ? 0 : 1);'; then
  EXPECTED=pass
else
  EXPECTED=fail
fi
echo "OS: $(php -r 'echo PHP_OS_FAMILY;'), pcntl+posix loaded: $([ "$EXPECTED" = pass ] && echo yes || echo no)"

echo "--- 1. baseline (no plugin), expected to $EXPECTED"
if (cd "$WORK/baseline" && "$COMPOSER" update --no-progress >"$WORK/baseline.log" 2>&1); then ACTUAL=pass; else ACTUAL=fail; fi
if [ "$ACTUAL" != "$EXPECTED" ]; then
  echo "FAIL: baseline was expected to $EXPECTED but it did $ACTUAL"; cat "$WORK/baseline.log"; exit 1
fi
REASON="$(grep -E "fixture/needs-pcntl .*requires ext-(pcntl|posix) .*missing from your system" "$WORK/baseline.log" || true)"
if [ "$EXPECTED" = fail ]; then
  # The failure must be caused by the package needing Linux-only extensions, not by anything else.
  if [ -z "$REASON" ]; then
    echo "FAIL: baseline failed, but not because the package needs the missing pcntl/posix extensions"; cat "$WORK/baseline.log"; exit 1
  fi
  echo "Expected failure, caused by a package that needs Linux-specific extensions:"
  echo "$REASON" | sed 's/^ *-* */  > /'
  if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    {
      echo "### Expected failure on $(php -r 'echo PHP_OS_FAMILY;') (without the plugin)"
      echo
      echo "Installing a package that needs Linux-specific extensions is rejected by Composer:"
      echo
      echo '```'
      echo "$REASON" | sed 's/^ *-* *//'
      echo '```'
    } >> "$GITHUB_STEP_SUMMARY"
  fi
fi
echo "OK: baseline did $ACTUAL as expected"

echo "--- 2. with plugin, expected to pass"
# The plugin must already be installed before a package that needs the spoofed extensions is resolved.
if ! (cd "$WORK/with-plugin" && "$COMPOSER" update --no-progress >"$WORK/plugin-install.log" 2>&1); then
  echo "FAIL: installing the plugin itself should succeed"; cat "$WORK/plugin-install.log"; exit 1
fi
if ! (cd "$WORK/with-plugin" && "$COMPOSER" require fixture/needs-pcntl:'*' --no-progress -v >"$WORK/plugin.log" 2>&1); then
  echo "FAIL: requiring a package that needs pcntl/posix should succeed with the plugin"; cat "$WORK/plugin.log"; exit 1
fi
if [ "$EXPECTED" = fail ]; then
  grep -q "Spoofing missing extension: ext-pcntl" "$WORK/plugin.log" || { echo "FAIL: plugin did not report spoofing ext-pcntl"; cat "$WORK/plugin.log"; exit 1; }
  echo "OK: plugin spoofed the missing extensions and the install passed"
else
  echo "OK: install passed (extensions exist here, nothing to spoof)"
fi

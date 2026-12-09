<?php

namespace Masgeek;

use Closure;
use Composer\Composer;
use Composer\Semver\VersionParser;
use UnexpectedValueException;

/**
 * Pure decision logic: which platform extensions should be spoofed, and why.
 *
 * Configuration (project `extra` overrides global `~/.composer/composer.json` `extra`, which overrides defaults):
 *
 *   "ignored-extensions": map or list. "ext-sockets": "2.0.0" | "sockets" (list item, default version)
 *                         | "ext-posix": false (removes a default)
 *   "windows-ext-ignorer": { "enabled": true, "only-missing": true, "strict-root": false, "guard": "warn|disable|off" }
 *
 * @phpstan-type Entry array{name:string,version:string,source:string,apply:bool,reason:?string}
 * @phpstan-type Resolution array{enabled:bool,disabledReason:?string,entries:list<Entry>,warnings:list<string>}
 */
final class ExtensionResolver
{
    public const DEFAULT_VERSION = '1.0.0';
    public const ENV_DISABLE = 'WINDOWS_EXT_IGNORER_DISABLE';

    /** @var array<string,string> */
    public const DEFAULTS = [
        'ext-pcntl' => self::DEFAULT_VERSION,
        'ext-posix' => self::DEFAULT_VERSION,
    ];

    private const DEFAULT_OPTIONS = [
        'enabled' => true,
        'only-missing' => true,
        'strict-root' => false,
        'guard' => 'warn',
    ];

    /** @var Closure(string):bool */
    private Closure $isLoaded;

    /**
     * @param Closure(string):bool $isLoaded  Whether a PHP extension (name without `ext-`) is loaded.
     * @param array<string,mixed>  $env
     * @param list<string>         $argv
     */
    public function __construct(Closure $isLoaded, private array $env = [], private array $argv = [])
    {
        $this->isLoaded = $isLoaded;
    }

    public static function forRuntime(): self
    {
        $argv = $_SERVER['argv'] ?? [];

        // Composer names extensions lower-case with spaces as dashes (e.g. "Zend OPcache" => ext-zend-opcache).
        $loaded = array_flip(array_map(
            static fn (string $name): string => strtolower(str_replace(' ', '-', $name)),
            get_loaded_extensions()
        ));

        return new self(
            static fn (string $ext): bool => isset($loaded[$ext]),
            is_array($env = getenv()) ? $env : [],
            is_array($argv) ? array_map('strval', $argv) : []
        );
    }

    /**
     * Reads the `extra` section of the global Composer home `composer.json`, if any.
     *
     * @return array<string,mixed>
     */
    public static function loadGlobalExtra(Composer $composer): array
    {
        $home = $composer->getConfig()->get('home');
        $file = is_string($home) ? rtrim($home, '/\\') . DIRECTORY_SEPARATOR . 'composer.json' : '';

        if ($file === '' || !is_file($file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) && is_array($data['extra'] ?? null) ? $data['extra'] : [];
    }

    /**
     * @param array<string,mixed>|null $globalExtra          null = read the global composer.json from disk
     * @param list<string>             $ignoredPlatformKeys  `config.platform` keys to treat as unset (ones this plugin injected itself)
     * @return Resolution
     */
    public function resolveForComposer(Composer $composer, ?array $globalExtra = null, array $ignoredPlatformKeys = []): array
    {
        $package = $composer->getPackage();
        $requires = [];
        foreach (array_merge($package->getRequires(), $package->getDevRequires()) as $link) {
            $requires[] = strtolower($link->getTarget());
        }

        return $this->resolve(
            $globalExtra ?? self::loadGlobalExtra($composer),
            $package->getExtra(),
            $requires,
            array_diff_key($composer->getConfig()->get('platform') ?? [], array_flip($ignoredPlatformKeys))
        );
    }

    /**
     * @param array<string,mixed> $globalExtra
     * @param array<string,mixed> $projectExtra
     * @param list<string>        $rootRequires lower-case package names required by the root package
     * @param array<string,mixed> $platform     existing `config.platform`
     * @return Resolution
     */
    public function resolve(array $globalExtra, array $projectExtra, array $rootRequires, array $platform): array
    {
        $warnings = [];

        $options = array_merge(
            self::DEFAULT_OPTIONS,
            $this->parseOptions($globalExtra, 'global composer.json', $warnings),
            $this->parseOptions($projectExtra, 'composer.json', $warnings)
        );

        $versions = self::DEFAULTS;
        $sources = array_fill_keys(array_keys(self::DEFAULTS), 'default');
        $removed = [];

        foreach (['global' => $globalExtra, 'project' => $projectExtra] as $source => $extra) {
            $label = $source === 'global' ? 'global composer.json' : 'composer.json';
            foreach ($this->parseExtensions($extra, $label, $warnings) as $name => $version) {
                if ($version === false) {
                    unset($versions[$name], $sources[$name]);
                    $removed[$name] = $source;
                    continue;
                }
                unset($removed[$name]);
                $versions[$name] = $version;
                $sources[$name] = $source;
            }
        }

        $disabledReason = $this->disabledReason($options, $warnings);
        if ($disabledReason !== null) {
            return ['enabled' => false, 'disabledReason' => $disabledReason, 'entries' => [], 'warnings' => $warnings];
        }

        $entries = [];
        foreach ($versions as $name => $version) {
            $entries[] = [
                'name' => $name,
                'version' => $version,
                'source' => $sources[$name],
                'apply' => ($reason = $this->skipReason($name, $options, $rootRequires, $platform)) === null,
                'reason' => $reason,
            ];
        }
        foreach ($removed as $name => $source) {
            $entries[] = [
                'name' => $name,
                'version' => '-',
                'source' => $source,
                'apply' => false,
                'reason' => "removed by {$source} config",
            ];
        }

        return ['enabled' => true, 'disabledReason' => null, 'entries' => $entries, 'warnings' => $warnings];
    }

    /**
     * @param array<string,mixed> $options
     * @param list<string>        $rootRequires
     * @param array<string,mixed> $platform
     */
    private function skipReason(string $name, array $options, array $rootRequires, array $platform): ?string
    {
        if (array_key_exists($name, $platform)) {
            return $platform[$name] === false ? 'platform package disabled in config.platform' : 'already set in config.platform';
        }
        if ($options['strict-root'] && in_array($name, $rootRequires, true)) {
            return 'required by the root package (strict-root)';
        }
        if ($options['only-missing'] && str_starts_with($name, 'ext-') && ($this->isLoaded)(substr($name, 4))) {
            return 'extension is loaded';
        }

        return null;
    }

    /**
     * @param array<string,mixed> $options
     * @param list<string>        $warnings
     */
    private function disabledReason(array $options, array &$warnings): ?string
    {
        if (!$options['enabled']) {
            return 'disabled via extra.windows-ext-ignorer.enabled';
        }

        if (filter_var($this->env[self::ENV_DISABLE] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return 'disabled via ' . self::ENV_DISABLE;
        }

        $signals = $this->productionSignals();
        if ($signals === [] || $options['guard'] === 'off') {
            return null;
        }

        $list = implode(', ', $signals);
        if ($options['guard'] === 'disable') {
            return "production-like environment detected ({$list}) and guard is \"disable\"";
        }

        $warnings[] = "production-like environment detected ({$list}); this plugin is meant for local Windows development. "
            . 'Set extra.windows-ext-ignorer.guard to "off" to silence or "disable" to turn the plugin off here.';

        return null;
    }

    /** @return list<string> */
    private function productionSignals(): array
    {
        $signals = [];

        $appEnv = strtolower((string) ($this->env['APP_ENV'] ?? ''));
        if (in_array($appEnv, ['production', 'prod', 'staging'], true)) {
            $signals[] = "APP_ENV={$appEnv}";
        }
        if (filter_var($this->env['COMPOSER_NO_DEV'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $signals[] = 'COMPOSER_NO_DEV';
        }
        if (in_array('--no-dev', $this->argv, true)) {
            $signals[] = '--no-dev';
        }
        if (filter_var($this->env['CI'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $signals[] = 'CI';
        }

        return $signals;
    }

    /**
     * @param array<string,mixed> $extra
     * @param list<string>        $warnings
     * @return array<string,mixed>
     */
    private function parseOptions(array $extra, string $label, array &$warnings): array
    {
        if (!array_key_exists('windows-ext-ignorer', $extra)) {
            return [];
        }

        $raw = $extra['windows-ext-ignorer'];
        if (!is_array($raw)) {
            $warnings[] = "{$label}: extra.windows-ext-ignorer must be an object; ignoring it.";
            return [];
        }

        $options = [];
        foreach (['enabled', 'only-missing', 'strict-root'] as $key) {
            if (!array_key_exists($key, $raw)) {
                continue;
            }
            if (is_bool($raw[$key])) {
                $options[$key] = $raw[$key];
            } else {
                $warnings[] = "{$label}: extra.windows-ext-ignorer.{$key} must be true or false; ignoring it.";
            }
        }
        if (array_key_exists('guard', $raw)) {
            if (in_array($raw['guard'], ['warn', 'disable', 'off'], true)) {
                $options['guard'] = $raw['guard'];
            } else {
                $warnings[] = "{$label}: extra.windows-ext-ignorer.guard must be \"warn\", \"disable\" or \"off\"; ignoring it.";
            }
        }

        return $options;
    }

    /**
     * @param array<string,mixed> $extra
     * @param list<string>        $warnings
     * @return array<string,string|false> normalised name => version (false removes a default)
     */
    private function parseExtensions(array $extra, string $label, array &$warnings): array
    {
        if (!array_key_exists('ignored-extensions', $extra)) {
            return [];
        }

        $raw = $extra['ignored-extensions'];
        if (!is_array($raw)) {
            $warnings[] = "{$label}: extra.ignored-extensions must be an object or list; ignoring it.";
            return [];
        }

        $parsed = [];
        foreach ($raw as $key => $value) {
            if (is_int($key) && is_string($value) && trim($value) !== '') {
                $name = $value;
                $version = self::DEFAULT_VERSION;
            } elseif (is_string($key) && trim($key) !== '' && $value === false) {
                $name = $key;
                $version = false;
            } elseif (is_string($key) && trim($key) !== '' && is_string($value) && $this->isValidVersion($value)) {
                $name = $key;
                $version = $value;
            } else {
                $entry = json_encode([$key => $value]);
                $warnings[] = "{$label}: extra.ignored-extensions: skipping invalid entry {$entry} "
                    . '(expected "ext-name": "1.0.0", "ext-name": false, or a plain name in a list).';
                continue;
            }

            $normalized = $this->normalize($name);
            if (!$this->isValidPlatformName($normalized)) {
                $warnings[] = "{$label}: extra.ignored-extensions: skipping invalid extension name \"{$name}\" "
                    . '(letters, digits, "-", "_" and "." only, e.g. "ext-sockets").';
                continue;
            }

            $parsed[$normalized] = $version;
        }

        return $parsed;
    }

    private function isValidVersion(string $version): bool
    {
        try {
            (new VersionParser())->normalize($version);
            return true;
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /** Composer's platform package name rule for ext-* and lib-* packages. */
    private function isValidPlatformName(string $name): bool
    {
        return preg_match('/^(?:ext|lib)-[a-z0-9](?:[_.-]?[a-z0-9]+)*$/', $name) === 1;
    }

    private function normalize(string $name): string
    {
        // Same mapping Composer uses for loaded extensions: lower-case, whitespace becomes a dash ("Zend OPcache" => zend-opcache).
        $name = strtolower((string) preg_replace('/\s+/', '-', trim($name)));

        return str_starts_with($name, 'ext-') || str_starts_with($name, 'lib-') ? $name : 'ext-' . $name;
    }
}

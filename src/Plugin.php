<?php

namespace Masgeek;

use Composer\Composer;
use Composer\EventDispatcher\Event;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Plugin\PluginEvents;
use Composer\Plugin\PluginInterface;
use Composer\Semver\VersionParser;
use UnexpectedValueException;

class Plugin implements PluginInterface, EventSubscriberInterface
{
    private Composer $composer;
    private IOInterface $io;

    /** @var array<string,string> */
    private array $defaultIgnoredExtensions = [
        'ext-pcntl' => '1.0.0',
        'ext-posix' => '1.0.0',
    ];

    public function activate(Composer $composer, IOInterface $io): void
    {
        $this->composer = $composer;
        $this->io = $io;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PluginEvents::INIT => ['onInit'],
        ];
    }

    public function onInit(Event $event): void
    {
        if (!$this->isWindows()) {
            return;
        }

        $this->log('<info>➡️  Initializing Windows extension overrides</info>');

        $this->applyPlatformOverrides($this->getIgnoredExtensionsFromComposerJson());
    }

    /**
     * Inject fake extensions into Composer config to bypass missing requirements.
     * Existing `config.platform` entries (including `false`) are never overwritten.
     *
     * @param array<string,string> $ignoredExtensions
     */
    private function applyPlatformOverrides(array $ignoredExtensions): void
    {
        $config = $this->composer->getConfig();
        $platformOverrides = $config->get('platform') ?? [];
        $changed = false;

        foreach ($ignoredExtensions as $ext => $version) {
            if (array_key_exists($ext, $platformOverrides)) {
                $existing = $platformOverrides[$ext] === false ? 'disabled' : (string) $platformOverrides[$ext];
                $this->log("<info>✔️  {$ext} already configured ({$existing}), leaving as is</info>");
                continue;
            }

            $platformOverrides[$ext] = $version;
            $changed = true;
            $this->log("<comment>🛠️  Spoofing missing extension: {$ext}={$version}</comment>");
        }

        if (!$changed) {
            return;
        }

        $config->merge([
            'config' => [
                'platform' => $platformOverrides,
            ],
        ]);

        $this->log('<info>✅ Platform config updated successfully.</info>');
    }

    public function deactivate(Composer $composer, IOInterface $io): void
    {
        // Nothing to clean up: overrides only live in Composer's in-memory config.
    }

    public function uninstall(Composer $composer, IOInterface $io): void
    {
        // Nothing to clean up: the plugin never writes to disk.
    }

    /**
     * Reads `extra.ignored-extensions` from composer.json and merges with defaults.
     * Invalid entries are reported and skipped.
     *
     * @return array<string,string>
     */
    private function getIgnoredExtensionsFromComposerJson(): array
    {
        $extra = $this->composer->getPackage()->getExtra();

        if (!array_key_exists('ignored-extensions', $extra)) {
            return $this->defaultIgnoredExtensions;
        }

        $configured = $extra['ignored-extensions'];

        if (!is_array($configured)) {
            $this->warn('extra.ignored-extensions must be an object mapping extension names to versions; ignoring it.');
            return $this->defaultIgnoredExtensions;
        }

        $valid = [];
        foreach ($configured as $ext => $version) {
            if (!is_string($ext) || !is_string($version) || !$this->isValidVersion($version)) {
                $label = is_string($ext) ? $ext : json_encode($ext);
                $this->warn("extra.ignored-extensions: skipping invalid entry {$label} (expected \"ext-name\": \"1.0.0\" with a valid version).");
                continue;
            }
            $valid[strtolower($ext)] = $version;
        }

        if ($valid !== []) {
            $this->log('<comment>🔧 Found ignored-extensions in composer.json:</comment> ' . json_encode($valid));
        }

        return array_merge($this->defaultIgnoredExtensions, $valid);
    }

    /** Diagnostic output: stderr, verbose only, so command stdout (e.g. JSON) stays clean. */
    private function log(string $message): void
    {
        $this->io->writeError($message, true, IOInterface::VERBOSE);
    }

    private function warn(string $message): void
    {
        $this->io->writeError("<warning>windows-ext-ignorer: {$message}</warning>");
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

    protected function isWindows(): bool
    {
        return PHP_OS_FAMILY === 'Windows';
    }
}

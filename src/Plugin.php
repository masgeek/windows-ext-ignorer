<?php

namespace Masgeek;

use Composer\Composer;
use Composer\EventDispatcher\Event;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Plugin\Capability\CommandProvider as CommandProviderCapability;
use Composer\Plugin\Capable;
use Composer\Plugin\PluginEvents;
use Composer\Plugin\PluginInterface;

class Plugin implements PluginInterface, EventSubscriberInterface, Capable
{
    private Composer $composer;
    private IOInterface $io;

    /** @var array<string,true> Platform keys injected by this plugin in the current process. */
    private static array $injected = [];

    /** @return list<string> */
    public static function injectedExtensions(): array
    {
        return array_keys(self::$injected);
    }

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

    public function getCapabilities(): array
    {
        return [
            CommandProviderCapability::class => CommandProvider::class,
        ];
    }

    public function onInit(Event $event): void
    {
        if (!$this->isWindows()) {
            return;
        }

        $this->log('<info>➡️  Initializing Windows extension overrides</info>');

        $resolution = $this->createResolver()->resolveForComposer($this->composer, $this->globalExtra());

        foreach ($resolution['warnings'] as $warning) {
            $this->warn($warning);
        }

        if (!$resolution['enabled']) {
            $this->log("<comment>⏸️  Plugin inactive: {$resolution['disabledReason']}</comment>");
            return;
        }

        $this->applyPlatformOverrides($resolution['entries']);
    }

    /**
     * Inject fake extensions into Composer config to bypass missing requirements.
     *
     * @param list<array{name:string,version:string,source:string,apply:bool,reason:?string}> $entries
     */
    private function applyPlatformOverrides(array $entries): void
    {
        $config = $this->composer->getConfig();
        $platformOverrides = $config->get('platform') ?? [];
        $changed = false;

        foreach ($entries as $entry) {
            if (!$entry['apply']) {
                $this->log("<info>✔️  {$entry['name']}: not spoofed ({$entry['reason']})</info>");
                continue;
            }

            $platformOverrides[$entry['name']] = $entry['version'];
            self::$injected[$entry['name']] = true;
            $changed = true;
            $this->log("<comment>🛠️  Spoofing missing extension: {$entry['name']}={$entry['version']}</comment>");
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

    /** Seam for tests: the resolver with real runtime inputs (loaded extensions, env, argv). */
    protected function createResolver(): ExtensionResolver
    {
        return ExtensionResolver::forRuntime();
    }

    /**
     * Seam for tests: `extra` of the global Composer home composer.json (null = read it from disk).
     *
     * @return array<string,mixed>|null
     */
    protected function globalExtra(): ?array
    {
        return null;
    }

    protected function isWindows(): bool
    {
        return PHP_OS_FAMILY === 'Windows';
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
}

<?php

namespace Masgeek\Tests;

use Composer\Composer;
use Composer\Config;
use Composer\EventDispatcher\Event;
use Composer\IO\IOInterface;
use Composer\Package\Link;
use Composer\Package\RootPackageInterface;
use Masgeek\CommandProvider;
use Masgeek\ExtensionResolver;
use Masgeek\Plugin;
use PHPUnit\Framework\TestCase;

class PluginTest extends TestCase
{
    /** @var list<string> */
    private array $messages = [];

    /**
     * Runs the plugin's INIT handler and returns the resulting `config.platform`.
     *
     * @param array<string,mixed> $extra
     * @param array<string,mixed> $platform
     * @param list<string>        $loaded     extensions reported as loaded
     * @param array<string,mixed> $env
     * @param array<string,mixed> $globalExtra
     * @param list<string>        $requires
     * @return array<string,mixed>
     */
    private function applyPlugin(
        bool $windows,
        array $extra = [],
        array $platform = [],
        array $loaded = [],
        array $env = [],
        array $globalExtra = [],
        array $requires = [],
        ?IOInterface $io = null
    ): array {
        $config = new Config(false);
        if ($platform !== []) {
            $config->merge(['config' => ['platform' => $platform]]);
        }

        $links = array_map(function (string $name): Link {
            $link = $this->createMock(Link::class);
            $link->method('getTarget')->willReturn($name);
            return $link;
        }, $requires);

        $package = $this->createMock(RootPackageInterface::class);
        $package->method('getExtra')->willReturn($extra);
        $package->method('getRequires')->willReturn($links);

        $composer = $this->createMock(Composer::class);
        $composer->method('getConfig')->willReturn($config);
        $composer->method('getPackage')->willReturn($package);

        if ($io === null) {
            $io = $this->createMock(IOInterface::class);
            $io->method('writeError')->willReturnCallback(function ($message): void {
                $this->messages[] = (string) $message;
            });
        }

        $plugin = new class ($windows, $loaded, $env, $globalExtra) extends Plugin {
            public function __construct(
                private bool $windows,
                private array $loaded,
                private array $env,
                private array $globalExtraData
            ) {
            }

            protected function isWindows(): bool
            {
                return $this->windows;
            }

            protected function createResolver(): ExtensionResolver
            {
                return new ExtensionResolver(fn (string $e): bool => in_array($e, $this->loaded, true), $this->env, []);
            }

            protected function globalExtra(): ?array
            {
                return $this->globalExtraData;
            }
        };

        $plugin->activate($composer, $io);
        $plugin->onInit(new Event('init'));

        return $config->get('platform');
    }

    private function warnings(): array
    {
        return array_values(array_filter($this->messages, static fn (string $m): bool => str_contains($m, '<warning>')));
    }

    public function testNoOpOnNonWindows(): void
    {
        $this->assertSame([], $this->applyPlugin(false));
    }

    public function testDefaultsAppliedOnWindows(): void
    {
        $this->assertSame(['ext-pcntl' => '1.0.0', 'ext-posix' => '1.0.0'], $this->applyPlugin(true));
    }

    public function testProjectExtensionsMergedOverDefaults(): void
    {
        $platform = $this->applyPlugin(true, ['ignored-extensions' => ['ext-sockets' => '2.0.0', 'ext-posix' => '3.0.0']]);

        $this->assertSame(['ext-pcntl' => '1.0.0', 'ext-posix' => '3.0.0', 'ext-sockets' => '2.0.0'], $platform);
    }

    public function testGlobalExtensionsAreAppliedAndProjectWins(): void
    {
        $platform = $this->applyPlugin(
            true,
            ['ignored-extensions' => ['ext-sockets' => '9.0.0']],
            globalExtra: ['ignored-extensions' => ['ext-sockets' => '2.0.0', 'ext-gd' => '1.1.0']]
        );

        $this->assertSame('9.0.0', $platform['ext-sockets']);
        $this->assertSame('1.1.0', $platform['ext-gd']);
    }

    public function testExistingPlatformEntriesAreNeverOverwritten(): void
    {
        $platform = $this->applyPlugin(true, platform: ['ext-pcntl' => '9.9.9', 'ext-posix' => false]);

        $this->assertSame(['ext-pcntl' => '9.9.9', 'ext-posix' => false], $platform);
    }

    public function testLoadedExtensionsAreNotSpoofed(): void
    {
        $platform = $this->applyPlugin(true, loaded: ['posix']);

        $this->assertSame(['ext-pcntl' => '1.0.0'], $platform);
    }

    public function testInvalidEntriesAreSkippedWithWarning(): void
    {
        $platform = $this->applyPlugin(true, ['ignored-extensions' => ['ext-gd' => 1]]);

        $this->assertSame(['ext-pcntl' => '1.0.0', 'ext-posix' => '1.0.0'], $platform);
        $this->assertCount(1, $this->warnings());
    }

    public function testDisabledByEnvironmentVariable(): void
    {
        $platform = $this->applyPlugin(true, env: [ExtensionResolver::ENV_DISABLE => '1']);

        $this->assertSame([], $platform);
    }

    public function testProductionGuardWarnsButStillApplies(): void
    {
        $platform = $this->applyPlugin(true, env: ['APP_ENV' => 'production']);

        $this->assertCount(2, $platform);
        $this->assertCount(1, $this->warnings());
    }

    public function testStrictRootKeepsRootRequirementsUnspoofed(): void
    {
        $platform = $this->applyPlugin(
            true,
            ['windows-ext-ignorer' => ['strict-root' => true]],
            requires: ['ext-pcntl']
        );

        $this->assertSame(['ext-posix' => '1.0.0'], $platform);
    }

    public function testNothingIsWrittenToStdout(): void
    {
        $io = $this->createMock(IOInterface::class);
        $io->expects($this->never())->method('write');

        $this->applyPlugin(true, io: $io);
    }

    public function testCapabilitiesRegisterCommandProvider(): void
    {
        $this->assertSame(
            [\Composer\Plugin\Capability\CommandProvider::class => CommandProvider::class],
            (new Plugin())->getCapabilities()
        );
        $this->assertCount(1, (new CommandProvider())->getCommands());
    }

    public function testLifecycleHooksAreNoOps(): void
    {
        $plugin = new Plugin();
        $composer = $this->createMock(Composer::class);
        $io = $this->createMock(IOInterface::class);
        $io->expects($this->never())->method('write');
        $io->expects($this->never())->method('writeError');

        $plugin->deactivate($composer, $io);
        $plugin->uninstall($composer, $io);
        $this->assertSame([\Composer\Plugin\PluginEvents::INIT => ['onInit']], Plugin::getSubscribedEvents());
    }

    public function testInjectedExtensionsAreTracked(): void
    {
        $this->applyPlugin(true);

        $this->assertContains('ext-pcntl', Plugin::injectedExtensions());
        $this->assertContains('ext-posix', Plugin::injectedExtensions());
    }

    public function testRuntimeSeamsUseRealEnvironment(): void
    {
        $plugin = new class extends Plugin {
            public function exposedIsWindows(): bool
            {
                return $this->isWindows();
            }

            public function exposedResolver(): ExtensionResolver
            {
                return $this->createResolver();
            }

            public function exposedGlobalExtra(): ?array
            {
                return $this->globalExtra();
            }
        };

        $this->assertSame(PHP_OS_FAMILY === 'Windows', $plugin->exposedIsWindows());
        $this->assertInstanceOf(ExtensionResolver::class, $plugin->exposedResolver());
        $this->assertNull($plugin->exposedGlobalExtra());
    }
}

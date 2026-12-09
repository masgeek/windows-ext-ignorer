<?php

namespace Masgeek\Tests;

use Composer\Composer;
use Composer\Config;
use Composer\EventDispatcher\Event;
use Composer\IO\IOInterface;
use Composer\Package\RootPackageInterface;
use Masgeek\Plugin;
use PHPUnit\Framework\TestCase;

class PluginTest extends TestCase
{
    /**
     * Runs the plugin's INIT handler and returns the resulting `config.platform`.
     *
     * @param array<string,mixed> $extra
     * @param array<string,mixed> $platform
     * @return array<string,mixed>
     */
    private function applyPlugin(bool $windows, array $extra = [], array $platform = [], ?IOInterface $io = null): array
    {
        $config = new Config(false);
        if ($platform !== []) {
            $config->merge(['config' => ['platform' => $platform]]);
        }

        $package = $this->createMock(RootPackageInterface::class);
        $package->method('getExtra')->willReturn($extra);

        $composer = $this->createMock(Composer::class);
        $composer->method('getConfig')->willReturn($config);
        $composer->method('getPackage')->willReturn($package);

        $io ??= $this->createMock(IOInterface::class);

        $plugin = new class ($windows) extends Plugin {
            public function __construct(private bool $windows)
            {
            }

            protected function isWindows(): bool
            {
                return $this->windows;
            }
        };

        $plugin->activate($composer, $io);
        $plugin->onInit(new Event('init'));

        return $config->get('platform');
    }

    public function testNoOpOnNonWindows(): void
    {
        $this->assertSame([], $this->applyPlugin(false));
    }

    public function testDefaultsAppliedOnWindows(): void
    {
        $this->assertSame(['ext-pcntl' => '1.0.0', 'ext-posix' => '1.0.0'], $this->applyPlugin(true));
    }

    public function testComposerJsonExtensionsMergedOverDefaults(): void
    {
        $platform = $this->applyPlugin(true, ['ignored-extensions' => ['ext-sockets' => '2.0.0', 'ext-posix' => '3.0.0']]);

        $this->assertSame('2.0.0', $platform['ext-sockets']);
        $this->assertSame('3.0.0', $platform['ext-posix']);
        $this->assertSame('1.0.0', $platform['ext-pcntl']);
    }

    public function testExistingPlatformEntriesAreNeverOverwritten(): void
    {
        $platform = $this->applyPlugin(true, [], ['ext-pcntl' => '9.9.9', 'ext-posix' => false]);

        $this->assertSame('9.9.9', $platform['ext-pcntl']);
        $this->assertFalse($platform['ext-posix']);
    }

    public function testInvalidEntriesAreSkippedWithWarning(): void
    {
        $io = $this->createMock(IOInterface::class);
        $messages = [];
        $io->method('writeError')->willReturnCallback(function ($message) use (&$messages): void {
            $messages[] = (string) $message;
        });

        $platform = $this->applyPlugin(true, ['ignored-extensions' => ['ext-sockets', 'ext-gd' => 1]], [], $io);

        $this->assertSame(['ext-pcntl' => '1.0.0', 'ext-posix' => '1.0.0'], $platform);
        $warnings = array_filter($messages, static fn (string $m): bool => str_contains($m, '<warning>'));
        $this->assertCount(2, $warnings);
    }

    public function testMalformedVersionStringIsSkippedWithWarning(): void
    {
        $io = $this->createMock(IOInterface::class);
        $messages = [];
        $io->method('writeError')->willReturnCallback(function ($message) use (&$messages): void {
            $messages[] = (string) $message;
        });

        $platform = $this->applyPlugin(
            true,
            ['ignored-extensions' => ['ext-gd' => 'not-a-version', 'ext-sockets' => '2.1.0']],
            [],
            $io
        );

        $this->assertArrayNotHasKey('ext-gd', $platform);
        $this->assertSame('2.1.0', $platform['ext-sockets']);
        $warnings = array_filter($messages, static fn (string $m): bool => str_contains($m, '<warning>'));
        $this->assertCount(1, $warnings);
    }

    public function testNonArrayExtraFallsBackToDefaults(): void
    {
        $this->assertSame(
            ['ext-pcntl' => '1.0.0', 'ext-posix' => '1.0.0'],
            $this->applyPlugin(true, ['ignored-extensions' => 'ext-sockets'])
        );
    }

    public function testNothingIsWrittenToStdout(): void
    {
        $io = $this->createMock(IOInterface::class);
        $io->expects($this->never())->method('write');

        $this->applyPlugin(true, [], [], $io);
    }
}

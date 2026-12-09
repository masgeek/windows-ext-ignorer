<?php

namespace Masgeek\Tests;

use Composer\Composer;
use Composer\Config;
use Masgeek\ExtensionResolver;
use PHPUnit\Framework\TestCase;

class ExtensionResolverTest extends TestCase
{
    /**
     * @param list<string>        $loaded
     * @param array<string,mixed> $env
     * @param list<string>        $argv
     */
    private function resolver(array $loaded = [], array $env = [], array $argv = []): ExtensionResolver
    {
        return new ExtensionResolver(fn (string $e): bool => in_array($e, $loaded, true), $env, $argv);
    }

    /** @return array<string,array{version:string,source:string,apply:bool,reason:?string}> */
    private function byName(array $resolution): array
    {
        $out = [];
        foreach ($resolution['entries'] as $entry) {
            $out[$entry['name']] = $entry;
        }
        return $out;
    }

    public function testListSyntaxUsesDefaultVersionAndAddsExtPrefix(): void
    {
        $r = $this->byName($this->resolver()->resolve([], ['ignored-extensions' => ['Sockets', 'ext-GD']], [], []));

        $this->assertSame('1.0.0', $r['ext-sockets']['version']);
        $this->assertSame('project', $r['ext-sockets']['source']);
        $this->assertArrayHasKey('ext-gd', $r);
    }

    public function testWhitespaceBecomesDashAndInvalidNamesAreSkipped(): void
    {
        $r = $this->resolver()->resolve([], ['ignored-extensions' => ['Zend OPcache', 'ext-', 'ext-a b!', '-']], [], []);
        $byName = $this->byName($r);

        $this->assertArrayHasKey('ext-zend-opcache', $byName);
        $this->assertArrayNotHasKey('ext-', $byName);
        $this->assertCount(3, $r['warnings']);
    }

    public function testLibPrefixIsKept(): void
    {
        $r = $this->byName($this->resolver()->resolve([], ['ignored-extensions' => ['lib-curl' => '8.0.0']], [], []));

        $this->assertSame('8.0.0', $r['lib-curl']['version']);
        $this->assertTrue($r['lib-curl']['apply']);
    }

    public function testMalformedVersionIsSkippedWithWarning(): void
    {
        $r = $this->resolver()->resolve([], ['ignored-extensions' => ['ext-gd' => 'not-a-version', 'ext-sockets' => '2.1.0']], [], []);
        $byName = $this->byName($r);

        $this->assertArrayNotHasKey('ext-gd', $byName);
        $this->assertSame('2.1.0', $byName['ext-sockets']['version']);
        $this->assertCount(1, $r['warnings']);
    }

    public function testFalseRemovesADefault(): void
    {
        $r = $this->byName($this->resolver()->resolve([], ['ignored-extensions' => ['ext-posix' => false]], [], []));

        $this->assertTrue($r['ext-pcntl']['apply']);
        $this->assertFalse($r['ext-posix']['apply']);
        $this->assertSame('removed by project config', $r['ext-posix']['reason']);
    }

    public function testProjectCanReAddWhatGlobalRemoved(): void
    {
        $r = $this->byName($this->resolver()->resolve(
            ['ignored-extensions' => ['ext-posix' => false]],
            ['ignored-extensions' => ['ext-posix' => '2.0.0']],
            [],
            []
        ));

        $this->assertTrue($r['ext-posix']['apply']);
        $this->assertSame('project', $r['ext-posix']['source']);
    }

    public function testOnlyMissingCanBeTurnedOff(): void
    {
        $extra = ['windows-ext-ignorer' => ['only-missing' => false]];
        $r = $this->byName($this->resolver(['posix'])->resolve([], $extra, [], []));

        $this->assertTrue($r['ext-posix']['apply']);
    }

    public function testLoadedExtensionIsSkippedByDefault(): void
    {
        $r = $this->byName($this->resolver(['posix'])->resolve([], [], [], []));

        $this->assertFalse($r['ext-posix']['apply']);
        $this->assertSame('extension is loaded', $r['ext-posix']['reason']);
    }

    public function testEnabledFalseDisablesPlugin(): void
    {
        $r = $this->resolver()->resolve([], ['windows-ext-ignorer' => ['enabled' => false]], [], []);

        $this->assertFalse($r['enabled']);
        $this->assertSame([], $r['entries']);
    }

    public function testGlobalOptionsApplyAndProjectOverridesThem(): void
    {
        $global = ['windows-ext-ignorer' => ['enabled' => false]];

        $this->assertFalse($this->resolver()->resolve($global, [], [], [])['enabled']);
        $this->assertTrue($this->resolver()->resolve($global, ['windows-ext-ignorer' => ['enabled' => true]], [], [])['enabled']);
    }

    public function testGuardSignals(): void
    {
        $cases = [
            'APP_ENV' => [['APP_ENV' => 'Production'], []],
            'COMPOSER_NO_DEV' => [['COMPOSER_NO_DEV' => '1'], []],
            '--no-dev' => [[], ['composer', 'install', '--no-dev']],
            'CI' => [['CI' => 'true'], []],
        ];

        foreach ($cases as $label => [$env, $argv]) {
            $r = $this->resolver([], $env, $argv)->resolve([], [], [], []);

            $this->assertTrue($r['enabled'], $label);
            $this->assertCount(1, $r['warnings'], $label);
        }
    }

    public function testLoadGlobalExtraReadsComposerHome(): void
    {
        $home = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wei-' . uniqid();
        mkdir($home);
        $composer = $this->createStub(Composer::class);
        $config = new Config(false);
        $config->merge(['config' => ['home' => $home]]);
        $composer->method('getConfig')->willReturn($config);

        try {
            $this->assertSame([], ExtensionResolver::loadGlobalExtra($composer));

            file_put_contents($home . '/composer.json', '{"extra":{"ignored-extensions":["sockets"]}}');
            $this->assertSame(['ignored-extensions' => ['sockets']], ExtensionResolver::loadGlobalExtra($composer));

            file_put_contents($home . '/composer.json', 'not json');
            $this->assertSame([], ExtensionResolver::loadGlobalExtra($composer));
        } finally {
            @unlink($home . '/composer.json');
            @rmdir($home);
        }
    }

    public function testGuardModes(): void
    {
        $env = ['CI' => 'true'];

        $off = $this->resolver([], $env)->resolve([], ['windows-ext-ignorer' => ['guard' => 'off']], [], []);
        $this->assertSame([], $off['warnings']);
        $this->assertTrue($off['enabled']);

        $disable = $this->resolver([], $env)->resolve([], ['windows-ext-ignorer' => ['guard' => 'disable']], [], []);
        $this->assertFalse($disable['enabled']);
    }

    public function testInvalidOptionsWarn(): void
    {
        $extra = ['windows-ext-ignorer' => ['enabled' => 'yes', 'guard' => 'maybe']];
        $r = $this->resolver()->resolve([], $extra, [], []);

        $this->assertCount(2, $r['warnings']);
        $this->assertTrue($r['enabled']);
    }

    public function testNonArrayConfigWarns(): void
    {
        $r = $this->resolver()->resolve(
            [],
            ['windows-ext-ignorer' => 'on', 'ignored-extensions' => 'ext-sockets'],
            [],
            []
        );

        $this->assertCount(2, $r['warnings']);
        $this->assertCount(2, $r['entries']);
    }

    public function testExistingPlatformReasons(): void
    {
        $r = $this->byName($this->resolver()->resolve([], [], [], ['ext-pcntl' => '5.0.0', 'ext-posix' => false]));

        $this->assertSame('already set in config.platform', $r['ext-pcntl']['reason']);
        $this->assertSame('platform package disabled in config.platform', $r['ext-posix']['reason']);
    }

    public function testForRuntimeDetectsLoadedExtensionsByComposerName(): void
    {
        $r = $this->byName(ExtensionResolver::forRuntime()->resolve([], ['ignored-extensions' => ['ext-json' => '9.9.9']], [], []));

        $this->assertFalse($r['ext-json']['apply']);
        $this->assertSame('extension is loaded', $r['ext-json']['reason']);
    }

    public function testResolveForComposerIgnoresGivenPlatformKeys(): void
    {
        $config = new Config(false);
        $config->merge(['config' => ['platform' => ['ext-pcntl' => '1.0.0', 'ext-posix' => '7.0.0']]]);
        $package = $this->createStub(\Composer\Package\RootPackageInterface::class);
        $package->method('getExtra')->willReturn([]);
        $composer = $this->createStub(Composer::class);
        $composer->method('getConfig')->willReturn($config);
        $composer->method('getPackage')->willReturn($package);

        $r = $this->byName($this->resolver()->resolveForComposer($composer, [], ['ext-pcntl']));

        $this->assertTrue($r['ext-pcntl']['apply']);
        $this->assertFalse($r['ext-posix']['apply']);
    }
}

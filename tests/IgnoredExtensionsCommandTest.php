<?php

namespace Masgeek\Tests;

use Composer\Composer;
use Composer\Config;
use Composer\Package\RootPackageInterface;
use Masgeek\IgnoredExtensionsCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

class IgnoredExtensionsCommandTest extends TestCase
{
    private string $home;

    protected function setUp(): void
    {
        $this->home = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wei-cmd-' . uniqid();
        mkdir($this->home);
    }

    protected function tearDown(): void
    {
        @unlink($this->home . '/composer.json');
        @rmdir($this->home);
    }

    /** @param array<string,mixed> $extra */
    private function run_(array $extra): CommandTester
    {
        $config = new Config(false);
        $config->merge(['config' => ['home' => $this->home]]);

        $package = $this->createStub(RootPackageInterface::class);
        $package->method('getExtra')->willReturn($extra);

        $composer = $this->createStub(Composer::class);
        $composer->method('getConfig')->willReturn($config);
        $composer->method('getPackage')->willReturn($package);

        // BaseCommand::initialize() boots a real Composer application; the test injects its own instance instead.
        $command = new class extends IgnoredExtensionsCommand {
            protected function initialize(InputInterface $input, OutputInterface $output): void
            {
            }
        };
        $command->setApplication(new \Composer\Console\Application());
        $command->setComposer($composer);

        $tester = new CommandTester($command);
        $tester->execute([]);

        return $tester;
    }

    public function testPrintsTableOfExtensions(): void
    {
        $tester = $this->run_(['ignored-extensions' => ['ext-sockets-demo' => '2.0.0']]);
        $display = $tester->getDisplay();

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('OS: ' . PHP_OS_FAMILY, $display);
        $this->assertStringContainsString('ext-pcntl', $display);
        $this->assertStringContainsString('ext-sockets-demo', $display);
        $this->assertStringContainsString('project', $display);
    }

    public function testShowsWarningsForInvalidConfig(): void
    {
        $display = $this->run_(['ignored-extensions' => ['ext-gd' => 'not-a-version']])->getDisplay();

        $this->assertStringContainsString('skipping invalid entry', $display);
    }

    public function testReportsWhenPluginIsDisabled(): void
    {
        $tester = $this->run_(['windows-ext-ignorer' => ['enabled' => false]]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Plugin inactive: disabled via extra.windows-ext-ignorer.enabled', $tester->getDisplay());
    }
}

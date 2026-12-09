<?php

namespace Masgeek;

use Composer\Command\BaseCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `composer ignored-extensions`: shows which extensions would be spoofed and why, on any OS.
 *
 * @codeCoverageIgnore Thin console wrapper around ExtensionResolver (covered by its tests).
 */
class IgnoredExtensionsCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this
            ->setName('ignored-extensions')
            ->setDescription('Show which platform extensions windows-ext-ignorer spoofs, and why');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $resolution = ExtensionResolver::forRuntime()->resolveForComposer($this->requireComposer(), null, Plugin::injectedExtensions());

        $output->writeln('OS: ' . PHP_OS_FAMILY . (PHP_OS_FAMILY === 'Windows' ? '' : ' (plugin only acts on Windows)'));

        foreach ($resolution['warnings'] as $warning) {
            $output->writeln("<warning>{$warning}</warning>");
        }

        if (!$resolution['enabled']) {
            $output->writeln("<comment>Plugin inactive: {$resolution['disabledReason']}</comment>");
            return self::SUCCESS;
        }

        $rows = array_map(
            static fn (array $e): array => [
                $e['name'],
                $e['version'],
                $e['source'],
                $e['apply'] ? '<info>spoof</info>' : "skip: {$e['reason']}",
            ],
            $resolution['entries']
        );

        (new Table($output))
            ->setHeaders(['Extension', 'Version', 'Source', 'Action'])
            ->setRows($rows)
            ->render();

        return self::SUCCESS;
    }
}

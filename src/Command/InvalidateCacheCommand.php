<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Command;

use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `nowo:instance-settings:cache:invalidate` (1.27): deletes the shared generation token of `process_cache`, so every
 * process and server loads the settings again on its next unit of work. Run it after a change the bundle cannot see:
 * raw SQL, a Doctrine migration that writes setting rows, a database restore. Always registered; a no-op while
 * `process_cache.enabled` is false.
 */
#[AsCommand(name: self::NAME, description: 'Make every process reload the instance settings (process_cache).')]
final class InvalidateCacheCommand extends Command
{
    /** Command name. */
    public const NAME = 'nowo:instance-settings:cache:invalidate';

    /**
     * @param SettingsGeneration $generation the shared token
     */
    public function __construct(
        private readonly SettingsGeneration $generation,
    ) {
        parent::__construct();
    }

    /**
     * Deletes the token; fails when the pool did not delete it.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->generation->isEnabled()) {
            $io->note('nowo_instance_settings.process_cache is disabled: nothing to invalidate.');

            return Command::SUCCESS;
        }
        if (!$this->generation->tryInvalidate()) {
            $io->error('The process cache pool did not delete the generation token. Other processes keep their settings until process_cache.max_age.');

            return Command::FAILURE;
        }
        $io->success('Instance settings cache invalidated: every process reloads the settings on its next unit of work.');

        return Command::SUCCESS;
    }
}

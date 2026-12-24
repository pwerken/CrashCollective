<?php
declare(strict_types=1);

namespace App\Command;

use App\Startup\ContainerStartupCoordinator;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;

class StartupCommand extends Command
{
    /**
     * @param \App\Startup\ContainerStartupCoordinator $coordinator Startup coordinator.
     */
    public function __construct(
        private ContainerStartupCoordinator $coordinator,
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Prepare persistent state before application processes start.';
    }

    /**
     * Run the single application startup coordinator.
     *
     * @param \Cake\Console\Arguments $args Command arguments.
     * @param \Cake\Console\ConsoleIo $io Console output.
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $this->coordinator->run();
        $io->success('Application startup preparation completed.');

        return static::CODE_SUCCESS;
    }
}

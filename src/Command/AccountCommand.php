<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\Locator\LocatorAwareTrait;

class AccountCommand extends Command
{
    use LocatorAwareTrait;

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'List local CrashCollective accounts.';
    }

    /**
     * @inheritDoc
     */
    public function buildOptionParser(
        ConsoleOptionParser $parser,
    ): ConsoleOptionParser {
        return $parser->addArgument('action', [
            'help' => 'Account action. Only "list" is supported.',
            'required' => false,
            'default' => 'list',
            'choices' => ['list'],
        ]);
    }

    /**
     * List local accounts for operator bootstrap.
     *
     * @param \Cake\Console\Arguments $args Command arguments.
     * @param \Cake\Console\ConsoleIo $io Console output.
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = $this->fetchTable('Accounts');
        $rows = $accounts->find()
            ->select([
                'id',
                'commander_display_name',
                'is_admin',
                'created_at',
            ])
            ->orderByAsc('id')
            ->all();

        $table = [
            ['ID', 'Commander', 'Admin', 'Created'],
        ];
        foreach ($rows as $account) {
            $table[] = [
                $account->id,
                (string)($account->commander_display_name ?? ''),
                $account->is_admin ? 'yes' : 'no',
                $account->created_at?->toDateTimeString() ?? '',
            ];
        }
        $io->helper('Table')->output($table);

        return static::CODE_SUCCESS;
    }
}

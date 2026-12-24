<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\Locator\LocatorAwareTrait;

class AdminCommand extends Command
{
    use LocatorAwareTrait;

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Grant or revoke site administrator access.';
    }

    /**
     * @inheritDoc
     */
    public function buildOptionParser(
        ConsoleOptionParser $parser,
    ): ConsoleOptionParser {
        return $parser
            ->addArgument('action', [
                'help' => 'The administrator action.',
                'required' => true,
                'choices' => ['grant', 'revoke'],
            ])
            ->addArgument('account_id', [
                'help' => 'The local account ID.',
                'required' => true,
            ]);
    }

    /**
     * Change one account administrator grant.
     *
     * @param \Cake\Console\Arguments $args Command arguments.
     * @param \Cake\Console\ConsoleIo $io Console output.
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $action = (string)$args->getArgument('action');
        $accountId = (string)$args->getArgument('account_id');
        if (
            filter_var(
                $accountId,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]],
            ) === false
        ) {
            $io->error('The account_id argument shall be a positive integer.');

            return static::CODE_ERROR;
        }

        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = $this->fetchTable('Accounts');
        try {
            $account = $accounts->get((int)$accountId);
        } catch (RecordNotFoundException) {
            $io->error(sprintf('Account %d does not exist.', $accountId));

            return static::CODE_ERROR;
        }
        $grant = $action === 'grant';
        $accounts->patchEntity(
            $account,
            ['is_admin' => $grant],
            ['accessibleFields' => ['is_admin' => true]],
        );
        $accounts->saveOrFail($account);
        $io->success(sprintf(
            '%s site administrator access for account %d.',
            $grant ? 'Granted' : 'Revoked',
            $account->id,
        ));

        return static::CODE_SUCCESS;
    }
}

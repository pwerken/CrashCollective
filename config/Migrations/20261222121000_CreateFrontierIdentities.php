<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateFrontierIdentities extends BaseMigration
{
    /**
     * Create the one-to-one Frontier account link.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('frontier_identities')
            ->addColumn('account_id', 'integer')
            ->addColumn('subject', 'string', ['limit' => 255])
            ->addColumn('created_at', 'datetime')
            ->addIndex(
                ['account_id'],
                [
                    'unique' => true,
                    'name' => 'frontier_identities_account_unique',
                ],
            )
            ->addIndex(
                ['subject'],
                [
                    'unique' => true,
                    'name' => 'frontier_identities_subject_unique',
                ],
            )
            ->addForeignKey(
                'account_id',
                'accounts',
                'id',
                ['delete' => 'CASCADE'],
            )
            ->create();
    }
}

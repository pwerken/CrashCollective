<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class RemoveShareRules extends BaseMigration
{
    /**
     * Make crash membership the only bookmark sharing control.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('crash_deposit_shares_new', [
            'id' => false,
            'primary_key' => ['source_deposit_id', 'crash_id'],
        ])
            ->addColumn('source_deposit_id', 'integer')
            ->addColumn('crash_id', 'integer')
            ->addColumn('crash_deposit_id', 'integer')
            ->addIndex(['crash_id'], [
                'name' => 'crash_deposit_shares_crash_lookup_new',
            ])
            ->addIndex(['crash_deposit_id'], [
                'name' => 'crash_deposit_shares_copy_lookup_new',
            ])
            ->addForeignKey('source_deposit_id', 'deposits', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('crash_id', 'crashes', 'id', [
                'delete' => 'CASCADE',
            ])
            ->addForeignKey('crash_deposit_id', 'deposits', 'id', [
                'delete' => 'CASCADE',
            ])
            ->create();
        $this->execute(
            'INSERT INTO crash_deposit_shares_new ('
            . 'source_deposit_id, crash_id, crash_deposit_id'
            . ') SELECT source_deposit_id, crash_id, crash_deposit_id '
            . 'FROM crash_deposit_shares',
        );
        $this->table('crash_deposit_shares')->drop()->save();
        $this->table('crash_deposit_shares_new')
            ->rename('crash_deposit_shares')
            ->save();
        $this->table('share_include_rules')->drop()->save();
    }
}

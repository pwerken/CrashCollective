<?php
declare(strict_types=1);

namespace App\Test\Fixture;

class AccountCommandAccountsFixture extends AbstractAccountsFixture
{
    public array $records = [
        [
            'id' => 900001,
            'frontier_subject' => 'account-command-test',
            'commander_display_name' => 'Account Command Commander',
            'plugin_feed_revision' => 0,
            'is_admin' => false,
            'created_at' => '2026-12-24 00:00:00',
            'updated_at' => '2026-12-24 00:00:00',
        ],
    ];
}

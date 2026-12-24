<?php
declare(strict_types=1);

namespace App\Test\Fixture;

class AdminCommandAccountsFixture extends AbstractAccountsFixture
{
    public array $records = [
        [
            'id' => 900002,
            'frontier_subject' => 'admin-command-test',
            'commander_display_name' => 'Admin Command Commander',
            'plugin_feed_revision' => 0,
            'is_admin' => false,
            'created_at' => '2026-12-24 00:00:00',
            'updated_at' => '2026-12-24 00:00:00',
        ],
    ];
}

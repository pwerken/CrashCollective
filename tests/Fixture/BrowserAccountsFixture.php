<?php
declare(strict_types=1);

namespace App\Test\Fixture;

class BrowserAccountsFixture extends AbstractAccountsFixture
{
    public array $records = [
        [
            'id' => 900003,
            'frontier_subject' => 'browser-account-subject',
            'commander_display_name' => 'Browser Commander',
            'plugin_feed_revision' => 0,
            'created_at' => '2026-12-20 00:00:00',
            'updated_at' => '2026-12-20 00:00:00',
        ],
        [
            'id' => 900004,
            'frontier_subject' => 'browser-other-account-subject',
            'commander_display_name' => 'Other Browser Commander',
            'plugin_feed_revision' => 0,
            'created_at' => '2026-12-20 00:00:00',
            'updated_at' => '2026-12-20 00:00:00',
        ],
    ];
}

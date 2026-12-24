<?php
declare(strict_types=1);

namespace App\Test\Fixture;

class SubmitAccountsFixture extends AbstractAccountsFixture
{
    public array $records = [
        [
            'id' => 900005,
            'frontier_subject' => 'submit-account-subject',
            'commander_display_name' => 'Test Commander',
            'plugin_feed_revision' => 0,
            'created_at' => '2026-12-20 00:00:00',
            'updated_at' => '2026-12-20 00:00:00',
        ],
    ];
}

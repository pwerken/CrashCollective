<?php
declare(strict_types=1);

use Migrations\BaseSeed;

class DevelopmentDataSeed extends BaseSeed
{
    /**
     * Seed repeatable local accounts, crashes, memberships, and bookmarks.
     *
     * @return void
     */
    public function run(): void
    {
        $timestamp = '2026-12-22 16:00:00';
        $accountRows = [
            [
                'frontier_subject' => 'development-owner',
                'commander_display_name' => 'Demo Pathfinder',
                'plugin_feed_revision' => 0,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'frontier_subject' => 'development-moderator',
                'commander_display_name' => 'Demo Surveyor',
                'plugin_feed_revision' => 0,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'frontier_subject' => 'development-member',
                'commander_display_name' => 'Demo Prospector',
                'plugin_feed_revision' => 0,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'frontier_subject' => 'development-outsider',
                'commander_display_name' => 'Demo Explorer',
                'plugin_feed_revision' => 0,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ];
        $this->table('accounts')->insertOrSkip($accountRows)->save();

        $accountIds = [];
        foreach ($accountRows as $accountRow) {
            $subject = $accountRow['frontier_subject'];
            $account = $this->fetchRow(
                "SELECT id FROM accounts WHERE frontier_subject = '{$subject}'",
            );
            if ($account === false) {
                throw new RuntimeException("Seed account {$subject} was not created.");
            }
            $accountIds[$subject] = (int)$account['id'];
        }
        $localAccount = $this->fetchRow(
            "SELECT id FROM accounts WHERE frontier_subject NOT LIKE 'development-%' "
            . 'ORDER BY id ASC LIMIT 1',
        );
        $testerAccountId = $localAccount === false
            ? $accountIds['development-owner']
            : (int)$localAccount['id'];

        $this->execute(
            "DELETE FROM crashes WHERE name IN ('Demo Ring Miners', "
            . "'Demo Survey Crew', 'Demo Solo Crash', 'Demo Fleet Prospectors', "
            . "'Demo Core Scouts')",
        );
        $this->execute(
            'DELETE FROM crash_memberships '
            . 'WHERE crash_id NOT IN (SELECT id FROM crashes)',
        );
        $crashes = [
            [
                'name' => 'Demo Ring Miners',
                'description' => 'A shared group for testing membership roles.',
                'is_public' => false,
            ],
            [
                'name' => 'Demo Survey Crew',
                'description' => 'A second group with a different owner.',
                'is_public' => true,
            ],
            [
                'name' => 'Demo Solo Crash',
                'description' => 'An owner-only crash for testing deletion.',
                'is_public' => false,
            ],
            [
                'name' => 'Demo Fleet Prospectors',
                'description' => 'A public crash for testing discovery and join approval.',
                'is_public' => true,
            ],
            [
                'name' => 'Demo Core Scouts',
                'description' => 'A public crash owned by another commander.',
                'is_public' => true,
            ],
        ];
        $crashIds = [];
        foreach ($crashes as $crash) {
            $crash['created_at'] = $timestamp;
            $crash['updated_at'] = $timestamp;
            $this->table('crashes')->insert($crash)->save();
            $row = $this->fetchRow(
                "SELECT id FROM crashes WHERE name = '{$crash['name']}' "
                . 'ORDER BY id DESC LIMIT 1',
            );
            if ($row === false) {
                throw new RuntimeException("Seed crash {$crash['name']} was not created.");
            }
            $crashIds[$crash['name']] = (int)$row['id'];
        }

        $this->table('crash_memberships')->insert([
            [
                'crash_id' => $crashIds['Demo Ring Miners'],
                'account_id' => $testerAccountId,
                'role' => 'owner',
                'created_at' => $timestamp,
            ],
            [
                'crash_id' => $crashIds['Demo Ring Miners'],
                'account_id' => $accountIds['development-moderator'],
                'role' => 'moderator',
                'created_at' => $timestamp,
            ],
            [
                'crash_id' => $crashIds['Demo Ring Miners'],
                'account_id' => $accountIds['development-member'],
                'role' => 'member',
                'created_at' => $timestamp,
            ],
            [
                'crash_id' => $crashIds['Demo Survey Crew'],
                'account_id' => $accountIds['development-moderator'],
                'role' => 'owner',
                'created_at' => $timestamp,
            ],
            [
                'crash_id' => $crashIds['Demo Survey Crew'],
                'account_id' => $testerAccountId,
                'role' => 'member',
                'created_at' => $timestamp,
            ],
            [
                'crash_id' => $crashIds['Demo Solo Crash'],
                'account_id' => $testerAccountId,
                'role' => 'owner',
                'created_at' => $timestamp,
            ],
            [
                'crash_id' => $crashIds['Demo Fleet Prospectors'],
                'account_id' => $accountIds['development-outsider'],
                'role' => 'owner',
                'created_at' => $timestamp,
            ],
            [
                'crash_id' => $crashIds['Demo Core Scouts'],
                'account_id' => $accountIds['development-outsider'],
                'role' => 'owner',
                'created_at' => $timestamp,
            ],
        ])->save();
        $this->table('crash_join_settings')->insert([
            [
                'crash_id' => $crashIds['Demo Fleet Prospectors'],
                'link_enabled' => false,
                'link_requires_approval' => true,
                'public_join_requires_approval' => true,
            ],
            [
                'crash_id' => $crashIds['Demo Core Scouts'],
                'link_enabled' => false,
                'link_requires_approval' => true,
                'public_join_requires_approval' => false,
            ],
        ])->save();
        $this->table('crash_join_requests')->insert([
            [
                'crash_id' => $crashIds['Demo Fleet Prospectors'],
                'account_id' => $testerAccountId,
                'join_method' => 'public',
                'join_token_id' => null,
                'status' => 'pending',
                'requested_at' => $timestamp,
                'decided_at' => null,
                'decided_by' => null,
            ],
            [
                'crash_id' => $crashIds['Demo Core Scouts'],
                'account_id' => $testerAccountId,
                'join_method' => 'public',
                'join_token_id' => null,
                'status' => 'pending',
                'requested_at' => $timestamp,
                'decided_at' => null,
                'decided_by' => null,
            ],
        ])->save();

        $systems = [
            [
                'system_address' => 7500720955275,
                'name' => 'HIP 104941',
            ],
            [
                'system_address' => 10477373803,
                'name' => 'Col 173 Sector LY-Q d5-13',
            ],
            [
                'system_address' => 11236781129979,
                'name' => 'Eol Prou RS-T d3-94',
            ],
        ];
        $this->table('systems')->insertOrSkip($systems)->save();
        foreach ($systems as $system) {
            $row = $this->fetchRow(
                'SELECT system_address FROM systems WHERE system_address = '
                . $system['system_address'],
            );
            if ($row === false) {
                throw new RuntimeException(
                    "Seed system {$system['name']} was not created.",
                );
            }
        }
        $bodies = [
            [
                'identity_key' => 'seed-hip-104941-4',
                'system_address' => 7500720955275,
                'body_id' => 17,
                'body' => 'HIP 104941 4',
                'radius' => 1870000.0,
            ],
            [
                'identity_key' => 'seed-col-173-a1',
                'system_address' => 10477373803,
                'body_id' => 8,
                'body' => 'Col 173 Sector LY-Q d5-13 A 1',
                'radius' => 1870000.0,
            ],
            [
                'identity_key' => 'seed-eol-prou-ix-t-d3-1',
                'system_address' => 11236781129979,
                'body_id' => 5,
                'body' => 'Eol Prou RS-T d3-94 5',
                'radius' => 1870000.0,
            ],
        ];
        $this->table('bodies')->insertOrSkip($bodies)->save();

        $bodyIds = [];
        foreach ($bodies as $body) {
            $identityKey = $body['identity_key'];
            $row = $this->fetchRow(
                "SELECT id FROM bodies WHERE identity_key = '{$identityKey}'",
            );
            if ($row === false) {
                throw new RuntimeException("Seed body {$identityKey} was not created.");
            }
            $bodyIds[$identityKey] = (int)$row['id'];
        }

        $this->execute(
            'DELETE FROM deposits WHERE plugin_deposit_id BETWEEN 900001 AND 900099 '
            . "AND account_id IN ({$testerAccountId}, "
            . "{$accountIds['development-moderator']}, "
            . "{$accountIds['development-member']}, "
            . "{$accountIds['development-owner']})",
        );
        $depositRows = $this->depositRows(
            $accountIds,
            $bodyIds,
            $timestamp,
            $testerAccountId,
        );
        $this->table('deposits')->insert($depositRows)->save();

        $this->seedCrashDeposits(
            $crashIds,
            $accountIds,
            $timestamp,
            $testerAccountId,
        );
    }

    /**
     * Seed independent crash copies for browser development.
     *
     * @param array<string, int> $crashIds Seed crash IDs.
     * @param array<string, int> $accountIds Seed account IDs.
     * @param string $timestamp Seed timestamp.
     * @param int $testerAccountId Account used for owner-focused test data.
     * @return void
     */
    private function seedCrashDeposits(
        array $crashIds,
        array $accountIds,
        string $timestamp,
        int $testerAccountId,
    ): void {
        $targets = [
            [$testerAccountId, 900001, $crashIds['Demo Ring Miners']],
            [
                $accountIds['development-moderator'],
                900011,
                $crashIds['Demo Ring Miners'],
            ],
            [
                $accountIds['development-member'],
                900021,
                $crashIds['Demo Ring Miners'],
            ],
            [
                $testerAccountId,
                900003,
                $crashIds['Demo Survey Crew'],
            ],
            [
                $accountIds['development-moderator'],
                900012,
                $crashIds['Demo Survey Crew'],
            ],
        ];

        foreach ($targets as [$accountId, $pluginDepositId, $crashId]) {
            $source = $this->fetchRow(
                'SELECT * FROM deposits WHERE deposit_type = \'source\' '
                . "AND account_id = {$accountId} "
                . "AND plugin_deposit_id = {$pluginDepositId}",
            );
            if ($source === false) {
                throw new RuntimeException(
                    "Seed source deposit {$pluginDepositId} was not created.",
                );
            }
            $copy = $this->crashDeposit(
                $crashId,
                $source,
                $timestamp,
            );
            $this->table('deposits')->insert($copy)->save();
        }
    }

    /**
     * @param array<string, int> $accountIds Seed account IDs.
     * @param array<string, int> $bodyIds Seed body IDs.
     * @param string $timestamp Seed timestamp.
     * @param int $testerAccountId Account used for owner-focused test data.
     * @return list<array<string, mixed>>
     */
    private function depositRows(
        array $accountIds,
        array $bodyIds,
        string $timestamp,
        int $testerAccountId,
    ): array {
        $rows = [
            $this->deposit(
                $testerAccountId,
                $bodyIds['seed-hip-104941-4'],
                900001,
                'Demo Pathfinder',
                4,
                'Monazite',
                'High',
                'High',
                5,
                -23.4512,
                81.2041,
                $timestamp,
            ),
            $this->deposit(
                $testerAccountId,
                $bodyIds['seed-hip-104941-4'],
                900002,
                'Demo Pathfinder',
                4,
                'Alexandrite',
                'Medium',
                'High',
                4,
                -23.4478,
                81.2107,
                $timestamp,
            ),
            $this->deposit(
                $testerAccountId,
                $bodyIds['seed-col-173-a1'],
                900003,
                'Demo Pathfinder',
                2,
                'Bromellite',
                'High',
                'Medium',
                6,
                12.9042,
                -44.1884,
                $timestamp,
            ),
            $this->deposit(
                $testerAccountId,
                $bodyIds['seed-eol-prou-ix-t-d3-1'],
                900004,
                'Demo Pathfinder',
                0,
                'Rhodplumsite',
                'Low',
                'Depleted',
                3,
                null,
                null,
                $timestamp,
            ),
            $this->deposit(
                $accountIds['development-moderator'],
                $bodyIds['seed-hip-104941-4'],
                900011,
                'Demo Surveyor',
                7,
                'Monazite',
                'High',
                'Medium',
                5,
                -23.462,
                81.2204,
                $timestamp,
            ),
            $this->deposit(
                $accountIds['development-moderator'],
                $bodyIds['seed-col-173-a1'],
                900012,
                'Demo Surveyor',
                3,
                'Bromellite',
                'Medium',
                'High',
                4,
                12.9155,
                -44.1702,
                $timestamp,
            ),
            $this->deposit(
                $accountIds['development-member'],
                $bodyIds['seed-eol-prou-ix-t-d3-1'],
                900021,
                'Demo Prospector',
                1,
                'Tritium',
                'High',
                'High',
                6,
                4.5511,
                33.1028,
                $timestamp,
            ),
            $this->deposit(
                $accountIds['development-member'],
                $bodyIds['seed-col-173-a1'],
                900022,
                'Demo Prospector',
                2,
                'Painite',
                'Medium',
                'Medium',
                3,
                12.899,
                -44.201,
                $timestamp,
            ),
        ];

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function deposit(
        int $accountId,
        int $bodyId,
        int $pluginDepositId,
        string $commander,
        int $location,
        string $material,
        string $density,
        string $amount,
        int $rigs,
        ?float $latitude,
        ?float $longitude,
        string $timestamp,
    ): array {
        $payload = [
            'id' => $pluginDepositId,
            'location' => $location,
            'material' => $material,
            'density' => $density,
            'amount' => $amount,
            'rigs' => $rigs,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'planet_radius' => 1870000.0,
            'seeded' => true,
        ];

        return [
            'deposit_type' => 'source',
            'account_id' => $accountId,
            'plugin_deposit_id' => $pluginDepositId,
            'body_record_id' => $bodyId,
            'location' => $location,
            'commander' => $commander,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'heading' => 90.0,
            'material' => $material,
            'rigs' => $rigs,
            'amount' => $amount,
            'density' => $density,
            'terrain' => 'Rocky',
            'depleted' => $amount === 'Depleted',
            'depleted_at' => null,
            'mined_again_at' => null,
            'marked_at' => $timestamp,
            'updated_at' => $timestamp,
            'received_at' => $timestamp,
            'payload_snapshot' => (string)json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
            ),
            'created_at' => $timestamp,
        ];
    }

    /**
     * @param int $crashId Crash ID.
     * @param array<string, mixed> $source Seed source deposit.
     * @param string $timestamp Seed timestamp.
     * @return array<string, mixed>
     */
    private function crashDeposit(
        int $crashId,
        array $source,
        string $timestamp,
    ): array {
        return [
            'deposit_type' => 'crash',
            'account_id' => null,
            'crash_id' => $crashId,
            'plugin_deposit_id' => null,
            'body_record_id' => (int)$source['body_record_id'],
            'location' => (int)$source['location'],
            'commander' => $source['commander'],
            'latitude' => $source['latitude'],
            'longitude' => $source['longitude'],
            'heading' => $source['heading'],
            'material' => $source['material'],
            'rigs' => $source['rigs'],
            'amount' => $source['amount'],
            'density' => $source['density'],
            'terrain' => $source['terrain'],
            'depleted' => $source['depleted'],
            'depleted_at' => $source['depleted_at'],
            'mined_again_at' => $source['mined_again_at'],
            'marked_at' => $source['marked_at'],
            'updated_at' => $source['updated_at'],
            'received_at' => $source['received_at'],
            'payload_snapshot' => null,
            'created_at' => $timestamp,
        ];
    }
}

<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Service;

use App\Model\Service\CrashBookmarkSynchronizer;
use App\Model\Service\CrashJoinService;
use App\Model\Service\CrashMembershipManager;
use App\Model\Service\RhinoSpotterUploadService;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

class CrashBookmarkSynchronizerTest extends TestCase
{
    private const OWNER_SUBJECT = 'automatic-sharing-owner';
    private const MEMBER_SUBJECT = 'automatic-sharing-member';

    protected function setUp(): void
    {
        parent::setUp();

        $connection = ConnectionManager::get('test');
        $connection->delete('accounts', [
            'frontier_subject IN' => [
                self::OWNER_SUBJECT,
                self::MEMBER_SUBJECT,
            ],
        ]);
        foreach ([self::OWNER_SUBJECT, self::MEMBER_SUBJECT] as $subject) {
            $connection->insert('accounts', [
                'frontier_subject' => $subject,
                'commander_display_name' => str_replace(
                    'automatic-sharing-',
                    '',
                    $subject,
                ),
                'plugin_feed_revision' => 0,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->delete(
            'accounts',
            ['frontier_subject IN' => [
                self::OWNER_SUBJECT,
                self::MEMBER_SUBJECT,
            ]],
        );

        parent::tearDown();
    }

    public function testAllCurrentCrashesReceiveEveryNewSource(): void
    {
        $owner = $this->account(self::OWNER_SUBJECT);
        $first = (new CrashMembershipManager())->create($owner, [
            'name' => 'Automatic Sharing First',
            'description' => null,
        ]);
        $second = (new CrashMembershipManager())->create($owner, [
            'name' => 'Automatic Sharing Second',
            'description' => null,
        ]);

        $result = (new RhinoSpotterUploadService())->upload(
            $owner,
            [$this->deposit(101)],
        );
        $sourceId = $result['deposits'][0]['id'];

        $this->assertSame(
            2,
            $this->crashCopies([(int)$first->id, (int)$second->id]),
        );
        $this->assertSame(2, $this->contributionCount($sourceId));
        $this->assertSame(
            2,
            $this->contributionCountForCrashes(
                $sourceId,
                [(int)$first->id, (int)$second->id],
            ),
        );
    }

    public function testMembershipBackfillSharesExistingSources(): void
    {
        $owner = $this->account(self::OWNER_SUBJECT);
        $crash = (new CrashMembershipManager())->create($owner, [
            'name' => 'Automatic Sharing Backfill',
            'description' => null,
        ]);
        $sourceId = (new RhinoSpotterUploadService())->upload(
            $owner,
            [$this->deposit(105)],
        )['deposits'][0]['id'];
        ConnectionManager::get('test')->delete(
            'crash_deposit_shares',
            ['source_deposit_id' => $sourceId],
        );
        ConnectionManager::get('test')->delete(
            'deposits',
            [
                'deposit_type' => 'crash',
                'crash_id' => $crash->id,
            ],
        );

        $count = (new CrashBookmarkSynchronizer())
            ->synchronizeAllMemberships();

        $this->assertGreaterThanOrEqual(1, $count);
        $this->assertSame(1, $this->contributionCount($sourceId));
        $this->assertSame(1, $this->crashCopies([(int)$crash->id]));
    }

    public function testJoiningSharesExistingBookmarksImmediately(): void
    {
        $owner = $this->account(self::OWNER_SUBJECT);
        $member = $this->account(self::MEMBER_SUBJECT);
        $crash = (new CrashMembershipManager())->create($owner, [
            'name' => 'Automatic Sharing Join',
            'description' => null,
        ]);
        $sourceId = (new RhinoSpotterUploadService())->upload(
            $member,
            [$this->deposit(102)],
        )['deposits'][0]['id'];
        (new CrashJoinService())->replaceSettings($owner, (int)$crash->id, [
            'link_enabled' => false,
            'link_requires_approval' => false,
            'public_join_enabled' => true,
            'public_join_requires_approval' => false,
        ]);

        (new CrashJoinService())->requestJoin(
            $member,
            (int)$crash->id,
            'public',
            null,
        );

        $this->assertSame(1, $this->crashCopies([(int)$crash->id]));
        $this->assertSame(1, $this->contributionCount($sourceId));
    }

    public function testCreatingCrashSharesExistingOwnerBookmarks(): void
    {
        $owner = $this->account(self::OWNER_SUBJECT);
        $sourceId = (new RhinoSpotterUploadService())->upload(
            $owner,
            [$this->deposit(103)],
        )['deposits'][0]['id'];

        $crash = (new CrashMembershipManager())->create($owner, [
            'name' => 'Automatic Sharing Existing',
            'description' => null,
        ]);

        $this->assertSame(1, $this->crashCopies([(int)$crash->id]));
        $this->assertSame(1, $this->contributionCount($sourceId));
    }

    public function testMembershipRemovalRemovesContributionButKeepsCopy(): void
    {
        $owner = $this->account(self::OWNER_SUBJECT);
        $member = $this->account(self::MEMBER_SUBJECT);
        $crash = (new CrashMembershipManager())->create($owner, [
            'name' => 'Automatic Sharing Removal',
            'description' => null,
        ]);
        $connection = ConnectionManager::get('test');
        $connection->insert('crash_memberships', [
            'crash_id' => $crash->id,
            'account_id' => $member->id,
            'role' => 'member',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        (new CrashBookmarkSynchronizer())->synchronizeAccountCrash(
            $member,
            (int)$crash->id,
        );
        $sourceId = (new RhinoSpotterUploadService())->upload(
            $member,
            [$this->deposit(104)],
        )['deposits'][0]['id'];
        $this->assertSame(1, $this->contributionCount($sourceId));

        (new CrashMembershipManager())->remove(
            $owner,
            (int)$crash->id,
            (int)$member->id,
        );

        $this->assertSame(0, $this->contributionCount($sourceId));
        $this->assertSame(1, $this->crashCopies([(int)$crash->id]));
    }

    /**
     * @return array<string, mixed>
     */
    private function account(string $subject)
    {
        return $this->getTableLocator()
            ->get('Accounts')
            ->find()
            ->where(['frontier_subject' => $subject])
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function deposit(int $id): array
    {
        return [
            'id' => $id,
            'system_address' => 998877665,
            'system' => 'Automatic Sharing System',
            'body_id' => 7,
            'body' => 'Automatic Sharing Body',
            'location' => 2,
            'commander' => 'Automatic Commander',
            'latitude' => 12.3,
            'longitude' => 45.6,
            'planet_radius' => 1500000.0,
            'material' => 'Monazite',
            'updated_at' => '2026-12-23 16:00:00',
        ];
    }

    /**
     * @param list<int> $crashIds Crash IDs.
     */
    private function crashCopies(array $crashIds): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('deposits')
            ->where([
                'deposit_type' => 'crash',
                'crash_id IN' => $crashIds,
            ])
            ->execute()
            ->fetch('assoc')['count'];
    }

    private function contributionCount(int $sourceId): int
    {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_deposit_shares')
            ->where(['source_deposit_id' => $sourceId])
            ->execute()
            ->fetch('assoc')['count'];
    }

    /**
     * @param list<int> $crashIds Crash IDs.
     */
    private function contributionCountForCrashes(
        int $sourceId,
        array $crashIds,
    ): int {
        return (int)ConnectionManager::get('test')->selectQuery()
            ->select(['count' => 'COUNT(*)'])
            ->from('crash_deposit_shares')
            ->where([
                'source_deposit_id' => $sourceId,
                'crash_id IN' => $crashIds,
            ])
            ->execute()
            ->fetch('assoc')['count'];
    }
}

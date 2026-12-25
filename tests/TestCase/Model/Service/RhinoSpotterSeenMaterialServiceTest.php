<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\LocationMaterial;
use App\Model\Exception\InvalidUploadException;
use App\Model\Service\RhinoSpotterSeenMaterialService;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class RhinoSpotterSeenMaterialServiceTest extends TestCase
{
    private const ACCOUNT_SUBJECT = 'seen-material-account';
    private const SYSTEM_ADDRESS = 734821095;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanRows();
        ConnectionManager::get('test')->insert('accounts', [
            'frontier_subject' => self::ACCOUNT_SUBJECT,
            'commander_display_name' => 'Seen Material Commander',
            'plugin_feed_revision' => 0,
            'plugin_seen_revision' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        ConnectionManager::get('test')->insert('systems', [
            'system_address' => self::SYSTEM_ADDRESS,
            'name' => 'Seen Material System',
        ]);
        ConnectionManager::get('test')->insert('bodies', [
            'identity_key' => hash('sha256', 'seen-material-body'),
            'system_address' => self::SYSTEM_ADDRESS,
            'body_id' => 18,
            'body' => 'Seen Material Body',
            'radius' => 1_500_000.0,
            'planet_type' => 'Metal rich body',
            'location_count' => 10,
        ]);
    }

    protected function tearDown(): void
    {
        $this->cleanRows();

        parent::tearDown();
    }

    public function testReplacesCompleteKnownSetAndRetainsDeletions(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $account = $this->account();

        $first = $service->upload($account, [
            $this->set(['materials' => ['Platinum', 'Gold']]),
        ]);
        $this->assertSame([
            'accepted' => 1,
            'pending' => 0,
            'skipped' => 0,
        ], $first);
        $this->assertSame(
            ['Gold', 'Platinum'],
            $this->activeMaterials(),
        );
        $second = $service->upload($account, [
            $this->set([
                'materials' => ['Platinum'],
                'saved_at' => '2026-12-24T21:01:00+00:00',
            ]),
        ]);
        $this->assertSame(1, $second['accepted']);
        $this->assertSame(['Platinum'], $this->activeMaterials());
        $states = $this->materialStates();
        $this->assertTrue($states['Gold']);
        $this->assertFalse($states['Platinum']);

        $page = $service->page($account, 1);
        $this->assertSame(2, $page['seen_rev']);
        $this->assertFalse($page['seen_more']);
        $this->assertSame([
            ['Gold', true],
            ['Platinum', false],
        ], array_map(
            static fn(array $row): array => [
                $row['material'],
                $row['deleted'],
            ],
            $page['seen'],
        ));
    }

    public function testEmptySetMarksEveryStoredMaterialDeleted(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $account = $this->account();
        $service->upload($account, [
            $this->set(['materials' => ['Gold', 'Platinum']]),
        ]);

        $service->upload($account, [
            $this->set([
                'materials' => [],
                'saved_at' => '2026-12-24T21:01:00+00:00',
            ]),
        ]);

        $this->assertSame([], $this->activeMaterials());
        $states = $this->materialStates();
        $this->assertTrue($states['Gold']);
        $this->assertTrue($states['Platinum']);
        $page = $service->page($account, 1);
        $this->assertCount(2, $page['seen']);
        $this->assertSame(
            [true, true],
            array_column($page['seen'], 'deleted'),
        );
        $repeat = $service->upload($account, [
            $this->set([
                'materials' => [],
                'saved_at' => '2026-12-24T21:02:00+00:00',
            ]),
        ]);
        $this->assertSame(0, $repeat['accepted']);
        $this->assertSame(1, $repeat['skipped']);
        $this->assertSame(2, $service->currentRevision($account));
    }

    public function testInitialEmptySetCreatesNoMaterialState(): void
    {
        $service = new RhinoSpotterSeenMaterialService();

        $result = $service->upload($this->account(), [
            $this->set(['materials' => []]),
        ]);

        $this->assertSame(0, $result['accepted']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(0, $this->getTableLocator()
            ->get('LocationMaterials')
            ->find()
            ->count());
        $this->assertSame(0, $service->currentRevision($this->account()));
        $this->assertSame(0, $service->page($this->account(), 0)['seen_rev']);
    }

    public function testOlderKnownRetryCannotReplaceNewerPendingSet(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $account = $this->account();
        $pending = $this->set([
            'body' => 'Later Known Body',
            'materials' => ['Platinum'],
            'saved_at' => '2026-12-24T21:02:00+00:00',
        ]);
        $service->upload($account, [$pending]);
        ConnectionManager::get('test')->insert('bodies', [
            'identity_key' => hash('sha256', 'later-known-body'),
            'system_address' => self::SYSTEM_ADDRESS,
            'body_id' => 19,
            'body' => 'Later Known Body',
            'radius' => 1_500_000.0,
            'planet_type' => 'Metal rich body',
            'location_count' => 10,
        ]);

        $result = $service->upload($account, [
            array_replace($pending, [
                'materials' => ['Gold'],
                'saved_at' => '2026-12-24T21:01:00+00:00',
            ]),
        ]);

        $this->assertSame(0, $result['accepted']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(
            1,
            $this->getTableLocator()->get('PendingLocationMaterials')
                ->find()
                ->where(['body_name' => 'Later Known Body'])
                ->count(),
        );
    }

    public function testNewerUploadReactivatesDeletedMaterial(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $account = $this->account();
        $service->upload($account, [
            $this->set(['materials' => ['Gold', 'Platinum']]),
        ]);
        $service->upload($account, [
            $this->set([
                'materials' => [],
                'saved_at' => '2026-12-24T21:01:00+00:00',
            ]),
        ]);
        $service->upload($account, [
            $this->set([
                'materials' => ['Gold'],
                'saved_at' => '2026-12-24T21:02:00+00:00',
            ]),
        ]);

        $this->assertSame(['Gold'], $this->activeMaterials());
        $rows = $this->getTableLocator()->get('LocationMaterials')->find()
            ->where(['account_id' => $account->id])
            ->orderByAsc('material_key')
            ->all()
            ->toList();
        $this->assertCount(2, $rows);
        $this->assertFalse((bool)$rows[0]->deleted);
        $this->assertTrue((bool)$rows[1]->deleted);
        $this->assertSame(
            '2026-12-24T21:02:00+00:00',
            $rows[0]->saved_at->format('Y-m-d\TH:i:sP'),
        );
        $this->assertSame(3, (int)$rows[0]->revision);
        $this->assertSame([], ConnectionManager::get('test')
            ->selectQuery()
            ->select(['id'])
            ->from('location_materials')
            ->where(['material_key' => ''])
            ->execute()
            ->fetchAll('assoc'));
    }

    public function testDownloadPagesDoNotSplitOneSeenRevision(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $account = $this->account();
        $materials = array_slice(
            $this->getTableLocator()->get('Materials')->names(),
            0,
            30,
        );
        $service->upload($account, [
            $this->set(['materials' => $materials]),
            $this->set([
                'location' => 2,
                'materials' => $materials,
            ]),
        ]);

        $page = $service->page($account, 0);
        $this->assertSame(1, $page['seen_rev']);
        $this->assertCount(30, $page['seen']);
        $this->assertTrue($page['seen_more']);

        $next = $service->page($account, $page['seen_rev']);
        $this->assertSame(2, $next['seen_rev']);
        $this->assertCount(30, $next['seen']);
        $this->assertFalse($next['seen_more']);
    }

    public function testStaleAndIdenticalStateDoNotAllocateRevisions(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $account = $this->account();
        $service->upload($account, [$this->set(['materials' => ['Gold']])]);

        $this->assertSame(0, $service->upload($account, [
            $this->set([
                'materials' => ['Platinum'],
                'saved_at' => '2026-12-24T20:59:59+00:00',
            ]),
        ])['accepted']);
        $this->assertSame(0, $service->upload($account, [
            $this->set(['materials' => ['Gold']]),
        ])['accepted']);
        $this->assertSame(1, $service->currentRevision($account));
        $this->assertSame(['Gold'], $this->activeMaterials());
    }

    public function testSameTimestampWithDifferentSetIsRejected(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $account = $this->account();
        $service->upload($account, [$this->set(['materials' => ['Gold']])]);

        $this->expectException(InvalidUploadException::class);
        $service->upload($account, [
            $this->set(['materials' => ['Platinum']]),
        ]);
    }

    public function testUnknownBodyCreatesOnePendingRowAndJobPerNewState(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $account = $this->account();
        $first = $this->set([
            'body' => 'Unknown Body',
            'materials' => ['Gold'],
        ]);
        $second = array_replace($first, [
            'materials' => [],
            'saved_at' => '2026-12-24T21:01:00+00:00',
        ]);

        $this->assertSame(1, $service->upload(
            $account,
            [$first],
        )['pending']);
        $this->assertSame(1, $service->upload(
            $account,
            [$second],
        )['pending']);
        $rows = $this->getTableLocator()->get('PendingLocationMaterials')
            ->find()
            ->where(['account_id' => $account->id])
            ->all()
            ->toList();
        $this->assertCount(2, $rows);
        $this->assertSame([1, 1], array_map(
            static fn(object $row): int => (int)$row->version,
            $rows,
        ));
        $this->assertSame(
            ['Gold'],
            json_decode(
                (string)$rows[0]->payload_snapshot,
                true,
                flags: JSON_THROW_ON_ERROR,
            )['materials'],
        );
        $this->assertSame(
            [],
            json_decode(
                (string)$rows[1]->payload_snapshot,
                true,
                flags: JSON_THROW_ON_ERROR,
            )['materials'],
        );
        $this->assertSame(2, $this->getTableLocator()
            ->get('Queue.QueuedJobs')
            ->find()
            ->count());
        $retry = $service->upload($account, [$first]);
        $this->assertSame(0, $retry['pending']);
        $this->assertSame(1, $retry['skipped']);
    }

    public function testRepresentativeRhinoSpotterFixtureIsValid(): void
    {
        $fixture = file_get_contents(
            dirname(__DIR__, 3)
            . '/Fixture/files/rhinospotter-seen-material-upload.json',
        );
        $this->assertNotFalse($fixture);
        $sets = json_decode(
            $fixture,
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $result = (new RhinoSpotterSeenMaterialService())->upload(
            $this->account(),
            $sets,
        );

        $this->assertSame(0, $result['accepted']);
        $this->assertSame(2, $result['pending']);
    }

    #[DataProvider('invalidSets')]
    public function testRejectsInvalidSet(
        mixed $value,
        string $message,
    ): void {
        $service = new RhinoSpotterSeenMaterialService();

        $this->expectException(InvalidUploadException::class);
        $this->expectExceptionMessage($message);
        $service->upload($this->account(), [$value]);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidSets(): array
    {
        $valid = self::setValues();

        return [
            'not an object' => [[], 'object'],
            'unknown field' => [
                $valid + ['note' => 'private'],
                'unsupported field',
            ],
            'missing body' => [
                array_diff_key($valid, ['body' => true]),
                'body field shall be present',
            ],
            'boolean location' => [
                array_replace($valid, ['location' => true]),
                'location field',
            ],
            'unknown material' => [
                array_replace($valid, ['materials' => ['Bromellite']]),
                'invalid or duplicate',
            ],
            'duplicate material' => [
                array_replace($valid, ['materials' => ['Gold', 'Gold']]),
                'invalid or duplicate',
            ],
            'timestamp without zone' => [
                array_replace($valid, ['saved_at' => '2026-12-24 21:00:00']),
                'ISO 8601',
            ],
            'non-UTC timestamp' => [
                array_replace(
                    $valid,
                    ['saved_at' => '2026-12-24T22:00:00+01:00'],
                ),
                'shall use UTC',
            ],
            'invalid calendar date' => [
                array_replace(
                    $valid,
                    ['saved_at' => '2026-02-30T21:00:00+00:00'],
                ),
                'valid ISO 8601',
            ],
        ];
    }

    public function testRejectsMoreThanFiftySets(): void
    {
        $service = new RhinoSpotterSeenMaterialService();
        $sets = [];
        for ($index = 1; $index <= 51; $index++) {
            $sets[] = $this->set(['location' => $index]);
        }

        $this->expectException(InvalidUploadException::class);
        $service->upload($this->account(), $sets);
    }

    /**
     * @param array<string, mixed> $changes Field changes.
     * @return array<string, mixed>
     */
    private function set(array $changes = []): array
    {
        return array_replace(self::setValues(), $changes);
    }

    /**
     * @return array<string, mixed>
     */
    private static function setValues(): array
    {
        return [
            'system' => 'Seen Material System',
            'body' => 'Seen Material Body',
            'location' => 1,
            'materials' => ['Gold'],
            'saved_at' => '2026-12-24T21:00:00+00:00',
        ];
    }

    /**
     * @return \App\Model\Entity\Account
     */
    private function account(): Account
    {
        return $this->getTableLocator()->get('Accounts')->find()
            ->where(['frontier_subject' => self::ACCOUNT_SUBJECT])
            ->firstOrFail();
    }

    /**
     * @return list<string>
     */
    private function activeMaterials(): array
    {
        $rows = $this->getTableLocator()->get('LocationMaterials')->find()
            ->where([
                'account_id' => $this->account()->id,
                'location_key' => 1,
                'deleted' => false,
            ])
            ->orderByAsc('material_key')
            ->all()
            ->toList();

        return array_map(
            static fn(LocationMaterial $row): string => (string)$row->material_key,
            $rows,
        );
    }

    /**
     * @return array<string, bool>
     */
    private function materialStates(): array
    {
        $rows = $this->getTableLocator()->get('LocationMaterials')->find()
            ->where([
                'account_id' => $this->account()->id,
            ])
            ->all()
            ->toList();
        $states = [];
        foreach ($rows as $row) {
            $states[(string)$row->material_key] = (bool)$row->deleted;
        }

        return $states;
    }

    /**
     * @return void
     */
    private function cleanRows(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->delete('queue_processes');
        $connection->delete('queued_jobs');
        $connection->delete('pending_location_materials');
        $connection->delete('location_materials');
        $accounts = $connection->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['frontier_subject' => self::ACCOUNT_SUBJECT])
            ->execute()
            ->fetchAll('assoc');
        foreach ($accounts as $account) {
            $connection->delete('accounts', ['id' => $account['id']]);
        }
        $connection->delete('bodies', [
            'system_address' => self::SYSTEM_ADDRESS,
        ]);
        $connection->delete('systems', [
            'system_address' => self::SYSTEM_ADDRESS,
        ]);
    }
}

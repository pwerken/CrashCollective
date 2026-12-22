<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Integration;

use App\Model\Integration\SpanshBodyMetadata;
use App\Model\Integration\SpanshBodyMetadataExtractor;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

class SpanshBodyMetadataExtractorTest extends TestCase
{
    public function testExtractsTheRequiredBodyMetadata(): void
    {
        $result = (new SpanshBodyMetadataExtractor())->extract(
            $this->dump([
                'bodyId' => 8,
                'name' => 'Col 173 Sector LY-Q d5-13 A 1',
                'isLandable' => true,
                'subType' => 'Rocky ice world',
                'signals' => [
                    'signals' => [
                        '$PlanetaryMiningLocation_Name;' => 12,
                    ],
                ],
            ]),
            10477373803,
            8,
            'Col 173 Sector LY-Q d5-13 A 1',
        );

        $this->assertNotNull($result);
        $this->assertSame(10477373803, $result->systemAddress);
        $this->assertSame(8, $result->bodyId);
        $this->assertSame('Rocky ice body', $result->planetType);
        $this->assertSame(12, $result->locationCount);
    }

    public function testRejectsIncompleteOrInvalidMetadata(): void
    {
        $extractor = new SpanshBodyMetadataExtractor();
        $base = [
            'bodyId' => 8,
            'name' => 'Target Body',
            'isLandable' => true,
            'subType' => 'Metal rich body',
            'signals' => [
                'signals' => [
                    '$PlanetaryMiningLocation_Name;' => 4,
                ],
            ],
        ];
        $invalid = [
            array_replace($base, ['isLandable' => false]),
            array_replace($base, ['subType' => '']),
            array_replace($base, ['signals' => ['signals' => []]]),
            array_replace($base, [
                'signals' => [
                    'signals' => [
                        '$PlanetaryMiningLocation_Name;' => -1,
                    ],
                ],
            ]),
            array_replace($base, [
                'signals' => [
                    'signals' => [
                        '$PlanetaryMiningLocation_Name;' => '4',
                    ],
                ],
            ]),
        ];
        foreach ($invalid as $body) {
            $this->assertNull($extractor->extract(
                $this->dump($body),
                123456,
                8,
                'Target Body',
            ));
        }
    }

    public function testAcceptsAnExplicitZeroCount(): void
    {
        $result = (new SpanshBodyMetadataExtractor())->extract(
            $this->dump([
                'bodyId' => 8,
                'name' => 'Target Body',
                'isLandable' => true,
                'subType' => 'Rocky body',
                'signals' => [
                    'signals' => [
                        '$PlanetaryMiningLocation_Name;' => 0,
                    ],
                ],
            ]),
            123456,
            8,
            'Target Body',
        );

        $this->assertNotNull($result);
        $this->assertSame(0, $result->locationCount);
    }

    public function testStoresCompleteMetadataOnTheBody(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->insert('bodies', [
            'identity_key' => 'spansh-metadata-test',
            'system_address' => 123456,
            'system' => 'Metadata System',
            'body_id' => 8,
            'body' => 'Metadata Body',
        ]);
        /** @var \App\Model\Table\BodiesTable $bodies */
        $bodies = $this->getTableLocator()->get('Bodies');
        $body = $bodies->find()
            ->where(['identity_key' => 'spansh-metadata-test'])
            ->firstOrFail();

        $saved = $bodies->storeSpanshMetadata(
            $body,
            new SpanshBodyMetadata(
                123456,
                8,
                'Metadata Body',
                'High metal content body',
                9,
            ),
        );

        $this->assertSame('High metal content body', $saved->planet_type);
        $this->assertSame(9, $saved->location_count);
        $this->assertNotNull($saved->spansh_checked_at);
        $connection->delete('bodies', [
            'identity_key' => 'spansh-metadata-test',
        ]);
    }

    /**
     * @param array<string, mixed> $body Spansh body.
     * @return array<string, mixed>
     */
    private function dump(array $body): array
    {
        return [
            'system' => [
                'bodies' => [$body],
            ],
        ];
    }
}

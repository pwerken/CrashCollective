<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Integration;

use App\Model\Integration\SpanshBodyMetadata;
use App\Model\Integration\SpanshBodyMetadataExtractor;
use App\Model\Integration\UploadedBodyIdentity;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

class SpanshBodyMetadataExtractorTest extends TestCase
{
    public function testExtractsTheRequiredBodyMetadata(): void
    {
        $result = (new SpanshBodyMetadataExtractor())->extract(
            $this->dump([
                'coords' => ['x' => 1.25, 'y' => -2.5, 'z' => 3.75],
                'bodyId' => 8,
                'name' => 'Col 173 Sector LY-Q d5-13 A 1',
                'isLandable' => true,
                'subType' => 'Rocky ice world',
                'gravity' => 0.42,
                'surfaceTemperature' => 180.5,
                'volcanismType' => 'Minor Silicate Vapour Geysers',
                'radius' => 2439.7,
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
        $this->assertSame(1.25, $result->systemX);
        $this->assertSame(-2.5, $result->systemY);
        $this->assertSame(3.75, $result->systemZ);
        $this->assertSame('Rocky ice body', $result->planetType);
        $this->assertSame(12, $result->locationCount);
        $this->assertSame(0.42, $result->gravity);
        $this->assertSame(180.5, $result->surfaceTemperature);
        $this->assertSame(
            'Minor Silicate Vapour Geysers',
            $result->volcanism,
        );
        $this->assertSame(2439700.0, $result->radius);
    }

    public function testRejectsIncompleteOrInvalidMetadata(): void
    {
        $extractor = new SpanshBodyMetadataExtractor();
        $base = [
            'bodyId' => 8,
            'name' => 'Target Body',
            'isLandable' => true,
            'subType' => 'Metal rich body',
            'gravity' => 0.3,
            'surfaceTemperature' => 200.0,
            'radius' => 1500.0,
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
            array_replace($base, ['gravity' => 0]),
            array_replace($base, ['surfaceTemperature' => null]),
            array_replace($base, ['radius' => 0]),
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
                'coords' => ['x' => 1.0, 'y' => 2.0, 'z' => 3.0],
                'bodyId' => 8,
                'name' => 'Target Body',
                'isLandable' => true,
                'subType' => 'Rocky body',
                'gravity' => 0.1,
                'surfaceTemperature' => 50.0,
                'radius' => 1200.0,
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
        /** @var \App\Model\Table\BodiesTable $bodies */
        $bodies = $this->getTableLocator()->get('Bodies');
        $connection->insert('systems', [
            'system_address' => 123456,
            'name' => 'Metadata System',
        ]);
        $systemAddress = (int)$connection->selectQuery()
            ->select(['system_address'])
            ->from('systems')
            ->where(['system_address' => 123456])
            ->execute()
            ->fetch('assoc')['system_address'];
        $connection->insert('bodies', [
            'identity_key' => hash(
                'sha256',
                json_encode(
                    ['address', 123456, 'body_id', 8],
                    JSON_THROW_ON_ERROR,
                ),
            ),
            'body_id' => 8,
            'body' => 'Metadata Body',
            'radius' => 1500000.0,
            'system_address' => $systemAddress,
        ]);
        $body = $bodies->find()
            ->innerJoinWith('Systems')
            ->where([
                'Systems.system_address' => 123456,
                'Bodies.body_id' => 8,
            ])
            ->firstOrFail();

        $saved = $bodies->storeSpanshMetadata(
            $body,
            new SpanshBodyMetadata(
                123456,
                8,
                'Metadata Body',
                1.25,
                -2.5,
                3.75,
                'High metal content body',
                9,
                0.4,
                250.0,
                null,
                1500000.0,
            ),
        );

        $this->assertSame('High metal content body', $saved->planet_type);
        $this->assertSame(9, $saved->location_count);
        $this->assertSame(0.4, $saved->gravity);
        $this->assertSame(250.0, $saved->surface_temperature);
        $this->assertNull($saved->volcanism);
        $this->assertSame(1500000.0, $saved->radius);
        $savedSystem = $this->getTableLocator()->get('Systems')
            ->get((int)$saved->system_address);
        $this->assertSame(1.25, $savedSystem->coordinate_x);
        $this->assertSame(-2.5, $savedSystem->coordinate_y);
        $this->assertSame(3.75, $savedSystem->coordinate_z);
        $this->assertNotNull($saved->spansh_checked_at);
        $uploadedBody = new UploadedBodyIdentity(
            123456,
            'Metadata System',
            8,
            'Metadata Body',
            900000.0,
        );
        $storedUpload = $bodies->storeUploadIdentity($uploadedBody);
        $this->assertSame(1500000.0, $storedUpload->radius);
        $connection->delete('bodies', [
            'body_id' => 8,
        ]);
        $connection->delete('systems', ['system_address' => 123456]);
    }

    /**
     * @param array<string, mixed> $body Spansh body.
     * @return array<string, mixed>
     */
    private function dump(array $body): array
    {
        $coords = $body['coords'] ?? ['x' => 0.0, 'y' => 0.0, 'z' => 0.0];
        unset($body['coords']);

        return [
            'system' => [
                'coords' => $coords,
                'bodies' => [$body],
            ],
        ];
    }
}

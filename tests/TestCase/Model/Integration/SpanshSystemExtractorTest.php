<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Integration;

use App\Model\Entity\Body;
use App\Model\Entity\System;
use App\Model\Integration\SpanshSystemExtractor;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

class SpanshSystemExtractorTest extends TestCase
{
    public function testExtractsTheSystemAndBodyData(): void
    {
        $system = (new SpanshSystemExtractor())->extractSystem(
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
            'Col 173 Sector LY-Q d5-13',
        );

        $this->assertNotNull($system);
        $this->assertSame(10477373803, $system->system_address);
        $this->assertSame(1.25, $system->coordinate_x);
        $this->assertSame(-2.5, $system->coordinate_y);
        $this->assertSame(3.75, $system->coordinate_z);
        $this->assertCount(1, $system->bodies);
        $result = $system->bodies[0];
        $this->assertInstanceOf(Body::class, $result);
        $this->assertSame(8, $result->body_id);
        $this->assertSame('Rocky ice body', $result->planet_type);
        $this->assertSame(12, $result->location_count);
        $this->assertSame(0.42, $result->gravity);
        $this->assertSame(180.5, $result->surface_temperature);
        $this->assertSame(
            'Minor Silicate Vapour Geysers',
            $result->volcanism,
        );
        $this->assertSame(2439700.0, $result->radius);
    }

    public function testRejectsIncompleteOrInvalidData(): void
    {
        $extractor = new SpanshSystemExtractor();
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
            $system = $extractor->extractSystem(
                $this->dump($body),
                10477373803,
                'Target Body',
            );
            $this->assertNotNull($system);
            if ($system->bodies !== []) {
                $this->assertFalse(
                    $system->bodies[0]->hasCompleteSpanshData(),
                );
            }
        }
    }

    public function testAcceptsAnExplicitZeroCount(): void
    {
        $system = (new SpanshSystemExtractor())->extractSystem(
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
            10477373803,
            'Col 173 Sector LY-Q d5-13',
        );

        $this->assertNotNull($system);
        $this->assertCount(1, $system->bodies);
        $this->assertSame(0, $system->bodies[0]->location_count);
    }

    public function testStoresCompleteSpanshDataOnTheBody(): void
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
        $saved = $bodies->storeSpanshBody(new Body([
            'system_address' => 123456,
            'body_id' => 8,
            'body' => 'Metadata Body',
            'planet_type' => 'High metal content body',
            'location_count' => 9,
            'gravity' => 0.4,
            'surface_temperature' => 250.0,
            'volcanism' => null,
            'radius' => 1500000.0,
        ]));

        $this->assertSame('High metal content body', $saved->planet_type);
        $this->assertSame(9, $saved->location_count);
        $this->assertSame(0.4, $saved->gravity);
        $this->assertSame(250.0, $saved->surface_temperature);
        $this->assertNull($saved->volcanism);
        $this->assertSame(1500000.0, $saved->radius);
        $this->assertNotNull($saved->spansh_checked_at);
        $uploadedBody = new Body([
            'system_address' => 123456,
            'body_id' => 8,
            'body' => 'Metadata Body',
            'radius' => 900000.0,
            'system_record' => new System([
                'system_address' => 123456,
                'name' => 'Metadata System',
            ]),
        ]);
        $storedUpload = $bodies->storeUploadBody($uploadedBody);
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
                'id64' => 10477373803,
                'name' => 'Col 173 Sector LY-Q d5-13',
                'coords' => $coords,
                'bodies' => [$body],
            ],
        ];
    }
}

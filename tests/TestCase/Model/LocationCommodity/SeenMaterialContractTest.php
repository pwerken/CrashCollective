<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\LocationCommodity;

use App\Model\Exception\InvalidUploadException;
use App\Model\LocationCommodity\SeenMaterialContract;
use App\Model\LocationCommodity\SeenMaterialSet;
use Cake\TestSuite\TestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

class SeenMaterialContractTest extends TestCase
{
    public function testParsesACompleteSetAndEmptyReplacement(): void
    {
        $contract = new SeenMaterialContract();
        $fixture = file_get_contents(
            dirname(__DIR__, 3)
            . '/Fixture/files/rhinospotter-seen-material-upload.json',
        );
        $this->assertNotFalse($fixture);
        $sets = $contract->parseBatch(json_decode(
            $fixture,
            true,
            flags: JSON_THROW_ON_ERROR,
        ));

        $this->assertCount(2, $sets);
        $this->assertSame(['Gold', 'Platinum'], $sets[0]->materials);
        $this->assertSame([], $sets[1]->materials);
        $this->assertSame(
            '2026-12-24T21:00:00+00:00',
            $sets[0]->toArray()['saved_at'],
        );
        $this->assertSame('seen_owner', SeenMaterialContract::FEATURE);
    }

    public function testAcceptsFiftySetsAndRejectsFiftyOne(): void
    {
        $contract = new SeenMaterialContract();
        $sets = [];
        for ($location = 1; $location <= 51; $location++) {
            $sets[] = $this->set(['location' => $location]);
        }

        $this->assertCount(50, $contract->parseBatch(array_slice(
            $sets,
            0,
            50,
        )));
        $this->expectException(InvalidUploadException::class);
        $contract->parseBatch($sets);
    }

    public function testRejectsDuplicateLocationSet(): void
    {
        $contract = new SeenMaterialContract();

        $this->expectException(InvalidUploadException::class);
        $contract->parseBatch([$this->set(), $this->set()]);
    }

    #[DataProvider('invalidSets')]
    public function testRejectsInvalidSet(
        mixed $value,
        string $message,
    ): void {
        $contract = new SeenMaterialContract();

        $this->expectException(InvalidUploadException::class);
        $this->expectExceptionMessage($message);
        $contract->parseBatch([$value]);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidSets(): array
    {
        $valid = [
            'system' => 'Sol',
            'body' => 'Earth',
            'location' => 1,
            'materials' => ['Gold'],
            'saved_at' => '2026-12-24T21:00:00+00:00',
        ];

        return [
            'not an object' => [[], 'object'],
            'missing field' => [
                array_diff_key($valid, ['body' => true]),
                'body field shall be present',
            ],
            'unknown field' => [
                $valid + ['note' => 'never uploaded'],
                'unsupported field',
            ],
            'empty system' => [
                array_replace($valid, ['system' => '']),
                'system field',
            ],
            'boolean location' => [
                array_replace($valid, ['location' => true]),
                'location field',
            ],
            'location over limit' => [
                array_replace($valid, ['location' => 51]),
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
        ];
    }

    public function testReplacementUsesSavedAtOrdering(): void
    {
        $contract = new SeenMaterialContract();
        $current = $this->entity(
            ['Gold'],
            '2026-12-24T21:00:00+00:00',
        );
        $newer = $this->entity(
            [],
            '2026-12-24T21:00:01+00:00',
        );
        $older = $this->entity(
            ['Platinum'],
            '2026-12-24T20:59:59+00:00',
        );
        $sameValue = $this->entity(
            ['Gold'],
            '2026-12-24T21:00:00+00:00',
        );
        $sameTimeDifferentValue = $this->entity(
            ['Platinum'],
            '2026-12-24T21:00:00+00:00',
        );

        $this->assertTrue($contract->mayReplace($current, $newer));
        $this->assertFalse($contract->mayReplace($current, $older));
        $this->assertTrue($contract->mayReplace($current, $sameValue));
        $this->assertFalse(
            $contract->mayReplace($current, $sameTimeDifferentValue),
        );
    }

    /**
     * @param array<string, mixed> $changes Field changes.
     * @return array<string, mixed>
     */
    private function set(array $changes = []): array
    {
        return array_replace([
            'system' => 'Sol',
            'body' => 'Earth',
            'location' => 1,
            'materials' => ['Gold'],
            'saved_at' => '2026-12-24T21:00:00+00:00',
        ], $changes);
    }

    /**
     * @param list<string> $materials Material values.
     * @param string $savedAt Saved timestamp.
     * @return \App\Model\LocationCommodity\SeenMaterialSet
     */
    private function entity(array $materials, string $savedAt): SeenMaterialSet
    {
        return new SeenMaterialSet(
            'Sol',
            'Earth',
            1,
            $materials,
            new DateTimeImmutable($savedAt),
        );
    }
}

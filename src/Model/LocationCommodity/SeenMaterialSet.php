<?php
declare(strict_types=1);

namespace App\Model\LocationCommodity;

use DateTimeImmutable;

final readonly class SeenMaterialSet
{
    /**
     * @param list<string> $materials Complete material set.
     */
    public function __construct(
        public string $system,
        public string $body,
        public int $location,
        public array $materials,
        public DateTimeImmutable $savedAt,
    ) {
    }

    /**
     * @return string
     */
    public function identity(): string
    {
        return json_encode(
            [$this->system, $this->body, $this->location],
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array{
     *   system: string,
     *   body: string,
     *   location: int,
     *   materials: list<string>,
     *   saved_at: string
     * }
     */
    public function toArray(): array
    {
        return [
            'system' => $this->system,
            'body' => $this->body,
            'location' => $this->location,
            'materials' => $this->materials,
            'saved_at' => $this->savedAt->format(DateTimeImmutable::ATOM),
        ];
    }
}

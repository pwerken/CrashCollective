<?php
declare(strict_types=1);

namespace App\Model\LocationCommodity;

final class CommodityCatalogue
{
    /**
     * Material names accepted by RhinoSpotter 8.7.3 and later.
     *
     * @var list<string>
     */
    private const MATERIALS = [
        'Alexandrite',
        'Bastnasite',
        'Copper',
        'Deuterium',
        'Diamond',
        'Gold',
        'Grandidierite',
        'Haematite',
        'Helium',
        'Helium-3',
        'Iridium',
        'Jadeite',
        'Lithium',
        'Low Temp Diamonds',
        'Magnesite',
        'Methanol Monohydrate Crystals',
        'Monazite',
        'Olivine',
        'Osmium',
        'Palladium',
        'Periclase Dunite',
        'Platinum',
        'Quartz Pyroxenite',
        'Rhodplumsite',
        'Ruby',
        'Samarium',
        'Sapphire',
        'Serendibite',
        'Silver',
        'Tantalum',
        'Thorium',
        'Thortveitite',
        'Titanium',
        'Tritium',
        'Uraninite',
        'Uranium',
        'Water',
    ];

    /**
     * Observed material names by Spansh planet type.
     *
     * The values use sets only for membership. Output always follows MATERIALS
     * so website and plugin responses have stable ordering.
     *
     * @var array<string, list<string>>
     */
    private const PLANET_TYPE_MATERIALS = [
        'metal rich body' => [
            'Copper',
            'Diamond',
            'Gold',
            'Haematite',
            'Helium',
            'Iridium',
            'Lithium',
            'Osmium',
            'Palladium',
            'Platinum',
            'Rhodplumsite',
            'Ruby',
            'Samarium',
            'Sapphire',
            'Silver',
            'Tantalum',
            'Thorium',
            'Titanium',
            'Uranium',
        ],
        'high metal content body' => [
            'Copper',
            'Diamond',
            'Gold',
            'Haematite',
            'Helium',
            'Iridium',
            'Lithium',
            'Osmium',
            'Palladium',
            'Platinum',
            'Rhodplumsite',
            'Ruby',
            'Samarium',
            'Sapphire',
            'Silver',
            'Tantalum',
            'Thorium',
            'Titanium',
            'Uranium',
        ],
        'rocky body' => [
            'Alexandrite',
            'Bastnasite',
            'Copper',
            'Deuterium',
            'Diamond',
            'Gold',
            'Grandidierite',
            'Haematite',
            'Helium',
            'Jadeite',
            'Low Temp Diamonds',
            'Magnesite',
            'Monazite',
            'Olivine',
            'Palladium',
            'Periclase Dunite',
            'Quartz Pyroxenite',
            'Ruby',
            'Samarium',
            'Sapphire',
            'Serendibite',
            'Silver',
            'Thorium',
            'Thortveitite',
            'Uraninite',
        ],
        'rocky ice body' => [
            'Copper',
            'Deuterium',
            'Diamond',
            'Haematite',
            'Helium',
            'Low Temp Diamonds',
            'Methanol Monohydrate Crystals',
            'Olivine',
            'Palladium',
            'Water',
        ],
        'icy body' => [
            'Deuterium',
            'Helium-3',
            'Low Temp Diamonds',
            'Methanol Monohydrate Crystals',
            'Tritium',
            'Water',
        ],
    ];

    /**
     * @return list<string>
     */
    public function allMaterials(): array
    {
        return self::MATERIALS;
    }

    /**
     * @param string $planetType Spansh planet type.
     * @return list<string>
     */
    public function materialsFor(string $planetType): array
    {
        $normalized = $this->normalizePlanetType($planetType);
        $allowed = self::PLANET_TYPE_MATERIALS[$normalized] ?? null;
        if ($allowed === null) {
            return [];
        }

        return array_values(array_filter(
            self::MATERIALS,
            static fn(string $material): bool => in_array(
                $material,
                $allowed,
                true,
            ),
        ));
    }

    /**
     * @param string $planetType Spansh planet type.
     * @return bool
     */
    public function supportsPlanetType(string $planetType): bool
    {
        $normalized = $this->normalizePlanetType($planetType);

        return isset(self::PLANET_TYPE_MATERIALS[$normalized]);
    }

    /**
     * Return a complete selection in stable catalogue order.
     *
     * @param list<mixed> $materials Submitted material names.
     * @return list<string>|null Null when the selection has invalid values or duplicates.
     */
    public function validGlobalSelection(array $materials): ?array
    {
        if (!array_is_list($materials)) {
            return null;
        }
        $selection = [];
        foreach ($materials as $material) {
            if (
                !is_string($material)
                || !in_array($material, self::MATERIALS, true)
                || isset($selection[$material])
            ) {
                return null;
            }
            $selection[$material] = true;
        }

        return array_values(array_filter(
            self::MATERIALS,
            static fn(string $material): bool => isset($selection[$material]),
        ));
    }

    /**
     * Check a multi-select value against one supported planet type.
     *
     * @param string $planetType Spansh planet type.
     * @param list<mixed> $materials Submitted material names.
     * @return bool
     */
    public function isValidSelection(
        string $planetType,
        array $materials,
    ): bool {
        $allowed = $this->materialsFor($planetType);
        if (
            $allowed === []
            || $this->validGlobalSelection($materials) === null
        ) {
            return false;
        }

        foreach ($materials as $material) {
            if (!in_array($material, $allowed, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string $planetType Spansh planet type.
     * @return string
     */
    private function normalizePlanetType(string $planetType): string
    {
        $type = strtolower(trim($planetType));
        $type = preg_replace('/\s+/', ' ', $type) ?? '';

        $type = str_replace('metal-rich', 'metal rich', $type);

        return str_ends_with($type, ' world')
            ? substr($type, 0, -5) . 'body'
            : $type;
    }
}

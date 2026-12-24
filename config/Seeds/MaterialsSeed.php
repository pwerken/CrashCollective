<?php
declare(strict_types=1);

use Migrations\BaseSeed;

class MaterialsSeed extends BaseSeed
{
    /**
     * Seed or update the complete RhinoSpotter material catalogue.
     *
     * @return void
     */
    public function run(): void
    {
        $values = [
            ['Alexandrite', 'Ale', 'mineral'],
            ['Bastnasite', 'Bas', 'mineral'],
            ['Copper', 'Cu', 'element'],
            ['Deuterium', 'H2', 'chemical'],
            ['Diamond', 'Dia', 'mineral'],
            ['Gold', 'Au', 'element'],
            ['Grandidierite', 'Gra', 'mineral'],
            ['Haematite', 'Hae', 'mineral'],
            ['Helium', 'He', 'element'],
            ['Helium-3', 'He3', 'chemical'],
            ['Iridium', 'Ir', 'element'],
            ['Jadeite', 'Jad', 'mineral'],
            ['Lithium', 'Li', 'element'],
            ['Low Temp Diamonds', 'LTD', 'mineral'],
            ['Magnesite', 'Mag', 'mineral'],
            ['Methanol Monohydrate Crystals', 'MMC', 'chemical'],
            ['Monazite', 'Mon', 'mineral'],
            ['Olivine', 'Oli', 'mineral'],
            ['Osmium', 'Os', 'element'],
            ['Palladium', 'Pd', 'element'],
            ['Periclase Dunite', 'PeD', 'mineral'],
            ['Platinum', 'Pt', 'element'],
            ['Quartz Pyroxenite', 'QP', 'mineral'],
            ['Rhodplumsite', 'Rho', 'mineral'],
            ['Ruby', 'Rub', 'mineral'],
            ['Samarium', 'Sm', 'element'],
            ['Sapphire', 'Sap', 'mineral'],
            ['Serendibite', 'Ser', 'mineral'],
            ['Silver', 'Ag', 'element'],
            ['Tantalum', 'Ta', 'element'],
            ['Thorium', 'Th', 'element'],
            ['Thortveitite', 'Tho', 'mineral'],
            ['Titanium', 'Ti', 'element'],
            ['Tritium', 'H3', 'chemical'],
            ['Uraninite', 'Ura', 'mineral'],
            ['Uranium', 'U', 'element'],
            ['Water', 'H2O', 'chemical'],
        ];
        $rows = array_values(array_map(
            static fn(array $value, int $index): array => [
                'name' => $value[0],
                'abbreviation' => $value[1],
                'category' => $value[2],
                'sort_order' => $index + 1,
            ],
            $values,
            array_keys($values),
        ));
        $this->table('materials')->insertOrSkip($rows)->save();
    }

    /**
     * @return bool
     */
    public function isIdempotent(): bool
    {
        return true;
    }
}

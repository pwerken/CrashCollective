<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\LocationCommodity;

use App\Model\LocationCommodity\CommodityCatalogue;
use Cake\TestSuite\TestCase;

class CommodityCatalogueTest extends TestCase
{
    public function testAllRhinoSpotterMaterialsAreAvailable(): void
    {
        $catalogue = new CommodityCatalogue();

        $this->assertCount(37, $catalogue->allMaterials());
        $this->assertContains('Platinum', $catalogue->allMaterials());
        $this->assertContains('Helium-3', $catalogue->allMaterials());
        $this->assertNotContains('Bromellite', $catalogue->allMaterials());
    }

    public function testPlanetTypesReturnStableCatalogueSubsets(): void
    {
        $catalogue = new CommodityCatalogue();

        $metal = $catalogue->materialsFor('Metal rich body');
        $this->assertSame($metal, $catalogue->materialsFor(
            'Metal-rich world',
        ));
        $this->assertContains('Platinum', $metal);
        $this->assertNotContains('Water', $metal);

        $ice = $catalogue->materialsFor('Icy body');
        $this->assertSame([
            'Deuterium',
            'Helium-3',
            'Low Temp Diamonds',
            'Methanol Monohydrate Crystals',
            'Tritium',
            'Water',
        ], $ice);
        $this->assertSame([], $catalogue->materialsFor('Gas giant'));
        $this->assertFalse($catalogue->supportsPlanetType('Gas giant'));
    }

    public function testMultiSelectValidationUsesThePlanetCatalogue(): void
    {
        $catalogue = new CommodityCatalogue();

        $this->assertTrue($catalogue->isValidSelection(
            'Icy body',
            ['Water', 'Tritium'],
        ));
        $this->assertTrue($catalogue->isValidSelection('Icy body', []));
        $this->assertFalse($catalogue->isValidSelection(
            'Icy body',
            ['Gold'],
        ));
        $this->assertFalse($catalogue->isValidSelection(
            'Icy body',
            ['Water', 'Water'],
        ));
        $this->assertFalse($catalogue->isValidSelection(
            'Icy body',
            ['Unknown'],
        ));
    }

    public function testGlobalSelectionUsesCanonicalOrder(): void
    {
        $catalogue = new CommodityCatalogue();

        $this->assertSame(
            ['Gold', 'Platinum'],
            $catalogue->validGlobalSelection(['Platinum', 'Gold']),
        );
        $this->assertNull(
            $catalogue->validGlobalSelection(['Gold', 'Gold']),
        );
    }
}

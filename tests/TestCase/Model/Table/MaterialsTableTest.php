<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\MaterialsTable;
use Cake\TestSuite\TestCase;

class MaterialsTableTest extends TestCase
{
    public function testSeedContainsNamesAbbreviationsAndCategories(): void
    {
        $table = $this->table();
        $names = $table->names();

        $this->assertCount(37, $names);
        $this->assertContains('Platinum', $names);
        $this->assertNotContains('Bromellite', $names);
        $gold = $table->find()
            ->where(['name' => 'Gold'])
            ->firstOrFail();
        $this->assertSame('Au', $gold->abbreviation);
        $this->assertSame('element', $gold->category);
        $water = $table->find()
            ->where(['name' => 'Water'])
            ->firstOrFail();
        $this->assertSame('H2O', $water->abbreviation);
        $this->assertSame('chemical', $water->category);
    }

    public function testAbbreviationsAreUniqueCaseInsensitive(): void
    {
        $abbreviations = array_map(
            'strtolower',
            $this->table()->find()
                ->select(['abbreviation'])
                ->all()
                ->extract('abbreviation')
                ->toList(),
        );

        $this->assertCount(
            count($abbreviations),
            array_unique($abbreviations),
        );
    }

    public function testSelectionUsesAlphabeticalCatalogueOrder(): void
    {
        $table = $this->table();

        $this->assertSame(
            ['Gold', 'Platinum'],
            $table->validSelection(['Platinum', 'Gold']),
        );
        $this->assertNull($table->validSelection(['Gold', 'Gold']));
        $this->assertNull($table->validSelection(['Unknown']));
        $this->assertSame([], $table->validSelection([]));
    }

    public function testNamesUseAlphabeticalOrder(): void
    {
        $names = $this->table()->names();
        $sorted = $names;
        sort($sorted, SORT_STRING);

        $this->assertSame($sorted, $names);
    }

    /**
     * @return \App\Model\Table\MaterialsTable
     */
    private function table(): MaterialsTable
    {
        /** @var \App\Model\Table\MaterialsTable $table */
        $table = $this->getTableLocator()->get('Materials');

        return $table;
    }
}

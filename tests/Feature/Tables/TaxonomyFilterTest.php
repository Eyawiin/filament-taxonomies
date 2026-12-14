<?php

use Eyawiin\FilamentTaxonomies\Forms\TaxonomyFilterField;
use Eyawiin\FilamentTaxonomies\Models\Taxonomy;
use Eyawiin\FilamentTaxonomies\Models\TaxonomyTerm;
use Eyawiin\FilamentTaxonomies\Tables\Filters\TaxonomyFilter;
use Eyawiin\FilamentTaxonomies\Tests\Support\Assignments\FormFixture;
use Eyawiin\FilamentTaxonomies\Tests\Support\Tables\DeckTablePage;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Indicator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    foreach (FormFixture::create() as $key => $value) {
        $this->{$key} = $value;
    }
    app('view')->addNamespace('assignment-test', dirname(__DIR__, 2) . '/Support/views');
    $this->theme = fn (string $slug): int => (int) $this->themes->terms()->where('slug', $slug)->firstOrFail()->id;
    $this->brand = fn (string $slug): int => (int) $this->brands->terms()->where('slug', $slug)->firstOrFail()->id;
    DeckTablePage::$filters = fn (): array => [TaxonomyFilter::make('themes'), TaxonomyFilter::make('brands')];
});

afterEach(function (): void {
    DeckTablePage::$filters = null;
});

/** @return list<string> */
function filteredDecks(Testable $component): array
{
    return $component->instance()->getTableRecords()->getCollection()->pluck('name')->sort()->values()->all();
}

/** @return list<string> */
function filterIndicators(Testable $component, string $filter): array
{
    $instance = $component->instance()->getTable()->getFilter($filter);
    assert($instance instanceof BaseFilter);

    return array_values(array_map(fn (Indicator $indicator): string => (string) $indicator->getLabel(), $instance->getIndicators()));
}

it('matches a term and every term below it, and any of several terms', function (): void {
    $component = Livewire::test(DeckTablePage::class);
    expect(filteredDecks($component))->toHaveCount(4);

    $component->filterTable('themes', ['terms' => [($this->theme)('disney')]]);
    expect(filteredDecks($component))->toBe(['Bicycle Lilo & Stitch', 'Tally-Ho The Lion King']);

    $component->filterTable('themes', ['terms' => [($this->theme)('pop-culture')]]);
    expect(filteredDecks($component))->toBe(['Bee The Mandalorian', 'Bicycle Lilo & Stitch', 'Tally-Ho The Lion King']);

    $component->filterTable('themes', ['terms' => [($this->theme)('disney'), ($this->theme)('wolves')]]);
    expect(filteredDecks($component))->toBe(['Bicycle Lilo & Stitch', 'Bicycle Wolves & Owls', 'Tally-Ho The Lion King']);
});

it('can require every selected term or exact assignments', function (): void {
    DeckTablePage::$filters = fn (): array => [
        TaxonomyFilter::make('all')->taxonomy('themes')->matchAll(),
        TaxonomyFilter::make('exact')->taxonomy('themes')->includeDescendants(false),
    ];
    $component = Livewire::test(DeckTablePage::class);

    $component->filterTable('all', ['terms' => [($this->theme)('animals'), ($this->theme)('owls')]]);
    expect(filteredDecks($component))->toBe(['Bicycle Wolves & Owls']);
    $component->filterTable('all', ['terms' => [($this->theme)('disney'), ($this->theme)('nature')]]);
    expect(filteredDecks($component))->toBe([]);

    $component->filterTable('all', ['terms' => []])->filterTable('exact', ['terms' => [($this->theme)('disney')]]);
    expect(filteredDecks($component))->toBe([]);
    $component->filterTable('exact', ['terms' => [($this->theme)('lilo-and-stitch'), ($this->theme)('wolves')]]);
    expect(filteredDecks($component))->toBe(['Bicycle Lilo & Stitch', 'Bicycle Wolves & Owls']);
});

it('combines with filters on other taxonomies', function (): void {
    $component = Livewire::test(DeckTablePage::class)
        ->filterTable('themes', ['terms' => [($this->theme)('nature')]])
        ->filterTable('brands', ['terms' => [($this->brand)('bicycle')]]);
    expect(filteredDecks($component))->toBe(['Bicycle Wolves & Owls']);

    $component->filterTable('themes', ['terms' => [($this->theme)('pop-culture')]]);
    expect(filteredDecks($component))->toBe(['Bicycle Lilo & Stitch']);
});

it('is labeled after its taxonomy and names the selected terms in its indicator', function (): void {
    DeckTablePage::$filters = fn (): array => [TaxonomyFilter::make('themes'), TaxonomyFilter::make('brands')->label('Brand')];
    $component = Livewire::test(DeckTablePage::class)
        ->filterTable('themes', ['terms' => [($this->theme)('disney'), ($this->theme)('lilo-and-stitch')]])
        ->filterTable('brands', ['terms' => [($this->brand)('bicycle-rider-back-red'), ($this->brand)('bee')]]);
    $table = $component->instance()->getTable();

    // "Red" exists below every brand, so it is named with its parent.
    expect($table->getFilter('themes')->getLabel())->toBe('Themes')
        ->and(filterIndicators($component, 'themes'))->toBe(['Themes: Disney, Lilo & Stitch'])
        ->and(filterIndicators($component, 'brands'))->toBe(['Brand: Rider Back › Red, Bee'])
        ->and($table->getFilter('themes')->getActiveCount())->toBe(1);

    $component->removeTableFilter('themes');
    expect(filterIndicators($component, 'themes'))->toBe([])
        ->and(filteredDecks($component))->toBe(['Bee The Mandalorian', 'Bicycle Lilo & Stitch']);
});

it('ignores unknown, foreign, hidden and malformed values instead of filtering by nothing', function (): void {
    $component = Livewire::test(DeckTablePage::class)->filterTable('themes', ['terms' => [
        999_999, 'disney', '0', -3, 1.5, ['nested'], true, ($this->brand)('bicycle'),
    ]]);
    expect(filteredDecks($component))->toHaveCount(4)
        ->and(filterIndicators($component, 'themes'))->toBe([]);

    $component->filterTable('themes', ['terms' => (string) ($this->theme)('disney')]);
    expect(filteredDecks($component))->toBe(['Bicycle Lilo & Stitch', 'Tally-Ho The Lion King']);

    [$owls, $wolves] = [($this->theme)('owls'), ($this->theme)('wolves')];
    $scopes = TaxonomyTerm::getAllGlobalScopes();

    try {
        TaxonomyTerm::addGlobalScope('hide-owls', fn (Builder $query) => $query->where('slug', '!=', 'owls'));
        $component->filterTable('themes', ['terms' => [$owls]]);
        expect(filteredDecks($component))->toHaveCount(4);

        $component->filterTable('themes', ['terms' => [$owls, $wolves]]);
        expect(filteredDecks($component))->toBe(['Bicycle Wolves & Owls'])
            ->and(filterIndicators($component, 'themes'))->toBe(['Themes: Wolves']);
    } finally {
        TaxonomyTerm::setAllGlobalScopes($scopes);
    }
});

it('hides itself while its taxonomy is missing or hidden', function (): void {
    DeckTablePage::$filters = fn (): array => [
        TaxonomyFilter::make('catalog')->taxonomy('large-catalog'),
        TaxonomyFilter::make('themes'),
        TaxonomyFilter::make('brands'),
    ];
    $scopes = Taxonomy::getAllGlobalScopes();

    try {
        Taxonomy::addGlobalScope('hide-brands', fn (Builder $query) => $query->where('slug', '!=', 'brands'));
        $component = Livewire::test(DeckTablePage::class)
            ->assertTableFilterHidden('catalog')
            ->assertTableFilterHidden('brands')
            ->assertTableFilterVisible('themes')
            ->set('tableFilters.brands', ['terms' => [($this->brand)('bee')]]);

        expect(filteredDecks($component))->toHaveCount(4)
            ->and(array_keys($component->instance()->getTable()->getFilters()))->toBe(['themes']);
    } finally {
        Taxonomy::setAllGlobalScopes($scopes);
    }
});

it('requires a table model that uses HasTaxonomies', function (): void {
    expect(fn () => TaxonomyFilter::make('themes')->apply(Taxonomy::query(), ['terms' => []]))
        ->toThrow(LogicException::class, 'HasTaxonomies');
});

it('starts from default terms given as IDs or models', function (): void {
    $disney = $this->themes->terms()->where('slug', 'disney')->firstOrFail();
    DeckTablePage::$filters = fn (): array => [
        TaxonomyFilter::make('themes')->default([$disney]),
        TaxonomyFilter::make('brands')->default(($this->brand)('tally-ho')),
    ];

    expect(filteredDecks(Livewire::test(DeckTablePage::class)))->toBe(['Tally-Ho The Lion King']);
});

it('shows the term tree in the filter form and loads large taxonomies on demand', function (): void {
    DeckTablePage::$filters = fn (): array => [
        TaxonomyFilter::make('themes'),
        TaxonomyFilter::make('brands')->lazyLoading(),
    ];
    $component = Livewire::test(DeckTablePage::class);
    $fields = collect($component->instance()->getSchema('tableFiltersForm')->getFlatComponents())
        ->filter(fn ($component): bool => $component instanceof TaxonomyFilterField)
        ->keyBy(fn (TaxonomyFilterField $field): string => $field->getTaxonomy()->slug);
    $themes = $fields['themes']->getTreeConfiguration();
    $brands = $fields['brands']->getTreeConfiguration();

    expect([$themes['layout'], $themes['lazy'], count($themes['nodes']), $themes['labels']['placeholder']])
        ->toBe(['tree', false, 12, 'All'])
        ->and([$brands['layout'], $brands['lazy'], array_column($brands['nodes'], 'name')])
        ->toBe(['dropdown', true, ['Bicycle', 'Tally-Ho', 'Bee']])
        ->and(array_filter(array_column($themes['nodes'], 'disabled')))->toBe([]);

    $key = $fields['brands']->getKey();
    $component->call('callSchemaComponentMethod', $key, 'getTreeChildren', ['parent' => ($this->brand)('bicycle')])
        ->assertReturned(fn (array $result): bool => array_column($result['nodes'], 'name') === ['Rider Back'])
        ->call('callSchemaComponentMethod', $key, 'searchTree', ['search' => 'red'])
        ->assertReturned(fn (array $result): bool => array_column($result['nodes'], 'name') === ['Red', 'Red', 'Red']);
});

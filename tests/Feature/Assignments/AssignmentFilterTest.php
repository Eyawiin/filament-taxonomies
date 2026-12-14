<?php

use Eyawiin\FilamentTaxonomies\Exceptions\InvalidTaxonomyAssignmentException;
use Eyawiin\FilamentTaxonomies\Models\Taxonomy;
use Eyawiin\FilamentTaxonomies\Models\TaxonomyTerm;
use Eyawiin\FilamentTaxonomies\Services\TaxonomyTreeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Workbench\App\Models\Deck;

beforeEach(function (): void {
    $service = app(TaxonomyTreeService::class);
    $this->themes = Taxonomy::create(['name' => 'Themes', 'slug' => 'themes']);
    $this->popCulture = $service->createTerm($this->themes, 'Pop culture', 'pop-culture');
    $this->disney = $service->createTerm($this->themes, 'Disney', 'disney', $this->popCulture);
    $this->liloAndStitch = $service->createTerm($this->themes, 'Lilo & Stitch', 'lilo-and-stitch', $this->disney);
    $this->nature = $service->createTerm($this->themes, 'Nature', 'nature');
    $this->conditions = Taxonomy::create(['name' => 'Conditions', 'slug' => 'conditions']);
    $this->sealed = $service->createTerm($this->conditions, 'Sealed', 'sealed');

    Deck::create(['name' => 'Bicycle Lilo & Stitch'])->attachTaxonomyTerms($this->themes, [$this->liloAndStitch->id]);
    Deck::where('name', 'Bicycle Lilo & Stitch')->firstOrFail()->attachTaxonomyTerms($this->conditions, [$this->sealed->id]);
    Deck::create(['name' => 'Disney Classics'])->attachTaxonomyTerms($this->themes, [$this->disney->id]);
    Deck::create(['name' => 'Wildlife'])->attachTaxonomyTerms($this->themes, [$this->nature->id]);
    Deck::create(['name' => 'Unsorted']);
});

it('matches exactly the given terms by default', function (): void {
    expect(Deck::whereHasTaxonomyTerms('themes', [$this->disney->id])->pluck('name')->all())
        ->toBe(['Disney Classics']);
});

it('also matches owners assigned below a term when descendants are included', function (): void {
    $names = Deck::whereHasTaxonomyTerms('themes', $this->popCulture, includeDescendants: true)
        ->orderBy('name')->pluck('name')->all();

    expect($names)->toBe(['Bicycle Lilo & Stitch', 'Disney Classics']);
});

it('requires every term or a term in each subtree for all-of filters', function (): void {
    $both = Deck::whereHasAllTaxonomyTerms('themes', collect([$this->popCulture, $this->disney]), includeDescendants: true)
        ->orderBy('name')->pluck('name')->all();
    $none = Deck::whereHasAllTaxonomyTerms('themes', [$this->disney->id, $this->nature->id], includeDescendants: true)
        ->pluck('name')->all();
    $acrossTaxonomies = Deck::whereHasTaxonomyTerms('themes', [$this->popCulture->id], includeDescendants: true)
        ->whereHasTaxonomyTerms('conditions', [$this->sealed->id])->pluck('name')->all();

    expect($both)->toBe(['Bicycle Lilo & Stitch', 'Disney Classics'])
        ->and($none)->toBe([])
        ->and($acrossTaxonomies)->toBe(['Bicycle Lilo & Stitch']);
});

it('matches nothing for unknown, foreign or hidden terms and hidden branches', function (): void {
    $scopes = TaxonomyTerm::getAllGlobalScopes();
    $disneyId = $this->disney->id;

    expect(Deck::whereHasTaxonomyTerms('themes', [999_999])->exists())->toBeFalse()
        ->and(Deck::whereHasTaxonomyTerms('conditions', [$this->disney->id])->exists())->toBeFalse();

    try {
        TaxonomyTerm::addGlobalScope('hide-disney', fn (Builder $query) => $query->whereKeyNot($disneyId));

        // Lilo & Stitch stays visible, but only through its hidden parent, as in the displayed tree.
        expect(Deck::whereHasTaxonomyTerms('themes', [$this->popCulture->id], includeDescendants: true)->exists())->toBeFalse()
            ->and(Deck::whereHasTaxonomyTerms('themes', [$this->liloAndStitch->id])->pluck('name')->all())->toBe(['Bicycle Lilo & Stitch']);
    } finally {
        TaxonomyTerm::setAllGlobalScopes($scopes);
    }
});

it('rejects malformed filter terms', function (mixed $terms): void {
    expect(fn () => Deck::whereHasTaxonomyTerms('themes', $terms)->get())
        ->toThrow(InvalidTaxonomyAssignmentException::class);
})->with([
    'non-numeric string' => ['disney'],
    'zero' => [[0]],
    'fraction' => [[1.5]],
    'unsaved model' => [fn () => new TaxonomyTerm],
]);

it('resolves any depth of descendants with one query', function (): void {
    $service = app(TaxonomyTreeService::class);
    $parent = $this->liloAndStitch;
    foreach (range(1, 10) as $level) {
        $parent = $service->createTerm($this->themes, "Level {$level}", "level-{$level}", $parent);
    }
    Deck::create(['name' => 'Deep'])->attachTaxonomyTerms($this->themes, [$parent->id]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $names = Deck::whereHasTaxonomyTerms('themes', [$this->popCulture->id], includeDescendants: true)->pluck('name')->all();

    // One query each: resolving the taxonomy slug, loading the visible tree and filtering owners.
    expect($names)->toContain('Deep')
        ->and(DB::getQueryLog())->toHaveCount(3);
});

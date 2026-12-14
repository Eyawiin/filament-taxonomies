<?php

namespace Eyawiin\FilamentTaxonomies\Forms;

use Eyawiin\FilamentTaxonomies\Models\Taxonomy;
use Eyawiin\FilamentTaxonomies\Support\TaxonomyOutline;
use Eyawiin\FilamentTaxonomies\Tables\Filters\TaxonomyFilter;
use LogicException;

/** @internal The term picker of TaxonomyFilter: every visible term can be chosen, nothing is saved. */
class TaxonomyFilterField extends TaxonomyTreeField
{
    protected string $translationGroup = 'assignment-tree';

    protected ?TaxonomyFilter $filter = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->default([]);
    }

    public function forFilter(TaxonomyFilter $filter): static
    {
        $this->filter = $filter;

        return $this;
    }

    public function getTaxonomy(): Taxonomy
    {
        return $this->filter()->getTaxonomy();
    }

    public function isMultiple(): bool
    {
        return true;
    }

    protected function reasons(array $ids, TaxonomyOutline $outline, Taxonomy $taxonomy): array
    {
        return array_fill_keys($ids, '');
    }

    /** The filter already reads the outline for its query and indicator; share it. */
    protected function outline(): TaxonomyOutline
    {
        return $this->filter()->getOutline();
    }

    protected function getTreeLabels(): array
    {
        // An empty filter matches every record, which Filament's own multi-select filter calls "All".
        return ['placeholder' => __('filament-tables::table.filters.multi_select.placeholder')] + parent::getTreeLabels();
    }

    private function filter(): TaxonomyFilter
    {
        return $this->filter ?? throw new LogicException('TaxonomyFilterField belongs to a TaxonomyFilter.');
    }
}

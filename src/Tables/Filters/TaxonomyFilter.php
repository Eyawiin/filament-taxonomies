<?php

namespace Eyawiin\FilamentTaxonomies\Tables\Filters;

use Closure;
use Eyawiin\FilamentTaxonomies\Concerns\HasTaxonomies;
use Eyawiin\FilamentTaxonomies\Forms\TaxonomyFilterField;
use Eyawiin\FilamentTaxonomies\Models\Taxonomy;
use Eyawiin\FilamentTaxonomies\Services\TaxonomyAssignmentService;
use Eyawiin\FilamentTaxonomies\Support\TaxonomyIdentity;
use Eyawiin\FilamentTaxonomies\Support\TaxonomyModels;
use Eyawiin\FilamentTaxonomies\Support\TaxonomyOutline;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Indicator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use LogicException;

/**
 * Filters a table of HasTaxonomies owners by the terms of one taxonomy. A selected term also
 * matches owners assigned below it, and several selected terms match owners with any of them.
 */
class TaxonomyFilter extends BaseFilter
{
    /** Values beyond this many in a filter state are ignored; nobody picks that many terms. */
    public const MAX_SELECTION = 1000;

    protected mixed $taxonomyReference = null;

    protected bool | Closure $includeDescendants = true;

    protected bool | Closure $matchAll = false;

    /** @var list<Closure(TaxonomyFilterField): mixed> */
    protected array $fieldConfiguration = [];

    private bool $resolved = false;

    private mixed $resolvedReference = null;

    private ?Taxonomy $taxonomy = null;

    private ?TaxonomyOutline $outline = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Without an explicit label, the filter is named after its taxonomy.
        $this->label(static fn (TaxonomyFilter $filter): ?string => $filter->findTaxonomy()?->name);

        $this->indicateUsing(static function (TaxonomyFilter $filter, array $state): array {
            $ids = $filter->getSelectedTermIds($state['terms'] ?? []);
            if ($ids === []) {
                return [];
            }
            $indicator = $filter->getIndicator();
            if ($indicator instanceof Indicator) {
                return [$indicator];
            }
            // Not Filament's "a, b & c": term names such as "Lilo & Stitch" contain ampersands.
            $labels = implode(', ', $filter->getTermLabels($ids));

            return [Indicator::make($indicator instanceof Htmlable
                ? new HtmlString($indicator->toHtml() . ': ' . e($labels))
                : "{$indicator}: {$labels}")];
        });

        $this->resetState(['terms' => []]);
    }

    /**
     * The taxonomy whose terms are offered: a model, ID or slug, or a closure returning one.
     * By default, the slug is the filter name.
     *
     * @param  Taxonomy|int|string|Closure  $taxonomy
     */
    public function taxonomy(mixed $taxonomy): static
    {
        $this->taxonomyReference = $taxonomy;

        return $this;
    }

    /** By default, a term also matches owners assigned to any visible term below it. */
    public function includeDescendants(bool | Closure $condition = true): static
    {
        $this->includeDescendants = $condition;

        return $this;
    }

    public function shouldIncludeDescendants(): bool
    {
        return (bool) $this->evaluate($this->includeDescendants);
    }

    /** Match owners that have every selected term (or a term below each), not just one of them. */
    public function matchAll(bool | Closure $condition = true): static
    {
        $this->matchAll = $condition;

        return $this;
    }

    public function shouldMatchAll(): bool
    {
        return (bool) $this->evaluate($this->matchAll);
    }

    /** Always show the inline checkbox tree, as TaxonomySelect::tree() does. */
    public function tree(bool | Closure $condition = true): static
    {
        $this->fieldConfiguration[] = static fn (TaxonomyFilterField $field): TaxonomyFilterField => $field->tree($condition);

        return $this;
    }

    /** Always show the searchable dropdown, as TaxonomySelect::dropdown() does. */
    public function dropdown(bool | Closure $condition = true): static
    {
        $this->fieldConfiguration[] = static fn (TaxonomyFilterField $field): TaxonomyFilterField => $field->dropdown($condition);

        return $this;
    }

    public function lazyLoading(bool | Closure | null $condition = true): static
    {
        $this->fieldConfiguration[] = static fn (TaxonomyFilterField $field): TaxonomyFilterField => $field->lazyLoading($condition);

        return $this;
    }

    public function lazyLoadingThreshold(int | Closure $terms): static
    {
        $this->fieldConfiguration[] = static fn (TaxonomyFilterField $field): TaxonomyFilterField => $field->lazyLoadingThreshold($terms);

        return $this;
    }

    public function getFormField(): TaxonomyFilterField
    {
        $field = TaxonomyFilterField::make('terms')->forFilter($this)->label($this->getLabel());
        foreach ($this->fieldConfiguration as $configure) {
            $configure($field);
        }
        $default = $this->getDefaultState();
        if (filled($default) && ! is_bool($default)) {
            $field->default(array_values(array_map(
                static fn (mixed $term): mixed => $term instanceof Model ? $term->getKey() : $term,
                Arr::wrap($default),
            )));
        }

        return $field;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<TModel>
     */
    public function apply(Builder $query, array $data = []): Builder
    {
        if ($this->isHidden()) {
            return $query;
        }
        if ($this->hasQueryModificationCallback()) {
            return parent::apply($query, $data);
        }
        $model = $query->getModel();
        if (! in_array(HasTaxonomies::class, class_uses_recursive($model), true)) {
            throw new LogicException(sprintf('TaxonomyFilter requires the table model [%s] to use HasTaxonomies.', $model::class));
        }
        $ids = $this->getSelectedTermIds($data['terms'] ?? []);
        if ($ids === []) {
            return $query;
        }
        $scope = $this->shouldMatchAll() ? 'whereHasAllTaxonomyTerms' : 'whereHasTaxonomyTerms';

        return $query->scopes([$scope => [$this->getTaxonomy(), $ids, $this->shouldIncludeDescendants()]]);
    }

    /**
     * Visible terms of the taxonomy in a filter state, in order. Unknown, hidden and malformed
     * values are ignored, so stale or tampered state never fails and never filters by nothing.
     *
     * @return list<int>
     */
    public function getSelectedTermIds(mixed $state): array
    {
        $values = is_array($state) ? array_slice(array_values($state), 0, self::MAX_SELECTION) : [$state];
        $ids = [];
        foreach ($values as $value) {
            $id = TaxonomyIdentity::normalize($value, TaxonomyIdentity::MAX_BROWSER_ID);
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $outline = $this->getOutline();

        return array_values(array_filter($ids, $outline->has(...)));
    }

    /**
     * Term names for the indicator. A name that occurs more than once in the taxonomy, such as
     * the back color "Red" below several brands, is prefixed with its parent.
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    public function getTermLabels(array $ids): array
    {
        $outline = $this->getOutline();
        $counts = array_count_values(array_map($outline->name(...), $outline->ids()));

        return array_map(static function (int $id) use ($outline, $counts): string {
            $name = $outline->name($id);
            $parent = $outline->parent($id);

            return ($counts[$name] ?? 0) > 1 && $parent !== null ? $outline->name($parent) . ' › ' . $name : $name;
        }, $ids);
    }

    public function getTaxonomy(): Taxonomy
    {
        return $this->findTaxonomy() ?? throw (new ModelNotFoundException)->setModel(TaxonomyModels::taxonomy());
    }

    /** Null when the taxonomy does not exist or global scopes hide it; resolved once per reference. */
    public function findTaxonomy(): ?Taxonomy
    {
        $reference = $this->evaluate($this->taxonomyReference) ?? $this->getName();
        if (! $this->resolved || $this->resolvedReference !== $reference) {
            try {
                $this->taxonomy = app(TaxonomyAssignmentService::class)->resolveTaxonomy($reference);
            } catch (ModelNotFoundException) {
                $this->taxonomy = null;
            }
            $this->resolved = true;
            $this->resolvedReference = $reference;
            $this->outline = null;
        }

        return $this->taxonomy;
    }

    /** The visible structure of the taxonomy, read once per request and shared with the field. */
    public function getOutline(): TaxonomyOutline
    {
        $taxonomy = $this->getTaxonomy();

        return $this->outline ??= TaxonomyOutline::for($taxonomy);
    }

    /** A filter whose taxonomy was deleted or is hidden disappears instead of breaking the table. */
    public function isHidden(): bool
    {
        return parent::isHidden() || $this->findTaxonomy() === null;
    }
}

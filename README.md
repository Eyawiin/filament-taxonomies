# A flexible taxonomy and hierarchical term management plugin for Filament.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/eyawiin/filament-taxonomies.svg?style=flat-square)](https://packagist.org/packages/eyawiin/filament-taxonomies)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/eyawiin/filament-taxonomies/tests.yml?branch=5.x&label=tests&style=flat-square)](https://github.com/eyawiin/filament-taxonomies/actions?query=workflow%3Atests+branch%3A5.x)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/eyawiin/filament-taxonomies/code-style.yml?branch=5.x&label=code%20style&style=flat-square)](https://github.com/eyawiin/filament-taxonomies/actions?query=workflow%3Acode-style+branch%3A5.x)
[![Total Downloads](https://img.shields.io/packagist/dt/eyawiin/filament-taxonomies.svg?style=flat-square)](https://packagist.org/packages/eyawiin/filament-taxonomies)



Filament Taxonomies lets administrators define taxonomies and organize their terms into nested trees. The package registers a Taxonomies resource in your Filament panel, where you can create taxonomies and manage their terms.

## Installation

You can install the package via composer:

```bash
composer require eyawiin/filament-taxonomies
```

> [!IMPORTANT]
> If you have not set up a custom theme and are using Filament Panels follow the instructions in the [Filament Docs](https://filamentphp.com/docs/5.x/styling/overview#creating-a-custom-theme) first.

After setting up a custom theme add the plugin's views to your theme css file or your app's css file if using the standalone packages.

```css
@source '../../../../vendor/eyawiin/filament-taxonomies/resources/**/*.blade.php';
```

You can publish and run the migrations with:

```bash
php artisan vendor:publish --tag="filament-taxonomies-migrations"
php artisan migrate
```

Publish the package's compiled JavaScript and CSS after installation and after
every package update:

```bash
php artisan filament:assets
```

Publish the config file only to use [your own models](#using-your-own-models):

```bash
php artisan vendor:publish --tag="filament-taxonomies-config"
```

It publishes `config/filament-taxonomies.php` and merges under
`config('filament-taxonomies')`.
The interactive `php artisan filament-taxonomies:install` command publishes
config/migrations and offers to run migrations. It does not install the panel
plugin or build your theme; follow those steps below.

Optionally, you can publish the views using

```bash
php artisan vendor:publish --tag="filament-taxonomies-views"
```

This is the contents of the published config file:

```php
return [
    'models' => [
        'taxonomy' => Eyawiin\FilamentTaxonomies\Models\Taxonomy::class,
        'term' => Eyawiin\FilamentTaxonomies\Models\TaxonomyTerm::class,
    ],
];
```

## Usage

Register the plugin on your Filament panel:

```php
use Eyawiin\FilamentTaxonomies\FilamentTaxonomiesPlugin;
use Filament\Panel;

public function panel(Panel $panel): Panel
{
    return $panel
        // Keep your existing panel configuration here.
        ->plugin(FilamentTaxonomiesPlugin::make());
}
```

Open **Taxonomies** in the panel navigation to create a taxonomy, then choose **Manage Terms** to organize its terms in a tree. Drag a term by its handle and drop it near the top of another row to place it before, in the middle to make it a child, or near the bottom to place it after. You can also use the row's **Move up** and **Move down** buttons to reorder siblings without dragging. Use **Edit** to change a term's parent. The search box above the tree shows matching terms below their parents; reordering pauses until you clear it.

### Configuring the plugin

All options are optional and apply to the panel you register the plugin on.
Each accepts a closure, which is evaluated per request; use one for
translated labels:

```php
use App\Filament\Resources\TaxonomyResource;
use Eyawiin\FilamentTaxonomies\FilamentTaxonomiesPlugin;

FilamentTaxonomiesPlugin::make()
    ->navigationLabel(fn (): string => __('Vocabularies'))
    ->navigationIcon('heroicon-o-book-open')
    ->navigationGroup('Content')              // Group of the list entry; default: none.
    ->navigationSort(3)
    ->taxonomyNavigationGroup('Vocabularies') // Group of the per-taxonomy entries.
    ->lazyLoadingThreshold(250)               // Default: 100 visible terms.
    ->resource(TaxonomyResource::class);      // A subclass of the package resource.
```

Up to the lazy loading threshold, **Manage Terms** renders a taxonomy's whole
tree and expands branches in the browser. Larger taxonomies start with their root
terms and load a branch when you expand it, 50 terms at a time with **Show more**.
Each user's expanded branches are remembered in the session. The threshold also
decides when the parent selector in the term form loads on demand. Use `0` to
always load on demand.

By default the navigation shows the taxonomy list as its own entry and every
visible taxonomy, with its term count, in a **Taxonomies** group. Listing the
taxonomies costs one query per page load; call `->taxonomyNavigation(false)` to
show a single standard resource entry instead. A custom resource class must
extend `Eyawiin\FilamentTaxonomies\Resources\Taxonomies\TaxonomyResource`, for
example to scope `getEloquentQuery()`.

### Translations

Every label and message comes from the package's language files, which ship in
English and German. The panel follows your application locale, so setting
`APP_LOCALE=de` is enough. Publish the files to `lang/vendor/filament-taxonomies`
to change wording or add a locale:

```bash
php artisan vendor:publish --tag="filament-taxonomies-translations"
```

Errors from the hierarchy service, such as "The affected hierarchy contains a
cycle.", are English sentences shown through Laravel's JSON translations. The
package's `de.json` covers them in German; for other locales, translate them in
your application's `lang/{locale}.json` with the English sentence as the key.

### Using your own models

To add attributes or relationships, for example an image or release date for
each term, extend the package models and register them in the published config
file:

```php
namespace App\Models;

use Eyawiin\FilamentTaxonomies\Models\TaxonomyTerm;

class Category extends TaxonomyTerm
{
    protected $casts = ['released_at' => 'date'];
}
```

```php
// config/filament-taxonomies.php
'models' => [
    'taxonomy' => Eyawiin\FilamentTaxonomies\Models\Taxonomy::class,
    'term' => App\Models\Category::class,
],
```

The resource, forms, relations, tree service and assignment API then use your
classes. Custom models must extend the package models and keep their tables
(`taxonomies` and `taxonomy_terms`); add columns with your own migration.
Register global scopes on your classes, because Eloquent applies them per class.
A policy registered for a package model also applies to its subclasses. Table
names are fixed: the migrations, assignment queries and slug constraint
diagnostics depend on them.

## Assigning terms to Eloquent models

Publish migrations again and run `php artisan migrate` after updating to this
version. The new `taxonomy_term_assignments` table stores explicit assignments.
No existing records are assigned automatically.

Add the trait to each owner model:

```php
use Eyawiin\FilamentTaxonomies\Concerns\HasTaxonomies;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    use HasTaxonomies;
}
```

Use the taxonomy model, a positive integer taxonomy ID, or its **exact slug**.
Strings always mean slugs, including numeric strings. Term arguments are distinct
positive integer IDs or lossless integer strings:

```php
$article->attachTaxonomyTerms('topics', [$termId]); // Repeating this is idempotent.
$article->detachTaxonomyTerms($taxonomy, [$termId]);
$article->syncTaxonomyTerms($taxonomy->id, [$firstId, $secondId]);
$article->syncTaxonomyTerms('topics', []); // Clears topics; preserves other taxonomies.

$article->termsForTaxonomy('topics')->get();
$article->taxonomyTerms; // Every visible explicitly assigned term.
Article::with('taxonomyTerms')->get();
Article::whereHas('taxonomyTerms', fn ($query) =>
    $query->where('taxonomy_terms.id', $termId)
)->get();
```

Assigning a child does not assign its parents, children or siblings. Multiple
terms per taxonomy are allowed. The relation supports normal Eloquent reading,
eager loading and query constraints. Write through the trait methods or
`TaxonomyAssignmentService`; native relation `attach`/`sync`, pivot writes and
raw imports bypass the managed checks. When an owner query joins other tables,
select the owner table’s columns (for example `articles.*`) so Eloquent hydrates
the owner’s own ID and attributes.

### Filtering owners by terms

`HasTaxonomies` adds query scopes for filters such as API query parameters. Pass
the taxonomy (model, ID or slug) and one or more term models or IDs:

```php
// Decks assigned to Disney or to any theme below it, such as Lilo & Stitch.
Deck::whereHasTaxonomyTerms('themes', $disney, includeDescendants: true)->get();

// Decks assigned to at least one of several terms.
Deck::whereHasTaxonomyTerms('themes', [$wolvesId, $owlsId])->get();

// A match in every subtree, combined with a filter on another taxonomy.
Deck::whereHasAllTaxonomyTerms('themes', [$disney, $nature], includeDescendants: true)
    ->whereHasTaxonomyTerms('brands', [$bicycleId], includeDescendants: true)
    ->get();
```

Without `includeDescendants`, only exact assignments match. Descendants are
resolved with one query, however deep the tree. Unknown, foreign and hidden
terms match nothing, as do terms reachable only through a hidden ancestor, just
like in the displayed tree. Malformed term values throw
`InvalidTaxonomyAssignmentException`, so validate request input first. An empty
term list matches no owners in `whereHasTaxonomyTerms()` and adds no condition
in `whereHasAllTaxonomyTerms()`, so apply the scopes only when a filter is set:

```php
Deck::query()
    ->when($request->filled('theme'), fn ($query) => $query->whereHasTaxonomyTerms(
        'themes', (array) $request->input('theme'), includeDescendants: true,
    ))
    ->paginate();
```

Owners must be saved, have an unchanged positive integer, UUID, or ULID primary
key, and use the default database connection. UUID/ULID models must
use Eloquent's string key type (configured by native `HasUuids`/`HasUlids`).
ULID letter case is preserved, including Laravel's generated lowercase IDs.
The pivot uses a 36-character string owner key,
so these owner types can coexist. Morph aliases are supported, must be ASCII
letters/digits/underscore/backslash/dot/hyphen, and fit in 191 bytes. MySQL owner
keys and morph types use binary ASCII collation. Keep aliases stable; changing
an alias or adopting a morph map requires migrating existing pivot types.
Custom string keys and cross-connection ownership are unsupported.

Managed writes recheck scoped owners, taxonomies and term membership inside a
transaction, locking the taxonomy first and then the owner. MySQL 8.4/InnoDB
serializes cooperating writers, including term deletion; the last completed sync
sets the selection for that taxonomy. No automatic retry replays consumer code.
For larger application transactions acquire taxonomy locks in ascending ID order
**before** owner writes, or let these methods own their transaction. Deadlocks
from another lock order propagate to the caller. SQLite has functional coverage;
other databases have no concurrency guarantee here.

Foreign, deleted, hidden, duplicate or malformed term inputs reject the whole
operation. Sync also rejects an existing assignment hidden by a term scope,
rather than clearing invisible data. Attach/detach can still operate on visible
terms. The service performs domain checks without authentication; consumers must
authorize the owner and assignment operation. Global scopes provide visibility,
not a tenant ownership schema or a replacement for authorization.

Term/taxonomy deletion cascades to their assignments. Normal owner hard deletion
cleans its pivot rows via a model event. Soft deletion retains them; restoration
makes them available again, and force deletion removes them. Wrap owner deletion
in `DB::transaction()` when owner deletion and cleanup must be atomic.
Query-builder/bulk deletion, `deleteQuietly()` and raw SQL do not dispatch that
cleanup event. For those paths, explicitly clean each loaded owner's assignments
in the **same transaction** as its hard deletion:

```php
DB::transaction(function () use ($article): void {
    Article::whereKey($article->getKey())->delete();
    app(\Eyawiin\FilamentTaxonomies\Services\TaxonomyAssignmentService::class)
        ->forgetOwner($article);
});
```

Do not call that cleanup for soft deletion. A polymorphic owner foreign key cannot
protect eventless deletion; applications remain responsible for those paths.
Reusable assignment form fields are described below.

### Trying assignments in the workbench

The workbench supports both the backend API and reusable assignment controls in Filament.
The workbench `User` already includes `HasTaxonomies` for manual API testing.
From the repository root:

```bash
composer build
php vendor/bin/testbench tinker
```

Paste these statements in Tinker:

```php
use Eyawiin\FilamentTaxonomies\Models\Taxonomy;
use Eyawiin\FilamentTaxonomies\Services\TaxonomyTreeService;
use Workbench\Database\Factories\UserFactory;

$user = UserFactory::new()->create(['name' => 'Assignment demo']);
$taxonomy = Taxonomy::create(['name' => 'Assignment demo', 'slug' => 'assignment-demo-' . uniqid()]);
$term = app(TaxonomyTreeService::class)->createTerm($taxonomy, 'Demo term', 'demo');

$user->attachTaxonomyTerms($taxonomy, [$term->id]);
$user->termsForTaxonomy($taxonomy)->pluck('taxonomy_terms.name')->all(); // ["Demo term"]
$user->syncTaxonomyTerms($taxonomy, []);
$user->taxonomyTerms()->count(); // 0
```

The demo taxonomy also appears on the normal Manage Terms page. Cleanup:

```php
\Illuminate\Support\Facades\DB::transaction(fn () => $user->delete());
app(TaxonomyTreeService::class)->deleteTaxonomy($taxonomy);
```

The automated assignment suite exercises owner types, key formats, scopes,
invalid inputs, rollback and cleanup:

```bash
composer test -- tests/Feature/Assignments --no-coverage
```

## Taxonomy fields in resource forms

Use `HasTaxonomies` on the owner model, run the assignment migration, and use
`TaxonomySelect` in the resource's schema:

```php
use Eyawiin\FilamentTaxonomies\Forms\TaxonomySelect;

TaxonomySelect::make('topic_ids')
    ->label('Topics')
    ->taxonomy('topics') // Exact slug; an integer means an ID.
    ->multiple(),

TaxonomySelect::make('level_id')
    ->label('Level')
    ->taxonomy('levels'),
```

These are relationship fields: their names are form state paths, not columns on
the owner. They hydrate assigned IDs and save through the scoped assignment
service after a new owner has been created. Single state is an ID or `null`;
multiple state is a list of IDs, with `[]` clearing that taxonomy. Neither field
changes assignments in other taxonomies. By default selecting a branch assigns
only that term; browsing its children does not select them.

For multiple fields, opt into automatic ancestor selection:

```php
TaxonomySelect::make('topic_ids')
    ->taxonomy('topics')
    ->multiple()
    ->selectAncestors(); // Also accepts a reactive boolean closure.
```

Selecting a child then assigns every visible, permitted ancestor. It does not
select siblings or descendants. Unchecking a selected parent also removes its
selected descendants; unchecking a child keeps its parents.
An unavailable or denied ancestor makes its descendants unselectable in this
mode. Existing child assignments expand in editable form state when the mode is
enabled; opening the form does not write assignments, and normal saving persists
the expanded selection. Programmatic form submissions must include the complete
ancestor chain; validation checks it again under the taxonomy lock. Read-only and
disabled fields keep their existing state. Single fields ignore this setting.

A checkbox shows the term's own assignment. A collapsed parent also shows how
many terms below it are selected, so its own assignment stays distinct from its
descendants. Counts include intermediate ancestors. The UI does not claim to
remember which assignments were added automatically.

### Layout and loading

The field adapts to the taxonomy size. Up to the lazy loading threshold of 100
visible terms, the browser receives the whole tree: multiple fields show an
inline checkbox tree, single fields a compact dropdown. Larger taxonomies use a
searchable dropdown that loads branches and search results from the server.

```php
TaxonomySelect::make('theme_ids')->taxonomy('themes')->multiple()
    ->tree();     // Always the inline tree, also for large taxonomies.

TaxonomySelect::make('theme_ids')->taxonomy('themes')->multiple()
    ->dropdown(); // Always the dropdown, also for small taxonomies.

TaxonomySelect::make('theme_ids')->taxonomy('themes')->multiple()
    ->lazyLoadingThreshold(250); // Or ->lazyLoading() / ->lazyLoading(false) to force it.
```

`tree()`, `dropdown()` and `lazyLoading()` accept a boolean closure. To change the
default for every field, configure it once, for example in a service provider:

```php
TaxonomySelect::configureUsing(fn (TaxonomySelect $field) => $field->lazyLoadingThreshold(250));
```

When the field loads on demand, the browser asks the field for one branch (100
terms, then **Show more terms**), for search results (the first 50 matches) and
for terms it has not seen, such as after a form fill. These Livewire calls return
only visible terms of the field's taxonomy, with the same disabled reasons as
the full tree.

**Enable Filament database transactions on create/edit pages** (or on the panel)
to make the owner and all relationship fields one atomic save:

```php
// On your CreateRecord and EditRecord pages:
protected ?bool $hasDatabaseTransactions = true;

// Alternatively, on the panel:
$panel->databaseTransactions();
```

Inside an outer transaction, validation locks the form's visible, writable
field taxonomies in ascending ID order before native owner writes. Saving checks
current term visibility and permissions again under the taxonomy lock. A failure
becomes a field validation error; the outer transaction rolls back the owner and
other fields. Without an outer transaction, only each assignment service call is
atomic: earlier owner/field writes can survive a later failure. Custom forms and
modal actions must wrap validation, owner creation/update and relationship saving
in the same transaction; actions can use `->databaseTransaction()`.

Use one assignment field per taxonomy per owner. Two different taxonomy fields
can safely coexist; duplicate writable fields for the same owner/taxonomy are
rejected during validation. In relationship repeaters the field binds to the row's
Eloquent owner; each owner must use `HasTaxonomies`. In a plain JSON repeater,
use `->saved(false)->dehydrated()` for a state-only picker: the selected IDs are
stored in that JSON row, with no relationship hydration/saving on the root owner.
The default assignment mode rejects a JSON repeater configuration rather than
accidentally overwriting root-owner assignments.
A custom create form must call `$form->model($record)->saveRelationships()` after
persisting the owner, as native Filament resource pages do.

The consumer resource authorizes owner access. Assignment permission is separate
from permission to edit the taxonomy or its terms; global model scopes always
restrict selectable terms. Add your application's assignment policy explicitly:

```php
TaxonomySelect::make('topic_ids')->taxonomy('topics')->multiple()
    ->canAssignUsing(fn ($taxonomy, $record): bool =>
        auth()->user()->can('assignTerms', [$taxonomy, $record]))
    ->disableTermWhen(fn ($term): bool => $term->slug === 'restricted');
```

The callbacks can receive `taxonomy`, `record` (`null` on create), and, for
`disableTermWhen()`, `term`. They must be read-only and deterministic; they run
while rendering, validating and saving. Denying the whole taxonomy denies clearing
too. If a user should edit other owner attributes while leaving assignments
untouched, also configure `->readOnly()` for that user to skip assignment saving.
Disabled terms remain in the tree with a reason and can be explored, but
cannot be selected. Disabled, hidden and read-only fields do not save assignments.
Taxonomy references, multiple mode and callbacks may use closures for reactive
forms; changing the taxonomy does not silently replace old selection state.

Unavailable selections are shown explicitly and are never silently discarded.
A single field opening an owner with several existing assignments requires an
explicit new single choice or clearing. Scoped-out existing assignments block a
full sync, including clearing, to protect data the caller cannot see. Handle those
through an authorized backend workflow. Current browser term IDs are positive
integers up to `2^53 - 1`; larger IDs remain unavailable rather than being rounded.

### Using the field

- **Inline tree:** check terms directly. Chevrons, **Expand all** and **Collapse
  all** open branches. Above 10 terms a search box lists matches with their path.
  The footer counts the selection and offers **Clear selection**.
- **Dropdown:** the button shows the chosen term with its path, or the number of
  selected terms. Selected terms of a multiple field appear as chips with their
  path and a remove button; with ancestor selection, only the deepest term of
  each path gets a chip. More than 20 chips collapse behind **Show all**. Single
  fields offer **None** (or **No parent** in the parent selector) to clear.
- **Keyboard:** Tab moves into the tree. Up and Down move, Right expands or enters
  a branch, Left collapses or goes to the parent, Home and End jump. Space and
  Enter select, or toggle in multiple fields. In the search box, Down moves into
  the results and Enter picks the first match. Escape closes the dropdown and
  returns focus to its button.

Changes only update the form state; the normal **Save** persists them. There is
no extra Apply or confirmation step. Restricted and unavailable assignments
cannot be removed here: they stay checked with their reason, keep their
ancestors selected, and survive **Clear selection**.

The field supports RTL, dark mode, disabled and read-only state, live
configuration, repeaters and Filament action modals. A plain action fills its
modal with defaults and does not load existing assignments; pass
`->fillForm(fn (Model $record): array => $record->attributesToArray())` to show
them, as resource edit actions do.

## Filtering tables by terms

`TaxonomyFilter` filters a table by the terms of one taxonomy, with the same
tree or dropdown as the field. The filter name is the taxonomy slug unless you
pass a taxonomy, and the taxonomy name is the default label:

```php
use Eyawiin\FilamentTaxonomies\Tables\Filters\TaxonomyFilter;

public static function table(Table $table): Table
{
    return $table
        ->columns([/* ... */])
        ->filters([
            TaxonomyFilter::make('themes'),
            TaxonomyFilter::make('brand')->taxonomy('brands')->label('Brand'),
        ]);
}
```

Choosing **Disney** lists every deck assigned to Disney or to a term below it,
such as Lilo & Stitch. Several chosen terms match decks with any of them. The
indicator names the chosen terms, for example *Themes: Disney, Wolves*; a name
that occurs more than once in the taxonomy is shown with its parent, as in
*Brand: Rider Back › Red*.

```php
TaxonomyFilter::make('themes')->includeDescendants(false); // Only exact assignments.
TaxonomyFilter::make('themes')->matchAll();                // Every chosen term, or a term below each.
TaxonomyFilter::make('themes')->default([$disney]);        // Preselected terms, as models or IDs.
TaxonomyFilter::make('themes')->dropdown();                // Also tree(), lazyLoading(), lazyLoadingThreshold().
```

Layout and loading follow the field: up to 100 visible terms the filter shows
the inline checkbox tree, larger taxonomies the searchable dropdown that loads
on demand (see [Layout and loading](#layout-and-loading)). Configure every
filter at once with `TaxonomyFilter::configureUsing()`.

The table's model must use `HasTaxonomies`. The filter applies
`whereHasTaxonomyTerms()` or `whereHasAllTaxonomyTerms()` from
[Filtering owners by terms](#filtering-owners-by-terms); a custom `->query()`
replaces that and receives the raw IDs in `$data['terms']`, which
`$filter->getSelectedTermIds()` reduces to visible terms. Filtering only reads
assignments, so every visible term can be chosen and `canAssignUsing()` or
`disableTermWhen()` do not apply; global scopes still hide terms. Unknown,
hidden or malformed values, for example from an old bookmarked URL, are ignored
instead of filtering by nothing. When the taxonomy is missing or hidden, the
filter disappears instead of breaking the table.

## Authorization and visibility

Taxonomy CRUD keeps Filament's standard policy abilities. Listing requires
`viewAny` on `Taxonomy`; managing a taxonomy's terms also requires `view` on that
taxonomy. Term operations use a separate `TaxonomyTerm` policy:

| Operation | Term policy method |
| --- | --- |
| Create | `create($user, $taxonomy)` |
| Edit, change parent, move, or reorder | `update($user, $term)` |
| Delete | `delete($user, $term)` |

Register the policies through Laravel's policy discovery or `Gate::policy()`.
The create policy receives the owning `Taxonomy` as additional context; existing
one-argument create policies continue to work. Term deletion permission is
independent of permission to delete a taxonomy.

Checks use the active panel guard and run when operations execute, including
direct Livewire movement requests and submissions after a modal was opened.
Denied actions are hidden; movement arrows remain visible and disabled.

As in Filament, missing policies or methods allow access in normal mode, subject
to Gate before callbacks. Define every listed ability for a read-only policy.
A panel using `strictAuthorization()` reports missing policies or methods.

Navigation, record pages, parent options, and mutation lookups honor resource
queries and model global scopes. Scope changes are checked again on subsequent
Livewire requests. A `view` policy controls access to Manage Terms; use query
scopes to exclude records from the taxonomy list itself. Taxonomies are global
by default, without an ownership or tenant schema.

The tree service remains independent of authentication. Consumers calling it
directly must authorize their own integration before invoking mutations.

## Tree size and imported data

Manage Terms, the parent selector and assignment fields all switch to on-demand
loading above the lazy loading threshold (100 visible terms by default). Below it
they render the whole visible tree, which keeps expanding and searching instant.
Above it, page size and DOM stay small regardless of the taxonomy size, at the
cost of a short request when you expand a branch or search.

Measured with the repository's performance harness on an Apple silicon Mac:

| Fixture | Manage Terms | Parent selector |
| --- | --- | --- |
| 100 terms, rendered at once | 0.85 s, 1.5 MB HTML, 4,900 elements | 0.35 s |
| 1,000 terms, loaded on demand | 0.33 s, 0.4 MB HTML, 1,600 elements | 0.25 s |

Before on-demand loading, the 1,000-term management page needed about 11 s,
12 MB of HTML and 37,000 elements on the earlier reference machine. Very deep
trees still exhaust indentation space; use search to reach deep terms. Benchmark
your own labels, policies and hardware before raising the threshold.

Managed writes validate hierarchy and coordinate locking. Raw imports do not
automatically receive those checks. To inspect an import without changing it:

```php
$issues = app(\Eyawiin\FilamentTaxonomies\Services\TaxonomyTreeService::class)
    ->diagnoseTree($taxonomy);
```

Each result contains `term_id` and `reason`: `cycle`,
`missing_or_foreign_parent`, or `invalid_identity` for a nonpositive or unrepresentable term/ancestor
key. IDs outside PHP’s native integer range remain decimal strings in diagnostic
results. A reason applies to the term's ancestor chain,
including descendants affected by the defect. This read deliberately includes
scoped-out structural rows; authorize access to the **entire taxonomy** before
exposing its results. It is an import/admin diagnostic, not a scoped UI listing.
It does not repair records or check slug/position rules.

Normal trees show rooted visible branches only. Orphans, cycles, and branches
behind hidden ancestors are omitted; an empty display does not prove that no
stored terms exist. Diagnose and explicitly repair malformed imports in the
consumer application before using managed operations on the affected hierarchy.

### Identity ranges

Managed storage operations require positive IDs within PHP’s native integer
range. Unsigned imports beyond that range are rejected before record lookup;
diagnostics preserve their exact decimal IDs. Generated term IDs at the native
integer ceiling are rejected and rolled back because the database driver can
already have clamped an overflowing insert ID.

The current browser term controls require IDs from 1 through
9,007,199,254,740,991 (JavaScript’s largest exact integer). Larger term IDs and
their branches are omitted from the editor and parent options; incoming IDs
outside this range are rejected. This bounds the current browser representation,
not the schema or backend service. Supporting larger browser IDs requires a
future conversion to lossless string IDs throughout state, events and actions.

## Compatibility

The package requires Laravel 12 or 13, Filament 5, PHP 8.2+ and Tailwind CSS 4.1+.
Laravel 11 is no longer supported: it stopped receiving security fixes on
2026-03-12, and Composer now refuses to install it because of unfixed advisories.
[Filament installation requirements](https://filamentphp.com/docs/5.x/introduction/installation)

| Laravel | PHP test lanes | Testbench |
| --- | --- | --- |
| 12 | 8.2, 8.3, 8.4 | 10 |
| 13 | 8.3, 8.4 | 11 |

PHP tests run lowest/stable dependencies on Ubuntu and Windows. These are CI
lanes, not a claim that every version allowed by Composer has been verified.
PHP 8.5+ is not in this package's current CI matrix. MySQL 8.4/InnoDB has a
focused contention/constraint lane; SQLite is the functional test backend.
Managed writes require one default database connection and cooperating service
writers; other engines and raw writes have no concurrency guarantee here.

## Development and testing

The tooling behaves the same on macOS, Linux, Windows and WSL. You need PHP 8.2+
with Composer and Node 22.12+ (CI uses Node 24). From a clean checkout:

```bash
composer install
npm ci
npm run test:js
npm run check:build
composer test -- --no-coverage
composer analyse
composer test:lint
```

Compiled package assets are committed. After changing JavaScript, run
`npm run build` and commit its output. `npm run check:build` compares all
bundles byte for byte using locked dependencies.

The committed `testbench.yaml` defines workbench setup. `composer prepare`
generates ignored `workbench/storage` directories without symlinks. Workbench
builds publish Filament's assets, run migrations rather than wiping existing
data, and create the workbench login user when it is missing. Composer also
republishes Filament's assets after every install or update. The development
database is the gitignored `workbench/database/database.sqlite`, outside
Testbench's purgeable vendor skeleton and storage directories. Preparation
creates it only when absent; an existing legacy vendor database is copied with
a WAL-aware SQLite snapshot before Composer cleanup. To build and open the
workbench, see [Local backend playground](#local-backend-playground).

Focused browser and fresh-consumer verification:

```bash
npx playwright install --with-deps chromium
npm run build:theme
npm run test:browser
composer test:distribution
```

The browser fixture uses `build/browser.sqlite` and port 8011. Distribution
verification creates a fresh Laravel app from the archive in ignored `build/`,
checks config/migrations/views/assets, exercises CRUD/parenting/movement/policy,
and tests repeated native dragging on port 8012. It requires Composer network
access, Node, Chromium and PHP ZipArchive. Both ports must be free.
[Browser verification and human screen-reader checklist](tests-browser/README.md).

For independent-process MySQL 8.4 verification, see
[the concurrency runner](tests-concurrency/README.md). `composer test:concurrency`
requires an explicitly configured disposable MySQL server and fails if it is
unavailable. It never silently skips the database gate. Other MySQL 8 servers,
such as Laravel Herd's, can run it as an informational check with
`TAXONOMY_MYSQL_ALLOW_UNVERIFIED_VERSION=1`.

Optional isolated scale measurements are documented in
[the performance harness](tests-performance/README.md); run them with
`npm run test:performance`. Design decisions, recorded measurements and open
acceptance checks are in [docs/development](docs/development/README.md).

Formatting CI runs `pint --test` without committing or pushing changes.

## Local backend playground

The workbench is a small Laravel application with this package installed. It
keeps its data in the gitignored `workbench/database/database.sqlite` and signs
you in as `test@example.com` (password `password`). From the package root:

```bash
npm run build:theme
composer demo
composer serve
```

Open <http://127.0.0.1:8000>. Every panel page signs you in as the workbench
user when nobody is signed in, so bookmarks and deep links work too. After
logging out, the regular `/admin/login` form stays available;
`/_workbench/login/{id}` switches to another user. Run `npm run build:theme`
again after changing Blade views or theme CSS, and `composer build` after
updating Composer dependencies.

`composer demo` prepares persistent workbench storage, builds/migrates the
workbench and seeds a small collection of playing-card decks: **Themes** (for
example Pop culture › Disney › Lilo & Stitch) and **Brands** (for example
Bicycle › Rider Back › Red), each with 12 terms across three levels, plus four
Decks such as **Bicycle Lilo & Stitch**. Open `/admin/decks` to create/edit Decks
and try multiple Themes and a single Brand. The deck list has a filter for each
taxonomy: choose Disney under **Themes** to list the Lilo & Stitch and Lion King
decks. Re-running adds missing fixture
entries and preserves existing names and Deck assignments. It does not reset the
database.

To generate more random Decks after seeding, use Tinker:

```php
Workbench\Database\Factories\DeckFactory::new()->withDemoTerms()->count(10)->create();
```

`DeckFactory::new()->create()` makes an unrelated Deck with no assignments;
`withDemoTerms()` attaches Lilo & Stitch, Wolves and a red Bicycle Rider Back, or
the theme and brand slugs you pass. The `DemoTaxonomyFactory` has `themes()` and
`brands()` states that create nested terms
through the managed tree service. These models, factories, seeders and the Deck
resource belong to the local workbench and are excluded from package archives.

### Using a `.test` domain with Laravel Herd

[Laravel Herd](https://herd.laravel.com) can serve the workbench directly, without
`composer serve`. Build the theme and run `composer demo` (or `composer build`) as
above, then link the package root once:

```bash
herd link filament-taxonomies
```

Open <http://filament-taxonomies.test>. The committed `LocalValetDriver.php`
points Herd at Testbench's application and resolves `testbench.yaml` from the
package root, as `composer serve` does. `herd unlink filament-taxonomies` removes
the site. Other setups keep using `composer serve`.

### Trying ancestor selection in the workbench

The workbench Themes field uses `->multiple()->selectAncestors()` in `DeckResource`.
Open `/admin/decks/create` or an existing Deck. Check The Lion King under
Pop culture / Disney: all three become checked. Uncheck Disney to remove Disney
and The Lion King while keeping Pop culture. To configure independent selection,
remove `->selectAncestors()` or set it to `false` in the resource schema.

### Deep and broad selection playground

```bash
composer demo:large
```

This additive command creates a **Large catalog** with **534 terms**: six themes
(Disney, Marvel, Star Wars, Nature, Art and Vintage) with twelve series each,
such as Lilo & Stitch or The Lion King, and six editions per series. It also
contains a **25-level** branch below Disney, 72 repeated **Standard edition**
labels and long labels. It adds three Decks: **Playground: 25 levels**,
**Playground: 90 selections**, and **Playground: empty selection**. Open
`/admin/decks`, edit one of these Decks, and use its **Large catalog** field.
Existing names and assignments are preserved when you rerun the command. This
field, and the **Large catalog** filter of the deck list, appear only after the
large fixture exists.

With 534 terms the field and **Manage Terms** load on demand. Expand branches,
search **Standard edition** to compare identical names by their paths, or **Deep level 25**
to reach the deepest term, and remove chips. Save and reopen the Deck to verify
persistence. To try on-demand loading with the small demo taxonomies, set
`->lazyLoadingThreshold(5)` on the plugin in the workbench `AdminPanelProvider`,
or call `->lazyLoading()` on a field in `DeckResource`. These fixtures belong to
the workbench and are excluded from package archives.

## Upgrading from earlier 5.x development versions

Laravel 11 support has been dropped; `composer.json` now requires
`illuminate/contracts` `^12.0|^13.0`. Upgrade the application to Laravel 12 or 13
first.

The unused `filament-taxonomies` scaffold command, empty `FilamentTaxonomies`
facade/alias and empty testing mixin have been removed. They implemented no
operations. Use `filament-taxonomies:install` for publishing and
`TaxonomyTreeService` for the documented hierarchy operations.
The internal parent factory now returns a dedicated Field, so undocumented
Select-specific chaining is not supported.

The plugin no longer adds a collapsible **Taxonomies** navigation group to your
panel; navigation groups follow the panel's own settings. Configure the
navigation with the [plugin options](#configuring-the-plugin) instead.
`TaxonomyResource::getNavigationGroup()` now returns the group of the list entry
(none by default); the per-taxonomy entries use the plugin's
`taxonomyNavigationGroup()`. All interface text now comes from translation
files, so republish customized views: the management page passes a translated
error message to its tree script. The unused, empty
`resources/dist/filament-taxonomies.js` bundle has been removed.

Assignment fields no longer use the dialog picker. Its views (`assignment-picker`,
`assignment-path`, `assignment-removal`) and the parent views (`parent-tree-select`,
`parent-tree-branch`) are replaced by `forms/term-tree-field` with the
`forms/term-tree/*` partials, and the `taxonomy-assignment-picker` and
`taxonomy-parent-tree` scripts by `taxonomy-term-field`. Republish customized
views and run `php artisan filament:assets`. The internal `TaxonomyTreeOptions`
class is gone; `TaxonomyParentField` is configured through `parentOf()` instead of
`nodes()`, and `ManageTaxonomyTerms::getTermTree()` returns the rendered part of
the tree with paging information.

The resource now takes its model from the `models` config; a resource subclass
can still set `$model`. Code that adds global scopes to the package models only
affects those classes: once you configure your own models, register the scopes
there.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](.github/CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Eyawiin](https://github.com/Eyawiin)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

<?php

namespace Eyawiin\FilamentTaxonomies\Tests\Support\Tables;

use Closure;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Table;
use Workbench\App\Models\Deck;

/** A deck table whose filters each test defines. */
class DeckTablePage extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'assignment-test::table';

    /** @var (Closure(): list<BaseFilter>)|null */
    public static ?Closure $filters = null;

    public function table(Table $table): Table
    {
        return $table->query(Deck::query())
            ->columns([TextColumn::make('name')])
            ->filters(static::$filters === null ? [] : (static::$filters)());
    }
}

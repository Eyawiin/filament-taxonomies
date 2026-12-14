<?php

namespace Workbench\App\Filament\Resources\Decks;

use Eyawiin\FilamentTaxonomies\Forms\TaxonomySelect;
use Eyawiin\FilamentTaxonomies\Models\Taxonomy;
use Eyawiin\FilamentTaxonomies\Tables\Filters\TaxonomyFilter;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Workbench\App\Filament\Resources\Decks\Pages\CreateDeck;
use Workbench\App\Filament\Resources\Decks\Pages\EditDeck;
use Workbench\App\Filament\Resources\Decks\Pages\ListDecks;
use Workbench\App\Models\Deck;
use Workbench\Database\Factories\LargeDemoTaxonomyFactory;

class DeckResource extends Resource
{
    protected static ?string $model = Deck::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-square-3-stack-3d';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $components = [
            TextInput::make('name')->required()->maxLength(255),
            Textarea::make('description'),
            TaxonomySelect::make('theme_ids')->label('Themes')->taxonomy('themes')->multiple()
                ->selectAncestors(),
            TaxonomySelect::make('brand_id')->label('Brand')->taxonomy('brands'),
        ];
        // Omit the optional relationship field entirely until its taxonomy exists.
        // Hidden fields can still hydrate their relationship state.
        if (Taxonomy::where('slug', LargeDemoTaxonomyFactory::SLUG)->exists()) {
            $components[] = TaxonomySelect::make('catalog_ids')->label('Large catalog')
                ->taxonomy(LargeDemoTaxonomyFactory::SLUG)->multiple()->selectAncestors()
                ->helperText('534 terms: six themes with twelve series and six editions each, plus a branch with 25 levels. Search “Standard edition” to compare identical names.');
        }

        return $schema->components($components);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->searchable(), TextColumn::make('updated_at')->dateTime()])
            ->filters([
                TaxonomyFilter::make('themes'),
                TaxonomyFilter::make('brands'),
                // Hidden until `composer demo:large` has created the taxonomy.
                TaxonomyFilter::make('catalog')->taxonomy(LargeDemoTaxonomyFactory::SLUG),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDecks::route('/'), 'create' => CreateDeck::route('/create'), 'edit' => EditDeck::route('/{record}/edit')];
    }
}

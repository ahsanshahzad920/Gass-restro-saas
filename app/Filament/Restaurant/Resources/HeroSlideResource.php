<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\HeroSlideResource\ManageHeroSlides;
use App\Models\MenuItem;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

class HeroSlideResource extends WebsiteBlockResource
{
    protected static string $type = 'hero';

    protected static ?string $slug = 'website/hero-slides';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-presentation';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('hero slide');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Hero slides');
    }

    protected static function fields(): array
    {
        return [
            Translatable::fields('title', 'Headline'),
            Translatable::fields('subtitle', 'Text', textarea: true, required: false),
            Translatable::fields('body', 'Small text above the headline', required: false),
            Select::make('meta.menu_item_id')->label(__('Product (photo and Add to cart)'))->options(fn () => MenuItem::query()->where('is_active', true)->orderBy('search_name')->get()->pluck('name', 'id'))->searchable()->placeholder(__('None')),
            Translatable::fields('link_label', 'Button text', required: false),
            TextInput::make('link')->label(__('Button link'))->maxLength(255)->placeholder('/menu')->regex('#^(/|https://)#'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageHeroSlides::route('/')];
    }
}

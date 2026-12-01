<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\PromoBannerResource\ManagePromoBanners;
use App\Models\Coupon;
use BackedEnum;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class PromoBannerResource extends WebsiteBlockResource
{
    protected static string $type = 'promo';

    protected static ?string $slug = 'website/promo-banners';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-badge-percent';

    protected static ?int $navigationSort = 11;

    public static function getModelLabel(): string
    {
        return __('promo banner');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Promo banners');
    }

    protected static function fields(): array
    {
        return [
            Translatable::fields('title', 'Headline'),
            Translatable::fields('subtitle', 'Text', textarea: true, required: false),
            TextInput::make('meta.badge')->label(__('Badge (e.g. 20% off)'))->maxLength(40),
            Select::make('meta.coupon')->label(__('Coupon to show'))->placeholder(__('None'))
                ->options(fn () => Coupon::query()->where('is_active', true)->orderBy('code')->pluck('code', 'code'))
                ->live()->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                    $ends = $state ? Coupon::query()->where('code', $state)->value('ends_at') : null;
                    if ($ends !== null && blank($get('ends_at'))) {
                        $set('ends_at', (string) $ends);
                    }
                }),
            DateTimePicker::make('ends_at')->label(__('Countdown to (optional)'))->seconds(false)->helperText(__('Shows a countdown; the banner hides after this time.')),
            Translatable::fields('link_label', 'Button text', required: false),
            TextInput::make('link')->label(__('Button link'))->maxLength(255)->placeholder('/menu')->regex('#^(/|https://)#'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManagePromoBanners::route('/')];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\WebsiteTestimonialResource\ManageWebsiteTestimonials;
use BackedEnum;
use Filament\Forms\Components\Select;

class WebsiteTestimonialResource extends WebsiteBlockResource
{
    protected static string $type = 'testimonial';

    protected static ?string $slug = 'website/testimonials';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-message-square-quote';

    protected static ?int $navigationSort = 12;

    public static function getModelLabel(): string
    {
        return __('testimonial');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Testimonials');
    }

    protected static function titleLabel(): string
    {
        return __('Guest name');
    }

    protected static function fields(): array
    {
        return [
            Translatable::fields('title', 'Guest name'),
            Translatable::fields('subtitle', 'From (e.g. Regular guest, Accra)', required: false),
            Translatable::fields('body', 'What they said', textarea: true),
            Select::make('meta.rating')->label(__('Stars'))->options([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★'])->default(5),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebsiteTestimonials::route('/')];
    }
}

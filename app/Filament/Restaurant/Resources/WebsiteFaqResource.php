<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\WebsiteFaqResource\ManageWebsiteFaqs;
use BackedEnum;

class WebsiteFaqResource extends WebsiteBlockResource
{
    protected static string $type = 'faq';

    protected static ?string $slug = 'website/faq';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-circle-help';

    protected static ?int $navigationSort = 17;

    public static function getModelLabel(): string
    {
        return __('question');
    }

    public static function getPluralModelLabel(): string
    {
        return __('FAQ');
    }

    protected static function titleLabel(): string
    {
        return __('Question');
    }

    protected static function withImage(): bool
    {
        return false;
    }

    protected static function fields(): array
    {
        return [
            Translatable::fields('title', 'Question'),
            Translatable::fields('body', 'Answer', textarea: true),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebsiteFaqs::route('/')];
    }
}

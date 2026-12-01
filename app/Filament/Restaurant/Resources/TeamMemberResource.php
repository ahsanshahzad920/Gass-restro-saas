<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\TeamMemberResource\ManageTeamMembers;
use BackedEnum;

class TeamMemberResource extends WebsiteBlockResource
{
    protected static string $type = 'team';

    protected static ?string $slug = 'website/team';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-users';

    protected static ?int $navigationSort = 13;

    public static function getModelLabel(): string
    {
        return __('team member');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Team members');
    }

    protected static function titleLabel(): string
    {
        return __('Name');
    }

    protected static function fields(): array
    {
        return [
            Translatable::fields('title', 'Name'),
            Translatable::fields('subtitle', 'Role (e.g. Head chef)', required: false),
            Translatable::fields('body', 'Short bio', textarea: true, required: false),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageTeamMembers::route('/')];
    }
}

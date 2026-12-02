<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\PlanFeature;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** The rows of the pricing comparison: names, groups and order. Values per plan are set on Plans. */
class PlanFeatureResource extends PlatformResource
{
    protected static ?string $model = PlanFeature::class;

    protected static string $permissionModule = 'plan_features';

    protected static array $permissionAbilities = ['view_any', 'update'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-list-checks';

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 15;

    protected static ?string $slug = 'plan-features';

    public static function getModelLabel(): string
    {
        return __('feature');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Plan features');
    }

    public static function canCreate(): bool
    {
        return false; // Rows come from the modules and usage metrics (BillingSeeder).
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name on the pricing table'))->required()->maxLength(120),
            TextInput::make('description')->label(__('Tooltip'))->maxLength(240),
            Select::make('group')->label(__('Group'))->options(['menu' => __('Menu'), 'orders' => __('Orders'), 'website' => __('Website'), 'operations' => __('Operations'), 'marketing' => __('Marketing'), 'insights' => __('Insights'), 'limits' => __('Limits')]),
            TextInput::make('sort')->label(__('Order'))->numeric(),
            Toggle::make('is_public')->label(__('Shown on the pricing table')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label(__('Name')),
                TextColumn::make('key')->label(__('Key'))->fontFamily('mono'),
                TextColumn::make('type')->label(__('Type'))->badge(),
                IconColumn::make('is_public')->label(__('Public'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => PlanFeatureResource\ManagePlanFeatures::route('/')];
    }
}

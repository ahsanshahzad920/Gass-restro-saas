<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Actions\Branches\RemoveBranch;
use App\Filament\Restaurant\Resources\BranchResource\ManageBranches;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use BackedEnum;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class BranchResource extends RestaurantResource
{
    protected static ?string $model = Branch::class;

    protected static string $permission = 'branches';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-store';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 110;

    public static function getModelLabel(): string
    {
        return __('branch');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Branches');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Branch'))->columns(2)->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
                TextInput::make('slug')->label(__('Short name'))->helperText(__('Letters, numbers and dashes. Used in links.'))
                    ->required()->alphaDash()->maxLength(63)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', tenant()?->getTenantKey())),
                TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(32),
                TextInput::make('email')->label(__('Email'))->email(),
                TextInput::make('tax_number')->label(__('ABN or tax number'))->maxLength(32),
                Toggle::make('is_active')->label(__('Open for business'))->default(true)
                    ->disabled(fn (?Branch $record): bool => $record->is_default ?? false),
            ]),
            Section::make(__('Address'))->columns(2)->collapsible()->schema([
                TextInput::make('address_line1')->label(__('Address line 1')),
                TextInput::make('address_line2')->label(__('Address line 2')),
                TextInput::make('city')->label(__('City'))->maxLength(96),
                TextInput::make('region')->label(__('State or region'))->maxLength(96),
                TextInput::make('postal_code')->label(__('Postcode'))->maxLength(24),
                TextInput::make('country_code')->label(__('Country code'))->length(2)
                    ->default(fn (): ?string => tenant()?->country_code)->placeholder(fn (): string => (string) (tenant()?->country_code ?: 'AU')),
            ]),
            Section::make(__('Trading day'))->columns(2)->schema([
                Select::make('timezone')->label(__('Timezone'))->searchable()
                    ->options(fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()))
                    ->placeholder(fn (): string => __('Same as the restaurant (:zone)', ['zone' => tenant()->timezone ?? 'UTC'])),
                TimePicker::make('business_day_cutoff')->label(__('Business day ends at'))->seconds(false)->default('04:00')->required()
                    ->helperText(__('Orders before this time count for the previous day. Order numbers start again after it.')),
            ]),
            Section::make(__('Receipts'))->columns(2)->collapsible()->schema([
                SpatieMediaLibraryFileUpload::make('logo')->label(__('Logo'))->collection('logo')->image()->maxSize(2048)->columnSpanFull(),
                Textarea::make('receipt_header')->label(__('Receipt header'))->rows(3)->maxLength(500),
                Textarea::make('receipt_footer')->label(__('Receipt footer'))->rows(3)->maxLength(500),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable()
                    ->description(fn (Branch $record): ?string => $record->is_default ? __('Main branch') : null),
                TextColumn::make('city')->label(__('City'))->placeholder('—')->toggleable(),
                TextColumn::make('timezone')->label(__('Timezone'))->placeholder(__('Restaurant timezone'))->toggleable(),
                TextColumn::make('business_day_cutoff')->label(__('Day ends'))->time('H:i', timezone: 'UTC'),
                IconColumn::make('is_active')->label(__('Open'))->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label(__('Open'))])
            ->recordActions([
                EditAction::make(),
                // Print preview: the branch's latest receipt rendered in the thermal view (?preview=1 so it
                // shows without auto-printing), to check the header/footer and paper width.
                Action::make('previewReceipt')->label(__('Preview receipt'))->icon('lucide-receipt')->color('gray')
                    ->visible(fn (Branch $record): bool => (auth()->user()?->can('orders.view') ?? false)
                        && \App\Models\Order::query()->where('branch_id', $record->id)->exists())
                    ->url(fn (Branch $record): string => route('panel.orders.receipt', [
                        tenant()->slug, \App\Models\Order::query()->where('branch_id', $record->id)->latest('id')->value('id'),
                    ]).'?preview=1', shouldOpenInNewTab: true),
                Action::make('remove')
                    ->label(__('Remove'))->icon('lucide-trash-2')->color('danger')
                    ->visible(fn (Branch $record): bool => static::allowed('delete') && ! $record->is_default && $record->is_active)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Branch $record): string => app(RemoveBranch::class)->hasHistory($record)
                        ? __('This branch has orders or other history, so it will be deactivated, not deleted.')
                        : __('Nothing has happened at this branch yet, so it will be deleted with its settings.'))
                    ->action(function (Branch $record): void {
                        $result = app(RemoveBranch::class)->handle($record);
                        Notification::make()->success()->title($result === 'deleted' ? __('Branch deleted') : __('Branch deactivated'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBranches::route('/')];
    }
}

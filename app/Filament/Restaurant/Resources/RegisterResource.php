<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Actions\Pos\RegisterSessions;
use App\Enums\ReasonType;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\RegisterResource\ManageRegisters;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Register;
use App\Support\Branches\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class RegisterResource extends RestaurantResource
{
    protected static ?string $model = Register::class;

    protected static string $permission = 'registers';

    protected static ?string $module = 'pos';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-monitor-smartphone';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('register');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Registers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            FloorResource::branchField(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(64)->placeholder(__('Front counter')),
            Select::make('paper_width')->label(__('Receipt paper'))->native()->default(80)
                ->options([80 => __('80 mm'), 58 => __('58 mm')])
                ->helperText(__('The width of this till\'s receipt printer.')),
            Toggle::make('is_active')->label(__('In use'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        $can = fn (string $p): bool => static::moduleOn('pos') && (auth()->user()?->can($p) ?? false);

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->columns([
                TextColumn::make('name')->label(__('Register'))->searchable(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('session')->label(__('Now'))->badge()
                    ->state(fn (Register $r): string => ($s = $r->openSession()) ? __('Open since :time', ['time' => LocalTime::of($s->opened_at)?->format('H:i')]) : __('Closed'))
                    ->color(fn (Register $r): string => $r->openSession() ? 'success' : 'gray'),
                ToggleColumn::make('is_active')->label(__('In use'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name')])
            ->recordActions([
                Action::make('open')->label(__('Open'))->icon('lucide-lock-open')->color('success')
                    ->visible(fn (Register $r): bool => $can('register.open') && $r->is_active && $r->openSession() === null)
                    ->schema([Money::field('float', 'Opening float')->required()->default(20000)])
                    ->action(function (Register $r, array $data): void {
                        try {
                            app(RegisterSessions::class)->open($r, (int) $data['float'], auth()->user());
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

                            throw new Halt;
                        }
                        Notification::make()->success()->title(__('Register open'))->send();
                    }),
                ActionGroup::make([
                    Action::make('cash')->label(__('Cash in or out'))->icon('lucide-arrow-left-right')
                        ->visible(fn (Register $r): bool => $can('cash.move') && $r->openSession() !== null)
                        ->schema([
                            Select::make('type')->label(__('Direction'))->options(['in' => __('Put in'), 'out' => __('Take out')])->required()->native(),
                            Money::field('amount', 'Amount')->required(),
                            Select::make('reason_id')->label(__('Reason'))->native()->options(fn (): array => OrderResource::reasons(ReasonType::CashMovement)),
                            TextInput::make('note')->label(__('Note'))->maxLength(200),
                        ])
                        ->action(function (Register $r, array $data): void {
                            try {
                                app(RegisterSessions::class)->move($r->openSession() ?? abort(404), $data['type'], (int) $data['amount'], isset($data['reason_id']) ? (int) $data['reason_id'] : null, $data['note'] ?? null, auth()->user());
                            } catch (ValidationException $e) {
                                Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

                                throw new Halt;
                            }
                            Notification::make()->success()->title(__('Cash recorded'))->send();
                        }),
                    Action::make('xReport')->label(__('X report'))->icon('lucide-file-text')->modalSubmitAction(false)
                        ->visible(fn (Register $r): bool => $r->openSession() !== null)
                        ->modalContent(fn (Register $r): HtmlString => new HtmlString(view('filament.restaurant.register-report', [
                            'report' => app(RegisterSessions::class)->report($r->openSession() ?? abort(404)), 'session' => $r->openSession(),
                        ])->render())),
                    Action::make('close')->label(__('Close'))->icon('lucide-lock')->color('warning')
                        ->visible(fn (Register $r): bool => $can('register.close') && $r->openSession() !== null)
                        ->schema([Money::field('counted', 'Cash counted')->required(), Textarea::make('notes')->label(__('Notes'))->rows(2)->maxLength(500)])
                        ->action(function (Register $r, array $data): void {
                            try {
                                $session = app(RegisterSessions::class)->close($r->openSession() ?? abort(404), (int) $data['counted'], auth()->user(), $data['notes'] ?? null);
                            } catch (ValidationException $e) {
                                Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

                                throw new Halt;
                            }
                            Notification::make()->success()->title(__('Register closed'))
                                ->body(__('Difference: :amount', ['amount' => Money::format((int) $session->variance_minor)]))
                                ->actions([Action::make('printZ')->label(__('Print Z report'))->icon('lucide-printer')
                                    ->url(route('panel.registers.report', [tenant()->slug, $session->id]), shouldOpenInNewTab: true)])
                                ->persistent()->send();
                        }),
                    // Filament v5 gates the nav by canViewAny but not these row actions, so a cashier (who
                    // may open/close the till but not edit it) would otherwise see Edit/Delete. Gate them.
                    EditAction::make()->visible(fn (): bool => static::allowed('update')),
                    DeleteAction::make()->visible(fn (): bool => static::allowed('delete')),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRegisters::route('/')];
    }
}

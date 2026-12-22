<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\FloorResource;
use App\Filament\Restaurant\Resources\Hr\EmployeeResource\ManageEmployees;
use App\Models\Hr\Employee;
use App\Models\Membership;
use App\Models\User;
use App\Support\Hr\HrAudit;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class EmployeeResource extends HrResource
{
    protected static ?string $model = Employee::class;

    protected static string $permission = 'hrms.employees';

    /** @var array<string, string> viewAny maps to the "view" permission; the rest match 1:1. */
    protected static array $abilities = ['viewAny' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-users';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('employee');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Employees');
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToBranches(parent::getEloquentQuery());
    }

    public static function canSeeBank(): bool
    {
        return auth()->user()?->can('hrms.employees.view_bank') ?? false;
    }

    public static function canSeeDocuments(): bool
    {
        return auth()->user()?->can('hrms.employees.view_documents') ?? false;
    }

    public static function canSeeSalary(): bool
    {
        return auth()->user()?->can('hrms.employees.view_salary') ?? false;
    }

    /** Active staff logins that can be linked, including the one already linked to this record. */
    public static function userOptions(?Employee $record): array
    {
        $taken = Employee::query()->whereNotNull('user_id')->where('id', '!=', $record?->id)->pluck('user_id');

        return User::query()->whereIn('id', Membership::query()->where('status', 'active')->pluck('user_id'))
            ->whereNotIn('id', $taken)->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->email})"])->all();
    }

    /** The staff login whose email matches this address, for auto-suggesting a link. */
    public static function suggestUserIdByEmail(?string $email): ?int
    {
        if (blank($email)) {
            return null;
        }
        $taken = Employee::query()->whereNotNull('user_id')->pluck('user_id');

        return User::query()->where('email', $email)
            ->whereIn('id', Membership::query()->where('status', 'active')->pluck('user_id'))
            ->whereNotIn('id', $taken)->value('id');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make(__('Overview'))->columns(2)->schema([
                    TextInput::make('code')->label(__('Employee code'))->default(fn () => Employee::nextCode())->disabled()->dehydrated()->required(),
                    TextInput::make('name')->label(__('Full name'))->required()->maxLength(120),
                    TextInput::make('email')->label(__('Email'))->email()->maxLength(120)
                        ->live(onBlur: true)
                        // Auto-suggest a staff login with the same address, when none is linked yet.
                        ->afterStateUpdated(function (?string $state, Get $get, \Filament\Schemas\Components\Utilities\Set $set): void {
                            if (blank($get('user_id')) && ($id = static::suggestUserIdByEmail($state)) !== null) {
                                $set('user_id', $id);
                            }
                        }),
                    TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(32),
                    TextInput::make('emergency_contact')->label(__('Emergency contact'))->maxLength(160),
                    DatePicker::make('date_of_birth')->label(__('Date of birth'))->native(false),
                    Select::make('gender')->label(__('Gender'))->native()->options(['male' => __('Male'), 'female' => __('Female'), 'other' => __('Other')]),
                    Select::make('marital_status')->label(__('Marital status'))->native()->options(['single' => __('Single'), 'married' => __('Married'), 'other' => __('Other')]),
                    Textarea::make('present_address')->label(__('Present address'))->maxLength(255),
                    Textarea::make('permanent_address')->label(__('Permanent address'))->maxLength(255),
                    Textarea::make('notes')->label(__('Notes'))->maxLength(500)->columnSpanFull(),
                ]),
                Tab::make(__('Employment'))->columns(2)->schema([
                    FloorResource::branchField()->live(),
                    Select::make('department_id')->label(__('Department'))->native()
                        ->relationship('department', 'name', fn (Builder $query, Get $get) => $query->where('branch_id', $get('branch_id'))),
                    Select::make('designation_id')->label(__('Designation'))->native()
                        ->relationship('designation', 'name', fn (Builder $query, Get $get) => $query->where('branch_id', $get('branch_id'))),
                    Select::make('manager_id')->label(__('Reports to'))->native()->searchable()
                        ->options(fn (?Employee $record) => Employee::query()->where('id', '!=', $record?->id)->orderBy('name')->pluck('name', 'id')->all()),
                    Select::make('employment_type')->label(__('Employment type'))->native()->required()->default('full_time')
                        ->options(['full_time' => __('Full-time'), 'part_time' => __('Part-time'), 'casual' => __('Casual'), 'contractor' => __('Contractor')]),
                    Select::make('user_id')->label(__('Linked login'))->native()->searchable()
                        ->options(fn (?Employee $record) => static::userOptions($record))->placeholder(__('Not linked'))
                        ->helperText(__('Link an existing staff login so this person can use self-service and clock in. No login yet? Invite one — the link completes when they accept.'))
                        ->hintAction(
                            \Filament\Forms\Components\Actions\Action::make('inviteLogin')->label(__('Invite a login'))->icon('lucide-user-plus')
                                ->visible(fn (): bool => \App\Filament\Restaurant\Resources\StaffResource::allowed('create'))
                                ->schema([
                                    TextInput::make('email')->label(__('Email'))->email()->required()
                                        ->default(fn (Get $get) => $get('email')),
                                    Select::make('role')->label(__('Role'))->required()->native()
                                        ->options(fn (): array => array_diff_key(app(\App\Support\Staff\AssignableRoles::class)->options(auth()->user()), ['owner' => true])),
                                ])
                                ->action(function (array $data): void {
                                    $tenant = tenant();
                                    assert($tenant instanceof \App\Models\Tenant);
                                    app(\App\Actions\Staff\InviteStaff::class)->handle($tenant, auth()->user(), $data['email'], $data['role']);
                                    \Filament\Notifications\Notification::make()->success()->title(__('Invitation sent'))
                                        ->body(__('Link this employee to their login once they accept.'))->send();
                                }),
                        ),
                    DatePicker::make('hire_date')->label(__('Hire date'))->native(false),
                    DatePicker::make('termination_date')->label(__('Termination date'))->native(false)->live(),
                    TextInput::make('termination_reason')->label(__('Termination reason'))->maxLength(255)
                        ->visible(fn (Get $get): bool => filled($get('termination_date'))),
                    Toggle::make('is_active')->label(__('Active'))->default(true),
                ]),
                // Bank and ID details are encrypted at rest and only shown to staff with the permission.
                Tab::make(__('Bank & ID'))->columns(2)->visible(fn (): bool => static::canSeeBank())->schema([
                    TextInput::make('id_number')->label(__('ID number'))->maxLength(64),
                    TextInput::make('bank_name')->label(__('Bank'))->maxLength(96),
                    TextInput::make('bank_branch')->label(__('Bank branch'))->maxLength(96),
                    TextInput::make('account_name')->label(__('Account name'))->maxLength(96),
                    TextInput::make('account_number')->label(__('Account no. / IBAN'))->maxLength(64),
                    TextInput::make('swift')->label(__('SWIFT / BIC'))->maxLength(32),
                ]),
                Tab::make(__('Documents'))->visible(fn (): bool => static::canSeeDocuments())->schema([
                    Repeater::make('documents')->label(__('Documents'))->relationship()->columns(3)->defaultItems(0)->schema([
                        Select::make('document_type_id')->label(__('Type'))->native()->relationship('documentType', 'name'),
                        TextInput::make('name')->label(__('Title'))->required()->maxLength(160),
                        DatePicker::make('expiry_date')->label(__('Expires'))->native(false),
                        FileUpload::make('file_path')->label(__('File'))->disk('local')->directory(fn () => 'hr/'.tenant()?->getTenantKey())->columnSpanFull(),
                    ]),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'department', 'designation']))
            ->columns([
                TextColumn::make('code')->label(__('Code'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('Name'))->searchable()
                    ->description(fn (Employee $r): ?string => $r->designation?->name),
                TextColumn::make('department.name')->label(__('Department'))->placeholder('—'),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('employment_type')->label(__('Type'))->badge()
                    ->formatStateUsing(fn (string $state): string => Str::of($state)->replace('_', ' ')->ucfirst()->toString()),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordUrl(fn (Employee $record): string => EmployeeResource\ViewEmployee::getUrl([$record]))
            ->recordActions([
                ViewAction::make()->url(fn (Employee $record): string => EmployeeResource\ViewEmployee::getUrl([$record])),
                EditAction::make()->mutateRecordDataUsing(function (array $data, Employee $record): array {
                    // Opening a record with bank/ID visible is a reveal of sensitive data — audit it.
                    if (static::canSeeBank()) {
                        HrAudit::revealed($record, 'bank');
                    }

                    return $data;
                }),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageEmployees::route('/'),
            'view' => EmployeeResource\ViewEmployee::route('/{record}'),
        ];
    }
}

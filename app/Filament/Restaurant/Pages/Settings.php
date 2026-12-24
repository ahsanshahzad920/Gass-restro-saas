<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Models\Branch;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\TenantModules;
use App\Support\Settings\TenantSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Built from the module manifests. Pick a branch to override branch-level settings;
 * each field says whether its value is the default, the restaurant's, or the branch's own.
 *
 * @property-read Schema $form
 */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-sliders-horizontal';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 60;

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.restaurant.form-page';

    public ?int $branch = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Settings');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.edit') ?? false;
    }

    public function mount(): void
    {
        $this->load();
    }

    public function updatedBranch(): void
    {
        $this->load();
    }

    /** @return array<string, array<string, mixed>> Settings of modules that are on */
    private function settings(): array
    {
        $tenant = tenant();
        $on = $tenant === null ? [] : app(TenantModules::class)->enabledKeys($tenant);

        // Settings with their own page (such as localisation) are edited there.
        return array_filter(app(ModuleRegistry::class)->settings(), fn (array $s): bool => in_array($s['module'], $on, true) && ! isset($s['page']));
    }

    private function branchModel(): ?Branch
    {
        return $this->branch === null ? null : Branch::query()->find($this->branch);
    }

    private function load(): void
    {
        $values = [];

        foreach (array_keys($this->settings()) as $key) {
            $values[$this->field($key)] = app(TenantSettings::class)->get($key, $this->branchModel());
        }

        $this->form->fill($values);
    }

    private function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    public function form(Schema $schema): Schema
    {
        $branch = $this->branchModel();
        $sections = [];

        foreach ($this->settings() as $key => $setting) {
            $source = app(TenantSettings::class)->source($key, $branch);
            $field = $this->input($this->field($key), $setting)
                ->label(__((string) ($setting['label'] ?? $key)))
                // The manifest's explanatory `help` was being dropped — surface it under the field.
                ->helperText(isset($setting['help']) ? __((string) $setting['help']) : null)
                ->hint(match ($source) {
                    'branch' => __('Set for this branch'),
                    'restaurant' => $branch === null ? __('Set for the restaurant') : __('From the restaurant'),
                    default => __('Default'),
                })
                ->disabled($branch !== null && $setting['scope'] !== 'branch');

            $sections[$setting['module']][] = $field;
        }

        $components = [];
        foreach ($sections as $module => $fields) {
            $components[] = Section::make(__(app(ModuleRegistry::class)->get($module)->label))->columns(2)->schema($fields);
        }

        return $schema->statePath('data')->components($components);
    }

    /** @param array<string, mixed> $setting */
    private function input(string $name, array $setting): Field
    {
        return match ($setting['type']) {
            'bool' => Toggle::make($name),
            'enum' => Select::make($name)->native()->required()->options(array_combine((array) $setting['options'], array_map(fn ($o) => __(ucfirst((string) $o)), (array) $setting['options']))),
            'int', 'money' => TextInput::make($name)->integer()->required()->minValue($setting['min'] ?? ($setting['type'] === 'money' ? 0 : null))->maxValue($setting['max'] ?? null),
            default => TextInput::make($name)->maxLength((int) ($setting['max'] ?? 255)),
        };
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function save(): void
    {
        $branch = $this->branchModel();
        $state = $this->form->getState();
        $settings = app(TenantSettings::class);

        DB::transaction(function () use ($state, $branch, $settings): void {
            foreach ($this->settings() as $key => $setting) {
                if ($branch !== null && $setting['scope'] !== 'branch') {
                    continue;
                }

                $value = $state[$this->field($key)] ?? null;
                $value = in_array($setting['type'], ['int', 'money'], true) ? (int) $value : ($setting['type'] === 'bool' ? (bool) $value : (string) $value);

                // A branch only stores what differs from the restaurant.
                if ($branch !== null && $value === $settings->get($key) && $settings->source($key, $branch) !== 'branch') {
                    continue;
                }

                if ($value !== $settings->get($key, $branch) || $settings->source($key, $branch) === 'default') {
                    $settings->set($key, $value, $branch);
                }
            }
        });

        activity('settings')->causedBy(auth()->user())->event('settings.saved')->withProperties(['branch_id' => $branch?->id])->log('Settings saved');
        Notification::make()->success()->title(__('Settings saved'))->send();
        $this->load();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')->label(__('Use restaurant values here'))->color('gray')->icon('lucide-rotate-ccw')
                ->visible(fn (): bool => $this->branch !== null)
                ->requiresConfirmation()
                ->action(function (): void {
                    $branch = $this->branchModel();
                    if ($branch !== null) {
                        foreach (array_keys($this->settings()) as $key) {
                            app(TenantSettings::class)->reset($key, $branch);
                        }
                    }
                    $this->load();
                    Notification::make()->success()->title(__('Branch values removed'))->send();
                }),
        ];
    }
}

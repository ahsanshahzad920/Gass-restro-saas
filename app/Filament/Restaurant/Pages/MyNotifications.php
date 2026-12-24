<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Models\NotificationPreference;
use App\Support\Notifications\NotificationHub;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Each person chooses which events reach them in the bell and by email.
 *
 * @property-read Schema $form
 */
class MyNotifications extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-bell';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'my-notifications';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public function getTitle(): string
    {
        return __('My notifications');
    }

    public function mount(): void
    {
        $hub = app(NotificationHub::class);
        $values = [];

        foreach (array_keys($hub->eventsFor(auth()->user())) as $event) {
            $values[md5($event)] = $hub->channelsFor(auth()->user(), $event);
        }

        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        $fields = [];

        foreach (app(NotificationHub::class)->eventsFor(auth()->user()) as $event => $label) {
            $fields[] = CheckboxList::make(md5($event))->label($label)->columns(2)
                ->options(['database' => __('In the bell'), 'mail' => __('By email')]);
        }

        return $schema->statePath('data')->components([Section::make(__('Tell me when'))->schema($fields)]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        foreach (array_keys(app(NotificationHub::class)->eventsFor(auth()->user())) as $event) {
            $channels = array_values(array_intersect((array) ($state[md5($event)] ?? []), NotificationHub::USER_CHANNELS));
            NotificationPreference::query()->updateOrCreate(['user_id' => auth()->id(), 'event' => $event], ['channels' => $channels]);
        }

        Notification::make()->success()->title(__('Saved'))->send();
    }
}

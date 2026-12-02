<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\DataExport;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the person who asked that their export can be downloaded. */
final class ExportReady extends Notification
{
    use Queueable;

    public function __construct(public DataExport $export, public bool $mail = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->mail ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Platform staff export other people's restaurants; owners export their own.
        $staff = $notifiable instanceof User && $notifiable->platformRole() !== null;

        return (new MailMessage)
            ->subject($staff ? __('The restaurant data export is ready') : __('Your restaurant data is ready'))
            ->line($staff ? __('The copy of the restaurant data you asked for is ready.') : __('The copy of your restaurant data you asked for is ready.'))
            ->action(__('Download'), $this->export->downloadUrl(24 * 60))
            ->line(__('The link works for 24 hours, and only when you are signed in.'));
    }

    /** @return array<string, mixed> In the shape Filament's notification bell reads. */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->success()
            ->icon('lucide-download')
            ->title(__('Export ready'))
            ->body(__(':rows rows. The download works for 24 hours.', ['rows' => $this->export->rows]))
            ->actions([Action::make('download')->label(__('Download'))->url($this->export->downloadUrl(24 * 60))->markAsRead()])
            ->getDatabaseMessage();
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Platform;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/**
 * Bell notifications for platform staff: new sign-up, failed payment, webhook failure, contact request,
 * trial ending today. Each goes to the platform users who may open the page it links to.
 */
final class PlatformAlerts
{
    /**
     * Written synchronously (after the surrounding transaction commits): Filament's database notification is
     * queued by default, so without a running worker the bell stayed empty. Only emails go through the queue.
     */
    public static function send(string $type, string $title, string $body, string $url, string $permission): void
    {
        DB::afterCommit(fn () => rescue(function () use ($type, $title, $body, $url, $permission): void {
            $users = User::query()->whereNull('deactivated_at')->whereHas('platformRoles')->get()
                ->filter(fn (User $u): bool => $u->canPlatform($permission));
            if ($users->isEmpty()) {
                return;
            }
            $notification = Notification::make()->title($title)->body($body)
                ->icon(match ($type) {
                    'payment_failed', 'webhook_failed' => 'lucide-triangle-alert', 'contact_request' => 'lucide-inbox', 'signup' => 'lucide-store', default => 'lucide-bell'
                })
                ->actions([Action::make('open')->label(__('Open'))->url($url)->markAsRead()])
                ->toDatabase();
            foreach ($users as $user) {
                $user->notifyNow($notification);
            }
        }, report: true));
    }
}

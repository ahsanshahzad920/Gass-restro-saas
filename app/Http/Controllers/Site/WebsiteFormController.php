<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\Site\BookReservation;
use App\Enums\TenantRole;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\ContactMessage;
use App\Models\DiningTable;
use App\Models\SiteSubscriber;
use App\Models\User;
use App\Support\Notifications\NotificationHub;
use App\Support\Website\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Website forms. Pages are cached as static HTML, so these routes carry no CSRF token; they are
 * anonymous, throttled and have a honeypot field instead (see DECISIONS: website forms).
 */
final class WebsiteFormController
{
    public function reserve(Request $request, BookReservation $book): RedirectResponse
    {
        abort_unless(RestaurantResource::moduleOn('reservations'), 404);
        if ($this->isBot($request)) {
            return back();
        }

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'party_size' => ['required', 'integer', 'min:1', 'max:200'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $reservation = $book->handle(Branch::query()->findOrFail($data['branch_id']), $data, auth('customer')->user());

        return back()->with('reserved', __('Thank you, :name! Your table for :n on :date is requested. We will confirm it soon.', [
            'name' => $reservation->name, 'n' => $reservation->party_size, 'date' => $reservation->starts_at->isoFormat('LLL'),
        ]))->withFragment('book');
    }

    public function contact(Request $request, Website $website, NotificationHub $hub): RedirectResponse
    {
        if ($this->isBot($request)) {
            return back();
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:32'],
            'subject' => ['nullable', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:3000'],
        ]);
        $message = ContactMessage::query()->create($data);

        $to = $website->setting('email') ?? tenant()?->owner?->email;
        try {
            if ($to !== null) {
                $hub->via('mail', $to, __('New message from :name', ['name' => $message->name]), $message->message."\n\n".$message->name.' <'.$message->email.'> '.$message->phone);
            }
            $hub->send(User::query()->role([TenantRole::Owner->value, TenantRole::Manager->value])->get(), 'website.contact', __('New website message'), __(':name wrote: :text', ['name' => $message->name, 'text' => mb_strimwidth($message->message, 0, 120, '…')]));
        } catch (Throwable $e) {
            report($e);
        }
        activity('website')->performedOn($message)->event('website.contact')->log('Contact message received');

        return back()->with('contacted', __('Thanks, we have your message and will reply soon.'));
    }

    public function subscribe(Request $request): RedirectResponse
    {
        if ($this->isBot($request)) {
            return back();
        }

        $data = $request->validate(['email' => ['required', 'email', 'max:160']]);
        SiteSubscriber::query()->firstOrCreate(['email' => mb_strtolower($data['email'])], ['locale' => app()->getLocale()]);

        return back()->with('subscribed', __('You are subscribed. Thank you!'));
    }

    /** "Call waiter" from a table QR page: the staff on duty get a bell notification for that table. */
    public function callWaiter(Request $request, NotificationHub $hub): RedirectResponse
    {
        $table = DiningTable::query()->where('qr_token', (string) $request->input('table'))->firstOrFail();

        $hub->send(
            User::query()->role([TenantRole::Owner->value, TenantRole::Manager->value, TenantRole::Waiter->value])->get(),
            'website.call_waiter',
            __('Table :name is calling a waiter', ['name' => $table->name]),
            __('A guest at table :name asked for help from the website.', ['name' => $table->name]),
        );
        activity('website')->performedOn($table)->event('website.call_waiter')->log('Waiter called');

        return back()->with('called', __('A waiter is on the way.'));
    }

    private function isBot(Request $request): bool
    {
        return filled($request->input('website'));
    }
}

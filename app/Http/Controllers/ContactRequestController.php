<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AnnouncementRead;
use App\Models\ContactRequest;
use App\Support\Platform\PlatformAlerts;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The landing page contact / "Book a demo" form, and announcement read receipts from the restaurant back office. */
final class ContactRequestController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        if ($request->filled('website')) {
            return back()->with('contact_sent', true); // honeypot: silently drop bots
        }
        $data = $request->validate([
            'type' => ['required', 'in:contact,demo'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'restaurant' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'message' => ['nullable', 'string', 'max:3000'],
        ]);
        if (! Turnstile::passes($request)) {
            return back()->withInput()->withErrors(['captcha' => __('Please confirm you are not a robot.')]);
        }

        $row = ContactRequest::query()->create($data + ['ip' => $request->ip(), 'status' => 'new']);
        PlatformAlerts::send('contact_request', __('New :type request from :name', ['type' => $row->type === 'demo' ? __('demo') : __('contact'), 'name' => $row->name]), (string) ($row->restaurant ?: $row->email), url('admin/contact-requests'), 'contact_requests.view_any');

        return back()->with('contact_sent', true);
    }

    public function read(Request $request, int $announcement): JsonResponse
    {
        AnnouncementRead::query()->insertOrIgnore(['announcement_id' => $announcement, 'user_id' => (int) $request->user()?->id, 'read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}

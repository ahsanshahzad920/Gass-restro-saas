<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\Site\BookReservation;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Reservation;
use App\Support\Website\SiteCart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/** The signed-in guest's own account: reorder, change or cancel a booking, profile and saved addresses. */
final class CustomerAccountController extends Controller
{
    private function customer(): Customer
    {
        $customer = auth('customer')->user();
        abort_unless($customer instanceof Customer, 403);

        return $customer;
    }

    /** "Reorder": the same dishes, sizes and options go back in the cart (unavailable ones are skipped). */
    public function reorder(string $reference, SiteCart $cart): RedirectResponse
    {
        $order = Order::query()->with('items.addons')->where('customer_id', $this->customer()->id)->where('reference', $reference)->firstOrFail();
        $skipped = 0;
        foreach ($order->items as $line) {
            $item = MenuItem::query()->with(['addonGroups.addons', 'variations'])->where('is_active', true)->find($line->menu_item_id);
            try {
                if ($item === null || $item->sold_out_until?->isFuture()) {
                    throw new \RuntimeException('unavailable');
                }
                $cart->add($item, $line->menu_item_variation_id, $line->addons->pluck('addon_id')->filter()->map(intval(...))->all(), (int) $line->quantity);
            } catch (Throwable) {
                $skipped++;
            }
        }

        return redirect()->to(route('tenant.site.menu').'#cart')->with('notice', $skipped > 0
            ? trans_choice(':n dish is not available any more and was left out.|:n dishes are not available any more and were left out.', $skipped, ['n' => $skipped])
            : __('Your order is back in the cart.'));
    }

    public function cancelReservation(int $id): RedirectResponse
    {
        $reservation = $this->ownUpcoming($id);
        $reservation->forceFill(['status' => ReservationStatus::Canceled])->save();
        activity('reservations')->performedOn($reservation)->event('reservation.canceled_by_guest')->log('Guest cancelled online');

        return back()->with('notice', __('Your booking is cancelled.'));
    }

    /** Change date, time or party size: the same rules as a new booking; the old one is cancelled. */
    public function changeReservation(Request $request, int $id, BookReservation $book): RedirectResponse
    {
        $old = $this->ownUpcoming($id);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'], 'party_size' => ['required', 'integer', 'min:1', 'max:50']]);
        DB::transaction(function () use ($old, $data, $book): void {
            $book->handle(Branch::query()->findOrFail($old->branch_id), [...$data, 'name' => $old->name, 'phone' => (string) $old->phone, 'email' => $old->email, 'notes' => $old->notes], $this->customer());
            $old->forceFill(['status' => ReservationStatus::Canceled])->save();
        });

        return back()->with('notice', __('Your booking is changed. We will confirm the new time.'));
    }

    public function profile(Request $request): RedirectResponse
    {
        $customer = $this->customer();
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\s.-]{6,32}$/']]);
        $customer->forceFill($data)->save();

        return back()->with('notice', __('Saved'));
    }

    public function saveAddress(Request $request): RedirectResponse
    {
        $customer = $this->customer();
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:40'], 'line1' => ['required', 'string', 'max:120'], 'line2' => ['nullable', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:80'], 'region' => ['nullable', 'string', 'max:40'], 'postal_code' => ['nullable', 'string', 'max:12'],
            'instructions' => ['nullable', 'string', 'max:200'], 'is_default' => ['nullable', Rule::in(['1'])],
        ]);
        abort_if(CustomerAddress::query()->where('customer_id', $customer->id)->count() >= 10, 422, __('You can save up to 10 addresses.'));
        DB::transaction(function () use ($customer, $data): void {
            $first = ! CustomerAddress::query()->where('customer_id', $customer->id)->exists();
            if (! empty($data['is_default'])) {
                CustomerAddress::query()->where('customer_id', $customer->id)->update(['is_default' => false]);
            }
            (new CustomerAddress)->forceFill([...$data, 'customer_id' => $customer->id, 'is_default' => $first || ! empty($data['is_default']), 'country_code' => tenant()?->getAttribute('country_code')])->save();
        });

        return back()->with('notice', __('Address saved.'));
    }

    public function deleteAddress(int $id): RedirectResponse
    {
        CustomerAddress::query()->where('customer_id', $this->customer()->id)->findOrFail($id)->delete();

        return back()->with('notice', __('Address removed.'));
    }

    private function ownUpcoming(int $id): Reservation
    {
        $reservation = Reservation::query()->where('customer_id', $this->customer()->id)->findOrFail($id);
        abort_unless(in_array($reservation->status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true) && $reservation->starts_at->isFuture(), 422, __('This booking can no longer be changed online.'));

        return $reservation;
    }
}

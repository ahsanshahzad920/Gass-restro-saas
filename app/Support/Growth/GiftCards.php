<?php

declare(strict_types=1);

namespace App\Support\Growth;

use App\Actions\Orders\TakePayment;
use App\Models\GiftCard;
use App\Models\GiftCardBatch;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Issue, spend, adjust and void gift cards. Every change writes a transaction with the new balance. */
final class GiftCards
{
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function issue(int $value, ?string $expiresOn = null, ?int $customerId = null, ?GiftCardBatch $batch = null, ?User $by = null): GiftCard
    {
        return DB::transaction(function () use ($value, $expiresOn, $customerId, $batch, $by): GiftCard {
            do {
                $code = $this->code($batch?->prefix);
            } while (GiftCard::query()->where('code', $code)->exists());

            $card = GiftCard::query()->create([
                'gift_card_batch_id' => $batch?->id, 'customer_id' => $customerId, 'code' => $code,
                'initial_minor' => $value, 'balance_minor' => $value, 'expires_on' => $expiresOn, 'status' => 'active',
            ]);
            GiftCardTransaction::query()->create(['gift_card_id' => $card->id, 'type' => 'issue', 'amount_minor' => $value, 'balance_after' => $value, 'user_id' => $by?->id]);

            return $card;
        });
    }

    public function batch(GiftCardBatch $batch, ?User $by = null): void
    {
        for ($i = 0; $i < $batch->quantity; $i++) {
            $this->issue($batch->value_minor, $batch->expires_on?->toDateString(), null, $batch, $by);
        }
    }

    /** Pays part or all of an order from a card. Returns the payment, or null when nothing is due. */
    public function pay(string $code, Order $order, ?int $amount = null, ?User $by = null): ?OrderPayment
    {
        return DB::transaction(function () use ($code, $order, $amount, $by): ?OrderPayment {
            $card = GiftCard::query()->where('code', strtoupper(trim($code)))->lockForUpdate()->first();

            if ($card === null || $card->status !== 'active' || ($card->expires_on !== null && $card->expires_on->endOfDay()->isPast())) {
                throw ValidationException::withMessages(['code' => __('That gift card cannot be used.')]);
            }

            $due = $order->total_minor - app(TakePayment::class)->paid($order);
            $use = min($amount ?? $due, $due, $card->balance_minor);

            if ($use <= 0) {
                return null;
            }

            $balance = $card->balance_minor - $use;
            $card->forceFill(['balance_minor' => $balance, 'status' => $balance === 0 ? 'used' : 'active'])->save();
            $txn = GiftCardTransaction::query()->create(['gift_card_id' => $card->id, 'type' => 'redeem', 'amount_minor' => -$use, 'balance_after' => $balance, 'order_id' => $order->id, 'user_id' => $by?->id]);

            return app(TakePayment::class)->pay($order, 'gift_card', $use, reference: 'gc-'.$txn->id, by: $by);
        });
    }

    public function adjust(GiftCard $card, int $amount, string $note, User $by): void
    {
        DB::transaction(function () use ($card, $amount, $note, $by): void {
            $card = GiftCard::query()->lockForUpdate()->findOrFail($card->id);
            $old = $card->balance_minor;
            $balance = max(0, $old + $amount);
            $card->forceFill(['balance_minor' => $balance, 'status' => $card->status === 'void' ? 'void' : ($balance === 0 ? 'used' : 'active')])->save();
            GiftCardTransaction::query()->create(['gift_card_id' => $card->id, 'type' => 'adjust', 'amount_minor' => $balance - $old, 'balance_after' => $balance, 'note' => $note, 'user_id' => $by->id]);
        });
    }

    private function code(?string $prefix): string
    {
        $chars = '';
        for ($i = 0; $i < 12; $i++) {
            $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return ($prefix ? strtoupper($prefix).'-' : '').implode('-', str_split($chars, 4));
    }
}

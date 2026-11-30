<?php

declare(strict_types=1);

namespace App\Support\Orders;

use App\Models\Branch;
use App\Models\OrderCounter;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Daily per-branch numbers for people (#08) and unique references for systems (ORD-7K2M9QXT4B).
 * The counter row is locked, so two tills never get the same number.
 */
final class OrderNumbers
{
    private const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** The next number for the business day that $at falls in (now by default). */
    public function next(Branch $branch, ?CarbonInterface $at = null): int
    {
        $date = BusinessDay::of($branch, $at)->toDateString();

        return DB::transaction(function () use ($branch, $date): int {

            OrderCounter::query()->createOrFirst(['branch_id' => $branch->id, 'business_date' => $date], ['last_number' => 0]);

            $counter = OrderCounter::query()
                ->where('branch_id', $branch->id)
                ->where('business_date', $date)
                ->lockForUpdate()
                ->firstOrFail();

            $counter->last_number++;
            $counter->save();

            return $counter->last_number;
        });
    }

    /** Ten Crockford base32 characters: about 10^15 values, so retries on a clash are rare. */
    public function reference(string $prefix = 'ORD'): string
    {
        $bytes = random_bytes(10);
        $reference = '';

        for ($i = 0; $i < 10; $i++) {
            $reference .= self::ALPHABET[ord($bytes[$i]) % 32];
        }

        return $prefix.'-'.$reference;
    }
}

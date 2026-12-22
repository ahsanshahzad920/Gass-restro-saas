<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Transition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The one place HR state changes happen (leave, overtime, payroll runs/payslips, gratuity batches).
 * It checks the move is allowed by the state graph, records a transition (who, from, to, when, why)
 * and writes the new state onto the subject. Forbidden moves throw.
 */
final class HrStateMachine
{
    /**
     * @param  array<string, list<string>>  $graph  from-state => allowed next states
     */
    public static function transition(Model $subject, string $column, string $to, array $graph, ?string $reason = null): Model
    {
        $from = (string) $subject->getAttribute($column);

        if (! in_array($to, $graph[$from] ?? [], true)) {
            throw ValidationException::withMessages([$column => __('Cannot move from :from to :to.', ['from' => $from, 'to' => $to])]);
        }

        $subject->forceFill([$column => $to])->save();

        Transition::query()->create([
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'from_state' => $from,
            'to_state' => $to,
            'user_id' => auth()->id(),
            'reason' => $reason,
            'created_at' => now(),
        ]);

        return $subject;
    }

    /** The transition history of a subject, oldest first. */
    public static function history(Model $subject): \Illuminate\Support\Collection
    {
        return Transition::query()->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())->orderBy('id')->get();
    }
}

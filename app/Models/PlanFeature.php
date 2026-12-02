<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * One row of the pricing comparison: a module flag (module.{key}) or a usage limit (UsageMetric value).
 * The value for each plan stays in plans.features / plans.limits.
 *
 * @property int $id
 * @property string $key
 * @property string $type
 * @property string $name
 * @property string|null $description
 * @property string $group
 * @property bool $is_public
 * @property int $sort
 */
class PlanFeature extends Model
{
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $fillable = ['key', 'type', 'name', 'description', 'group', 'is_public', 'sort'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_public' => 'boolean'];
    }

    public function isLimit(): bool
    {
        return $this->type === 'limit';
    }

    /** What a plan gives for this row: true/false for a flag, an int or null (unlimited) for a limit. */
    public function valueFor(Plan $plan): bool|int|null
    {
        if ($this->isLimit()) {
            $value = $plan->limits[$this->key] ?? null;

            return $value === null ? null : (int) $value;
        }

        return ($plan->features[$this->key] ?? false) === true;
    }
}

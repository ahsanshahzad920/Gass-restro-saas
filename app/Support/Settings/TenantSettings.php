<?php

declare(strict_types=1);

namespace App\Support\Settings;

use App\Models\Branch;
use App\Models\TenantSetting;
use App\Support\Modules\ModuleException;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Validation\ValidationException;

/**
 * Typed settings for the current restaurant, declared by module manifests.
 * A branch value wins over the restaurant value, which wins over the default.
 */
final readonly class TenantSettings
{
    public function __construct(private ModuleRegistry $registry) {}

    public function get(string $key, ?Branch $branch = null): mixed
    {
        $schema = $this->schema($key);

        $rows = TenantSetting::query()
            ->where('key', $key)
            ->where(fn ($query) => $query->whereNull('branch_id')->when($branch, fn ($query) => $query->orWhere('branch_id', $branch?->id)))
            ->get()
            ->keyBy(fn (TenantSetting $row): int => $row->branch_id ?? 0);

        if ($branch !== null && $rows->has($branch->id)) {
            return $rows[$branch->id]->value;
        }

        return $rows->has(0) ? $rows[0]->value : $schema['default'];
    }

    /** Where the value comes from: 'branch', 'restaurant' or 'default'. */
    public function source(string $key, ?Branch $branch = null): string
    {
        $this->schema($key);
        $levels = TenantSetting::query()->where('key', $key)
            ->where(fn ($query) => $query->whereNull('branch_id')->when($branch, fn ($query) => $query->orWhere('branch_id', $branch?->id)))
            ->pluck('branch_id')->all();

        return match (true) {
            $branch !== null && in_array($branch->id, $levels, true) => 'branch',
            in_array(null, $levels, true) => 'restaurant',
            default => 'default',
        };
    }

    public function set(string $key, mixed $value, ?Branch $branch = null): void
    {
        $schema = $this->schema($key);

        if ($branch !== null && $schema['scope'] !== 'branch') {
            throw new ModuleException("The setting {$key} applies to the whole restaurant.");
        }

        TenantSetting::query()->updateOrCreate(
            ['key' => $key, 'branch_id' => $branch?->id],
            ['value' => $this->cast($key, $schema, $value)],
        );
    }

    /** Remove a branch value, so the restaurant value applies again. */
    public function reset(string $key, Branch $branch): void
    {
        TenantSetting::query()->where('key', $key)->where('branch_id', $branch->id)->delete();
    }

    /** @return array<string, mixed> */
    private function schema(string $key): array
    {
        return $this->registry->settings()[$key] ?? throw new ModuleException("Unknown setting {$key}.");
    }

    /** @param array<string, mixed> $schema */
    private function cast(string $key, array $schema, mixed $value): mixed
    {
        $fail = fn (string $message) => throw ValidationException::withMessages([$key => $message]);

        switch ($schema['type']) {
            case 'bool':
                return is_bool($value) ? $value : $fail(__('Choose on or off.'));
            case 'int':
            case 'money':
                if (! is_int($value) || ($schema['type'] === 'money' && $value < 0)) {
                    return $fail(__('Enter a whole number.'));
                }
                if ((isset($schema['min']) && $value < $schema['min']) || (isset($schema['max']) && $value > $schema['max'])) {
                    return $fail(__('Enter a number from :min to :max.', ['min' => $schema['min'] ?? '', 'max' => $schema['max'] ?? '']));
                }

                return $value;
            case 'enum':
                return in_array($value, (array) $schema['options'], true) ? $value : $fail(__('Choose one of the options.'));
            case 'json':
                return is_array($value) ? array_values($value) : $fail(__('This value is not valid.'));
            case 'list':
                if (! is_array($value) || $value === [] || array_filter($value, fn ($v): bool => ! is_string($v)) !== []) {
                    return $fail(__('Choose at least one.'));
                }

                return array_values(array_unique($value));
            case 'string':
                if (! is_string($value) || mb_strlen($value) > (int) ($schema['max'] ?? 255)) {
                    return $fail(__('This text is too long.'));
                }

                return $value;
            default:
                throw new ModuleException("The setting {$key} has an unknown type.");
        }
    }
}

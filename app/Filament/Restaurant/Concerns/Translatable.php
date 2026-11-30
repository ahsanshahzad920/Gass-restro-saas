<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Concerns;

use App\Models\Language;
use App\Support\Settings\TenantSettings;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Model;

/**
 * One input per content language (W1 "Languages and region") for a translatable JSON column.
 * The default language is required; the others are optional and fall back to it.
 */
final class Translatable
{
    /** @return list<string> */
    public static function languages(): array
    {
        $languages = (array) app(TenantSettings::class)->get('locale.content_languages');
        $default = (string) (tenant()->locale ?? 'en');

        return array_values(array_unique([$default, ...$languages]));
    }

    public static function fields(string $name, string $label, bool $textarea = false, bool $required = true): Grid
    {
        $names = Language::query()->pluck('name', 'code')->all();
        $fields = [];

        foreach (self::languages() as $i => $code) {
            $field = ($textarea ? Textarea::make("{$name}.{$code}")->rows(2) : TextInput::make("{$name}.{$code}")->maxLength(160))
                ->label(count(self::languages()) > 1 ? __($label).' ('.($names[$code] ?? $code).')' : __($label))
                ->required($required && $i === 0);

            if ($i > 0) {
                $field->extraInputAttributes(['dir' => 'auto']);
            }

            $fields[] = $field;
        }

        return Grid::make(min(3, count($fields)))->schema($fields)->columnSpanFull();
    }

    /**
     * Fill the form with every translation, not just the current language.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function fill(array $data, Model $record, array $fields): array
    {
        foreach ($fields as $field) {
            $data[$field] = method_exists($record, 'getTranslations') ? $record->getTranslations($field) : [];
        }

        return $data;
    }

    /**
     * Drop empty translations before saving.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function clean(array $data, array $fields): array
    {
        foreach ($fields as $field) {
            if (is_array($data[$field] ?? null)) {
                $data[$field] = array_filter($data[$field], fn ($v): bool => $v !== null && $v !== '');
            }
        }

        return $data;
    }
}

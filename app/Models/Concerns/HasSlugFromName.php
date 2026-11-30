<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

/** Fills an empty slug from the name, unique inside the restaurant. */
trait HasSlugFromName
{
    protected static function bootHasSlugFromName(): void
    {
        static::creating(function (Model $model): void {
            if (filled($model->getAttribute('slug'))) {
                return;
            }

            $names = method_exists($model, 'getTranslations') ? $model->getTranslations('name') : [(string) $model->getAttribute('name')];
            $base = Str::slug((string) (reset($names) ?: 'item')) ?: 'item';
            $slug = $base;
            $i = 2;

            while ($model->newQuery()->withoutGlobalScope(SoftDeletingScope::class)->where('slug', $slug)->exists()) {
                $slug = $base.'-'.$i++;
            }

            $model->setAttribute('slug', $slug);
        });
    }
}

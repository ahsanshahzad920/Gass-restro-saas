<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $group
 * @property string $question
 * @property string $answer
 * @property bool $is_visible
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Faq extends Model
{
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['question', 'answer'];

    protected $fillable = [
        'group',
        'question',
        'answer',
        'is_visible',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
        ];
    }
}

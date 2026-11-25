<?php

declare(strict_types=1);

namespace App\Actions\Site;

use App\Enums\UrduFont;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Support\Design\SiteTheme;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Saves a restaurant's public colours. Invalid values are blocked. Readable ones are kept, and
 * the rest are adjusted when the theme is built, so a later change of template stays readable too.
 */
final class SaveSiteBranding
{
    /** @param array<string, mixed> $input */
    public function handle(Tenant $tenant, array $input): SiteTheme
    {
        $hex = ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/i'];
        $data = Validator::make($input, [
            'primary' => $hex,
            'accent' => $hex,
            'urdu_font' => ['nullable', Rule::enum(UrduFont::class)],
        ], ['regex' => __('Pick a colour, or type six digits such as #1a5a3e.')])->validate();

        return $tenant->run(function () use ($tenant, $data): SiteTheme {
            $site = TenantSite::query()->firstOrCreate([]);
            $site->update(['theme' => array_filter([...($site->theme ?? []), ...$data], fn ($value): bool => $value !== null)]);

            activity('site')->performedOn($site)->event('site.branding')->withProperties($data)->log('Site branding changed');

            return SiteTheme::for($tenant);
        });
    }
}

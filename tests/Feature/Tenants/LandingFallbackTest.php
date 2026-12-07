<?php

declare(strict_types=1);

use App\Models\LandingSection;

// Regression: a database without landing_sections rows (fresh or restored) rendered an empty <main>.
it('renders the hero and features from default copy when no landing rows exist', function () {
    LandingSection::query()->delete();

    $this->get(central())->assertOk()
        ->assertSee('id="hero-title"', false)
        ->assertSee('id="features-title"', false);
});

it('keeps a section hidden when an admin switched it off', function () {
    LandingSection::query()->delete();
    LandingSection::query()->create(['key' => 'features', 'content' => ['title' => 'Hidden'], 'is_visible' => false, 'sort' => 10]);

    $this->get(central())->assertOk()
        ->assertSee('id="hero-title"', false)
        ->assertDontSee('id="features-title"', false);
});

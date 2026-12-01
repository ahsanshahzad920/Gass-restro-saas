<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TextDirection;
use App\Models\Allergen;
use App\Models\Currency;
use App\Models\DietaryTag;
use App\Models\Language;
use Illuminate\Database\Seeder;

class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'gluten_free' => 'Gluten free'] as $key => $name) {
            DietaryTag::query()->firstOrCreate(['key' => $key], ['name' => ['en' => $name]]);
        }
        foreach (['nuts' => 'Nuts', 'dairy' => 'Dairy', 'gluten' => 'Gluten', 'egg' => 'Egg', 'soy' => 'Soy', 'sesame' => 'Sesame'] as $key => $name) {
            Allergen::query()->firstOrCreate(['key' => $key], ['name' => ['en' => $name]]);
        }

        $currencies = [
            ['USD', 'US Dollar', '$', 2], ['EUR', 'Euro', '€', 2], ['GBP', 'British Pound', '£', 2], ['AED', 'UAE Dirham', 'AED', 2],
            ['SAR', 'Saudi Riyal', 'SAR', 2], ['KWD', 'Kuwaiti Dinar', 'KWD', 3], ['PKR', 'Pakistani Rupee', 'Rs', 2],
            ['INR', 'Indian Rupee', '₹', 2], ['CAD', 'Canadian Dollar', 'CA$', 2], ['AUD', 'Australian Dollar', 'A$', 2],
        ];

        foreach ($currencies as [$code, $name, $symbol, $decimals]) {
            Currency::query()->updateOrCreate(['code' => $code], ['name' => $name, 'symbol' => $symbol, 'decimals' => $decimals]);
        }

        $languages = [
            ['en', 'English', 'English', TextDirection::LeftToRight, true],
            ['ur', 'Urdu', 'اردو', TextDirection::RightToLeft, false],
            ['ar', 'Arabic', 'العربية', TextDirection::RightToLeft, false],
        ];

        foreach ($languages as $sort => [$code, $name, $native, $direction, $default]) {
            Language::query()->updateOrCreate(['code' => $code], [
                'name' => $name, 'native_name' => $native, 'direction' => $direction, 'is_default' => $default, 'sort' => $sort,
            ]);
        }
    }
}

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_enrol_two_factor')->default(false)->after('two_factor_confirmed_at');
            $table->unsignedInteger('session_version')->default(1)->after('must_enrol_two_factor')->comment('Raising it ends every open session');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['must_enrol_two_factor', 'session_version']);
        });
    }
};

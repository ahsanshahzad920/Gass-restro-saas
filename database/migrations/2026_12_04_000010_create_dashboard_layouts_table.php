<?php

declare(strict_types=1);

use App\Support\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which widgets one person sees on one dashboard, in their order.
        Schema::create('dashboard_layouts', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('dashboard', 32);
            $table->json('widgets')->comment('Ordered list of {key, visible}');
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'dashboard']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_layouts');
    }
};

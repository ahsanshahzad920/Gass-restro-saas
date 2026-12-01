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
        // A delivery app connection for one branch. Credentials are encrypted.
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique()->comment('Public id used in the webhook address');
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('provider', 24)->comment('uber_eats');
            $table->string('driver', 24)->comment('live or fake');
            $table->boolean('is_enabled')->default(false);
            $table->text('config')->nullable()->comment('Encrypted JSON: client id, secret, store id');
            $table->dateTime('menu_synced_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'provider', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrations');
    }
};

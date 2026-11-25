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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('password')->nullable()->comment('NULL for guests');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('locale', 12)->nullable();
            $table->boolean('accepts_marketing')->default(false);
            $table->boolean('is_blocked')->default(false);
            $table->text('notes')->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedBigInteger('total_spent_minor')->default(0);
            $table->timestamp('last_order_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            TenantSchema::referencable($table);
            // Only registered accounts need a unique email. Guests may repeat one.
            $table->string('account_email')->nullable()->virtualAs('if(password is null or deleted_at is not null, null, email)');
            $table->unique(['tenant_id', 'account_email']);
            $table->index(['tenant_id', 'email']);
            $table->index(['tenant_id', 'phone']);
            $table->index(['tenant_id', 'last_order_at']);
        });

        Schema::create('customer_password_reset_tokens', function (Blueprint $table) {
            TenantSchema::owned($table);
            $table->string('email');
            $table->string('token');
            $table->timestamp('created_at')->nullable();
            $table->primary(['tenant_id', 'email']);
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'customer_id', 'customers', cascade: true);
            $table->string('label', 48)->nullable();
            $table->string('line1');
            $table->string('line2')->nullable();
            $table->string('city', 96);
            $table->string('region', 96)->nullable();
            $table->string('postal_code', 24)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('instructions')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customer_password_reset_tokens');
        Schema::dropIfExists('customers');
    }
};

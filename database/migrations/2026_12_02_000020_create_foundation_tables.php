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
        Schema::table('staff_invitations', function (Blueprint $table) {
            $table->json('branch_ids')->nullable()->after('role')->comment('Branches to limit the person to. NULL means none chosen');
        });

        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            TenantSchema::owned($table);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('dataset', 48)->comment('A dataset key, or "everything" for a full restaurant export');
            $table->string('format', 8);
            $table->string('status', 16)->default('queued');
            $table->string('path')->nullable();
            $table->unsignedInteger('rows')->default(0);
            $table->string('error')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'dataset', 'created_at']);
        });

        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('dataset', 48);
            $table->string('file_name');
            $table->boolean('dry_run');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->json('problems')->comment('Row number => messages');
            $table->timestamps();

            $table->index(['tenant_id', 'dataset', 'created_at']);
        });

        // Platform-wide: one person signs in once for every restaurant they work at.
        Schema::create('auth_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email')->nullable()->comment('Kept for failures, where the person may not exist');
            $table->string('event', 24);
            $table->string('ip', 45)->nullable();
            $table->string('device', 160)->nullable();
            $table->dateTime('created_at');

            $table->index(['user_id', 'created_at']);
            $table->index(['email', 'event', 'created_at']);
        });

        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->string('channel', 16);
            $table->string('driver', 24);
            $table->boolean('is_enabled')->default(true);
            $table->text('config')->nullable()->comment('Encrypted JSON');
            $table->dateTime('tested_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'channel']);
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event', 64);
            $table->json('channels');
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_channels');
        Schema::dropIfExists('auth_logs');
        Schema::dropIfExists('data_imports');
        Schema::dropIfExists('data_exports');
        Schema::table('staff_invitations', fn (Blueprint $table) => $table->dropColumn('branch_ids'));
    }
};

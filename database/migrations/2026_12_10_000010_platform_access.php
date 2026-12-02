<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform users & permissions on top of spatie/laravel-permission (platform roles live on team 0):
 * role descriptions, orphaned permissions, per-user allow/deny overrides, invites and account locks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('description')->nullable()->after('guard_name');
            $table->boolean('is_system')->default(false)->after('description');
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->timestamp('orphaned_at')->nullable()->after('guard_name')->comment('No longer offered by the code; kept until reviewed');
        });

        Schema::create('platform_user_permission_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->string('effect', 5)->comment('allow or deny');
            $table->string('reason')->nullable();
            $table->foreignId('set_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'permission_id']);
            $table->index('expires_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('invite_token', 64)->nullable()->after('remember_token');
            $table->timestamp('invited_at')->nullable()->after('invite_token');
            $table->timestamp('invite_accepted_at')->nullable()->after('invited_at');
            $table->timestamp('locked_until')->nullable()->after('deactivated_at');
            $table->boolean('must_change_password')->default(false)->after('locked_until');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['invite_token', 'invited_at', 'invite_accepted_at', 'locked_until', 'must_change_password']));
        Schema::dropIfExists('platform_user_permission_overrides');
        Schema::table('permissions', fn (Blueprint $table) => $table->dropColumn('orphaned_at'));
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['description', 'is_system']));
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sent-email log, contact & demo requests from the landing page, announcement audiences and read counts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sent_emails', function (Blueprint $table) {
            $table->id();
            $table->string('to');
            $table->string('subject');
            $table->string('template', 64)->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('sent');
            $table->string('mailer', 32)->nullable();
            $table->longText('html')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['created_at']);
            $table->index(['template', 'created_at']);
        });

        Schema::create('contact_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16)->default('contact')->comment('contact or demo');
            $table->string('name');
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->string('restaurant')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 16)->default('new')->comment('new, contacted, converted, spam');
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->json('statuses')->nullable()->after('plan_ids')->comment('Restaurant statuses; NULL = all');
            $table->json('countries')->nullable()->after('statuses')->comment('Country codes; NULL = all');
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('read_at')->useCurrent();
            $table->primary(['announcement_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::table('announcements', fn (Blueprint $table) => $table->dropColumn(['statuses', 'countries']));
        Schema::dropIfExists('contact_requests');
        Schema::dropIfExists('sent_emails');
    }
};

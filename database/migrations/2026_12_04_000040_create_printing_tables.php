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
        // A small program at the branch that fetches print jobs over HTTPS and sends them to printers.
        Schema::create('print_agents', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->string('name', 64);
            $table->string('token_hash', 64)->unique()->comment('sha256 of the agent token');
            $table->dateTime('last_seen_at')->nullable();
            $table->string('version', 24)->nullable();
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::create('printers', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'branch_id', 'branches');
            $table->unsignedBigInteger('print_agent_id')->nullable();
            $table->string('name', 64);
            $table->string('type', 10)->comment('receipt or kitchen');
            $table->string('connection', 10)->default('network')->comment('network (IP:port reached by the agent) or usb (on the agent machine)');
            $table->string('host', 64)->nullable();
            $table->unsignedSmallInteger('port')->default(9100);
            $table->unsignedTinyInteger('paper_mm')->default(80);
            $table->json('category_ids')->nullable()->comment('Kitchen printers: only these categories; empty means all');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            TenantSchema::referencable($table);
        });

        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            TenantSchema::owned($table);
            TenantSchema::belongsTo($table, 'printer_id', 'printers', cascade: true);
            $table->string('kind', 10)->comment('receipt or kitchen');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->text('content')->comment('Plain text laid out for the paper width');
            $table->string('status', 10)->default('queued')->comment('queued, sent, done, failed');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 255)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'printer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
        Schema::dropIfExists('printers');
        Schema::dropIfExists('print_agents');
    }
};

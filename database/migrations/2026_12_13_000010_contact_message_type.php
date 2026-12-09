<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Website enquiries arrive in the same inbox as contact messages, labelled by the form that sent
 * them: the contact form, or a party / catering enquiry from the Parties & catering section.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->string('type', 20)->default('contact')->after('subject');
            $table->json('details')->nullable()->after('message')->comment('Enquiry answers: date, guests, event type');
            $table->index(['tenant_id', 'type', 'created_at']);
        });

        DB::statement("alter table contact_messages add constraint contact_messages_type check (type in ('contact', 'party', 'catering'))");
    }

    public function down(): void
    {
        DB::statement('alter table contact_messages drop constraint contact_messages_type');

        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'type', 'created_at']);
            $table->dropColumn(['type', 'details']);
        });
    }
};

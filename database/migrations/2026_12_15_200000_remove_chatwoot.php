<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('integrations')->where('type', 'chatwoot')->delete();
        DB::table('external_identities')->where('provider', 'chatwoot')->delete();

        Schema::table('people', function (Blueprint $table) {
            $table->dropIndex(['chatwoot_contact_id']);
            $table->dropIndex(['chatwoot_identifier']);
            $table->dropColumn(['chatwoot_contact_id', 'chatwoot_identifier']);
        });

        Schema::table('deals', function (Blueprint $table) {
            $table->dropIndex(['chatwoot_conversation_id']);
            $table->dropColumn('chatwoot_conversation_id');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('chatwoot_contact_id')->nullable()->index();
            $table->string('chatwoot_identifier')->nullable()->index();
        });

        Schema::table('deals', function (Blueprint $table) {
            $table->string('chatwoot_conversation_id')->nullable()->index();
        });
    }
};

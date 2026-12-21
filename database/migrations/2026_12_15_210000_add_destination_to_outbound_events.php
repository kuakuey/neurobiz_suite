<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_events', function (Blueprint $table) {
            $table->string('destination', 40)->default('n8n')->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('outbound_events', function (Blueprint $table) {
            $table->dropColumn('destination');
        });
    }
};

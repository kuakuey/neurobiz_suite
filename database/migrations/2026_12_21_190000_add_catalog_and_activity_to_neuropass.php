<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('neuropass_entries', function (Blueprint $table) {
            $table->string('tool')->nullable()->after('name');
            $table->string('category')->nullable()->after('tool');
            $table->string('status')->default('activo')->after('category');
        });

        Schema::create('neuropass_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->nullable()->constrained('neuropass_entries')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('entry_name');
            $table->timestamp('created_at')->useCurrent();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('neuropass_activities');

        Schema::table('neuropass_entries', function (Blueprint $table) {
            $table->dropColumn(['tool', 'category', 'status']);
        });
    }
};

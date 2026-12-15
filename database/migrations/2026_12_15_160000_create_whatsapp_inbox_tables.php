<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('wa_id', 32)->unique();
            $table->string('phone_e164', 20)->nullable()->index();
            $table->string('name')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('last_inbound_at')->nullable();
            $table->string('last_message_preview', 160)->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('wa_message_id', 191)->nullable()->unique();
            $table->string('direction', 16);
            $table->string('type', 32)->default('text');
            $table->text('body')->nullable();
            $table->string('status', 16)->default('received');
            $table->string('error')->nullable();
            $table->timestamp('wa_timestamp')->nullable();
            $table->timestamps();

            $table->index(['whatsapp_conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_conversations');
    }
};

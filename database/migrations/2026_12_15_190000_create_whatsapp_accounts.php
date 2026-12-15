<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('phone_number_id', 40)->unique();
            $table->string('waba_id', 40)->nullable();
            $table->string('display_phone', 32)->nullable();
            $table->string('graph_version', 12)->default('v22.0');
            $table->boolean('is_active')->default(false);
            $table->text('credentials')->nullable();
            $table->timestamps();
        });

        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->foreignId('whatsapp_account_id')
                ->nullable()
                ->constrained('whatsapp_accounts')
                ->nullOnDelete();
        });

        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropUnique(['wa_id']);
            $table->unique(['whatsapp_account_id', 'wa_id']);
        });

        $this->moveSingleIntegration();
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropUnique(['whatsapp_account_id', 'wa_id']);
        });

        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_account_id');
            $table->unique('wa_id');
        });

        Schema::dropIfExists('whatsapp_accounts');
    }

    /**
     * La conexión que estaba en Integraciones pasa a ser la primera línea.
     */
    private function moveSingleIntegration(): void
    {
        $row = DB::table('integrations')->where('type', 'whatsapp')->first();
        if (! $row || ! $row->credentials) {
            return;
        }

        try {
            $credentials = json_decode(Crypt::decryptString($row->credentials), true);
        } catch (Throwable) {
            return;
        }

        if (! is_array($credentials) || ($credentials['phone_number_id'] ?? '') === '') {
            return;
        }

        $accountId = DB::table('whatsapp_accounts')->insertGetId([
            'name' => 'WhatsApp',
            'phone_number_id' => (string) $credentials['phone_number_id'],
            'waba_id' => ($credentials['waba_id'] ?? '') !== '' ? (string) $credentials['waba_id'] : null,
            'graph_version' => ($credentials['graph_version'] ?? '') !== '' ? (string) $credentials['graph_version'] : 'v22.0',
            'is_active' => (bool) $row->is_active,
            'credentials' => Crypt::encryptString(json_encode([
                'access_token' => (string) ($credentials['access_token'] ?? ''),
                'app_secret' => (string) ($credentials['app_secret'] ?? ''),
                'verify_token' => (string) ($credentials['verify_token'] ?? ''),
            ])),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_conversations')->whereNull('whatsapp_account_id')->update(['whatsapp_account_id' => $accountId]);
        DB::table('integrations')->where('id', $row->id)->delete();
    }
};

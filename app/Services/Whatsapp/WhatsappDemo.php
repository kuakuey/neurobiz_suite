<?php

namespace App\Services\Whatsapp;

use App\Models\Person;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WhatsappDemo
{
    public const WA_ID = 'demo';

    /**
     * Crea, una sola vez, el contacto y el chat de demostración.
     */
    public function ensure(?User $user): WhatsappConversation
    {
        return DB::transaction(function () use ($user) {
            $conversation = WhatsappConversation::query()
                ->where('wa_id', self::WA_ID)
                ->whereNull('whatsapp_account_id')
                ->lockForUpdate()
                ->first();

            if ($conversation) {
                if ($conversation->messages()->doesntExist()) {
                    $this->seedHistory($conversation);
                } elseif (! $conversation->withinServiceWindow()) {
                    $conversation->forceFill(['last_inbound_at' => now()->subHour()])->save();
                }

                return $conversation->fresh() ?? $conversation;
            }

            $person = Person::query()->firstOrCreate(
                ['phone_e164' => '+593990000001'],
                [
                    'owner_id' => $user?->id,
                    'name' => 'Cliente demo',
                    'phone_raw' => '0990000001',
                    'source' => 'whatsapp',
                    'notes' => 'Contacto de demostración. Se creó porque WhatsApp todavía no está conectado.',
                    'profile' => [
                        'channel' => 'WhatsApp',
                        'city' => 'Quito',
                        'country' => 'Ecuador',
                    ],
                ],
            );

            $conversation = WhatsappConversation::query()->create([
                'whatsapp_account_id' => null,
                'person_id' => $person->id,
                'wa_id' => self::WA_ID,
                'phone_e164' => $person->phone_e164,
                'name' => $person->name ?: 'Cliente demo',
                'unread_count' => 0,
                'bot_active' => app(WhatsappAutomation::class)->globalActive(),
            ]);

            $this->seedHistory($conversation);

            return $conversation->fresh() ?? $conversation;
        });
    }

    /**
     * Respuesta local: no sale a WhatsApp porque no hay una línea conectada.
     */
    public function reply(WhatsappConversation $conversation, User $user, string $body): WhatsappMessage
    {
        $body = trim($body);
        $message = $conversation->messages()->create([
            'sent_by' => $user->id,
            'direction' => 'outbound',
            'type' => 'text',
            'body' => $body,
            'status' => 'sent',
            'wa_timestamp' => now(),
        ]);

        $conversation->forceFill([
            'last_message_at' => now(),
            'last_message_preview' => Str::limit($body, 140),
            'needs_advisor' => false,
        ])->save();

        return $message;
    }

    private function seedHistory(WhatsappConversation $conversation): void
    {
        $script = [
            ['inbound', 'Hola, vi su página y quiero información del plan.', 26],
            ['outbound', 'Hola, soy del equipo. ¿Lo buscas para tu empresa o para ti?', 24],
            ['inbound', 'Para la empresa. Somos 8 personas.', 22],
            ['outbound', 'Perfecto. Te armo una propuesta con el plan Pro.', 4],
            ['inbound', 'Gracias, quedo atenta.', 1],
        ];

        $lastBody = '';
        $lastAt = now();
        $lastInbound = null;

        foreach ($script as [$direction, $body, $hoursAgo]) {
            $at = now()->subHours($hoursAgo);
            $conversation->messages()->create([
                'direction' => $direction,
                'type' => 'text',
                'body' => $body,
                'status' => $direction === 'inbound' ? 'received' : 'read',
                'wa_timestamp' => $at,
            ]);
            $lastBody = $body;
            $lastAt = $at;
            if ($direction === 'inbound') {
                $lastInbound = $at;
            }
        }

        $conversation->forceFill([
            'last_message_at' => $lastAt,
            'last_inbound_at' => $lastInbound,
            'last_message_preview' => Str::limit($lastBody, 140),
        ])->save();
    }
}

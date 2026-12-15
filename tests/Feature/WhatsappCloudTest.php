<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Settings\Integrations;
use App\Livewire\Whatsapp\Inbox;
use App\Models\Integration;
use App\Models\Person;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappCloudTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_verification_returns_the_challenge(): void
    {
        $this->integration();

        $this->get('/webhooks/whatsapp?'.http_build_query([
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'verify-token',
            'hub.challenge' => '12345',
        ]))->assertOk()->assertSee('12345');

        $this->get('/webhooks/whatsapp?'.http_build_query([
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'otro',
            'hub.challenge' => '12345',
        ]))->assertForbidden();
    }

    public function test_incoming_message_opens_a_chat_and_links_the_contact(): void
    {
        $this->integration();
        $owner = User::factory()->create();
        $person = Person::factory()->create([
            'owner_id' => $owner->id,
            'phone_raw' => '+593995737927',
            'name' => 'Cristhian',
        ]);

        $this->postWebhook($this->textPayload('wamid.IN1', 'Hola'))->assertOk();
        $this->postWebhook($this->textPayload('wamid.IN1', 'Hola'))->assertOk();

        $this->assertSame(1, WhatsappConversation::query()->count());
        $this->assertSame(1, WhatsappMessage::query()->count());

        $conversation = WhatsappConversation::query()->firstOrFail();
        $this->assertSame($person->id, $conversation->person_id);
        $this->assertSame('+593995737927', $conversation->phone_e164);
        $this->assertSame('Cristhian 🌪️', $conversation->name);
        $this->assertSame('Hola', $conversation->last_message_preview);
        $this->assertTrue($conversation->withinServiceWindow());
    }

    public function test_status_updates_the_outbound_message(): void
    {
        $this->integration();
        $conversation = WhatsappConversation::query()->create([
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
        ]);
        WhatsappMessage::query()->create([
            'whatsapp_conversation_id' => $conversation->id,
            'wa_message_id' => 'wamid.OUT',
            'direction' => 'outbound',
            'type' => 'text',
            'body' => 'Listo',
            'status' => 'sent',
        ]);

        $this->postWebhook([
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '1001'],
                        'statuses' => [[
                            'id' => 'wamid.OUT',
                            'status' => 'read',
                            'timestamp' => '1710000002',
                            'recipient_id' => '593995737927',
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->assertSame('read', WhatsappMessage::query()->firstOrFail()->status);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $this->integration();

        $this->postWebhook($this->textPayload('wamid.BAD', 'No'), secret: 'otra-clave')
            ->assertUnauthorized();

        $this->assertSame(0, WhatsappMessage::query()->count());
    }

    public function test_inbox_sends_a_reply_inside_the_window_and_blocks_it_after(): void
    {
        $this->integration();
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Cristhian',
            'last_inbound_at' => now()->subHours(2),
            'last_message_at' => now()->subHours(2),
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.SENT']],
            ]),
        ]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->set('draft', 'Te escribo del CRM')
            ->call('send')
            ->assertHasNoErrors();

        Http::assertSent(fn ($request) => $request['to'] === '593995737927'
            && $request['text']['body'] === 'Te escribo del CRM');

        $this->assertDatabaseHas('whatsapp_messages', [
            'wa_message_id' => 'wamid.SENT',
            'direction' => 'outbound',
            'status' => 'sent',
        ]);

        $conversation->update(['last_inbound_at' => now()->subDays(2)]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->set('draft', 'Tarde')
            ->call('send')
            ->assertHasErrors('draft');
    }

    public function test_unknown_chat_can_be_saved_as_a_contact(): void
    {
        $this->integration();
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Nuevo lead',
            'last_inbound_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('saveAsContact');

        $person = Person::query()->where('phone_e164', '+593995737927')->firstOrFail();
        $this->assertSame($person->id, $conversation->fresh()->person_id);
        $this->assertSame('whatsapp', $person->source);
        $this->assertSame($user->id, $person->owner_id);
    }

    public function test_a_teammate_only_sees_chats_of_their_contacts(): void
    {
        $this->integration();
        $teammate = User::factory()->create(['role' => Role::Equipo]);
        $other = User::factory()->create();
        $own = Person::factory()->create(['owner_id' => $teammate->id]);
        $foreign = Person::factory()->create(['owner_id' => $other->id]);

        $visible = WhatsappConversation::query()->create([
            'person_id' => $own->id,
            'wa_id' => '593111111111',
            'name' => 'Propio',
            'last_message_at' => now(),
        ]);
        WhatsappConversation::query()->create([
            'person_id' => $foreign->id,
            'wa_id' => '593222222222',
            'name' => 'Ajeno',
            'last_message_at' => now(),
        ]);

        Livewire::actingAs($teammate)
            ->test(Inbox::class)
            ->assertSee('Propio')
            ->assertDontSee('Ajeno')
            ->call('selectConversation', $visible->id)
            ->assertSet('selected', $visible->id);
    }

    public function test_a_message_typed_on_the_phone_lands_in_the_same_chat(): void
    {
        $this->integration();
        $conversation = WhatsappConversation::query()->create([
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Cristhian',
            'last_inbound_at' => now()->subHours(3),
            'unread_count' => 0,
        ]);

        $this->postWebhook([
            'entry' => [[
                'changes' => [[
                    'field' => 'smb_message_echoes',
                    'value' => [
                        'metadata' => ['phone_number_id' => '1001', 'display_phone_number' => '593999000000'],
                        'message_echoes' => [[
                            'from' => '593999000000',
                            'to' => '593995737927',
                            'id' => 'wamid.PHONE',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'Te escribo desde el celular'],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $message = WhatsappMessage::query()->where('wa_message_id', 'wamid.PHONE')->firstOrFail();
        $this->assertSame('outbound', $message->direction);
        $this->assertSame($conversation->id, $message->whatsapp_conversation_id);
        $fresh = $conversation->fresh();
        $this->assertSame(0, $fresh->unread_count);
        $this->assertTrue($fresh->last_inbound_at->lessThan(now()->subHours(2)));
        $this->assertTrue($fresh->withinServiceWindow());
    }

    public function test_phone_history_fills_the_thread_without_marking_it_unread(): void
    {
        $this->integration();

        $this->postWebhook([
            'entry' => [[
                'changes' => [[
                    'field' => 'history',
                    'value' => [
                        'metadata' => ['phone_number_id' => '1001', 'display_phone_number' => '593999000000'],
                        'history' => [[
                            'metadata' => ['phase' => 0, 'chunk_order' => 1, 'progress' => 100],
                            'threads' => [[
                                'id' => '593995737927',
                                'messages' => [
                                    [
                                        'from' => '593999000000',
                                        'id' => 'wamid.OLD-OUT',
                                        'timestamp' => (string) now()->subDays(2)->timestamp,
                                        'type' => 'text',
                                        'text' => ['body' => 'Hola desde el negocio'],
                                        'history_context' => ['status' => 'read'],
                                    ],
                                    [
                                        'from' => '593995737927',
                                        'id' => 'wamid.OLD-IN',
                                        'timestamp' => (string) now()->subHour()->timestamp,
                                        'type' => 'text',
                                        'text' => ['body' => 'Sigo aquí'],
                                        'history_context' => ['status' => 'read'],
                                    ],
                                ],
                            ]],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $conversation = WhatsappConversation::query()->where('wa_id', '593995737927')->firstOrFail();
        $this->assertSame(0, $conversation->unread_count);
        $this->assertSame('Sigo aquí', $conversation->last_message_preview);
        $this->assertTrue($conversation->withinServiceWindow());
        $this->assertSame(2, $conversation->messages()->count());
        $this->assertSame('outbound', WhatsappMessage::query()->where('wa_message_id', 'wamid.OLD-OUT')->value('direction'));
        $this->assertSame('inbound', WhatsappMessage::query()->where('wa_message_id', 'wamid.OLD-IN')->value('direction'));
    }

    public function test_connection_check_reads_the_phone_without_asking_for_history(): void
    {
        $this->integration();
        $admin = User::factory()->create(['role' => Role::Admin]);

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'display_phone_number' => '+593 99 997 1596',
                'verified_name' => 'NeuroBiz',
                'quality_rating' => 'GREEN',
            ]),
        ]);

        Livewire::actingAs($admin)
            ->test(Integrations::class)
            ->call('checkWhatsapp')
            ->assertSet('waCheck.ok', true)
            ->assertSet('waCheck.phone', '+593 99 997 1596')
            ->assertSet('waCheck.name', 'NeuroBiz')
            ->assertSet('waCheck.messages', 0);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && str_contains($request->url(), '/v22.0/1001')
                && ! str_contains($request->url(), 'smb_app_data');
        });
    }

    public function test_settings_store_the_whatsapp_credentials(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        Livewire::actingAs($admin)
            ->test(Integrations::class)
            ->set('wa_phone_number_id', '1001')
            ->set('wa_waba_id', '2002')
            ->set('wa_access_token', 'token')
            ->set('wa_app_secret', 'secret')
            ->set('wa_active', true)
            ->call('saveWhatsapp')
            ->assertSet('wa_verify_token', fn (string $token) => strlen($token) >= 16);

        $integration = Integration::ofType('whatsapp');
        $this->assertTrue($integration->is_active);
        $this->assertSame('1001', $integration->credential('phone_number_id'));
        $this->assertNotSame('', $integration->credential('verify_token'));
    }

    private function integration(): void
    {
        Integration::query()->create([
            'type' => 'whatsapp',
            'name' => 'WhatsApp',
            'base_url' => 'https://graph.facebook.com',
            'is_active' => true,
            'credentials' => [
                'phone_number_id' => '1001',
                'waba_id' => '2002',
                'access_token' => 'token',
                'app_secret' => 'secret',
                'verify_token' => 'verify-token',
                'graph_version' => 'v22.0',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postWebhook(array $payload, string $secret = 'secret')
    {
        $raw = json_encode($payload, JSON_UNESCAPED_UNICODE);

        return $this->call(
            'POST',
            '/webhooks/whatsapp',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, $secret),
            ],
            $raw,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function textPayload(string $id, string $body): array
    {
        return [
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '1001'],
                        'contacts' => [[
                            'profile' => ['name' => 'Cristhian 🌪️'],
                            'wa_id' => '593995737927',
                        ]],
                        'messages' => [[
                            'from' => '593995737927',
                            'id' => $id,
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => $body],
                        ]],
                    ],
                ]],
            ]],
        ];
    }
}

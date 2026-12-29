<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Settings\WhatsappAccounts;
use App\Livewire\Whatsapp\Inbox;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Integration;
use App\Models\OutboundEvent;
use App\Models\Person;
use App\Models\Pipeline;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappCloudTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_verification_returns_the_challenge(): void
    {
        $account = $this->account();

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
        $account = $this->account();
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

    public function test_incoming_unix_time_is_shown_in_ecuador(): void
    {
        config(['app.timezone' => 'America/Guayaquil']);
        date_default_timezone_set('America/Guayaquil');

        $this->account();
        $payload = $this->textPayload('wamid.TZ', 'Hola');
        $payload['entry'][0]['changes'][0]['value']['messages'][0]['timestamp'] = (string) Carbon::parse('2026-12-22 00:19:00', 'UTC')->timestamp;

        $this->postWebhook($payload)->assertOk();

        $message = WhatsappMessage::query()->firstOrFail();
        $this->assertSame('2026-12-21 19:19:00', $message->getRawOriginal('wa_timestamp'));
        $this->assertSame('19:19', $message->wa_timestamp->timezone('America/Guayaquil')->format('H:i'));
    }

    public function test_status_updates_the_outbound_message(): void
    {
        $account = $this->account();
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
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
        $account = $this->account();

        $this->postWebhook($this->textPayload('wamid.BAD', 'No'), secret: 'otra-clave')
            ->assertUnauthorized();

        $this->assertSame(0, WhatsappMessage::query()->count());
    }

    public function test_inbox_sends_a_reply_inside_the_window_and_blocks_it_after(): void
    {
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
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
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Nuevo lead',
            'last_inbound_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSee('Agregar a contactos')
            ->assertDontSeeHtml('wire:click="openPlusModal"')
            ->assertDontSee('Contacto')
            ->call('openSaveContactModal')
            ->assertSet('crmModal', 'contact')
            ->assertSet('contactName', 'Nuevo lead')
            ->assertSet('contactPhone', '+593995737927')
            ->assertSet('contactChannel', 'WhatsApp')
            ->assertSet('contactCountry', 'Ecuador')
            ->assertSee('Guardar contacto')
            ->assertSee('Revisa los datos y cambia lo que haga falta antes de guardarlo en el CRM.')
            ->set('contactName', 'Ana Ruiz')
            ->set('contactEmail', 'ana@neurobiz.local')
            ->set('contactCity', 'Cuenca')
            ->call('saveAsContact')
            ->assertSet('crmModal', null)
            ->assertSee('Contacto')
            ->assertSeeHtml('wire:click="openPlusModal"')
            ->assertDontSee('Agregar a contactos')
            ->assertDispatched('person-saved')
            ->assertDispatched('toast', message: 'Se guardó Ana Ruiz.')
            ->assertNoRedirect();

        $person = Person::query()->where('phone_e164', '+593995737927')->firstOrFail();
        $this->assertSame($person->id, $conversation->fresh()->person_id);
        $this->assertSame('Ana Ruiz', $person->name);
        $this->assertSame('Ana Ruiz', $conversation->fresh()->name);
        $this->assertSame('ana@neurobiz.local', $person->email);
        $this->assertSame('Cuenca', $person->city);
        $this->assertSame('whatsapp', $person->source);
        $this->assertSame($user->id, $person->owner_id);
    }

    public function test_saving_a_contact_from_whatsapp_requires_a_name(): void
    {
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Nuevo lead',
            'last_inbound_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('openSaveContactModal')
            ->set('contactName', '')
            ->call('saveAsContact')
            ->assertHasErrors(['contactName' => 'required'])
            ->assertSet('crmModal', 'contact');

        $this->assertNull($conversation->fresh()->person_id);
        $this->assertSame(0, Person::query()->where('phone_e164', '+593995737927')->count());
    }

    public function test_canceling_the_save_contact_modal_does_not_create_the_contact(): void
    {
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Nuevo lead',
            'last_inbound_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('openSaveContactModal')
            ->assertSet('crmModal', 'contact')
            ->call('closeCrmModal')
            ->assertSet('crmModal', null)
            ->assertSee('Agregar a contactos');

        $this->assertNull($conversation->fresh()->person_id);
        $this->assertSame(0, Person::query()->count());
    }

    public function test_chat_can_add_an_activity_to_the_contact_history(): void
    {
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Lead WhatsApp']);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'person_id' => $person->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Lead WhatsApp',
            'last_message_preview' => 'Quiere una cotización',
            'last_inbound_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSeeHtml('wire:click="openPlusModal"')
            ->call('openPlusModal')
            ->assertSet('crmModal', 'plus')
            ->assertSet('crmTab', 'historial')
            ->assertSee('Historial')
            ->assertSee('Pipeline')
            ->assertSee('Guardar en historial')
            ->set('activityTitle', 'Seguimiento por WhatsApp')
            ->set('activityType', 'whatsapp')
            ->call('saveActivity')
            ->assertSet('crmModal', null)
            ->assertDispatched('toast');

        $this->assertDatabaseHas('activities', [
            'person_id' => $person->id,
            'user_id' => $user->id,
            'type' => 'whatsapp',
            'title' => 'Seguimiento por WhatsApp',
        ]);
        $this->assertSame(1, Activity::query()->where('person_id', $person->id)->count());
    }

    public function test_chat_can_create_a_deal_in_the_pipeline(): void
    {
        $this->seedCatalog();
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $person = Person::factory()->create(['owner_id' => $user->id, 'name' => 'Lead Pipeline']);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'person_id' => $person->id,
            'wa_id' => '593888888888',
            'phone_e164' => '+593888888888',
            'name' => 'Lead Pipeline',
            'last_inbound_at' => now(),
        ]);
        $pipeline = Pipeline::query()->where('slug', 'neurobusiness-b2b')->firstOrFail();
        $stage = $pipeline->firstStage();

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('openPlusModal')
            ->call('setCrmTab', 'pipeline')
            ->assertSet('crmModal', 'plus')
            ->assertSet('crmTab', 'pipeline')
            ->assertSee('Crear oportunidad')
            ->set('dealTitle', 'Oportunidad · Lead Pipeline')
            ->set('dealAmount', '1500')
            ->set('dealPipelineId', $pipeline->id)
            ->set('dealStageId', $stage->id)
            ->call('saveDeal')
            ->assertSet('crmModal', null)
            ->assertNoRedirect();

        $deal = Deal::query()->where('title', 'Oportunidad · Lead Pipeline')->firstOrFail();
        $this->assertSame($person->id, $deal->person_id);
        $this->assertSame($pipeline->id, $deal->pipeline_id);
        $this->assertSame($stage->id, $deal->stage_id);
        $this->assertSame('whatsapp', $deal->source);
        $this->assertSame('1500.00', (string) $deal->amount);
    }

    public function test_crm_actions_need_the_chat_saved_as_a_contact(): void
    {
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593777777777',
            'phone_e164' => '+593777777777',
            'name' => 'Sin ficha',
            'last_message_preview' => 'Hola desde el chat',
            'last_inbound_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('openPlusModal')
            ->assertSet('crmModal', null)
            ->call('openActivityModal')
            ->assertSet('crmModal', null)
            ->call('openDealModal')
            ->assertSet('crmModal', null);

        $this->assertNull($conversation->fresh()->person_id);
        $this->assertDatabaseMissing('people', ['phone_e164' => '+593777777777']);
    }

    public function test_a_teammate_only_sees_chats_of_their_contacts(): void
    {
        $account = $this->account();
        $teammate = User::factory()->create(['role' => Role::Equipo]);
        $other = User::factory()->create();
        $own = Person::factory()->create(['owner_id' => $teammate->id, 'name' => 'Propio']);
        $foreign = Person::factory()->create(['owner_id' => $other->id, 'name' => 'Ajeno']);

        $visible = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'person_id' => $own->id,
            'wa_id' => '593111111111',
            'name' => 'Propio',
            'last_message_at' => now(),
        ]);
        WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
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
        $account = $this->account();
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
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

    public function test_a_message_from_the_business_phone_is_not_a_new_inbound(): void
    {
        $account = $this->account();
        $account->update(['display_phone' => '+593 99 900 0000']);
        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'n8n-secret'],
        ]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Cristhian',
            'last_inbound_at' => now()->subHours(3),
            'unread_count' => 0,
        ]);

        Http::fake(['*' => Http::response('ok')]);

        $this->postWebhook([
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '1001', 'display_phone_number' => '593999000000'],
                        'contacts' => [[
                            'profile' => ['name' => 'Cristhian'],
                            'wa_id' => '593995737927',
                        ]],
                        'messages' => [[
                            'from' => '593999000000',
                            'to' => '593995737927',
                            'id' => 'wamid.MINE',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'Lo mando yo desde el celular'],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $message = WhatsappMessage::query()->where('wa_message_id', 'wamid.MINE')->firstOrFail();
        $this->assertSame('outbound', $message->direction);
        $this->assertSame($conversation->id, $message->whatsapp_conversation_id);
        $this->assertSame(0, $conversation->fresh()->unread_count);
        $this->assertSame(0, OutboundEvent::query()->where('type', 'whatsapp.message.received')->count());

        $this->app->terminate();
        Http::assertNotSent(fn ($request) => ($request['type'] ?? null) === 'whatsapp.message.received');
    }

    public function test_phone_history_fills_the_thread_without_marking_it_unread(): void
    {
        $account = $this->account();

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
        $account = $this->account();
        $admin = User::factory()->create(['role' => Role::Admin]);

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'display_phone_number' => '+593 99 997 1596',
                'verified_name' => 'NeuroBiz',
                'quality_rating' => 'GREEN',
            ]),
        ]);

        Livewire::actingAs($admin)
            ->test(WhatsappAccounts::class)
            ->call('check', $account->id)
            ->assertSet('checks.'.$account->id.'.ok', true)
            ->assertSet('checks.'.$account->id.'.phone', '+593 99 997 1596')
            ->assertSet('checks.'.$account->id.'.name', 'NeuroBiz')
            ->assertSet('checks.'.$account->id.'.messages', 0);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && str_contains($request->url(), '/v22.0/1001')
                && ! str_contains($request->url(), 'smb_app_data');
        });
    }

    public function test_admin_adds_a_second_line_and_keeps_secrets_on_edit(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        $component = Livewire::actingAs($admin)
            ->test(WhatsappAccounts::class)
            ->call('newAccount')
            ->set('name', 'Soporte')
            ->set('phone_number_id', '3003')
            ->set('access_token', 'token-soporte')
            ->set('app_secret', 'secret-soporte')
            ->call('save')
            ->assertHasNoErrors();

        $account = WhatsappAccount::query()->where('phone_number_id', '3003')->firstOrFail();
        $this->assertTrue($account->is_active);
        $this->assertSame('token-soporte', $account->accessToken());
        $this->assertGreaterThanOrEqual(16, strlen($account->verifyToken()));

        $component
            ->call('edit', $account->id)
            ->assertSet('access_token', '')
            ->set('name', 'Soporte 24/7')
            ->call('save')
            ->assertHasNoErrors();

        $account->refresh();
        $this->assertSame('Soporte 24/7', $account->name);
        $this->assertSame('token-soporte', $account->accessToken());
        $this->assertSame('secret-soporte', $account->appSecret());

        Livewire::actingAs($admin)
            ->test(WhatsappAccounts::class)
            ->call('newAccount')
            ->set('name', 'Repetida')
            ->set('phone_number_id', '3003')
            ->set('access_token', 'x')
            ->set('app_secret', 'y')
            ->call('save')
            ->assertHasErrors('phone_number_id');
    }

    public function test_each_line_receives_its_own_messages_and_signature(): void
    {
        $first = $this->account();
        $second = $this->account('2002', 'secret-2', 'Soporte', 'verify-2');

        $payload = $this->textPayload('wamid.L2', 'Hola soporte', phoneNumberId: '2002');

        $this->postWebhook($payload, secret: 'secret-2')->assertOk();

        $conversation = WhatsappConversation::query()->firstOrFail();
        $this->assertSame($second->id, $conversation->whatsapp_account_id);

        // La misma persona puede escribir a la otra línea y es otro chat.
        $this->postWebhook($this->textPayload('wamid.L1', 'Hola ventas'), secret: 'secret')->assertOk();
        $this->assertSame(2, WhatsappConversation::query()->count());
        $this->assertSame(
            [$first->id, $second->id],
            WhatsappConversation::query()->orderBy('whatsapp_account_id')->pluck('whatsapp_account_id')->all()
        );

        // Firmar con el secreto de una línea no sirve para entregar en otra.
        $this->postWebhook($this->textPayload('wamid.X', 'Intruso', phoneNumberId: '2002'), secret: 'secret')->assertOk();
        $this->assertSame(0, WhatsappMessage::query()->where('wa_message_id', 'wamid.X')->count());
    }

    public function test_meta_verification_accepts_the_token_of_any_line(): void
    {
        $this->account();
        $this->account('2002', 'secret-2', 'Soporte', 'verify-2');

        $this->get('/webhooks/whatsapp?'.http_build_query([
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'verify-2',
            'hub.challenge' => '777',
        ]))->assertOk()->assertSee('777');
    }

    public function test_a_reply_goes_out_through_the_line_of_the_chat(): void
    {
        $this->account();
        $second = $this->account('2002', 'secret-2', 'Soporte', 'verify-2');
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $second->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);

        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.S2']]])]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->set('draft', 'Desde soporte')
            ->call('send')
            ->assertHasNoErrors();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/2002/messages'));
    }

    public function test_inbox_shows_the_contact_type_instead_of_the_line(): void
    {
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $person = Person::factory()->create([
            'owner_id' => $user->id,
            'name' => 'Carla Vega',
            'profile' => ['contact_type' => 'prospecto'],
        ]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'person_id' => $person->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Carla Vega',
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSee('Carla Vega')
            ->assertSee('Prospecto')
            ->assertDontSee('Línea Ventas')
            ->assertSeeHtml('bg-violet-100/80 text-violet-700');
    }

    public function test_only_admins_open_the_whatsapp_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Equipo]))
            ->get(route('settings.integrations', ['tab' => 'whatsapp']))
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => Role::Admin]))
            ->get(route('settings.integrations', ['tab' => 'whatsapp']))
            ->assertOk()
            ->assertSee('Agregar línea');
    }

    public function test_an_incoming_message_is_sent_to_n8n(): void
    {
        $this->account();
        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'n8n-secret'],
        ]);
        Integration::query()->create([
            'type' => 'chatbot',
            'name' => 'Chatbot',
            'base_url' => 'https://bot.test/hook',
            'is_active' => true,
            'credentials' => [
                'webhook_url' => 'https://bot.test/hook',
                'inbound_token' => 'bot-token',
                'hmac_secret' => 'bot-token',
            ],
        ]);

        Http::fake(['*' => Http::response('ok')]);

        $this->postWebhook($this->textPayload('wamid.BOT', 'Quiero información'))->assertOk();
        $this->postWebhook($this->textPayload('wamid.BOT', 'Quiero información'))->assertOk();

        $this->assertSame(1, OutboundEvent::query()->where('type', 'whatsapp.message.received')->count());
        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['type'] === 'whatsapp.message.received'
            && $request['data']['text'] === 'Quiero información'
            && $request['data']['message_type'] === 'text'
            && $request['data']['message_label'] === 'Texto'
            && $request['data']['bot_active'] === false
            && $request['data']['requiere_asesor'] === false
            && $request->hasHeader('X-CRM-Signature'));
        Http::assertNotSent(fn ($request) => $request->url() === 'https://bot.test/hook');
    }

    public function test_n8n_receives_the_kind_of_whatsapp_message(): void
    {
        $this->account();
        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'n8n-secret'],
        ]);
        Http::fake(['*' => Http::response('ok')]);

        $this->postWebhook($this->mediaPayload('wamid.IMG', 'image', [
            'id' => 'media.img',
            'mime_type' => 'image/jpeg',
            'caption' => 'La fachada',
        ]))->assertOk();

        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['data']['message_type'] === 'image'
            && $request['data']['message_label'] === 'Imagen'
            && $request['data']['media_id'] === 'media.img'
            && $request['data']['mime_type'] === 'image/jpeg'
            && $request['data']['caption'] === 'La fachada'
            && $request['data']['text'] === '[Imagen] La fachada');

        $this->postWebhook($this->mediaPayload('wamid.AUD', 'audio', [
            'id' => 'media.aud',
            'mime_type' => 'audio/ogg',
            'voice' => true,
        ]))->assertOk();

        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['data']['message_type'] === 'audio'
            && $request['data']['message_label'] === 'Audio'
            && $request['data']['media_id'] === 'media.aud'
            && $request['data']['is_voice_note'] === true
            && $request['data']['text'] === '[Audio]');

        $this->postWebhook($this->mediaPayload('wamid.STK', 'sticker', [
            'id' => 'media.stk',
            'mime_type' => 'image/webp',
            'animated' => true,
        ]))->assertOk();

        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['data']['message_type'] === 'sticker'
            && $request['data']['media_id'] === 'media.stk'
            && $request['data']['is_animated'] === true);

        $stored = WhatsappMessage::query()->where('wa_message_id', 'wamid.IMG')->firstOrFail();
        $this->assertSame('image', $stored->type);
        $this->assertSame('media.img', $stored->media['id'] ?? null);
    }

    public function test_inbox_toggles_the_bot_and_notifies_n8n(): void
    {
        $this->account();
        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'n8n-secret'],
        ]);
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => WhatsappAccount::query()->value('id'),
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Cristhian',
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);

        Http::fake(['*' => Http::response('ok')]);

        $inbox = Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSee('Activar bot global')
            ->assertSeeHtml('aria-label="Activar bot"')
            ->assertDontSee('Bot activo')
            ->assertSee('Escribe un mensaje')
            ->call('toggleBot')
            ->assertSee('Bot activo')
            ->assertDontSeeHtml('aria-label="Activar bot"')
            ->assertDontSee('Escribe un mensaje')
            ->assertSee('El bot está atendiendo este chat.');

        $this->assertTrue($conversation->fresh()->bot_active);
        $this->assertSame(1, OutboundEvent::query()->where('type', 'whatsapp.bot.activated')->count());

        $inbox->call('toggleBot')
            ->assertSeeHtml('aria-label="Activar bot"')
            ->assertDontSee('Bot activo')
            ->assertSee('Escribe un mensaje');
        $this->assertFalse($conversation->fresh()->bot_active);
        $this->assertSame(1, OutboundEvent::query()->where('type', 'whatsapp.bot.deactivated')->count());

        $this->app->terminate();

        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['type'] === 'whatsapp.bot.activated'
            && $request['data']['conversation_id'] === $conversation->id
            && $request['data']['bot_active'] === true);
        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['type'] === 'whatsapp.bot.deactivated'
            && $request['data']['bot_active'] === false);
    }

    public function test_inbox_toggles_the_global_bot_default_without_changing_existing_chats(): void
    {
        $account = $this->account();
        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'n8n-secret'],
        ]);
        $user = User::factory()->create(['role' => Role::Admin]);
        $off = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Apagado',
            'bot_active' => false,
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);
        $on = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593998888888',
            'phone_e164' => '+593998888888',
            'name' => 'Encendido',
            'bot_active' => true,
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);

        Http::fake(['*' => Http::response('ok')]);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $off->id)
            ->assertSee('Activar bot global')
            ->assertSee('Escribe un mensaje')
            ->call('toggleGlobalBot')
            ->assertSee('Desactivar bot global')
            ->assertSee('Escribe un mensaje')
            ->assertDontSee('El bot está atendiendo este chat.');

        $this->assertFalse($off->fresh()->bot_active);
        $this->assertTrue($on->fresh()->bot_active);
        $this->assertSame(1, OutboundEvent::query()->where('type', 'whatsapp.bot.global.activated')->count());

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $on->id)
            ->call('toggleGlobalBot')
            ->assertSee('Activar bot global')
            ->assertDontSeeHtml('aria-label="Desactivar bot global"')
            ->assertSee('El bot está atendiendo este chat.');

        $this->assertFalse($off->fresh()->bot_active);
        $this->assertTrue($on->fresh()->bot_active);
        $this->assertSame(1, OutboundEvent::query()->where('type', 'whatsapp.bot.global.deactivated')->count());

        $this->app->terminate();

        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['type'] === 'whatsapp.bot.global.activated'
            && $request['data']['scope'] === 'new_chats'
            && $request['data']['bot_active'] === true
            && $request['data']['default_for_new_chats'] === true);
        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['type'] === 'whatsapp.bot.global.deactivated'
            && $request['data']['bot_active'] === false);
    }

    public function test_new_chats_inherit_the_global_bot(): void
    {
        $account = $this->account();
        $existing = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'bot_active' => false,
            'last_inbound_at' => now(),
        ]);
        app(\App\Services\Whatsapp\WhatsappAutomation::class)->setGlobalActive(true);

        $payload = $this->textPayload('wamid.GLOBAL', 'Hola');
        $payload['entry'][0]['changes'][0]['value']['contacts'][0]['wa_id'] = '593991111111';
        $payload['entry'][0]['changes'][0]['value']['messages'][0]['from'] = '593991111111';
        $this->postWebhook($payload)->assertOk();

        $this->assertFalse($existing->fresh()->bot_active);
        $conversation = WhatsappConversation::query()->where('wa_id', '593991111111')->firstOrFail();
        $this->assertTrue($conversation->bot_active);
    }

    public function test_n8n_replies_through_the_line_of_the_chat(): void
    {
        $account = $this->account();
        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'n8n-secret'],
        ]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'last_inbound_at' => now(),
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.N8N']]]),
        ]);

        $this->postJson('/webhooks/whatsapp/bot', [
            'conversation_id' => $conversation->id,
            'text' => 'Respuesta de n8n',
        ], ['X-CRM-Token' => 'otro'])->assertUnauthorized();

        $this->postJson('/webhooks/whatsapp/bot', [
            'phone_number_id' => '1001',
            'to' => '+593995737927',
            'text' => 'Respuesta de n8n',
        ], ['X-CRM-Token' => 'n8n-secret'])
            ->assertOk()
            ->assertJsonPath('conversation_id', $conversation->id);

        $message = WhatsappMessage::query()->where('wa_message_id', 'wamid.N8N')->firstOrFail();
        $this->assertNull($message->sent_by);
        $this->assertSame('Respuesta de n8n', $message->body);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/1001/messages')
            && $request['text']['body'] === 'Respuesta de n8n');

        $conversation->update(['last_inbound_at' => now()->subDays(2)]);

        $this->postJson('/webhooks/whatsapp/bot', [
            'conversation_id' => $conversation->id,
            'text' => 'Tarde',
        ], ['X-CRM-Token' => 'n8n-secret'])->assertStatus(422);
    }

    public function test_n8n_can_mark_a_chat_as_needing_an_advisor(): void
    {
        $account = $this->account();
        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'n8n-secret'],
        ]);
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Cristhian',
            'bot_active' => true,
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);

        Http::fake(['*' => Http::response('ok')]);

        $this->postJson('/webhooks/whatsapp/bot', [
            'conversation_id' => $conversation->id,
            'requiere_asesor' => true,
        ], ['X-CRM-Token' => 'n8n-secret'])
            ->assertOk()
            ->assertJsonPath('requiere_asesor', true);

        $conversation->refresh();
        $this->assertTrue($conversation->needs_advisor);
        $this->assertFalse($conversation->bot_active);

        Livewire::actingAs($user)
            ->test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSee('Requiere asesor')
            ->assertSee('Escribe un mensaje');

        $this->postWebhook($this->textPayload('wamid.ADV', 'Sigo aquí'))->assertOk();
        $this->app->terminate();
        Http::assertSent(fn ($request) => $request->url() === 'https://n8n.test/hook'
            && $request['type'] === 'whatsapp.message.received'
            && $request['data']['requiere_asesor'] === true);

        $this->postJson('/webhooks/whatsapp/bot', [
            'conversation_id' => $conversation->id,
            'requiere_asesor' => false,
        ], ['X-CRM-Token' => 'n8n-secret'])
            ->assertOk()
            ->assertJsonPath('requiere_asesor', false);
        $this->assertFalse($conversation->fresh()->needs_advisor);
    }

    public function test_n8n_can_deactivate_a_chat_bot_via_api(): void
    {
        $account = $this->account();
        $user = User::factory()->create(['role' => Role::Admin]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'name' => 'Cristhian',
            'bot_active' => true,
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);

        $this->postJson('/api/v1/whatsapp/bot/deactivate', [
            'conversation_id' => $conversation->id,
        ])->assertUnauthorized();

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/whatsapp/bot/deactivate', [])
            ->assertStatus(422);

        $this->postJson('/api/v1/whatsapp/bot/deactivate', [
            'conversation_id' => 999999,
        ])->assertNotFound();

        $this->postJson('/api/v1/whatsapp/bot/deactivate', [
            'conversation_id' => $conversation->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $conversation->id)
            ->assertJsonPath('data.bot_active', false);

        $this->assertFalse($conversation->fresh()->bot_active);

        $this->postJson('/api/v1/whatsapp/bot/deactivate', [
            'phone_number_id' => '1001',
            'to' => '+593995737927',
        ])->assertOk()->assertJsonPath('data.bot_active', false);
    }

    public function test_n8n_can_deactivate_a_chat_bot_via_reply_webhook(): void
    {
        $account = $this->account();
        Integration::query()->create([
            'type' => 'n8n',
            'name' => 'n8n',
            'base_url' => 'https://n8n.test/hook',
            'is_active' => true,
            'credentials' => ['webhook_url' => 'https://n8n.test/hook', 'hmac_secret' => 'n8n-secret'],
        ]);
        $conversation = WhatsappConversation::query()->create([
            'whatsapp_account_id' => $account->id,
            'wa_id' => '593995737927',
            'phone_e164' => '+593995737927',
            'bot_active' => true,
            'last_inbound_at' => now(),
            'last_message_at' => now(),
        ]);

        Http::fake(['*' => Http::response('ok')]);

        $this->postJson('/webhooks/whatsapp/bot', [
            'conversation_id' => $conversation->id,
            'bot_active' => false,
        ], ['X-CRM-Token' => 'n8n-secret'])
            ->assertOk()
            ->assertJsonPath('bot_active', false);

        $this->assertFalse($conversation->fresh()->bot_active);
        $this->assertSame(1, OutboundEvent::query()->where('type', 'whatsapp.bot.deactivated')->count());
    }

    public function test_inbox_creates_a_demo_conversation_when_whatsapp_is_disconnected(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin)
            ->get('/whatsapp')
            ->assertOk()
            ->assertSee('Cliente demo')
            ->assertSee('Hola, vi su página y quiero información del plan.')
            ->assertSee('Gracias, quedo atenta.')
            ->assertSee('contacto de demostración');

        $this->assertSame(1, Person::query()->where('name', 'Cliente demo')->count());
        $this->assertSame(1, WhatsappConversation::query()->where('wa_id', 'demo')->count());
        $this->assertSame(5, WhatsappMessage::query()->count());

        $this->actingAs($admin)->get('/whatsapp')->assertOk();
        $this->assertSame(1, Person::query()->where('name', 'Cliente demo')->count());
        $this->assertSame(1, WhatsappConversation::query()->where('wa_id', 'demo')->count());
        $this->assertSame(5, WhatsappMessage::query()->count());

        $conversation = WhatsappConversation::query()->where('wa_id', 'demo')->firstOrFail();
        Http::fake();

        Livewire::actingAs($admin)
            ->test(Inbox::class)
            ->set('draft', 'Te respondo desde la demo')
            ->call('send')
            ->assertHasNoErrors();

        Http::assertNothingSent();
        $this->assertSame('Te respondo desde la demo', $conversation->fresh()->last_message_preview);
        $this->assertSame(6, WhatsappMessage::query()->count());
    }

    public function test_demo_conversation_is_hidden_when_a_line_is_connected(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin)->get('/whatsapp')->assertOk()->assertSee('Cliente demo');

        $this->account();

        $this->actingAs($admin)
            ->get('/whatsapp')
            ->assertOk()
            ->assertDontSee('Cliente demo')
            ->assertDontSee('Hola, vi su página y quiero información del plan.');
    }

    private function account(
        string $phoneNumberId = '1001',
        string $secret = 'secret',
        string $name = 'Ventas',
        string $verify = 'verify-token',
    ): WhatsappAccount {
        return WhatsappAccount::query()->create([
            'name' => $name,
            'phone_number_id' => $phoneNumberId,
            'waba_id' => '9009',
            'graph_version' => 'v22.0',
            'is_active' => true,
            'credentials' => [
                'access_token' => 'token',
                'app_secret' => $secret,
                'verify_token' => $verify,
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
    private function textPayload(string $id, string $body, string $phoneNumberId = '1001'): array
    {
        return $this->incomingPayload($id, [
            'type' => 'text',
            'text' => ['body' => $body],
        ], $phoneNumberId);
    }

    /**
     * @param  array<string, mixed>  $media
     * @return array<string, mixed>
     */
    private function mediaPayload(string $id, string $type, array $media, string $phoneNumberId = '1001'): array
    {
        return $this->incomingPayload($id, [
            'type' => $type,
            $type => $media,
        ], $phoneNumberId);
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function incomingPayload(string $id, array $message, string $phoneNumberId = '1001'): array
    {
        return [
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $phoneNumberId],
                        'contacts' => [[
                            'profile' => ['name' => 'Cristhian 🌪️'],
                            'wa_id' => '593995737927',
                        ]],
                        'messages' => [[
                            'from' => '593995737927',
                            'id' => $id,
                            'timestamp' => (string) now()->timestamp,
                            ...$message,
                        ]],
                    ],
                ]],
            ]],
        ];
    }
}

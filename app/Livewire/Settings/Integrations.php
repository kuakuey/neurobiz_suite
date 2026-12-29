<?php

namespace App\Livewire\Settings;

use App\Jobs\DispatchOutboundEventJob;
use App\Models\InboundWebhookLog;
use App\Models\Integration;
use App\Models\OutboundEvent;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Integraciones')]
class Integrations extends Component
{
    #[Url]
    public string $tab = 'n8n';

    public string $n8n_webhook_url = '';

    public string $n8n_hmac_secret = '';

    public string $n8n_header_name = 'X-N8N-Auth';

    public string $n8n_header_value = '';

    public bool $n8n_active = false;

    public ?string $apiToken = null;

    public bool $showN8nHelp = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $n8n = Integration::ofType('n8n');
        $this->n8n_webhook_url = (string) ($n8n?->credential('webhook_url') ?: $n8n?->base_url);
        $this->n8n_hmac_secret = (string) ($n8n?->credential('hmac_secret') ?? '');
        $this->n8n_header_name = (string) ($n8n?->credential('header_name') ?? 'X-N8N-Auth');
        $this->n8n_header_value = (string) ($n8n?->credential('header_value') ?? '');
        $this->n8n_active = (bool) ($n8n?->is_active ?? false);

        if (! in_array($this->tab, ['n8n', 'tools', 'whatsapp', 'apis', 'logs'], true)) {
            $this->tab = 'n8n';
        }
    }

    public function openN8nHelp(): void
    {
        $this->showN8nHelp = true;
    }

    public function closeN8nHelp(): void
    {
        $this->showN8nHelp = false;
    }

    public function saveN8n(): void
    {
        if ($this->n8n_hmac_secret === '') {
            $this->n8n_hmac_secret = Str::random(40);
        }

        Integration::query()->updateOrCreate(
            ['type' => 'n8n'],
            [
                'name' => 'Webhook',
                'base_url' => $this->n8n_webhook_url,
                'is_active' => $this->n8n_active,
                'credentials' => [
                    'webhook_url' => $this->n8n_webhook_url,
                    'hmac_secret' => $this->n8n_hmac_secret,
                    'header_name' => $this->n8n_header_name,
                    'header_value' => $this->n8n_header_value,
                ],
            ]
        );

        session()->flash('status', 'Webhook guardado.');
    }

    public function generateApiToken(): void
    {
        $this->apiToken = auth()->user()->createToken('n8n')->plainTextToken;
        session()->flash('status', 'Token generado. Cópialo ahora; no se volverá a mostrar.');
    }

    public function retry(int $id): void
    {
        $event = OutboundEvent::query()->findOrFail($id);
        $event->status = 'pending';
        $event->last_error = null;
        $event->save();
        DispatchOutboundEventJob::dispatchSync($event);
        session()->flash('status', $event->fresh()?->status === 'sent' ? 'Enviado.' : 'No se pudo enviar.');
    }

    public function clearLiveLogs(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        OutboundEvent::query()->delete();
        InboundWebhookLog::query()->delete();
        session()->flash('status', 'Se vació el registro en vivo.');
    }

    public function render()
    {
        $whatsappReplyUrl = url('/webhooks/whatsapp/bot');
        $apiBase = url('/api/v1');

        if ($this->tab === 'n8n') {
            $this->flushPendingOutbound();
        }

        $inbound = InboundWebhookLog::query()->latest()->limit(40)->get();
        $outbound = OutboundEvent::query()->latest()->limit(40)->get();

        return view('livewire.settings.integrations', [
            'inbound' => $inbound,
            'outbound' => $outbound,
            'liveFeed' => $this->liveFeed($inbound, $outbound),
            'diagnosticUrl' => url('/webhooks/diagnostico'),
            'whatsappReplyUrl' => $whatsappReplyUrl,
            'apiBase' => $apiBase,
            'n8nWorkflowJson' => $this->n8nWorkflowJson($whatsappReplyUrl, $apiBase),
            'n8nToolGroups' => $this->n8nToolGroups($whatsappReplyUrl, $apiBase),
        ]);
    }

    private function flushPendingOutbound(): void
    {
        $integration = Integration::active('n8n');
        $url = $integration?->credential('webhook_url') ?: $integration?->base_url;

        OutboundEvent::query()
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit($url ? 3 : 80)
            ->get()
            ->each(fn (OutboundEvent $event) => DispatchOutboundEventJob::dispatchSync($event));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, InboundWebhookLog>  $inbound
     * @param  \Illuminate\Support\Collection<int, OutboundEvent>  $outbound
     * @return list<array{id: string, at: \Illuminate\Support\Carbon, title: string, tone: string, label: string, detail: string, retryId: int|null}>
     */
    private function liveFeed($inbound, $outbound): array
    {
        $items = $outbound->map(function (OutboundEvent $event) {
            $tone = match ($event->status) {
                'sent' => 'ok',
                'failed' => 'error',
                default => 'wait',
            };
            $label = match ($event->status) {
                'sent' => 'Llegó a n8n',
                'failed' => 'Error',
                default => 'En cola',
            };

            return [
                'id' => 'out-'.$event->id,
                'at' => $event->updated_at ?? $event->created_at,
                'title' => $this->eventTitle((string) $event->type),
                'tone' => $tone,
                'label' => $label,
                'detail' => (string) ($event->last_error ?? ''),
                'retryId' => $event->status === 'failed' ? $event->id : null,
            ];
        })->concat($inbound->map(function (InboundWebhookLog $log) {
            $ok = $log->processed && $log->signature_ok !== false;
            $tone = $ok ? 'ok' : ($log->skip_reason || $log->signature_ok === false ? 'error' : 'wait');
            $label = $ok ? 'Entró al CRM' : ($log->skip_reason ? 'No se procesó' : 'Pendiente');

            return [
                'id' => 'in-'.$log->id,
                'at' => $log->created_at,
                'title' => $this->eventTitle((string) ($log->event_type ?: $log->provider)),
                'tone' => $tone,
                'label' => $label,
                'detail' => (string) ($log->skip_reason ?? ''),
                'retryId' => null,
            ];
        }));

        return $items
            ->sortByDesc(fn (array $item) => $item['at']?->timestamp ?? 0)
            ->take(40)
            ->values()
            ->all();
    }

    private function eventTitle(string $type): string
    {
        return match ($type) {
            'whatsapp.message.received' => 'WhatsApp recibido',
            'whatsapp.bot.activated' => 'Bot activado',
            'whatsapp.bot.deactivated' => 'Bot desactivado',
            'whatsapp.bot.global.activated' => 'Bot global activado',
            'whatsapp.bot.global.deactivated' => 'Bot global desactivado',
            'person.created' => 'Contacto creado',
            'person.updated' => 'Contacto actualizado',
            'deal.created' => 'Oportunidad creada',
            'deal.stage_changed' => 'Oportunidad movida',
            'deal.won' => 'Oportunidad ganada',
            'deal.lost' => 'Oportunidad perdida',
            'activity.overdue' => 'Actividad vencida',
            default => $type !== '' ? $type : 'Evento',
        };
    }

    /**
     * @return list<array{title: string, tools: list<array{id: string, title: string, blurb: string, method: string, url: string, bodyPreview: ?string, nodeJson: string}>}>
     */
    private function n8nToolGroups(string $whatsappReplyUrl, string $apiBase): array
    {
        $hmac = $this->n8n_hmac_secret !== '' ? $this->n8n_hmac_secret : 'TU_HMAC_SECRET';
        $token = $this->apiToken !== null && $this->apiToken !== '' ? $this->apiToken : 'TU_TOKEN_API';
        $hmacHeaders = [
            ['name' => 'X-CRM-Token', 'value' => $hmac],
            ['name' => 'Accept', 'value' => 'application/json'],
        ];
        $apiHeaders = [
            ['name' => 'Authorization', 'value' => 'Bearer '.$token],
            ['name' => 'Accept', 'value' => 'application/json'],
        ];

        return [
            [
                'title' => 'WhatsApp',
                'tools' => [
                    $this->n8nTool('wa-reply', 'Responder WhatsApp', 'Manda un texto por la misma línea del chat.', 'POST', $whatsappReplyUrl, $hmacHeaders, '={{ JSON.stringify({ conversation_id: $json.data.conversation_id, text: \'Hola, te escribimos desde NeuroBiz\' }) }}', '{ "conversation_id": 12, "text": "Hola, te escribimos desde NeuroBiz" }'),
                    $this->n8nTool('wa-off', 'Desactivar bot', 'Apaga el bot de ese chat, como el interruptor del inbox.', 'POST', $apiBase.'/whatsapp/bot/deactivate', $apiHeaders, '={{ JSON.stringify({ conversation_id: $json.data.conversation_id }) }}', '{ "conversation_id": 12 }'),
                    $this->n8nTool('wa-advisor', 'Pedir asesor', 'Marca el chat en rojo y apaga el bot.', 'POST', $whatsappReplyUrl, $hmacHeaders, '={{ JSON.stringify({ conversation_id: $json.data.conversation_id, requiere_asesor: true }) }}', '{ "conversation_id": 12, "requiere_asesor": true }'),
                    $this->n8nTool('wa-ingest', 'Registrar mensaje', 'Crea o actualiza el contacto y deja el mensaje en su ficha.', 'POST', $apiBase.'/whatsapp/messages', $apiHeaders, json_encode(['phone' => '+593995737927', 'first_name' => 'Carlos', 'message' => 'Hola, quiero información'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)),
                ],
            ],
            [
                'title' => 'Contactos',
                'tools' => [
                    $this->n8nTool('people-upsert', 'Crear o actualizar contacto', 'Si el teléfono o el correo ya existen, actualiza. Si no, crea.', 'POST', $apiBase.'/people', $apiHeaders, json_encode(['name' => 'Carlos', 'phone' => '+593995737927', 'source' => 'n8n'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)),
                    $this->n8nTool('people-show', 'Ver contacto', 'Cambia el número del final por el id del contacto.', 'GET', $apiBase.'/people/1', $apiHeaders),
                    $this->n8nTool('people-update', 'Editar contacto', 'Cambia el número del final por el id del contacto.', 'PATCH', $apiBase.'/people/1', $apiHeaders, json_encode(['name' => 'Carlos Pérez', 'city' => 'Guayaquil'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)),
                    $this->n8nTool('people-dupes', 'Buscar duplicados', 'Compara teléfono, correo o nombre antes de crear.', 'POST', $apiBase.'/contacts/find-duplicates', $apiHeaders, json_encode(['phone' => '+593995737927'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)),
                ],
            ],
            [
                'title' => 'Ventas',
                'tools' => [
                    $this->n8nTool('deal-create', 'Crear oportunidad', 'person_id sale del contacto. stage puede ser el slug, por ejemplo calificado.', 'POST', $apiBase.'/deals', $apiHeaders, json_encode(['person_id' => 1, 'title' => 'Lead WhatsApp', 'stage' => 'nuevo'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)),
                    $this->n8nTool('deal-stage', 'Cambiar etapa', 'Cambia el número del medio por el id de la oportunidad.', 'PATCH', $apiBase.'/deals/1/stage', $apiHeaders, json_encode(['stage' => 'calificado'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)),
                    $this->n8nTool('activity-create', 'Crear actividad', 'type: call, whatsapp, meeting, task o note.', 'POST', $apiBase.'/activities', $apiHeaders, json_encode(['person_id' => 1, 'title' => 'Seguimiento', 'type' => 'task'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)),
                ],
            ],
            [
                'title' => 'Agenda',
                'tools' => [
                    $this->n8nTool('agendas', 'Ver agendas', 'Reuniones programadas desde ahora.', 'GET', $apiBase.'/agendas', $apiHeaders),
                    $this->n8nTool('events', 'Ver eventos', 'Filtra con from, to, calendar_id o status.', 'GET', $apiBase.'/events', $apiHeaders),
                    $this->n8nTool('calendars', 'Ver calendarios', 'Lista los calendarios del CRM.', 'GET', $apiBase.'/calendars', $apiHeaders),
                    $this->n8nTool('calendar-create', 'Crear calendario', 'Si no mandas horario, queda de lunes a viernes, 09:00 a 17:00.', 'POST', $apiBase.'/calendars', $apiHeaders, json_encode(['name' => 'Comercial', 'timezone' => 'America/Guayaquil'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)),
                ],
            ],
            [
                'title' => 'Catálogo',
                'tools' => [
                    $this->n8nTool('products', 'Ver productos', 'Opcional: ?q=nombre o ?type=servicio.', 'GET', $apiBase.'/products', $apiHeaders),
                    $this->n8nTool('product-show', 'Ver producto', 'Cambia el número del final por el id del producto.', 'GET', $apiBase.'/products/1', $apiHeaders),
                    $this->n8nTool('channels', 'Ver canales', 'Lista los canales de captación.', 'GET', $apiBase.'/channels', $apiHeaders),
                    $this->n8nTool('lead-sources', 'Ver fuentes', 'Lista las fuentes de lead.', 'GET', $apiBase.'/lead-sources', $apiHeaders),
                ],
            ],
        ];
    }

    /**
     * @param  list<array{name: string, value: string}>  $headers
     * @return array{id: string, title: string, blurb: string, method: string, url: string, bodyPreview: ?string, nodeJson: string}
     */
    private function n8nTool(string $id, string $title, string $blurb, string $method, string $url, array $headers, ?string $jsonBody = null, ?string $bodyPreview = null): array
    {
        $parameters = [
            'method' => $method,
            'url' => $url,
            'sendHeaders' => true,
            'headerParameters' => ['parameters' => $headers],
            'options' => [],
        ];

        if ($jsonBody !== null) {
            $parameters['sendBody'] = true;
            $parameters['specifyBody'] = 'json';
            $parameters['jsonBody'] = $jsonBody;
        }

        $workflow = [
            'name' => 'NeuroBiz · '.$title,
            'nodes' => [[
                'parameters' => $parameters,
                'id' => 'nb-tool-'.$id,
                'name' => $title,
                'type' => 'n8n-nodes-base.httpRequest',
                'typeVersion' => 4.2,
                'position' => [0, 0],
            ]],
            'connections' => new \stdClass,
            'pinData' => new \stdClass,
            'active' => false,
            'settings' => ['executionOrder' => 'v1'],
        ];

        return [
            'id' => $id,
            'title' => $title,
            'blurb' => $blurb,
            'method' => $method,
            'url' => $url,
            'bodyPreview' => $bodyPreview ?? $jsonBody,
            'nodeJson' => json_encode($workflow, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
        ];
    }

    private function n8nWorkflowJson(string $whatsappReplyUrl, string $apiBase): string
    {
        $hmac = $this->n8n_hmac_secret !== '' ? $this->n8n_hmac_secret : 'TU_HMAC_SECRET';
        $token = $this->apiToken !== null && $this->apiToken !== '' ? $this->apiToken : 'TU_TOKEN_API';

        $workflow = [
            'name' => 'NeuroBiz CRM',
            'nodes' => [
                [
                    'parameters' => [
                        'content' => "## Qué hacer ahora\n1. Enciende este flujo (interruptor ON).\n2. Abre el cuadro Webhook y copia la URL de Production (no Test).\n3. Pégala en el CRM, marca Encender y pulsa Guardar.\n4. Si ves TU_TOKEN_API, genera la contraseña en el CRM y pégala aquí.\n5. El cuadro Desactivar bot apaga el bot de ese chat. Conéctalo cuando el flujo lo necesite.",
                        'height' => 300,
                        'width' => 340,
                        'color' => 6,
                    ],
                    'id' => 'nb-note',
                    'name' => 'Notas',
                    'type' => 'n8n-nodes-base.stickyNote',
                    'typeVersion' => 1,
                    'position' => [-280, 120],
                ],
                [
                    'parameters' => [
                        'httpMethod' => 'POST',
                        'path' => 'crm-neurobiz',
                        'responseMode' => 'onReceived',
                        'options' => [],
                    ],
                    'id' => 'nb-webhook',
                    'name' => 'Webhook',
                    'type' => 'n8n-nodes-base.webhook',
                    'typeVersion' => 2,
                    'position' => [180, 280],
                    'webhookId' => '7c2f1a90-4b6e-4d3a-9f11-0e8c6a5b4d21',
                ],
                [
                    'parameters' => [
                        'conditions' => [
                            'options' => [
                                'caseSensitive' => true,
                                'leftValue' => '',
                                'typeValidation' => 'strict',
                                'version' => 2,
                            ],
                            'conditions' => [[
                                'id' => 'nb-if-wa',
                                'leftValue' => '={{ $json.type }}',
                                'rightValue' => 'whatsapp.message.received',
                                'operator' => [
                                    'type' => 'string',
                                    'operation' => 'equals',
                                    'name' => 'filter.operator.equals',
                                ],
                            ]],
                            'combinator' => 'and',
                        ],
                        'options' => [],
                    ],
                    'id' => 'nb-if',
                    'name' => 'Es WhatsApp',
                    'type' => 'n8n-nodes-base.if',
                    'typeVersion' => 2.2,
                    'position' => [460, 280],
                ],
                [
                    'parameters' => [
                        'method' => 'POST',
                        'url' => $whatsappReplyUrl,
                        'sendHeaders' => true,
                        'headerParameters' => [
                            'parameters' => [
                                ['name' => 'X-CRM-Token', 'value' => $hmac],
                            ],
                        ],
                        'sendBody' => true,
                        'specifyBody' => 'json',
                        'jsonBody' => '={{ JSON.stringify({ conversation_id: $json.data.conversation_id, text: \'Hola, te escribimos desde NeuroBiz\' }) }}',
                        'options' => [],
                    ],
                    'id' => 'nb-reply',
                    'name' => 'Responder WhatsApp',
                    'type' => 'n8n-nodes-base.httpRequest',
                    'typeVersion' => 4.2,
                    'position' => [760, 160],
                ],
                [
                    'parameters' => [],
                    'id' => 'nb-other',
                    'name' => 'Otros eventos',
                    'type' => 'n8n-nodes-base.noOp',
                    'typeVersion' => 1,
                    'position' => [760, 400],
                ],
                [
                    'parameters' => [
                        'url' => $apiBase.'/products',
                        'sendHeaders' => true,
                        'headerParameters' => [
                            'parameters' => [
                                ['name' => 'Authorization', 'value' => 'Bearer '.$token],
                            ],
                        ],
                        'options' => [],
                    ],
                    'id' => 'nb-products',
                    'name' => 'Listar productos',
                    'type' => 'n8n-nodes-base.httpRequest',
                    'typeVersion' => 4.2,
                    'position' => [760, 560],
                ],
                [
                    'parameters' => [
                        'method' => 'POST',
                        'url' => $apiBase.'/whatsapp/bot/deactivate',
                        'sendHeaders' => true,
                        'headerParameters' => [
                            'parameters' => [
                                ['name' => 'Authorization', 'value' => 'Bearer '.$token],
                            ],
                        ],
                        'sendBody' => true,
                        'specifyBody' => 'json',
                        'jsonBody' => '={{ JSON.stringify({ conversation_id: $json.data.conversation_id }) }}',
                        'options' => [],
                    ],
                    'id' => 'nb-deactivate-bot',
                    'name' => 'Desactivar bot',
                    'type' => 'n8n-nodes-base.httpRequest',
                    'typeVersion' => 4.2,
                    'position' => [1040, 160],
                ],
            ],
            'connections' => [
                'Webhook' => [
                    'main' => [[
                        ['node' => 'Es WhatsApp', 'type' => 'main', 'index' => 0],
                    ]],
                ],
                'Es WhatsApp' => [
                    'main' => [
                        [['node' => 'Responder WhatsApp', 'type' => 'main', 'index' => 0]],
                        [['node' => 'Otros eventos', 'type' => 'main', 'index' => 0]],
                    ],
                ],
            ],
            'pinData' => [],
            'active' => false,
            'settings' => [
                'executionOrder' => 'v1',
            ],
        ];

        return json_encode($workflow, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
    }
}

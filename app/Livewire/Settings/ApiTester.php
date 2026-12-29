<?php

namespace App\Livewire\Settings;

use App\Support\AgendaLabels;
use Illuminate\Http\Request;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Probar APIs')]
class ApiTester extends Component
{
    public bool $embedded = false;

    public string $endpoint = 'events.index';

    public string $resourceId = '';

    public string $from = '';

    public string $to = '';

    public string $calendarId = '';

    public string $status = '';

    public string $productQuery = '';

    public string $productType = '';

    public string $calendarName = '';

    public string $calendarDescription = '';

    public string $calendarTimezone = 'America/Guayaquil';

    public string $calendarColor = '#7c3aed';

    public string $requestBody = '';

    public ?string $apiToken = null;

    public ?int $responseStatus = null;

    public string $responseBody = '';

    public ?string $error = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $this->requestBody = $this->sampleContactJson();
    }

    public function generateApiToken(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        auth()->user()->tokens()->where('name', 'api-tester')->delete();
        $this->apiToken = auth()->user()->createToken('api-tester')->plainTextToken;
        session()->flash('status', 'Token generado. Cópialo ahora; no se volverá a mostrar.');
    }

    public function run(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->error = null;
        $this->responseStatus = null;
        $this->responseBody = '';

        if (! filled($this->apiToken)) {
            $this->error = 'Genera un token API antes de ejecutar la prueba.';

            return;
        }

        try {
            [$method, $path, $query] = $this->resolveRequest();
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        try {
            $request = Request::create($path, $method, $query);
            $request->headers->set('Accept', 'application/json');
            $request->headers->set('Authorization', 'Bearer '.$this->apiToken);

            $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
            $kernelResponse = $kernel->handle($request);
            $kernel->terminate($request, $kernelResponse);
            $this->responseStatus = $kernelResponse->getStatusCode();
            $content = $kernelResponse->getContent() ?: '';
            $decoded = json_decode($content, true);
            $this->responseBody = $decoded !== null
                ? (json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: $content)
                : $content;
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    /**
     * @return array{0:string,1:string,2:array<string,mixed>}
     */
    private function resolveRequest(): array
    {
        $agendaQuery = array_filter([
            'from' => $this->from ?: null,
            'to' => $this->to ?: null,
            'calendar_id' => $this->calendarId ?: null,
            'status' => $this->status ?: null,
        ]);

        return match ($this->endpoint) {
            'events.show' => ['GET', '/api/v1/events/'.$this->requiredId(), []],
            'agendas.index' => ['GET', '/api/v1/agendas', $agendaQuery],
            'calendars.index' => ['GET', '/api/v1/calendars', []],
            'calendars.show' => ['GET', '/api/v1/calendars/'.$this->requiredId(), []],
            'calendars.store' => ['POST', '/api/v1/calendars', $this->calendarPayload()],
            'products.index' => ['GET', '/api/v1/products', array_filter([
                'q' => $this->productQuery ?: null,
                'type' => $this->productType ?: null,
            ])],
            'products.show' => ['GET', '/api/v1/products/'.$this->requiredId(), []],
            'people.show' => ['GET', '/api/v1/people/'.$this->requiredId(), []],
            'people.store' => ['POST', '/api/v1/people', $this->jsonBody()],
            'people.update' => ['PATCH', '/api/v1/people/'.$this->requiredId(), $this->jsonBody()],
            'whatsapp.bot.deactivate' => ['POST', '/api/v1/whatsapp/bot/deactivate', ['conversation_id' => (int) $this->requiredId()]],
            default => ['GET', '/api/v1/events', $agendaQuery],
        };
    }

    /**
     * @return array<string, string>
     */
    private function calendarPayload(): array
    {
        $name = trim($this->calendarName);
        if ($name === '') {
            throw new \InvalidArgumentException('Indica el nombre del calendario.');
        }

        return array_filter([
            'name' => $name,
            'description' => trim($this->calendarDescription) ?: null,
            'timezone' => $this->calendarTimezone ?: null,
            'color' => $this->calendarColor ?: null,
        ]);
    }

    /**
     * @return array<mixed>
     */
    private function jsonBody(): array
    {
        $raw = trim($this->requestBody);
        if ($raw === '') {
            throw new \InvalidArgumentException('Escribe el JSON del contacto.');
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('El JSON del contacto no es válido.');
        }

        return $decoded;
    }

    private function sampleContactJson(): string
    {
        $sample = [[
            'body' => [
                'event' => 'message_created',
                'account' => ['id' => 184647, 'name' => 'NeuroBiz'],
                'sender' => [
                    'id' => 1134883351,
                    'name' => 'Cristhian 🌪️',
                    'phone_number' => '+593995737927',
                    'email' => '1600@gmail.com',
                    'contact_type' => 'lead',
                    'type' => 'contact',
                    'additional_attributes' => [
                        'city' => '',
                        'country' => 'Ecuador',
                    ],
                ],
                'conversation' => [
                    'id' => 291,
                    'channel' => 'Channel::Whatsapp',
                    'status' => 'open',
                    'labels' => ['bot_activado'],
                    'custom_attributes' => ['estado_de_conversacion' => 'BotActivado'],
                    'contact_inbox' => ['source_id' => '593995737927'],
                    'meta' => [
                        'sender' => [
                            'id' => 1134883351,
                            'name' => 'Cristhian 🌪️',
                            'phone_number' => '+593995737927',
                            'type' => 'contact',
                        ],
                        'assignee' => ['id' => 269650, 'name' => 'Admin', 'type' => 'user'],
                    ],
                ],
                'inbox' => ['id' => 144739, 'name' => 'Neurito WhatsApp'],
            ],
        ]];

        return json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '';
    }

    private function requiredId(): string
    {
        $id = trim($this->resourceId);
        if ($id === '') {
            throw new \InvalidArgumentException('Indica el ID del recurso.');
        }

        return $id;
    }

    public function render()
    {
        return view('livewire.settings.api-tester', [
            'endpoints' => [
                'whatsapp.bot.deactivate' => 'Desactivar bot de un chat · POST /api/v1/whatsapp/bot/deactivate',
                'people.store' => 'Crear o actualizar contacto · POST /api/v1/people',
                'people.update' => 'Editar contacto · PATCH /api/v1/people/{id}',
                'people.show' => 'Ver contacto · GET /api/v1/people/{id}',
                'calendars.store' => 'Crear calendario · POST /api/v1/calendars',
                'calendars.show' => 'Ver calendario · GET /api/v1/calendars/{id}',
                'calendars.index' => 'Ver calendarios · GET /api/v1/calendars',
                'products.index' => 'Ver productos · GET /api/v1/products',
                'products.show' => 'Ver producto · GET /api/v1/products/{id}',
                'agendas.index' => 'Ver agendas · GET /api/v1/agendas',
                'events.index' => 'Ver eventos · GET /api/v1/events',
                'events.show' => 'Ver evento · GET /api/v1/events/{id}',
            ],
            'timezones' => AgendaLabels::timezones(),
            'colors' => AgendaLabels::colors(),
            'apiBase' => url('/api/v1'),
        ]);
    }
}

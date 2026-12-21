<?php

namespace App\Support;

/**
 * Fuente única del menú de la aplicación.
 * La usan el menú lateral (escritorio) y la barra inferior + hojas (móvil).
 */
class Navigation
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(bool $isAdmin): array
    {
        $r = fn (string ...$patterns): bool => request()->routeIs(...$patterns);

        $settingsChildren = [
            [
                'label' => 'Notificaciones',
                'route' => 'settings.notifications',
                'active' => $r('settings.notifications'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 1 1-6 0v-1m6 0H9"/>',
            ],
        ];

        if ($isAdmin) {
            $settingsChildren[] = [
                'label' => 'Usuarios',
                'route' => 'settings.users',
                'active' => $r('settings.users'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1m14.5-7a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z"/>',
            ];
            $settingsChildren[] = [
                'label' => 'Calendarios',
                'route' => 'settings.calendars',
                'active' => $r('settings.calendars'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4.5 9h15M6 5h12a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z"/>',
            ];
            $settingsChildren[] = [
                'label' => 'Cuentas de WhatsApp',
                'route' => 'settings.whatsapp',
                'active' => $r('settings.whatsapp'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.7-5.2A8.5 8.5 0 1 1 21 12Z"/>',
            ];
            $settingsChildren[] = [
                'label' => 'Integraciones',
                'route' => 'settings.integrations',
                'active' => $r('settings.integrations'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8 8h3V5a2 2 0 1 1 4 0v3h3a2 2 0 1 1 0 4h-3v3a2 2 0 1 1-4 0v-3H8a2 2 0 1 1 0-4Z"/>',
            ];
            $settingsChildren[] = [
                'label' => 'Probar APIs',
                'route' => 'settings.api-tester',
                'active' => $r('settings.api-tester'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h10M4 17h7"/><path stroke-linecap="round" stroke-linejoin="round" d="m15 14 5 3-5 3v-6Z"/>',
            ];
        }

        return [
            [
                'key' => 'dashboard',
                'label' => 'Inicio',
                'route' => 'dashboard',
                'active' => $r('dashboard'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z"/>',
            ],
            [
                'key' => 'agenda',
                'label' => 'Agenda',
                'active' => $r('agenda.*'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8 3v3m8-3v3M4.5 9h15M6 5.5h12A1.5 1.5 0 0 1 19.5 7v12A1.5 1.5 0 0 1 18 20.5H6A1.5 1.5 0 0 1 4.5 19V7A1.5 1.5 0 0 1 6 5.5Z"/>',
                'children' => [
                    [
                        'label' => 'Tablero',
                        'route' => 'agenda.board',
                        'active' => $r('agenda.board'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h10M4 18h7"/>',
                    ],
                    [
                        'label' => 'Eventos',
                        'route' => 'agenda.events',
                        'active' => $r('agenda.events'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4.5 9h15M6 5h12a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z"/><path stroke-linecap="round" d="M8 13h3M8 17h8"/>',
                    ],
                    [
                        'label' => 'Enlaces',
                        'route' => 'agenda.links',
                        'active' => $r('agenda.links'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10 13a5 5 0 0 0 7.07 0l1.41-1.41a5 5 0 0 0-7.07-7.07L10 5.93M14 11a5 5 0 0 0-7.07 0L5.52 12.4a5 5 0 0 0 7.07 7.07L14 18.07"/>',
                    ],
                ],
            ],
            [
                'key' => 'sinergia',
                'label' => 'Sinergia',
                'active' => $r('sinergia.*'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1.2a3.3 3.3 0 0 0-3.3-3.3H7.3A3.3 3.3 0 0 0 4 17.8V19"/><circle cx="10" cy="8" r="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M20 19v-1.1a2.7 2.7 0 0 0-2-2.6"/><path stroke-linecap="round" stroke-linejoin="round" d="M15.5 5.2a3 3 0 0 1 0 5.6"/>',
                'children' => [
                    [
                        'label' => 'Tareas',
                        'route' => 'sinergia.tasks',
                        'active' => $r('sinergia.tasks', 'sinergia.tasks.show', 'sinergia.projects.show'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 6h11M9 12h11M9 18h11M5 6h.01M5 12h.01M5 18h.01"/>',
                    ],
                    [
                        'label' => 'Hey!',
                        'route' => 'sinergia.hey',
                        'active' => $r('sinergia.hey*'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6.5h16v9H8l-4 3.5V6.5Z"/>',
                    ],
                ],
            ],
            [
                'key' => 'crm',
                'label' => 'CRM',
                'active' => $r('deals.*', 'contactos.*', 'people.*', 'organizations.*', 'whatsapp.*'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.5 19.5V9.75A1.75 1.75 0 0 1 5.25 8h3.5v11.5m0 0h6.5m-6.5 0V5.25A1.75 1.75 0 0 1 10.5 3.5h3A1.75 1.75 0 0 1 15.25 5.25V19.5m0 0h3.25A1.75 1.75 0 0 0 20.25 17.75V12A1.75 1.75 0 0 0 18.5 10.25H15.25"/>',
                'children' => [
                    [
                        'label' => 'Pipeline',
                        'route' => 'deals.index',
                        'active' => $r('deals.*'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5h4.5V18H4V5.5Zm7.75 4H16.5V18h-4.75V9.5Zm7.75-3H22V18h-2.5V6.5Z"/>',
                    ],
                    [
                        'label' => 'Contactos',
                        'route' => 'contactos.index',
                        'active' => $r('contactos.*', 'people.*'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1m14.5-7a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z"/>',
                    ],
                    [
                        'label' => 'WhatsApp',
                        'route' => 'whatsapp.inbox',
                        'active' => $r('whatsapp.*'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M5 6.5h14v8H8.5L5 18V6.5Z"/>',
                    ],
                    [
                        'label' => 'Empresas',
                        'route' => 'organizations.index',
                        'active' => $r('organizations.*'),
                        'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 20.5V5.75A1.75 1.75 0 0 1 5.75 4h7.5A1.75 1.75 0 0 1 15 5.75V20.5m0-11h3.25A1.75 1.75 0 0 1 20 11.25v9.25M7 8h3M7 12h3M7 16h3"/>',
                    ],
                ],
            ],
            [
                'key' => 'products',
                'label' => 'Productos',
                'route' => 'products.index',
                'active' => $r('products.*'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5 12 3 4 7.5v9L12 21l8-4.5v-9Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 12 4 7.5M12 12l8-4.5M12 12v9"/>',
            ],
            [
                'key' => 'neuropass',
                'label' => 'NeuroPass',
                'route' => 'neuropass.index',
                'active' => $r('neuropass.*'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8 11V8a4 4 0 1 1 8 0v3M7 11h10v9H7v-9Zm5 4.5v2"/>',
            ],
            [
                'key' => 'settings',
                'label' => 'Configuración',
                'active' => $r('settings.*'),
                'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.3 3.5h3.4l.4 2.1a6.9 6.9 0 0 1 1.7 1l2-.9 1.7 2.9-1.6 1.4c.1.4.2.8.2 1.2s-.1.8-.2 1.2l1.6 1.4-1.7 2.9-2-.9a6.9 6.9 0 0 1-1.7 1l-.4 2.1h-3.4l-.4-2.1a6.9 6.9 0 0 1-1.7-1l-2 .9-1.7-2.9 1.6-1.4A6.5 6.5 0 0 1 5.5 12c0-.4.1-.8.2-1.2L4.1 9.4 5.8 6.5l2 .9a6.9 6.9 0 0 1 1.7-1l.4-2.1ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>',
                'children' => $settingsChildren,
            ],
        ];
    }

    /**
     * Rutas donde la barra inferior móvil se oculta para dar todo el alto (chat).
     */
    public static function hidesBottomNav(): bool
    {
        return request()->routeIs('sinergia.hey.show', 'whatsapp.inbox');
    }
}

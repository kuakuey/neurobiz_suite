<?php

namespace App\Support;

class NeuroPassCatalog
{
    /**
     * @return array<string, array{label: string, category: string, url: string, bg: string, fg: string, mark: string}>
     */
    public static function tools(): array
    {
        return [
            'meta' => ['label' => 'Meta', 'category' => 'Redes Sociales', 'url' => 'https://business.facebook.com', 'bg' => 'bg-sky-700', 'fg' => 'text-white', 'mark' => '∞'],
            'chatgpt' => ['label' => 'ChatGPT', 'category' => 'IA', 'url' => 'https://chatgpt.com', 'bg' => 'bg-emerald-700', 'fg' => 'text-white', 'mark' => '✦'],
            'google-workspace' => ['label' => 'Google Workspace', 'category' => 'Productividad', 'url' => 'https://workspace.google.com', 'bg' => 'bg-white', 'fg' => 'text-slate-700', 'mark' => 'G'],
            'youtube' => ['label' => 'YouTube', 'category' => 'Contenido', 'url' => 'https://studio.youtube.com', 'bg' => 'bg-rose-600', 'fg' => 'text-white', 'mark' => '▶'],
            'canva' => ['label' => 'Canva', 'category' => 'Diseño', 'url' => 'https://www.canva.com', 'bg' => 'bg-cyan-600', 'fg' => 'text-white', 'mark' => 'C'],
            'microsoft-365' => ['label' => 'Microsoft 365', 'category' => 'Ofimática', 'url' => 'https://www.office.com', 'bg' => 'bg-orange-500', 'fg' => 'text-white', 'mark' => '⊞'],
            'trello' => ['label' => 'Trello', 'category' => 'Gestión de Proyectos', 'url' => 'https://trello.com', 'bg' => 'bg-blue-600', 'fg' => 'text-white', 'mark' => 'T'],
            'notion' => ['label' => 'Notion', 'category' => 'Organización', 'url' => 'https://www.notion.so', 'bg' => 'bg-slate-900', 'fg' => 'text-white', 'mark' => 'N'],
            'zoom' => ['label' => 'Zoom', 'category' => 'Reuniones', 'url' => 'https://zoom.us', 'bg' => 'bg-sky-500', 'fg' => 'text-white', 'mark' => 'Z'],
            'other' => ['label' => 'Otra', 'category' => '', 'url' => '', 'bg' => 'bg-violet-600', 'fg' => 'text-white', 'mark' => '?'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function categories(): array
    {
        return collect(self::tools())
            ->pluck('category')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{label: string, category: string, url: string, bg: string, fg: string, mark: string, slug: string}
     */
    public static function resolve(?string $slug, string $name = ''): array
    {
        $tools = self::tools();
        if ($slug && isset($tools[$slug]) && $slug !== 'other') {
            return $tools[$slug] + ['slug' => $slug];
        }

        foreach ($tools as $key => $tool) {
            if ($key !== 'other' && mb_strtolower($tool['label']) === mb_strtolower($name)) {
                return $tool + ['slug' => $key];
            }
        }

        return $tools['other'] + [
            'slug' => 'other',
            'label' => $name !== '' ? $name : 'Otra',
            'mark' => $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : '?',
        ];
    }
}

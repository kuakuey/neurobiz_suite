<?php

namespace App\Support;

class AppVersion
{
    public static function current(): string
    {
        $path = base_path('version-control');
        if (! is_file($path)) {
            return '0.0.0';
        }

        $line = trim(strtok((string) file_get_contents($path), "\n"));

        return preg_match('/^\d+\.\d+\.\d+$/', $line) ? $line : '0.0.0';
    }
}

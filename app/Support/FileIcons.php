<?php

namespace App\Support;

/**
 * File and folder icons of x-ui.files, as FileIcon of the web library (material-icon-theme 5.39.0, as gitbase): the
 * file name first, then the longest extension, then the default file; a folder by its name, open or closed. Only a
 * subset of the theme's icons is in public/vendor/material-icon-theme (with its table in table.json); a name without an
 * icon there gets the default one. To add icons, copy them and their table entries from the same theme version.
 */
final class FileIcons
{
    private static ?array $table = null;

    public static function url(string $name, bool $dir = false, bool $open = false): string
    {
        $table = self::$table ??= json_decode((string) file_get_contents(public_path('vendor/material-icon-theme/table.json')), true) ?: [];
        $lower = strtolower($name);
        if ($dir) {
            $named = $table['folderNames'][$lower] ?? null;
            $id = $named ? ($open ? $named.'-open' : $named) : ($open ? $table['folderOpen'] : $table['folder']);

            return self::asset($id);
        }
        $id = $table['fileNames'][$lower] ?? null;
        if ($id === null) {
            $parts = explode('.', $lower);
            // Longest match first: "d.ts" before "ts".
            for ($i = 1; $i < count($parts) && $id === null; $i++) {
                $id = $table['fileExtensions'][implode('.', array_slice($parts, $i))] ?? null;
            }
            if ($id === null && count($parts) > 1) {
                $last = end($parts);
                $id = $table['overrides'][$last] ?? $table['languageIds'][$last] ?? null;
            }
        }

        return self::asset($id ?? $table['file']);
    }

    private static function asset(string $id): string
    {
        return asset('vendor/material-icon-theme/'.$id.'.svg');
    }
}

<?php

namespace App\Support;

/**
 * Mirrors executor/internal/deploy WorkDir() so dashboard checks match deploy runtime.
 */
final class DeployPathResolver
{
    public static function workDir(string $deployPath, string $projectName): string
    {
        $name = trim($projectName);
        if ($name === '') {
            return $deployPath;
        }

        $slug = self::slugify($name);
        if ($slug === '') {
            return $deployPath;
        }

        $trimmed = rtrim($deployPath, '/');
        if (str_ends_with($trimmed, '/'.$slug)) {
            return $deployPath;
        }

        return $trimmed.'/'.$slug;
    }

    private static function slugify(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';

        return trim($s, '-');
    }
}

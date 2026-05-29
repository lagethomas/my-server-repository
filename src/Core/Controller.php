<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected Request $request;

    public function __construct()
    {
        $this->request = new Request();
    }

    public static function asset(string $path): string
    {
        $cleanPath = '/' . ltrim($path, '/');
        $version = defined('ASSET_VERSION')
            ? (string)\ASSET_VERSION
            : (defined('SYSTEM_VERSION') ? (string)\SYSTEM_VERSION : '1.0.0');
        return (defined('SITE_URL') ? (string)\SITE_URL : '') . $cleanPath . '?v=' . urlencode($version);
    }

    public static function bundleCSS(array $files): string
    {
        $normalized = [];
        foreach ($files as $file) {
            if (!is_string($file) || trim($file) === '') {
                continue;
            }
            $normalized[] = '/' . ltrim(trim($file), '/');
        }

        $assetVersion = defined('ASSET_VERSION')
            ? (string)\ASSET_VERSION
            : (defined('SYSTEM_VERSION') ? (string)\SYSTEM_VERSION : '1.0.0');
        $signature = sha1(implode('|', $normalized) . '|' . $assetVersion);
        $bundleDir = \APP_ROOT . '/public/assets/cache';
        $bundleFile = $bundleDir . '/bundle-' . $signature . '.css';

        if (!is_dir($bundleDir)) {
            mkdir($bundleDir, 0755, true);
        }

        if (!is_file($bundleFile)) {
            $buffer = [];
            foreach ($normalized as $relPath) {
                $abs = \APP_ROOT . $relPath;
                if (!is_file($abs)) {
                    continue;
                }
                $buffer[] = '/* ' . $relPath . ' */';
                $buffer[] = (string)file_get_contents($abs);
            }
            file_put_contents($bundleFile, implode(PHP_EOL, $buffer));
        }

        return self::asset('public/assets/cache/' . basename($bundleFile));
    }
}

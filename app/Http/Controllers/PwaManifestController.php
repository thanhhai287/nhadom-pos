<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PwaManifestController extends Controller
{
    public const DEFAULT_APP_NAME = 'Nha Dom POS';
    public const THEME_COLOR = '#0e873f';

    public function show(): JsonResponse
    {
        $appName = $this->resolveAppName();
        $shortName = mb_strlen($appName) <= 20
            ? $appName
            : trim(mb_substr($appName, 0, 20));

        $manifest = [
            'id' => '/app/pos',
            'name' => $appName,
            'short_name' => $shortName !== '' ? $shortName : self::DEFAULT_APP_NAME,
            'description' => 'Phần mềm quản lý bán hàng tại quầy hỗ trợ ngoại tuyến',
            'lang' => 'vi',
            'dir' => 'ltr',
            'start_url' => '/app/pos',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'theme_color' => self::THEME_COLOR,
            'background_color' => '#ffffff',
            'icons' => [
                [
                    'src' => '/images/pwa/icon-192x192.png',
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/images/pwa/icon-512x512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/images/pwa/icon-maskable-512x512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
            ],
        ];

        return response()->json(
            $manifest,
            200,
            [
                'Content-Type' => 'application/manifest+json; charset=UTF-8',
                'Cache-Control' => 'public, max-age=300',
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function resolveAppName(): string
    {
        try {
            if (!Schema::hasTable('settings')) {
                return self::DEFAULT_APP_NAME;
            }

            $setting = settings();
            $configuredName = trim((string) ($setting->company_name ?? ''));
            if ($configuredName === '' || strcasecmp($configuredName, 'Triangle POS') === 0) {
                return self::DEFAULT_APP_NAME;
            }

            return $configuredName;
        } catch (Throwable) {
            return self::DEFAULT_APP_NAME;
        }
    }
}

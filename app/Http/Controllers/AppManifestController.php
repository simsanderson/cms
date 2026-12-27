<?php

namespace App\Http\Controllers;

use App\Services\AppIcon;
use App\Services\Theme;

/** The public site and the admin install as two separate apps. */
class AppManifestController extends Controller
{
    public function site()
    {
        return $this->manifest(config('app.name'), url('/'));
    }

    public function admin()
    {
        return $this->manifest(__(':site Admin', ['site' => config('app.name')]), url('/admin'));
    }

    private function manifest(string $name, string $start)
    {
        $icon = fn (int $size, string $purpose, string $file) => [
            'src' => AppIcon::url($file), 'sizes' => "{$size}x$size", 'type' => 'image/png', 'purpose' => $purpose,
        ];

        return response()->json([
            'id' => $start,
            'name' => $name,
            'short_name' => $name,
            'start_url' => $start,
            'scope' => $start,
            'display' => 'standalone',
            'theme_color' => Theme::color('accent'),
            'background_color' => Theme::color('background'),
            'icons' => [$icon(192, 'any', 'icon-192.png'), $icon(512, 'any', 'icon-512.png'), $icon(512, 'maskable', 'maskable-512.png')],
        ], headers: ['Content-Type' => 'application/manifest+json']);
    }
}

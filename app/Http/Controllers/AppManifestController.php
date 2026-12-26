<?php

namespace App\Http\Controllers;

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
        $icon = fn (int $size, string $purpose) => [
            'src' => asset("app-icons/icon-$size.png"), 'sizes' => "{$size}x$size", 'type' => 'image/png', 'purpose' => $purpose,
        ];

        return response()->json([
            'id' => $start,
            'name' => $name,
            'short_name' => $name,
            'start_url' => $start,
            'scope' => $start,
            'display' => 'standalone',
            'theme_color' => '#b45309',
            'background_color' => '#ffffff',
            'icons' => [$icon(192, 'any'), $icon(512, 'any'), $icon(512, 'maskable')],
        ], headers: ['Content-Type' => 'application/manifest+json']);
    }
}

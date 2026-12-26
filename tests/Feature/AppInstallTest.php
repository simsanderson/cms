<?php

use App\Models\Page;

test('the public site and the admin each offer themselves as an app', function () {
    Page::create(['title' => 'Hi', 'slug' => 'hi', 'published' => true]);

    $this->get('/hi')->assertSee(url('app-manifest'), false)->assertSee('sw.js?v=', false);
    $this->get('/admin/login')->assertSee(url('admin-manifest'), false);

    foreach (['app-manifest' => url('/'), 'admin-manifest' => url('/admin')] as $path => $start) {
        $manifest = $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();

        expect($manifest['start_url'])->toBe($start);

        foreach ($manifest['icons'] as $icon) {
            expect(getimagesize(public_path('app-icons/'.basename($icon['src'])))[0].'x')->toStartWith(explode('x', $icon['sizes'])[0].'x');
        }
    }

    $this->get('/offline')->assertOk()->assertSee('You are offline');
    expect(public_path('sw.js'))->toBeFile();
});

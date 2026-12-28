<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Certificates;

/** A certificate at its own address, so whoever is shown it can see that it is real. */
class CertificateController extends Controller
{
    public function show(string $code)
    {
        $certificate = Certificate::where('code', strtoupper($code))->firstOrFail();

        return response()->view('certificate', ['certificate' => $certificate, 'words' => Certificates::wording()])
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Certificates;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;

/** A certificate at its own address, so whoever is shown it can see that it is real. */
class CertificateController extends Controller
{
    public function show(Request $request, string $code)
    {
        $certificate = Certificate::where('code', strtoupper($code))->firstOrFail();

        $data = ['certificate' => $certificate, 'words' => Certificates::wording()];
        $as = $request->query('as');

        // A wallet card for one that still stands: for a card printer, or on a letter page to cut out.
        $view = ! $certificate->withdrawn_at && in_array($as, ['card', 'sheet'], true)
            ? response()->view('certificate-card', $data + ['sheet' => $as === 'sheet', 'code' => $this->scan($certificate->url())])
            : response()->view('certificate', $data);

        return $view->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    /** A square to point a phone at, which opens the page that shows the certificate is real. */
    private function scan(string $address): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(120, 0), new SvgImageBackEnd)))->writeString($address);

        return substr($svg, (int) strpos($svg, '<svg'));
    }
}

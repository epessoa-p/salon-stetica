<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalog;
use App\Services\QrService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * Catálogo público de un salón: página, PDF y QR. No requiere sesión.
 * Si el catálogo no está publicado (o la empresa no tiene acceso) responde 404.
 */
class PublicCatalogController extends Controller
{
    public function __construct(protected PublicCatalog $catalog)
    {
    }

    public function show(string $slug)
    {
        $company = $this->catalog->findCompany($slug) ?? abort(404);

        return view('public.catalog', $this->catalog->build($company));
    }

    public function pdf(string $slug)
    {
        $company = $this->catalog->findCompany($slug) ?? abort(404);
        $data = $this->catalog->forPdf($this->catalog->build($company));
        $data['qr'] = app(QrService::class)->dataUri($data['url'], 480);
        $data['generated'] = now();

        @set_time_limit(120);

        return Pdf::loadView('public.catalog_pdf', $data)
            ->setPaper('a4')
            ->setOption([
                'isRemoteEnabled' => false,
                'chroot'          => [storage_path('app/public'), public_path()],
                'defaultFont'     => 'DejaVu Sans',
                'dpi'             => 110,
            ])
            ->download('catalogo-' . $slug . '.pdf');
    }

    public function qr(Request $request, string $slug)
    {
        $company = $this->catalog->findCompany($slug) ?? abort(404);
        $size = (int) $request->query('size', 400);
        $png = app(QrService::class)->png(route('public-catalog.show', $slug), $size);

        $headers = ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600'];
        if ($request->boolean('download')) {
            $headers['Content-Disposition'] = 'attachment; filename="qr-catalogo-' . $slug . '.png"';
        }

        return response($png, 200, $headers);
    }
}

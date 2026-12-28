<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Glamora como app instalable (PWA): manifest, service worker y botón de instalar. */
class PwaTest extends TestCase
{
    public function test_login_enlaza_el_manifest_y_muestra_el_boton_de_instalar(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('apple-touch-icon', false)
            ->assertSee('js/pwa.js', false)
            ->assertSee('data-pwa-install', false);
    }

    public function test_el_manifest_es_valido_y_sus_iconos_existen(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertIsArray($manifest, 'manifest.webmanifest no es JSON válido');
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#A85585', $manifest['theme_color']);
        $this->assertStringStartsWith('/', $manifest['start_url']);

        $sizes = [];
        foreach ($manifest['icons'] as $icon) {
            $path = public_path(ltrim($icon['src'], '/'));
            $this->assertFileExists($path);
            [$w, $h] = getimagesize($path);
            $this->assertSame($icon['sizes'], "{$w}x{$h}", $icon['src']);
            $sizes[$icon['purpose']][] = $icon['sizes'];
        }
        // Lo mínimo que pide Chrome para ofrecer la instalación, más el maskable de Android.
        $this->assertContains('192x192', $sizes['any']);
        $this->assertContains('512x512', $sizes['any']);
        $this->assertContains('512x512', $sizes['maskable']);
    }

    public function test_service_worker_y_pagina_sin_conexion(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString('/offline.html', $sw);
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('js/pwa.js'));
        $this->assertFileExists(public_path('images/brand/pwa/apple-touch-icon-180.png'));

        // Todo lo que precarga el service worker debe existir, o la instalación del SW falla.
        preg_match('/PRECACHE = \[(.*?)\]/s', $sw, $m);
        preg_match_all("/'([^']+)'/", $m[1], $files);
        foreach ($files[1] as $file) {
            $this->assertFileExists(public_path(ltrim($file, '/')), $file);
        }
    }

    public function test_el_sistema_interno_incluye_la_pwa(): void
    {
        // layouts.base lo usan todas las pantallas internas (layouts.app lo extiende).
        $this->assertStringContainsString("@include('layouts.partials.pwa')", file_get_contents(resource_path('views/layouts/base.blade.php')));
        $this->assertStringContainsString('data-pwa-install', file_get_contents(resource_path('views/layouts/app.blade.php')));
    }
}

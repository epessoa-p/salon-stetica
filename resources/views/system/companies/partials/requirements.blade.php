{{--
    «Copiar requisitos»: el mensaje con los datos que hay que pedirle al cliente
    para crear su empresa (los mismos campos del formulario de Nueva Empresa),
    listo para pegar en WhatsApp o en un correo.
--}}
@php
    $reqPlans = \App\Models\Plan::where('active', true)->orderBy('sort_order')->orderBy('price')->pluck('name')->all();
    // Monedas del catálogo (Plataforma › Monedas), para que el cliente elija.
    $reqCurrencies = array_map(fn ($info) => $info[0], \App\Models\CompanySetting::allCurrencies());
    $reqText = implode("\n", array_filter([
        'Hola, para crear tu salón en Glamora necesito estos datos:',
        '',
        '*Datos del salón*',
        '1. Nombre del salón (como aparecerá en el sistema y en tus comprobantes)',
        '2. NIT / RUC (si tienes)',
        '3. Correo del salón',
        '4. Teléfono o WhatsApp del salón',
        '5. Dirección',
        '6. Una breve descripción del salón (opcional)',
        '7. Logo en imagen JPG o PNG, de hasta 2 MB (opcional)',
        '8. Colores de tu marca (opcional)',
        '',
        '*País y monedas*',
        '9. País',
        '10. Moneda base: la moneda principal del salón, con la que pones tus precios y ves tus reportes (por ejemplo: bolivianos)',
        '11. Otras monedas en las que también cobras, si usas alguna (por ejemplo: dólares, USDT). Si solo cobras en tu moneda base, responde "ninguna".',
        '    Monedas disponibles: ' . implode(', ', $reqCurrencies),
        '',
        '*Sucursal principal*',
        '12. Nombre de la sucursal (si no tienes uno, usamos "Sucursal principal")',
        '13. Dirección de la sucursal, si es distinta a la del salón',
        '',
        '*Administrador (la persona que entrará al sistema)*',
        '14. Nombre completo',
        '15. Correo electrónico (con él inicia sesión; la contraseña te la enviamos nosotros)',
        $reqPlans ? '' : null,
        $reqPlans ? '*Plan*' : null,
        $reqPlans ? '16. Plan que eliges: ' . implode(' / ', $reqPlans) : null,
        '',
        '¡Gracias!',
    ], fn ($line) => $line !== null));
@endphp
<div class="btn-group" role="group">
    <button type="button" class="btn btn-outline-primary" id="copy-requirements" data-text="{{ $reqText }}"
            title="Copia la lista de datos que necesitas del cliente para crear su empresa">
        <i class="bi bi-clipboard-check"></i> <span>Copiar requisitos</span>
    </button>
    <a href="https://wa.me/?text={{ rawurlencode($reqText) }}" target="_blank" rel="noopener" class="btn btn-outline-success" title="Enviar los requisitos por WhatsApp">
        <i class="bi bi-whatsapp"></i>
    </a>
</div>

@push('scripts')
<script>
(function () {
    var btn = document.getElementById('copy-requirements');
    if (!btn) return;
    var label = btn.querySelector('span');
    function done(ok) {
        label.textContent = ok ? '¡Copiado!' : 'No se pudo copiar';
        btn.classList.toggle('btn-success', ok);
        btn.classList.toggle('btn-outline-primary', !ok);
        setTimeout(function () {
            label.textContent = 'Copiar requisitos';
            btn.classList.remove('btn-success');
            btn.classList.add('btn-outline-primary');
        }, 2000);
    }
    btn.addEventListener('click', function () {
        var text = btn.getAttribute('data-text');
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { done(true); }, function () { fallback(text); });
        } else {
            fallback(text);
        }
    });
    // Para navegadores sin acceso al portapapeles (http sin certificado).
    function fallback(text) {
        var t = document.createElement('textarea');
        t.value = text; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.appendChild(t); t.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) {}
        t.remove();
        done(ok);
    }
})();
</script>
@endpush

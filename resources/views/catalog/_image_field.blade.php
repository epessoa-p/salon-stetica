{{--
    Imagen para el catálogo público y la opción «Mostrar en el catálogo».
    Uso: @include('catalog._image_field', ['item' => $modelo|null, 'card' => true|false])
    El <form> debe tener enctype="multipart/form-data".
--}}
@php
    $item = $item ?? null;
    $card = $card ?? true;
    $current = $item?->image_url;
    $showInCatalog = old('show_in_catalog', $item?->show_in_catalog ?? true);
    $uid = 'img' . substr(md5(uniqid('', true)), 0, 6);
@endphp

@if($card)
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <h6 class="fw-bold mb-3"><i class="bi bi-image"></i> Imagen y catálogo en línea</h6>
        <div class="d-flex flex-wrap gap-4 align-items-start">
@endif
            <div class="cat-img-box {{ $card ? '' : 'w-100' }}" id="{{ $uid }}" data-current="{{ $current }}">
                <div class="cat-img-preview {{ $current ? 'has-img' : '' }}">
                    <img src="{{ $current }}" alt="" @if(!$current) hidden @endif>
                    <div class="cat-img-empty" @if($current) hidden @endif>
                        <i class="bi bi-camera"></i>
                        <span>Sin imagen</span>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-2 flex-wrap">
                    <label class="btn btn-sm btn-outline-primary mb-0">
                        <i class="bi bi-upload"></i> <span data-pick-label>{{ $current ? 'Cambiar imagen' : 'Elegir imagen' }}</span>
                        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" hidden data-camera data-camera-button="#{{ $uid }}-cam">
                    </label>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="{{ $uid }}-cam"><i class="bi bi-camera"></i> Tomar foto</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-remove-img @if(!$current) hidden @endif><i class="bi bi-trash"></i> Quitar</button>
                </div>
                <input type="hidden" name="remove_image" value="0">
                <div class="form-text">JPG, PNG o WEBP de hasta 5 MB. Se ve mejor horizontal (4:3).</div>
            </div>
@if($card)
            <div class="flex-grow-1" style="min-width: 220px;">
@else
            <div class="mt-3">
@endif
                <input type="hidden" name="show_in_catalog" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="show_in_catalog" value="1" id="{{ $uid }}-cat" @checked($showInCatalog)>
                    <label class="form-check-label" for="{{ $uid }}-cat">Mostrar en el catálogo en línea</label>
                </div>
                <div class="form-text">
                    Si está activo, se muestra a tus clientes en el catálogo público y en el PDF.
                    @if(Route::has('catalog-settings.index'))
                        Configúralo en <a href="{{ route('catalog-settings.index') }}">Catálogo en línea</a>.
                    @endif
                </div>
            </div>
@if($card)
        </div>
    </div>
</div>
@endif

@once
@push('styles')
<style>
    .cat-img-box { width: 240px; max-width: 100%; }
    .cat-img-preview { aspect-ratio: 4 / 3; border-radius: 12px; overflow: hidden; background: linear-gradient(135deg, #fbeaf2, #f6cfe0); border: 1px dashed #e3b6cb; display: grid; place-items: center; }
    .cat-img-preview.has-img { border-style: solid; border-color: #f0e2e9; background: #fff; }
    .cat-img-preview img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .cat-img-preview img[hidden], .cat-img-empty[hidden] { display: none !important; }
    .cat-img-empty { color: #a85585; text-align: center; font-size: .85rem; }
    .cat-img-empty i { font-size: 1.8rem; display: block; margin-bottom: 2px; }
</style>
@endpush
@push('scripts')
<script>
document.querySelectorAll('.cat-img-box').forEach(function (box) {
    var input = box.querySelector('input[type=file]');
    var img = box.querySelector('img');
    var empty = box.querySelector('.cat-img-empty');
    var preview = box.querySelector('.cat-img-preview');
    var removeBtn = box.querySelector('[data-remove-img]');
    var removeField = box.querySelector('input[name=remove_image]');
    var label = box.querySelector('[data-pick-label]');

    function show(src) {
        img.hidden = !src; empty.hidden = !!src;
        if (src) img.src = src; else img.removeAttribute('src');
        preview.classList.toggle('has-img', !!src);
        removeBtn.hidden = !src;
        label.textContent = src ? 'Cambiar imagen' : 'Elegir imagen';
    }

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) return;
        if (file.size > 5 * 1024 * 1024) {
            alert('La imagen puede pesar hasta 5 MB.');
            input.value = '';
            return;
        }
        removeField.value = '0';
        show(URL.createObjectURL(file));
    });

    removeBtn.addEventListener('click', function () {
        input.value = '';
        removeField.value = box.dataset.current ? '1' : '0';
        show(null);
    });
});
</script>
@endpush
@endonce

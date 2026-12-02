{{-- Miniatura del ítem en los listados. Uso: @include('catalog._thumb', ['item' => $modelo, 'icon' => 'bi-scissors']) --}}
@if($item->image_url)
    <img src="{{ $item->image_url }}" alt="" class="cat-thumb" loading="lazy">
@else
    <span class="cat-thumb cat-thumb-empty"><i class="bi {{ $icon ?? 'bi-image' }}"></i></span>
@endif
@once
@push('styles')
<style>
    .cat-thumb { width: 40px; height: 40px; border-radius: 10px; object-fit: cover; flex-shrink: 0; display: inline-grid; place-items: center; }
    .cat-thumb-empty { background: #fbeaf2; color: #cf7f92; font-size: 1.05rem; }
</style>
@endpush
@endonce

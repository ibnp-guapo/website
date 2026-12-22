{{-- Mapa incorporado gratuito do Google (sem chave de API nem faturamento), no perfil "IBNP Guapó". --}}
@php
    $mapId = $mapId ?? 'ibnp-map';
    $heightClass = $heightClass ?? 'h-72 sm:h-96';
    $title = $title ?? 'Igreja Batista Nacional da Paz de Guapó';
@endphp

<div
    id="{{ $mapId }}-container"
    class="relative w-full {{ $heightClass }} bg-surface-cream-light rounded-2xl overflow-hidden border border-outline-variant/30"
    role="region"
    aria-label="Mapa de localização da Igreja Batista Nacional da Paz de Guapó">
    <iframe
        id="{{ $mapId }}"
        src="https://www.google.com/maps?q=IBNP+Guap%C3%B3,+R.+Pres.+Kenedy,+21+-+Centro,+Guap%C3%B3+-+GO&amp;z=17&amp;hl=pt-BR&amp;output=embed"
        style="border:0;"
        allowfullscreen
        loading="lazy"
        referrerpolicy="no-referrer-when-downgrade"
        title="Mapa: {{ $title }}"
        class="absolute inset-0 w-full h-full"></iframe>
</div>

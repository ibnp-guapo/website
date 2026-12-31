{{-- Comparador "hoje / projeto". Parâmetros: $imagem (prefixo do arquivo), $nome, $prioridade (bool) --}}
<figure class="space-y-2">
    <div class="antes-depois relative aspect-[4/3] rounded-3xl overflow-hidden bg-inverse-surface shadow-lg" style="--corte: 50%">
        <img src="/assets/images/centro/{{ $imagem }}-projeto.webp" alt="Imagem ilustrativa de como o espaço de {{ $nome }} deve ficar, com piso, pintura e móveis" width="960" height="720" @if (empty($prioridade)) loading="lazy" @endif class="absolute inset-0 w-full h-full object-cover">
        <img src="/assets/images/centro/{{ $imagem }}-hoje.webp" alt="A sala hoje: parede no reboco e chão sem piso" width="960" height="720" @if (empty($prioridade)) loading="lazy" @endif class="absolute inset-0 w-full h-full object-cover" style="clip-path: inset(0 calc(100% - var(--corte)) 0 0)">
        <div class="absolute inset-y-0 w-1 -ml-0.5 bg-white pointer-events-none" style="left: var(--corte)" aria-hidden="true">
            <span class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-12 h-12 rounded-full bg-white text-primary shadow-lg flex items-center justify-center">
                <span class="material-symbols-outlined text-[26px]">arrow_range</span>
            </span>
        </div>
        <span class="absolute top-3 left-3 px-3 py-1.5 rounded-full bg-on-surface text-white text-xs font-bold pointer-events-none">Hoje</span>
        <span class="absolute top-3 right-3 px-3 py-1.5 rounded-full bg-primary text-white text-xs font-bold pointer-events-none">Como vai ficar</span>
        <input type="range" oninput="this.parentElement.style.setProperty('--corte', this.value + '%')" min="0" max="100" value="50" aria-label="Comparar o espaço de {{ $nome }} hoje e como vai ficar" class="peer absolute inset-0 w-full h-full opacity-0 cursor-ew-resize" style="touch-action: pan-y">
        <span class="absolute inset-0 rounded-3xl pointer-events-none peer-focus-visible:ring-4 peer-focus-visible:ring-inset peer-focus-visible:ring-white" aria-hidden="true"></span>
    </div>
    <figcaption class="text-sm {{ $legenda ?? 'text-on-surface-variant' }}"><strong class="font-bold">{{ $titulo }}</strong> Arraste para comparar. A imagem do projeto é ilustrativa.</figcaption>
</figure>

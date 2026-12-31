{{-- Destaque da campanha de cestas em Ação Social (Spec 28). Usa $cestas, montada em PageController --}}
<section id="cestas-basicas" aria-labelledby="titulo-cestas" class="bg-surface-cream-warm/40 scroll-mt-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
        <div class="space-y-5">
            <h2 id="titulo-cestas" class="text-3xl sm:text-5xl font-extrabold text-on-surface leading-[1.1] tracking-tight">Ajude a colocar comida na mesa</h2>
            <p class="text-lg leading-relaxed text-on-surface-variant">Campanha o ano todo: a cada 10 cestas básicas completadas, a igreja compra e doa a famílias em vulnerabilidade cadastradas no CRAS de Guapó. Depois, a contagem recomeça.</p>
            <a href="/cestas-basicas" class="inline-flex w-full sm:w-auto items-center justify-center px-8 py-4 rounded-xl bg-primary text-on-primary text-lg font-extrabold shadow-md hover:bg-on-primary-fixed-variant transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $cestas['situacao'] === 'aberta' ? 'Doar uma cesta' : 'Conhecer a campanha' }}</a>
        </div>
        @if ($cestas['total'] !== null)
            <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure">
                @include('components.cestas-progresso', ['p' => $cestas])
            </div>
        @endif
    </div>
</section>

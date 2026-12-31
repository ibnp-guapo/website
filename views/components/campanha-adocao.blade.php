{{-- Destaque da adoção missionária em Ação Social (Spec 29). Usa $adocao, montada em PageController --}}
<section id="adocao-missionaria" aria-labelledby="titulo-adocao" class="bg-surface-pure scroll-mt-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
        <div class="space-y-5">
            <h2 id="titulo-adocao" class="text-3xl sm:text-5xl font-extrabold text-on-surface leading-[1.1] tracking-tight">Adote o Centro Educacional todo mês</h2>
            <p class="text-lg leading-relaxed text-on-surface-variant">Para igrejas e pessoas que querem sustentar este projeto missionário. A adoção ajuda a pagar metade da parcela mensal do prédio.</p>
            <a href="/adocao-missionaria" class="inline-flex w-full sm:w-auto items-center justify-center px-8 py-4 rounded-xl bg-primary text-on-primary text-lg font-extrabold shadow-md hover:bg-on-primary-fixed-variant transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Conhecer a adoção</a>
        </div>
        @if ($adocao !== null)
            <div class="p-6 sm:p-8 rounded-3xl bg-surface-cream-light border border-outline-variant/40 text-on-surface">
                @include('components.adocao-progresso', ['a' => $adocao])
            </div>
        @endif
    </div>
</section>

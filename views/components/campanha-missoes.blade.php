{{-- Destaque de Missões Estaduais em Ação Social, só até o prazo (Spec 30). Usa $missoes, montada em PageController --}}
<section id="missoes-estaduais" aria-labelledby="titulo-missoes" class="bg-primary scroll-mt-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
        <div class="space-y-5">
            <h2 id="titulo-missoes" class="text-3xl sm:text-5xl font-extrabold text-white leading-[1.1] tracking-tight">Goiás também é campo missionário</h2>
            <p class="text-lg leading-relaxed text-white">Missões Estaduais {{ $missoes['ano'] }}: sustento dos missionários em Goiás e plantação de novas igrejas, com a CBN-GO.</p>
            <a href="/missoes-estaduais" class="inline-flex w-full sm:w-auto items-center justify-center px-8 py-4 rounded-xl bg-white text-primary text-lg font-extrabold shadow-md hover:bg-surface-cream-light transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">{{ $missoes['situacao'] === 'aberta' ? 'Quero ofertar' : 'Conhecer a campanha' }}</a>
        </div>
        <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure">
            @include('components.missoes-progresso', ['p' => $missoes])
        </div>
    </div>
</section>

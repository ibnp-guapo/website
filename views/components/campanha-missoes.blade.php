{{-- Destaque de uma campanha de missões em Ação Social (Spec 30). Parâmetros: $m (de PageController), $rota, $fundo, $titulo e $texto --}}
<section id="{{ ltrim($rota, '/') }}" aria-labelledby="titulo{{ strtr($rota, '/', '-') }}" class="{{ $fundo }} scroll-mt-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
        <div class="space-y-5">
            <h2 id="titulo{{ strtr($rota, '/', '-') }}" class="text-3xl sm:text-5xl font-extrabold text-white leading-[1.1] tracking-tight">{{ $titulo }}</h2>
            <p class="text-lg leading-relaxed text-white">{{ $m['nome'] }} {{ $m['ano'] }}: {{ $texto }}</p>
            <a href="{{ $rota }}" class="inline-flex w-full sm:w-auto items-center justify-center px-8 py-4 rounded-xl bg-white text-primary text-lg font-extrabold shadow-md hover:bg-surface-cream-light transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">{{ $m['situacao'] === 'aberta' ? 'Quero ofertar' : 'Conhecer a campanha' }}</a>
        </div>
        <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure">
            @include('components.missoes-progresso', ['p' => $m])
        </div>
    </div>
</section>

{{-- Chamada para a campanha do Centro Educacional (Spec 27, seção 6.7). Usa $campanha, montada em PageController --}}
@php
    $total = $campanha['total'];
    $reaisCampanha = static fn (int $centavos): string => 'R$ ' . number_format($centavos / 100, 2, ',', '.');
@endphp
<section id="centro-educacional" aria-labelledby="titulo-campanha" class="bg-on-surface text-white scroll-mt-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
        <div class="space-y-6">
            <h2 id="titulo-campanha" class="text-3xl sm:text-5xl font-extrabold leading-[1.1] tracking-tight">
                O prédio está de pé. <span class="text-surface-cream-warm">Falta o acabamento.</span>
            </h2>
            <p class="text-lg leading-relaxed text-white/90">
                Esta é a campanha de arrecadação para terminar as salas do Centro Educacional, em Guapó. O espaço ainda não está aberto: faltam piso, pintura e portas.
            </p>

            @if ($total !== null)
                <div class="space-y-3">
                    <p class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                        <span><strong class="text-2xl font-extrabold">{{ $reaisCampanha($total['creditado']) }}</strong> já entraram na conta</span>
                        <span class="text-white/90">Meta: <strong class="text-white">R$ {{ number_format(intdiv($total['meta'], 100), 0, ',', '.') }}</strong></span>
                    </p>
                    <div role="progressbar" aria-label="Total da campanha do Centro Educacional" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $total['percentual'] }}" class="h-4 rounded-full bg-white/20 overflow-hidden">
                        <div class="h-full rounded-full bg-secondary-container" style="width: {{ $total['creditado'] > 0 ? max(2, $total['percentual']) : 0 }}%"></div>
                    </div>
                </div>
            @endif

            @if ($campanha['situacao'] === 'meta_atingida')
                <p class="text-xl font-extrabold text-surface-cream-warm">Meta alcançada. Muito obrigado!</p>
            @endif
            <div>
                <a href="/centro-educacional" class="inline-flex w-full sm:w-auto items-center justify-center px-8 py-4 rounded-xl bg-primary text-on-primary text-lg font-extrabold shadow-md hover:bg-on-primary-fixed-variant transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">{{ ['aberta' => 'Quero ajudar', 'meta_atingida' => 'Ver a campanha'][$campanha['situacao']] ?? 'Conhecer a campanha' }}</a>
                @if ($campanha['situacao'] === 'aberta')
                    <p class="mt-3 text-white/80">A partir de R$ 10, por PIX.</p>
                @endif
            </div>
        </div>

        @include('components.antes-depois', ['imagem' => 'musica', 'nome' => 'música e artes', 'titulo' => 'Música e artes.', 'legenda' => 'text-white/80'])
    </div>
</section>

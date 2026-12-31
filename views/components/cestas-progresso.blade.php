{{-- Cestas desenhadas e barra da rodada atual. Parâmetro: $p (progresso das cestas, com total, cestas e preco) --}}
@php
    $emReais = static fn (int $c): string => 'R$ ' . number_format($c / 100, 2, ',', '.');
    $prontas = intdiv($p['total']['creditado'], $p['preco']);
@endphp
<div class="space-y-4">
    <div role="img" aria-label="{{ $prontas }} de {{ $p['cestas'] }} cestas completas nesta rodada" class="grid grid-cols-5 gap-2 sm:gap-3">
        @for ($i = 0; $i < $p['cestas']; $i++)
            @php $cheia = min(100, max(0, intdiv(($p['total']['creditado'] - $i * $p['preco']) * 100, $p['preco']))); @endphp
            <span data-cesta="{{ $cheia }}" class="relative flex items-center justify-center aspect-square rounded-2xl overflow-hidden bg-surface-cream-warm/60" aria-hidden="true">
                <span class="absolute inset-x-0 bottom-0 bg-primary" style="height: {{ $cheia }}%"></span>
                <span class="material-symbols-outlined relative text-[28px] sm:text-[36px] {{ $cheia >= 50 ? 'text-on-primary' : 'text-on-surface-variant' }}">shopping_basket</span>
            </span>
        @endfor
    </div>
    <p class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 text-on-surface">
        <span><strong class="text-2xl font-extrabold">{{ $emReais($p['total']['creditado']) }}</strong> já entraram na conta</span>
        <span>Meta: <strong>{{ $emReais($p['total']['meta']) }}</strong></span>
    </p>
    <div role="progressbar" aria-label="Arrecadação para as próximas {{ $p['cestas'] }} cestas" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $p['total']['percentual'] }}" class="h-4 rounded-full bg-surface-cream-warm overflow-hidden">
        <div class="h-full rounded-full bg-primary" style="width: {{ $p['total']['creditado'] > 0 ? max(2, $p['total']['percentual']) : 0 }}%"></div>
    </div>
</div>

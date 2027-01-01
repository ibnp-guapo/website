{{-- Barra, prazo e ofertas de fora do site (Spec 30). Parâmetro: $p, de RateioMissoes::progresso() --}}
@php
    $emReais = static fn (int $centavos): string => \App\Controllers\CampanhaController::reais($centavos);
    $emData = static fn (string $data): string => implode('/', array_reverse(explode('-', $data)));
@endphp
<div class="space-y-3 text-on-surface">
    <p class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
        <span><strong class="text-3xl sm:text-4xl font-extrabold">{{ $emReais($p['total']['creditado']) }}</strong></span>
        <span>Meta: <strong class="font-extrabold">{{ $emReais($p['total']['meta']) }}</strong></span>
    </p>
    <div role="progressbar" aria-label="Arrecadação para Missões Estaduais" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $p['total']['percentual'] }}" class="h-4 rounded-full bg-surface-cream-warm overflow-hidden">
        <div class="h-full rounded-full bg-primary" style="width: {{ $p['total']['creditado'] > 0 ? max(2, $p['total']['percentual']) : 0 }}%"></div>
    </div>
    <p class="text-lg">
        @if ($p['encerrada'])
            Campanha encerrada em {{ $emData($p['prazo']) }}.
        @else
            @if ($p['falta'] > 0)
                Faltam <strong class="font-extrabold">{{ $emReais($p['falta']) }}</strong>.
            @else
                <strong class="font-extrabold">Meta alcançada!</strong> Seguimos recebendo, e tudo vai para Missões Estaduais.
            @endif
            @if ($p['dias'] === 0)
                Hoje é o último dia.
            @else
                {{ $p['dias'] === 1 ? 'Resta 1 dia' : "Restam {$p['dias']} dias" }}, até {{ $emData($p['prazo']) }}.
            @endif
        @endif
    </p>
    @if ($p['fora_do_site'] > 0)
        <p class="text-sm text-on-surface-variant">Inclui {{ $emReais($p['fora_do_site']) }} em ofertas recebidas fora do site, somadas até {{ $emData($p['fora_do_site_ate']) }}.</p>
    @endif
</div>

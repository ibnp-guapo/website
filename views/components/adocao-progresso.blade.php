{{-- Barra mensal da adoção missionária (Spec 29). Parâmetro: $a, de AdocaoService::progresso() --}}
@php
    $reaisCheios = static fn (int $centavos): string => 'R$ ' . number_format(intdiv($centavos, 100), 0, ',', '.');
@endphp
<div class="space-y-3">
    <p class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
        <span><strong class="text-3xl font-extrabold">{{ $reaisCheios($a['mensal']) }}</strong> por mês</span>
        <span>Meta: <strong class="font-extrabold">{{ $reaisCheios($a['meta']) }}</strong> por mês</span>
    </p>
    <div role="progressbar" aria-label="Adoções por mês" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $a['percentual'] }}" class="h-4 rounded-full bg-surface-cream-warm overflow-hidden">
        <div class="h-full rounded-full bg-primary" style="width: {{ $a['mensal'] > 0 ? max(2, $a['percentual']) : 0 }}%"></div>
    </div>
    <p>
        @if ($a['ativas'] === 0)
            Seja a primeira pessoa ou igreja a adotar.
        @else
            {{ $a['ativas'] === 1 ? '1 adoção ativa' : "{$a['ativas']} adoções ativas" }}.
        @endif
        @if ($a['falta'] > 0)
            O que falta equivale a cerca de {{ (int) ceil($a['falta'] / 10000) }} {{ $a['falta'] <= 10000 ? 'adoção' : 'adoções' }} de R$ 100.
        @else
            Meta alcançada! Novas adoções ajudam na outra metade da parcela.
        @endif
    </p>
</div>

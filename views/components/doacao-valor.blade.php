{{-- Avisos e escolha do valor, no formulário das campanhas. Parâmetros: $ajudaValor, $minimo (opcional) e $destinosDosValores (opcional, valor => destino).
     Usa $campo, $borda, $erros, $old, $valoresSugeridos, $valorInicial e $ambienteDeTeste da página --}}
@if ($ambienteDeTeste)
    <p class="p-4 rounded-2xl bg-error-container text-on-error-container font-bold">Ambiente de teste: não faça pagamentos reais.</p>
@endif
@if ($erros !== [])
    <div id="resumo-erros" role="alert" tabindex="-1" class="p-5 rounded-2xl bg-error-container text-on-error-container">
        <p class="font-bold">{{ $erros['geral'] ?? 'Confira os campos marcados antes de continuar.' }}</p>
    </div>
@endif

<div class="space-y-3">
    <div id="valores-sugeridos" hidden>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
            @foreach ($valoresSugeridos as $sugestao => $compra)
                <button type="button" data-valor="{{ $sugestao }}" @if (isset($destinosDosValores[$sugestao])) data-destino="{{ $destinosDosValores[$sugestao] }}" @endif aria-pressed="false" class="group p-4 rounded-2xl border-2 border-outline-variant bg-surface-pure text-left text-on-surface hover:border-primary aria-pressed:bg-primary aria-pressed:border-primary aria-pressed:text-on-primary transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    <span class="block text-2xl font-extrabold">R$ {{ number_format($sugestao, 0, ',', '.') }}</span>
                    <span class="block mt-1 text-sm text-on-surface-variant group-aria-pressed:text-on-primary">{{ $compra }}</span>
                </button>
            @endforeach
            <button type="button" id="outro-valor" class="p-4 rounded-2xl border-2 border-dashed border-outline text-left text-on-surface hover:border-primary transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                <span class="block text-2xl font-extrabold">Outro</span>
                <span class="block mt-1 text-sm text-on-surface-variant">Você decide</span>
            </button>
        </div>
    </div>
    <label for="valor" class="block text-sm font-bold text-on-surface">Valor em reais</label>
    <input type="text" inputmode="decimal" id="valor" name="valor" value="{{ $old['valor'] ?? $valorInicial }}" required maxlength="14" autocomplete="off" aria-describedby="ajuda-valor{{ isset($erros['valor']) ? ' erro-valor' : '' }}" @if (isset($erros['valor'])) aria-invalid="true" @endif class="{{ $campo }} {{ $borda('valor') }} text-xl font-bold">
    @if (isset($erros['valor']))<p id="erro-valor" class="text-sm font-semibold text-error">{{ $erros['valor'] }}</p>@endif
    <p id="ajuda-valor" class="text-sm text-on-surface-variant">Mínimo de R$ {{ $minimo ?? 10 }}. {{ $ajudaValor }}</p>
</div>

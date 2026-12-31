{{-- E-mail, CPF/CNPJ, nome e envio, no formulário das campanhas. Usa $campo, $borda, $botao, $erros e $old da página.
     Opcionais: $rotuloEnvio, $rotuloNome e $avisoDados --}}
<div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
    <div class="space-y-2">
        <label for="email" class="block text-sm font-bold text-on-surface">E-mail</label>
        <input type="email" id="email" name="email" value="{{ $old['email'] ?? '' }}" required maxlength="150" autocomplete="email" @if (isset($erros['email'])) aria-invalid="true" aria-describedby="erro-email" @endif class="{{ $campo }} {{ $borda('email') }}">
        @if (isset($erros['email']))<p id="erro-email" class="text-sm font-semibold text-error">{{ $erros['email'] }}</p>@endif
    </div>
    <div class="space-y-2">
        <label for="cpf_cnpj" class="block text-sm font-bold text-on-surface">CPF ou CNPJ</label>
        <input type="text" inputmode="numeric" id="cpf_cnpj" name="cpf_cnpj" required maxlength="18" autocomplete="off" @if (isset($erros['cpf_cnpj'])) aria-invalid="true" aria-describedby="erro-cpf_cnpj" @endif class="{{ $campo }} {{ $borda('cpf_cnpj') }}">
        @if (isset($erros['cpf_cnpj']))<p id="erro-cpf_cnpj" class="text-sm font-semibold text-error">{{ $erros['cpf_cnpj'] }}</p>@endif
    </div>
    <div class="space-y-2 sm:col-span-2">
        <label for="nome" class="block text-sm font-bold text-on-surface">{{ $rotuloNome ?? 'Nome (opcional)' }}</label>
        <input type="text" id="nome" name="nome" value="{{ $old['nome'] ?? '' }}" maxlength="100" autocomplete="name" class="{{ $campo }} {{ $borda('nome') }}">
    </div>
</div>

<div hidden>
    <label for="site">Deixe este campo vazio</label>
    <input type="text" id="site" name="site" tabindex="-1" autocomplete="off">
</div>

<div class="space-y-3">
    <button type="submit" class="{{ $botao }} w-full bg-primary text-on-primary hover:bg-on-primary-fixed-variant disabled:opacity-60 focus-visible:outline-primary">
        <span data-rotulo>{{ $rotuloEnvio ?? 'Doar com PIX' }}</span>
    </button>
    <p class="text-sm text-on-surface-variant">{{ $avisoDados ?? 'Seus dados servem para identificar o pagador na cobrança PIX. Eles são enviados ao Asaas, a empresa que processa o pagamento, e não ficam gravados neste site.' }}</p>
</div>

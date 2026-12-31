@extends('layouts.app')

@section('title', 'Ajude a terminar as salas do Centro Educacional | IBNP Guapó')
@section('meta_description', 'Campanha de arrecadação da IBNP em Guapó: doe por PIX o material para terminar as salas do Centro Educacional. Escolha um material ou uma sala.')

@php
    $campo = 'w-full px-4 py-3 rounded-xl border bg-surface-cream-light text-on-surface text-base focus:outline-none focus:ring-2 focus:ring-primary transition-all';
    $borda = static fn (string $nome): string => isset($erros[$nome]) ? 'border-error ring-1 ring-error' : 'border-outline';
    $aberta = $situacao === 'aberta';
    $destino = $old['destino'] ?? '';
    $abaInicial = str_starts_with($destino, 'sala:') ? 'sala' : 'material';
    $abas = $progresso === null ? [] : [
        'material' => ['titulo' => 'Por material', 'ajuda' => 'Sua doação compra o material escolhido, uma sala de cada vez.', 'itens' => $progresso['materiais']],
        'sala' => ['titulo' => 'Por sala', 'ajuda' => 'Sua doação compra os materiais que faltam na sala escolhida.', 'itens' => $progresso['salas']],
    ];
@endphp

@section('content')
    <section class="py-12 md:py-16 bg-gradient-to-b from-surface-cream-light via-[#FFFDF9] to-surface-cream-light border-b border-outline-variant/30">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <p class="inline-flex items-center gap-2 bg-surface-cream-warm/60 border border-outline-variant/60 px-3.5 py-1.5 rounded-full text-xs font-bold uppercase tracking-wider text-on-secondary-container">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">construction</span>
                Campanha de arrecadação
            </p>
            <h1 class="text-3xl sm:text-5xl font-extrabold text-on-surface leading-[1.15] tracking-tight">
                Ajude a terminar as salas do Centro Educacional
            </h1>
            <p class="text-base sm:text-lg text-on-surface-variant leading-relaxed max-w-3xl">
                A IBNP está arrecadando o material de acabamento de 9 ambientes: piso, argamassa, rejunte, selador, tinta, portas e esmalte. Você escolhe se quer doar para um material ou para uma sala, a partir de R$ 10.
            </p>

            @if ($progresso !== null)
                <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure border border-outline-variant/40 shadow-sm space-y-3">
                    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                        <p>
                            <span class="block text-sm text-text-muted">Já entrou na conta</span>
                            <strong class="text-2xl sm:text-3xl font-extrabold text-primary">{{ $reais($progresso['total']['creditado']) }}</strong>
                        </p>
                        <p class="sm:text-right">
                            <span class="block text-sm text-text-muted">Meta</span>
                            <strong class="text-xl sm:text-2xl font-extrabold text-on-surface">R$ {{ number_format(intdiv($progresso['total']['meta'], 100), 0, ',', '.') }}</strong>
                        </p>
                    </div>
                    <div role="progressbar" aria-label="Total da campanha" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progresso['total']['percentual'] }}" class="h-4 rounded-full bg-surface-container-highest overflow-hidden">
                        <div class="h-full rounded-full bg-primary" style="width: {{ $progresso['total']['percentual'] }}%"></div>
                    </div>
                    <p class="text-sm text-text-muted">
                        {{ $progresso['total']['percentual'] }}% da meta. A barra sobe quando o PIX entra na conta da igreja. Ela mostra o valor recebido, já sem a tarifa do banco.
                    </p>
                </div>
            @endif
        </div>
    </section>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-10 md:py-14 space-y-10">
        @if ($situacao === 'indisponivel')
            <div role="alert" class="p-6 rounded-2xl bg-error-container text-on-error-container">
                <h2 class="text-xl font-extrabold">Campanha indisponível no momento</h2>
                <p class="mt-1">Não conseguimos carregar as doações agora. Tente novamente em alguns minutos.</p>
            </div>
        @elseif ($situacao === 'meta_atingida')
            <div class="p-6 sm:p-8 rounded-3xl bg-surface-cream-warm/60 border border-outline-variant/60">
                <h2 class="text-2xl font-extrabold text-on-surface">Meta alcançada. Muito obrigado!</h2>
                <p class="mt-2 text-on-surface-variant">O valor do material já entrou na conta, e não estamos gerando novos PIX para esta campanha. Se a arrecadação passar da meta, o valor a mais será usado na mesma obra.</p>
            </div>
        @elseif ($situacao === 'em_breve')
            <div class="p-6 sm:p-8 rounded-3xl bg-surface-cream-warm/60 border border-outline-variant/60">
                <h2 class="text-2xl font-extrabold text-on-surface">As doações abrem em breve</h2>
                <p class="mt-2 text-on-surface-variant">Estamos preparando o PIX da campanha. Enquanto isso, veja abaixo quanto falta para cada material e cada sala.</p>
            </div>
        @endif

        @if ($ambienteDeTeste)
            <p class="p-4 rounded-2xl bg-error-container text-on-error-container font-bold">Ambiente de teste: não faça pagamentos reais.</p>
        @endif

        @if ($erros !== [])
            <div id="resumo-erros" role="alert" tabindex="-1" class="p-5 rounded-2xl bg-error-container text-on-error-container">
                <p class="font-bold">{{ $erros['geral'] ?? 'Confira os campos marcados antes de continuar.' }}</p>
            </div>
        @endif

        @if ($progresso !== null)
        @if ($aberta)
        <form id="form-doacao" action="/centro-educacional/doar" method="POST" class="space-y-10">
        @endif
            <section aria-labelledby="titulo-destino" class="space-y-5">
                <h2 id="titulo-destino" class="text-2xl font-extrabold text-on-surface">{{ $aberta ? '1. Escolha para onde vai a sua doação' : 'Quanto falta em cada parte' }}</h2>
                @if ($aberta)
                    <p id="erro-destino" class="text-error font-semibold" @if (!isset($erros['destino'])) hidden @endif>{{ $erros['destino'] ?? 'Escolha um material ou uma sala.' }}</p>
                @endif

                <div id="abas-area" hidden>
                <div id="abas" role="tablist" aria-label="Ver por material ou por sala" class="inline-flex p-1 gap-1 rounded-2xl bg-surface-container-high">
                    @foreach ($abas as $tipo => $aba)
                        <button type="button" role="tab" id="aba-{{ $tipo }}" aria-controls="painel-{{ $tipo }}" aria-selected="{{ $tipo === $abaInicial ? 'true' : 'false' }}" class="px-5 py-3 rounded-xl text-sm font-bold text-on-surface aria-selected:bg-primary aria-selected:text-on-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $aba['titulo'] }}</button>
                    @endforeach
                </div>
                </div>

                @foreach ($abas as $tipo => $aba)
                    <div id="painel-{{ $tipo }}" data-painel="{{ $tipo }}" class="space-y-4">
                        <h3 data-titulo-painel class="text-lg font-bold text-on-surface">{{ $aba['titulo'] }}</h3>
                        <p class="text-on-surface-variant">{{ $aba['ajuda'] }}</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" @if ($aberta) role="radiogroup" aria-label="{{ $aba['titulo'] }}" @endif>
                            @foreach ($aba['itens'] as $id => $item)
                                <div class="relative">
                                    @if ($aberta)
                                        <input type="radio" name="destino" value="{{ $tipo }}:{{ $id }}" data-nome="{{ $item['nome'] }}" aria-labelledby="nome-{{ $tipo }}-{{ $id }}" aria-describedby="valor-{{ $tipo }}-{{ $id }}" class="peer absolute inset-0 z-10 w-full h-full opacity-0 cursor-pointer" @if ($destino === "{$tipo}:{$id}") checked @endif>
                                    @endif
                                    <div class="h-full p-5 rounded-2xl bg-surface-pure border-2 border-outline-variant/50 space-y-2 transition-colors peer-hover:border-outline peer-checked:border-primary peer-checked:bg-primary-fixed/30 peer-checked:[&_.marcador]:border-primary peer-checked:[&_.marcador]:bg-primary peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary">
                                        <div class="flex items-center gap-2.5">
                                            @if ($aberta)<span class="marcador shrink-0 w-5 h-5 rounded-full border-2 border-outline bg-surface-pure ring-2 ring-inset ring-surface-pure" aria-hidden="true"></span>@endif
                                            <span id="nome-{{ $tipo }}-{{ $id }}" class="font-bold text-on-surface">{{ $item['nome'] }}</span>
                                            <span class="ml-auto text-sm font-bold text-on-surface-variant">{{ $item['percentual'] === 100 ? 'Completo' : $item['percentual'] . '%' }}</span>
                                        </div>
                                        <div role="progressbar" aria-label="{{ $item['nome'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $item['percentual'] }}" data-barra="{{ $tipo }}" class="h-2.5 rounded-full bg-surface-container-highest overflow-hidden">
                                            <div class="h-full rounded-full bg-primary" style="width: {{ $item['percentual'] }}%"></div>
                                        </div>
                                        <p id="valor-{{ $tipo }}-{{ $id }}" class="text-sm text-on-surface-variant">{{ $reais($item['creditado']) }} de {{ $reais($item['meta']) }}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <p class="text-sm text-on-surface-variant">Quando o material ou a sala fica completo, o restante da doação segue para o próximo que ainda precisa.</p>
            </section>

        @if ($aberta)
            <section aria-labelledby="titulo-dados" class="p-6 sm:p-8 rounded-3xl bg-surface-pure border border-outline-variant/40 shadow-sm space-y-6">
                <div>
                    <h2 id="titulo-dados" class="text-2xl font-extrabold text-on-surface">2. Valor e seus dados</h2>
                    <p id="destino-escolhido" aria-live="polite" class="mt-1 text-on-surface-variant"></p>
                </div>

                <div class="space-y-2 max-w-md">
                    <label for="valor" class="block text-sm font-bold text-on-surface">Valor da doação, em reais</label>
                    <div id="valores-sugeridos" hidden><div class="flex flex-wrap gap-2">
                        @foreach ($valoresSugeridos as $sugestao)
                            <button type="button" data-valor="{{ $sugestao }}" aria-pressed="false" class="px-4 py-2.5 rounded-xl border border-outline text-sm font-bold text-on-surface aria-pressed:bg-primary aria-pressed:text-on-primary aria-pressed:border-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">R$ {{ $sugestao }}</button>
                        @endforeach
                    </div></div>
                    <input type="text" inputmode="decimal" id="valor" name="valor" value="{{ $old['valor'] ?? '' }}" required maxlength="14" autocomplete="off" placeholder="Outro valor" aria-describedby="ajuda-valor{{ isset($erros['valor']) ? ' erro-valor' : '' }}" @if (isset($erros['valor'])) aria-invalid="true" @endif class="{{ $campo }} {{ $borda('valor') }}">
                    <p id="ajuda-valor" class="text-sm text-text-muted">Mínimo de R$ 10,00.</p>
                    @if (isset($erros['valor']))<p id="erro-valor" class="text-sm font-semibold text-error">{{ $erros['valor'] }}</p>@endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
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
                        <label for="nome" class="block text-sm font-bold text-on-surface">Nome (opcional)</label>
                        <input type="text" id="nome" name="nome" value="{{ $old['nome'] ?? '' }}" maxlength="100" autocomplete="name" class="{{ $campo }} {{ $borda('nome') }}">
                    </div>
                </div>

                <div hidden>
                    <label for="site">Deixe este campo vazio</label>
                    <input type="text" id="site" name="site" tabindex="-1" autocomplete="off">
                </div>

                <div class="space-y-2 text-sm text-text-muted">
                    <p>Seus dados servem para identificar o pagador na cobrança PIX. Eles são enviados ao Asaas, a empresa que processa o pagamento, e não ficam gravados neste site.</p>
                    <p>Se a arrecadação passar da meta, o valor a mais será usado na mesma obra.</p>
                </div>

                <button type="submit" class="inline-flex items-center justify-center gap-2 w-full sm:w-auto px-8 py-4 rounded-xl bg-primary text-on-primary text-base font-bold shadow-md hover:bg-on-primary-fixed-variant transition-colors disabled:opacity-60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    <span class="material-symbols-outlined text-[20px]" aria-hidden="true">qr_code_2</span>
                    <span data-rotulo>Gerar PIX</span>
                </button>
            </section>
        </form>
        @endif
        @endif
    </div>

    <script>
        (function () {
            var lista = document.getElementById('abas');
            if (!lista) { return; }
            var abas = Array.prototype.slice.call(lista.querySelectorAll('[role="tab"]'));

            function abrir(aba, focar) {
                abas.forEach(function (outra) {
                    var ativa = outra === aba;
                    outra.setAttribute('aria-selected', ativa ? 'true' : 'false');
                    outra.tabIndex = ativa ? 0 : -1;
                    document.getElementById(outra.getAttribute('aria-controls')).hidden = !ativa;
                });
                if (focar) { aba.focus(); }
            }

            // Sem JavaScript, as duas listas ficam visíveis com seus títulos
            abas.forEach(function (aba, i) {
                var painel = document.getElementById(aba.getAttribute('aria-controls'));
                painel.setAttribute('role', 'tabpanel');
                painel.setAttribute('aria-labelledby', aba.id);
                painel.querySelector('[data-titulo-painel]').hidden = true;
                aba.addEventListener('click', function () { abrir(aba); });
                aba.addEventListener('keydown', function (e) {
                    var alvo = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: abas.length - 1 }[e.key];
                    if (alvo === undefined) { return; }
                    e.preventDefault();
                    abrir(abas[(alvo + abas.length) % abas.length], true);
                });
            });
            document.getElementById('abas-area').hidden = false;
            abrir(lista.querySelector('[aria-selected="true"]'));

            var form = document.getElementById('form-doacao');
            if (!form) { return; }

            var erroDestino = document.getElementById('erro-destino');
            function mostrarDestino() {
                var marcado = form.querySelector('[name="destino"]:checked');
                document.getElementById('destino-escolhido').textContent = marcado
                    ? 'Sua doação vai para: ' + marcado.dataset.nome + '.'
                    : 'Escolha acima um material ou uma sala.';
                if (marcado) { erroDestino.hidden = true; }
            }
            form.addEventListener('change', mostrarDestino);
            mostrarDestino();

            var valor = document.getElementById('valor');
            var sugestoes = Array.prototype.slice.call(document.querySelectorAll('[data-valor]'));
            function marcarSugestao() {
                sugestoes.forEach(function (b) {
                    b.setAttribute('aria-pressed', valor.value.trim().replace(/,00$/, '') === b.dataset.valor ? 'true' : 'false');
                });
            }
            sugestoes.forEach(function (b) {
                b.addEventListener('click', function () { valor.value = b.dataset.valor; marcarSugestao(); });
            });
            valor.addEventListener('input', marcarSugestao);
            document.getElementById('valores-sugeridos').hidden = false;
            marcarSugestao();

            var botao = form.querySelector('[type="submit"]');
            var rotulo = botao.querySelector('[data-rotulo]');
            form.addEventListener('submit', function (e) {
                if (!form.querySelector('[name="destino"]:checked')) {
                    e.preventDefault();
                    erroDestino.hidden = false;
                    erroDestino.setAttribute('role', 'alert');
                    lista.querySelector('[aria-selected="true"]').focus();
                    document.getElementById('titulo-destino').scrollIntoView({ block: 'center' });
                    return;
                }
                botao.disabled = true;
                rotulo.textContent = 'Gerando o PIX...';
            });
            // Ao voltar pelo navegador, o botão precisa funcionar de novo
            window.addEventListener('pageshow', function () {
                botao.disabled = false;
                rotulo.textContent = 'Gerar PIX';
                mostrarDestino();
                marcarSugestao();
            });

            var resumo = document.getElementById('resumo-erros');
            if (resumo) { resumo.focus(); }
        })();
    </script>
@endsection

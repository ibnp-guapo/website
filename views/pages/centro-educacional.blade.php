@extends('layouts.app')

@section('title', 'Ajude a terminar o Centro Educacional | IBNP Guapó')
@section('meta_description', 'O prédio está de pé. Faltam piso, pintura e portas para abrir espaço às crianças de Guapó. Doe por PIX a partir de R$ 10 e acompanhe cada sala.')
@section('og_image', '/assets/images/centro/og-centro.jpg')
@section('og_image_alt', 'À esquerda, uma sala hoje, só no reboco. À direita, imagem ilustrativa da mesma sala pronta')

@php
    $campo = 'w-full px-4 py-3.5 rounded-xl border bg-surface-pure text-on-surface text-base focus:outline-none focus:ring-2 focus:ring-primary transition-all';
    $borda = static fn (string $nome): string => isset($erros[$nome]) ? 'border-error ring-1 ring-error' : 'border-outline';
    $botao = 'inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl text-lg font-extrabold shadow-md transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2';
    $largura = static fn (array $barra): string => $barra['creditado'] > 0 ? max(2, $barra['percentual']) . '%' : '0';
    $aberta = $situacao === 'aberta';

    $abas = $progresso === null ? [] : [
        'sala' => ['titulo' => 'Por sala', 'itens' => $progresso['salas']],
        'material' => ['titulo' => 'Por material', 'itens' => $progresso['materiais']],
    ];
    $destino = $proxima !== null ? "sala:{$proxima['id']}" : '';
    foreach ($abas as $tipo => $aba) {
        foreach (array_keys($aba['itens']) as $id) {
            $destino = ($old['destino'] ?? '') === "{$tipo}:{$id}" ? $old['destino'] : $destino;
        }
    }
    $abaInicial = str_starts_with($destino, 'material:') ? 'material' : 'sala';

    // Não usa wa.me: no layout, esse endereço conta como conversão "Contato" no Google Ads
    $compartilhar = 'https://api.whatsapp.com/send?text=' . rawurlencode('O prédio do Centro Educacional da IBNP Guapó está de pé, mas falta o acabamento. Veja como as salas vão ficar e ajude: https://ibnpguapo.org.br/centro-educacional');
@endphp

@section('content')
    <section class="bg-on-surface text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
            <div class="space-y-6">
                <h1 class="text-4xl sm:text-6xl font-extrabold leading-[1.05] tracking-tight">
                    O prédio está de pé. <span class="text-surface-cream-warm">Falta o acabamento.</span>
                </h1>
                <p class="text-lg sm:text-xl leading-relaxed text-white/90">
                    Hoje são salas no reboco e no chão bruto. Com a sua ajuda, vão virar um lugar para as crianças de Guapó lerem, fazerem o dever de casa e aprenderem música.
                </p>
                @if ($aberta)
                    <div>
                        <a href="#doar" class="{{ $botao }} w-full sm:w-auto bg-primary text-on-primary hover:bg-on-primary-fixed-variant focus-visible:outline-white">Quero ajudar</a>
                        <p class="mt-3 text-white/80">A partir de R$ 10, por PIX.</p>
                    </div>
                @elseif ($situacao === 'em_breve')
                    <div>
                        <p class="text-xl font-extrabold text-surface-cream-warm">As doações abrem em breve</p>
                        <a href="https://wa.me/5562998700089?text={{ rawurlencode('Olá! Quero ajudar o Centro Educacional. Me avisem quando as doações abrirem.') }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} mt-3 w-full sm:w-auto bg-primary text-on-primary hover:bg-on-primary-fixed-variant focus-visible:outline-white">Quero ser avisado</a>
                    </div>
                @elseif ($situacao === 'meta_atingida')
                    <div>
                        <h2 class="text-2xl font-extrabold text-surface-cream-warm">Meta alcançada. Muito obrigado!</h2>
                        <p class="mt-2 text-white/90">O valor do material já entrou na conta, e não estamos gerando novos PIX. Se a arrecadação passar da meta, o valor a mais será usado na mesma obra.</p>
                    </div>
                @endif
            </div>

            @include('components.antes-depois', ['imagem' => 'musica', 'nome' => 'música e artes', 'titulo' => 'Música e artes.', 'prioridade' => true, 'legenda' => 'text-white/80'])
        </div>

        @if ($progresso !== null)
            <div class="border-t border-white/20">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-3">
                    <p class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                        <span><strong class="text-2xl sm:text-3xl font-extrabold">{{ $reais($progresso['total']['creditado']) }}</strong> já entraram na conta</span>
                        <span class="text-white/90">Meta: <strong class="font-extrabold text-white">R$ {{ number_format(intdiv($progresso['total']['meta'], 100), 0, ',', '.') }}</strong></span>
                    </p>
                    <div role="progressbar" aria-label="Total da campanha" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progresso['total']['percentual'] }}" class="h-4 rounded-full bg-white/20 overflow-hidden">
                        <div class="h-full rounded-full bg-secondary-container" style="width: {{ $largura($progresso['total']) }}"></div>
                    </div>
                    @if ($proxima !== null)
                        <p class="text-white/90">
                            {{ $aberta && $progresso['total']['creditado'] === 0 ? 'Seja a primeira pessoa a doar.' : '' }}
                            Próxima conquista: <strong class="text-white">{{ $proxima['nome'] }}</strong>. Faltam {{ $reais($proxima['falta']) }} para completar o material.
                        </p>
                    @endif
                </div>
            </div>
        @endif
    </section>

    @if ($situacao === 'indisponivel')
        <div class="max-w-3xl mx-auto px-4 sm:px-6 py-12">
            <div role="alert" class="p-6 rounded-2xl bg-error-container text-on-error-container">
                <h2 class="text-xl font-extrabold">Campanha indisponível no momento</h2>
                <p class="mt-1">Não conseguimos carregar as doações agora. Tente novamente em alguns minutos.</p>
            </div>
        </div>
    @endif

    @if ($aberta)
        <section id="doar" aria-labelledby="titulo-doar" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-start">
            <form id="form-doacao" action="/centro-educacional/doar" method="POST" class="lg:col-span-7 space-y-7">
                <h2 id="titulo-doar" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">Quanto você quer doar?</h2>

                @include('components.doacao-valor', ['ajudaValor' => 'O que cada valor compra é uma estimativa pelos preços do orçamento.', 'destinosDosValores' => [1180 => 'material:kit-porta']])

                <div class="p-4 rounded-2xl bg-surface-cream-warm/60 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                    <p id="destino-escolhido" aria-live="polite" class="font-bold text-on-surface">Marque o destino na lista de salas e materiais.</p>
                    <a href="#partes" class="font-bold text-on-primary-fixed-variant underline">Escolher outra parte</a>
                    @if (isset($erros['destino']))<p id="erro-destino" class="w-full text-sm font-semibold text-error">{{ $erros['destino'] }}</p>@endif
                </div>

                @include('components.doacao-dados')
            </form>

            <div class="lg:col-span-5 rounded-3xl overflow-hidden bg-surface-pure border border-outline-variant/40">
                <img src="/assets/images/centro/fachada.webp" alt="Fachada do prédio do Centro Educacional, em Guapó" width="800" height="719" loading="lazy" class="w-full aspect-[4/3] object-cover">
                <div class="p-6 sm:p-8 space-y-5">
                    <h2 class="text-2xl font-extrabold text-on-surface">O que já está pronto e o que falta</h2>
                    <ul class="space-y-3 text-on-surface">
                        <li class="flex gap-3"><span class="material-symbols-outlined text-on-surface-variant" aria-hidden="true">check_circle</span><span><strong>Pronto:</strong> prédio, reboco e banheiros.</span></li>
                        <li class="flex gap-3"><span class="material-symbols-outlined text-primary" aria-hidden="true">format_paint</span><span><strong>Falta:</strong> piso, pintura e portas.</span></li>
                    </ul>
                    <p class="text-on-surface-variant">A meta cobre só o material de 9 ambientes. A mão de obra e o frete não estão incluídos. Se a arrecadação passar da meta, o valor a mais será usado na mesma obra.</p>
                    <p class="text-on-surface">Prefere ajudar todo mês? <a href="/adocao-missionaria" class="font-bold text-primary underline">Conheça a adoção missionária</a></p>
                    <p class="text-on-surface-variant">A campanha é da Igreja Batista Nacional da Paz de Guapó, organização religiosa sem fins lucrativos, fundada em 1999, CNPJ 02.930.019/0001-62. Como igreja, tem imunidade tributária (Constituição, art. 150, VI, b). <a href="/sobre" class="font-bold text-primary underline">Conheça a igreja</a></p>
                </div>
            </div>
        </section>
    @endif

    <section aria-labelledby="titulo-salas" class="bg-surface-cream-warm/40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 space-y-8">
            <h2 id="titulo-salas" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight max-w-2xl">Do reboco ao primeiro livro aberto</h2>
            <p class="text-lg text-on-surface-variant max-w-2xl">Esta é uma campanha de arrecadação para terminar a obra. O espaço ainda não está aberto, e é a sua doação que aproxima esse dia.</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                @include('components.antes-depois', ['imagem' => 'leitura', 'nome' => 'leitura', 'titulo' => 'Leitura.'])
                @include('components.antes-depois', ['imagem' => 'apoio', 'nome' => 'apoio escolar', 'titulo' => 'Apoio escolar.'])
            </div>
        </div>
    </section>

    @if ($progresso !== null)
        <section id="partes" aria-labelledby="titulo-partes" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 space-y-6">
            <div class="max-w-3xl space-y-3">
                <h2 id="titulo-partes" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">{{ $aberta ? 'Escolha a parte que você quer terminar' : 'Quanto falta em cada parte' }}</h2>
                <p class="text-on-surface-variant">A barra sobe quando o PIX entra na conta da igreja. Ela mostra o valor recebido, já sem a tarifa do banco. Quando uma parte fica completa, o restante da doação segue para a próxima.</p>
            </div>

            <div id="abas-area" hidden>
                <div id="abas" role="tablist" aria-label="Ver por sala ou por material" class="inline-flex p-1 gap-1 rounded-2xl bg-surface-cream-warm/60">
                    @foreach ($abas as $tipo => $aba)
                        <button type="button" role="tab" id="aba-{{ $tipo }}" aria-controls="painel-{{ $tipo }}" aria-selected="{{ $tipo === $abaInicial ? 'true' : 'false' }}" class="px-5 py-3 rounded-xl text-sm font-bold text-on-surface aria-selected:bg-primary aria-selected:text-on-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $aba['titulo'] }}</button>
                    @endforeach
                </div>
            </div>

            @foreach ($abas as $tipo => $aba)
                <div id="painel-{{ $tipo }}" class="space-y-4">
                    <h3 data-titulo-painel class="text-lg font-bold text-on-surface">{{ $aba['titulo'] }}</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" @if ($aberta) role="radiogroup" aria-label="{{ $aba['titulo'] }}" @endif>
                        @foreach ($aba['itens'] as $id => $item)
                            <div class="relative">
                                @if ($aberta)
                                    <input type="radio" form="form-doacao" name="destino" value="{{ $tipo }}:{{ $id }}" data-nome="{{ $item['nome'] }}" aria-labelledby="nome-{{ $tipo }}-{{ $id }}" aria-describedby="valor-{{ $tipo }}-{{ $id }}" class="peer absolute inset-0 z-10 w-full h-full opacity-0 cursor-pointer" @if ($destino === "{$tipo}:{$id}") checked @endif>
                                @endif
                                <div class="h-full p-5 rounded-2xl bg-surface-pure border-2 border-outline-variant/50 space-y-2.5 transition-colors peer-hover:border-outline peer-checked:border-primary peer-checked:bg-primary-fixed/30 peer-checked:[&_.marcador]:border-primary peer-checked:[&_.marcador]:bg-primary peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary">
                                    <div class="flex items-center gap-2.5">
                                        @if ($aberta)<span class="marcador shrink-0 w-5 h-5 rounded-full border-2 border-outline bg-surface-pure ring-2 ring-inset ring-surface-pure" aria-hidden="true"></span>@endif
                                        <span id="nome-{{ $tipo }}-{{ $id }}" class="text-lg font-bold text-on-surface">{{ $item['nome'] }}</span>
                                        @if ($tipo === 'sala' && $proxima !== null && $proxima['id'] === $id)<span class="px-2.5 py-1 rounded-full bg-surface-cream-warm text-on-secondary-container text-xs font-bold">A próxima</span>@endif
                                        <span class="ml-auto text-sm font-bold text-on-surface-variant">{{ $item['percentual'] === 100 ? 'Completo' : $item['percentual'] . '%' }}</span>
                                    </div>
                                    <div role="progressbar" aria-label="{{ $item['nome'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $item['percentual'] }}" data-barra="{{ $tipo }}" class="h-2.5 rounded-full bg-surface-cream-warm/60 overflow-hidden">
                                        <div class="h-full rounded-full bg-primary" style="width: {{ $largura($item) }}"></div>
                                    </div>
                                    <p id="valor-{{ $tipo }}-{{ $id }}" class="text-sm text-on-surface-variant">{{ $reais($item['creditado']) }} de {{ $reais($item['meta']) }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach

            @if ($aberta)
                <a href="#doar" class="{{ $botao }} w-full sm:w-auto bg-primary text-on-primary hover:bg-on-primary-fixed-variant focus-visible:outline-primary">Continuar para a doação</a>
            @endif
        </section>
    @endif

    <section class="bg-on-surface text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="max-w-2xl">
                <h2 class="text-3xl sm:text-4xl font-extrabold tracking-tight">Conhece alguém que ajudaria?</h2>
                <p class="mt-3 text-lg text-white/90">Mande para a família, os amigos e os grupos. Muitas doações pequenas terminam uma sala.</p>
            </div>
            <a href="{{ $compartilhar }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} shrink-0 bg-[#25D366] text-on-surface hover:bg-[#1ebe5b] focus-visible:outline-white">Compartilhar no WhatsApp</a>
        </div>
    </section>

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

        })();
    </script>
    @if ($aberta)
        @include('components.doacao-script')
    @endif
@endsection

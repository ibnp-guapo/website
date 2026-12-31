@extends('layouts.app')

@section('title', 'Adoção missionária do Centro Educacional | IBNP Guapó')
@section('meta_description', 'Sua igreja ou sua família pode adotar o Centro Educacional de Guapó com uma doação mensal, a partir de R$ 20. Cancele quando quiser.')
@section('og_image', '/assets/images/centro/og-centro.jpg')
@section('og_image_alt', 'À esquerda, uma sala hoje, só no reboco. À direita, imagem ilustrativa da mesma sala pronta')

@php
    $campo = 'w-full px-4 py-3.5 rounded-xl border bg-surface-pure text-on-surface text-base focus:outline-none focus:ring-2 focus:ring-primary transition-all';
    $borda = static fn (string $nome): string => isset($erros[$nome]) ? 'border-error ring-1 ring-error' : 'border-outline';
    $botao = 'inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl text-lg font-extrabold shadow-md transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2';
    $aberta = $situacao === 'aberta';
    $opcoes = array_intersect_key([
        'cartao' => ['Cartão de crédito', 'Cobrado sozinho todo mês. Você digita o cartão uma vez, na página segura do Asaas.'],
        'pix_automatico' => ['Pix Automático', 'Você paga o primeiro mês e autoriza os próximos no aplicativo do banco.'],
        'mensal' => ['PIX ou boleto todo mês', 'Para igrejas e tesourarias. A cobrança chega por e-mail, e você paga a cada mês.'],
    ], array_flip($formas));
    $formaMarcada = isset($opcoes[$old['forma'] ?? '']) ? $old['forma'] : 'cartao';

    $falarComLideranca = 'https://wa.me/5562998700089?text=' . rawurlencode('Olá! Quero conversar com a liderança da IBNP sobre a adoção missionária do Centro Educacional.');
    // Não usa wa.me: no layout, esse endereço conta como conversão "Contato" no Google Ads
    $compartilhar = 'https://api.whatsapp.com/send?text=' . rawurlencode('A IBNP Guapó procura igrejas e pessoas para adotar o Centro Educacional, um projeto missionário, com uma doação mensal. Conheça: https://ibnpguapo.org.br/adocao-missionaria');
@endphp

@section('content')
    <section class="bg-on-surface text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
            <div class="space-y-6">
                <h1 class="text-4xl sm:text-6xl font-extrabold leading-[1.05] tracking-tight">Adote o <span class="text-surface-cream-warm">Centro Educacional</span></h1>
                <p class="text-lg sm:text-xl leading-relaxed text-white/90">Este prédio é um projeto missionário em Guapó: um templo e salas, ainda em acabamento, para as crianças da cidade lerem, estudarem e aprenderem música. Com uma doação mensal, sua igreja ou sua família ajuda a pagar por ele.</p>
                @if ($aberta)
                    <div>
                        <a href="#adotar" class="{{ $botao }} w-full sm:w-auto bg-primary text-on-primary hover:bg-on-primary-fixed-variant focus-visible:outline-white">Quero adotar</a>
                        <p class="mt-3 text-white/80">A partir de R$ 20 por mês. Cancele quando quiser.</p>
                    </div>
                @elseif ($situacao === 'em_breve')
                    <p class="text-xl font-extrabold text-surface-cream-warm">As adoções abrem em breve</p>
                @endif
            </div>
            <img src="/assets/images/centro/fachada.webp" alt="Fachada do prédio do Centro Educacional, em Guapó" width="800" height="719" class="w-full aspect-[4/3] object-cover rounded-3xl">
        </div>
    </section>

    <section aria-labelledby="titulo-barra" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16">
        @if ($progresso !== null)
            <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure border border-outline-variant/40 text-on-surface space-y-4">
                <h2 id="titulo-barra" class="text-2xl sm:text-3xl font-extrabold tracking-tight">Nossa meta é metade da parcela do prédio</h2>
                @include('components.adocao-progresso', ['a' => $progresso])
                <p class="text-sm text-on-surface-variant">A barra soma o último mês de cada adoção ativa, já sem a tarifa do pagamento. No cartão, o mês conta quando é aprovado, e o dinheiro chega à igreja algumas semanas depois.</p>
            </div>
        @else
            <div role="alert" class="p-6 rounded-2xl bg-error-container text-on-error-container">
                <h2 id="titulo-barra" class="text-xl font-extrabold">Adoção indisponível no momento</h2>
                <p class="mt-1">Não conseguimos carregar os dados agora. Tente novamente em alguns minutos.</p>
            </div>
        @endif
    </section>

    @if ($progresso !== null)
        <section aria-labelledby="titulo-historia" class="bg-surface-cream-warm/40">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-14 items-start">
                <div class="lg:col-span-7 space-y-4 text-lg leading-relaxed text-on-surface">
                    <h2 id="titulo-historia" class="text-3xl sm:text-4xl font-extrabold tracking-tight">Por que pedimos ajuda</h2>
                    <p>Em fevereiro de 2017, a igreja decidiu em assembleia fazer um consórcio para construir um novo templo e salas de aula. A primeira parcela era de R$ 3.277,78, e a igreja conseguia pagar.</p>
                    <p>O prédio foi erguido. Mas a parcela é reajustada todo ano e hoje está perto de {{ 'R$ ' . number_format(intdiv($progresso['parcela'], 100), 0, ',', '.') }}. Nesse tempo, membros se mudaram ou seguiram outros caminhos, e hoje menos pessoas contribuem.</p>
                    <p><strong>A igreja continua pagando a parte dela.</strong> Pedimos ajuda com a outra metade, até a última parcela, prevista para por volta de {{ $progresso['termino'] }}.</p>
                </div>
                <div class="lg:col-span-5 p-6 sm:p-8 rounded-3xl bg-surface-pure space-y-4">
                    <h2 class="text-2xl font-extrabold text-on-surface">Você estava aqui em 2017?</h2>
                    <p class="text-on-surface">Naquela assembleia, 44 pessoas votaram a favor deste projeto. Se você foi uma delas, obrigado: o prédio existe porque você acreditou.</p>
                    <p class="text-on-surface">Onde quer que você esteja hoje, esta história também é sua. Se quiser continuar fazendo parte dela, sua ajuda é bem-vinda, com o valor que couber no seu mês.</p>
                </div>
            </div>
        </section>
    @endif

    <section aria-labelledby="titulo-igrejas" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
        <div class="space-y-5">
            <h2 id="titulo-igrejas" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">Para a sua igreja adotar como missão</h2>
            <ul class="space-y-3 text-lg text-on-surface">
                @foreach (['A adoção pode ser feita com o CNPJ da igreja.', 'A tesouraria pode pagar por PIX ou boleto, com cobrança mensal por e-mail.', 'A liderança conversa com o seu conselho e apresenta os documentos do projeto.', 'O nome da sua igreja só aparece aqui se vocês autorizarem.'] as $item)
                    <li class="flex gap-3"><span class="material-symbols-outlined text-primary" aria-hidden="true">check_circle</span><span>{{ $item }}</span></li>
                @endforeach
            </ul>
            <a href="{{ $falarComLideranca }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} w-full sm:w-auto bg-[#25D366] text-on-surface hover:bg-[#1ebe5b] focus-visible:outline-primary">Falar com a liderança</a>
        </div>
        @include('components.antes-depois', ['imagem' => 'leitura', 'nome' => 'leitura', 'titulo' => 'Sala de leitura.'])
    </section>

    @if ($aberta)
        <div class="bg-surface-cream-warm/40">
            <section id="adotar" aria-labelledby="titulo-adotar" class="max-w-3xl mx-auto px-4 sm:px-6 py-12 md:py-16 scroll-mt-16">
                <form id="form-doacao" action="/adocao-missionaria/adotar" method="POST" data-rotulo="Adotar todo mês" data-rotulo-valor="Adotar com R$ {valor} por mês" data-rotulo-espera="Preparando..." class="space-y-7">
                    <h2 id="titulo-adotar" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">Com quanto você quer ajudar por mês?</h2>
                    @include('components.doacao-valor', ['minimo' => 20, 'ajudaValor' => 'O mesmo valor se repete todo mês, até você cancelar.'])

                    <fieldset class="space-y-3" @if (isset($erros['forma'])) aria-describedby="erro-forma" @endif>
                        <legend class="text-sm font-bold text-on-surface mb-3">Como você quer pagar?</legend>
                        @foreach ($opcoes as $forma => [$nome, $texto])
                            <label class="flex gap-4 p-4 rounded-2xl border-2 border-outline-variant bg-surface-pure cursor-pointer hover:border-primary has-[:checked]:border-primary has-[:checked]:bg-primary-fixed/30">
                                <input type="radio" name="forma" value="{{ $forma }}" @if ($forma === $formaMarcada) checked @endif required class="mt-1 w-5 h-5 shrink-0 accent-primary">
                                <span><span class="block text-lg font-bold text-on-surface">{{ $nome }}</span><span class="block text-on-surface-variant">{{ $texto }}</span></span>
                            </label>
                        @endforeach
                        @if (isset($erros['forma']))<p id="erro-forma" class="text-sm font-semibold text-error">{{ $erros['forma'] }}</p>@endif
                    </fieldset>

                    @include('components.doacao-dados', [
                        'rotuloEnvio' => 'Adotar todo mês',
                        'rotuloNome' => 'Nome da pessoa ou da igreja (opcional)',
                        'avisoDados' => 'Seus dados servem para criar a doação mensal. Eles são enviados ao Asaas, a empresa que processa o pagamento, e não ficam gravados neste site. O número do cartão é digitado só na página do Asaas.',
                    ])
                </form>
            </section>
        </div>
    @endif

    @if ($progresso !== null && $progresso['igrejas'] !== [])
        <section aria-labelledby="titulo-parceiras" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 space-y-6">
            <h2 id="titulo-parceiras" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">Igrejas que adotaram</h2>
            <ul class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach ($progresso['igrejas'] as $igreja)
                    <li class="p-5 rounded-2xl bg-surface-pure border border-outline-variant/40"><strong class="block text-lg text-on-surface">{{ $igreja['nome'] }}</strong><span class="text-on-surface-variant">{{ $igreja['cidade'] }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    <section aria-labelledby="titulo-perguntas" class="max-w-3xl mx-auto px-4 sm:px-6 py-12 md:py-16 space-y-6">
        <h2 id="titulo-perguntas" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">Perguntas comuns</h2>
        <dl class="space-y-6 text-on-surface">
            @foreach ([
                'Como eu cancelo?' => 'Quando quiser, sem multa e sem precisar explicar. Avise pelo WhatsApp (62) 99870-0089, e a igreja encerra a cobrança. A adoção é uma doação voluntária: não é dívida nem contrato.',
                'E se eu não conseguir pagar um mês?' => 'Não tem problema. A barra diminui, e você pode voltar no mês seguinte ou pedir para mudar o valor.',
                'Para onde vai o dinheiro?' => 'Para a parcela do consórcio que construiu o prédio, onde ficam o templo e as salas do Centro Educacional.',
                'Qual é a diferença para a campanha de materiais?' => 'A campanha do Centro Educacional compra piso, tinta e portas para terminar as salas, com doações de uma vez só. A adoção ajuda todo mês a pagar o prédio.',
            ] as $pergunta => $resposta)
                <div>
                    <dt class="text-lg font-bold">{{ $pergunta }}</dt>
                    <dd class="mt-1 text-on-surface-variant">{{ $resposta }}</dd>
                </div>
            @endforeach
        </dl>
        <p class="text-on-surface-variant">Prefere doar uma vez só? <a href="/centro-educacional" class="font-bold text-primary underline">Ajude a terminar as salas</a></p>
        <p class="text-on-surface-variant">Quem recebe é a Igreja Batista Nacional da Paz de Guapó, organização religiosa sem fins lucrativos, fundada em 1999, CNPJ 02.930.019/0001-62. <a href="/sobre" class="font-bold text-primary underline">Conheça a igreja</a></p>
    </section>

    <section class="bg-on-surface text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="max-w-2xl">
                <h2 class="text-3xl sm:text-4xl font-extrabold tracking-tight">Conhece uma igreja que adotaria?</h2>
                <p class="mt-3 text-lg text-white/90">Mande esta página para o pastor, o conselho ou o grupo de missões.</p>
            </div>
            <a href="{{ $compartilhar }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} shrink-0 bg-[#25D366] text-on-surface hover:bg-[#1ebe5b] focus-visible:outline-white">Compartilhar no WhatsApp</a>
        </div>
    </section>

    @if ($aberta)
        @include('components.doacao-script')
    @endif
@endsection

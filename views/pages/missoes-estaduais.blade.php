@extends('layouts.app')

@section('title', 'Missões Estaduais em Goiás: oferte por PIX | IBNP Guapó')
@section('meta_description', 'Ajude a sustentar missionários e a plantar igrejas em Goiás. Campanha de Missões Estaduais da IBNP Guapó com a CBN-GO. Oferte por PIX a partir de R$ 10.')
@section('og_image', '/assets/images/og-missoes-estaduais.jpg')
@section('og_image_alt', 'Goiás também é campo missionário. Missões Estaduais da IBNP Guapó')

@php
    $campo = 'w-full px-4 py-3.5 rounded-xl border bg-surface-pure text-on-surface text-base focus:outline-none focus:ring-2 focus:ring-primary transition-all';
    $borda = static fn (string $nome): string => isset($erros[$nome]) ? 'border-error ring-1 ring-error' : 'border-outline';
    $botao = 'inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl text-lg font-extrabold shadow-md transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2';
    $aberta = $situacao === 'aberta';

    // Não usa wa.me: no layout, esse endereço conta como conversão "Contato" no Google Ads
    $compartilhar = 'https://api.whatsapp.com/send?text=' . rawurlencode('Goiás também é campo missionário. Ajude a sustentar missionários e a plantar igrejas no nosso estado: https://ibnpguapo.org.br/missoes-estaduais');

    $perguntas = [
        'E se a campanha passar da meta?' => 'Continuamos recebendo até o último dia. Tudo o que entrar vai para Missões Estaduais.',
        'Por que a barra sobe um pouco menos do que eu ofertei?' => 'Cada PIX feito aqui tem uma tarifa do processador de pagamento. A barra mostra o valor que entrou de verdade na conta da igreja.',
        'Posso ofertar no culto?' => 'Sim. Avise que é para Missões Estaduais. Essas ofertas são somadas à barra quando a igreja atualiza o total.',
        'O que acontece depois do prazo?' => 'A página para de gerar PIX e mostra o total. Um PIX gerado antes e pago depois também vai para Missões Estaduais.',
    ];
@endphp

@section('content')
    <section class="bg-primary">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-20 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-14 items-center">
            <div class="lg:col-span-7 space-y-6 text-white">
                <h1 class="text-5xl sm:text-7xl font-extrabold leading-[1] tracking-tight">Goiás também é campo missionário</h1>
                <p class="text-lg sm:text-2xl leading-relaxed max-w-2xl">Sua oferta sustenta missionários que já estão no campo e ajuda a plantar novas igrejas no nosso estado.</p>
                @if ($aberta)
                    <div>
                        <a href="#doar" class="{{ $botao }} w-full sm:w-auto bg-white text-primary hover:bg-surface-cream-light focus-visible:outline-white">Quero ofertar</a>
                        <p class="mt-3">A partir de R$ 10, por PIX.</p>
                    </div>
                @elseif ($situacao === 'em_breve')
                    <p class="text-xl font-extrabold">As ofertas abrem em breve</p>
                @elseif ($situacao === 'encerrada')
                    <p class="text-xl font-extrabold">Campanha encerrada. Obrigado a cada pessoa que ofertou e orou.</p>
                @endif
            </div>

            <div class="lg:col-span-5">
                @if ($progresso !== null)
                    <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure space-y-4">
                        <h2 class="text-2xl font-extrabold text-on-surface">Missões Estaduais {{ $progresso['ano'] }}</h2>
                        @include('components.missoes-progresso', ['p' => $progresso])
                    </div>
                @else
                    <div role="alert" class="p-6 rounded-2xl bg-error-container text-on-error-container">
                        <h2 class="text-xl font-extrabold">Campanha indisponível no momento</h2>
                        <p class="mt-1">Não conseguimos carregar as ofertas agora. Tente novamente em alguns minutos.</p>
                    </div>
                @endif
            </div>
        </div>
    </section>

    <div class="bg-surface-cream-warm/40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-start">
            @if ($aberta)
                <section id="doar" aria-labelledby="titulo-doar" class="lg:col-span-7 scroll-mt-24">
                    <form id="form-doacao" action="/missoes-estaduais/doar" method="POST" class="space-y-7" data-rotulo="Ofertar com PIX" data-rotulo-valor="Ofertar R$ {valor} com PIX">
                        <h2 id="titulo-doar" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">Quanto você quer ofertar?</h2>
                        @include('components.doacao-valor', ['ajudaValor' => 'As contas dos botões já descontam a tarifa do PIX.'])
                        @include('components.doacao-dados', ['rotuloEnvio' => 'Ofertar com PIX'])
                    </form>
                </section>
            @endif

            <section aria-labelledby="titulo-uso" class="{{ $aberta ? 'lg:col-span-5' : 'lg:col-span-12' }} p-6 sm:p-8 rounded-3xl bg-surface-pure space-y-6 text-on-surface">
                <h2 id="titulo-uso" class="text-2xl font-extrabold">Para onde vai a sua oferta</h2>
                <div>
                    <h3 class="text-xl font-extrabold text-primary">Sustentar quem já foi</h3>
                    <p class="mt-1">Missionários que servem hoje em cidades de Goiás e precisam de apoio para continuar.</p>
                </div>
                <div>
                    <h3 class="text-xl font-extrabold text-primary">Plantar novas igrejas</h3>
                    <p class="mt-1">Começar o trabalho em lugares do estado que ainda precisam de uma igreja por perto.</p>
                </div>
                <p class="text-on-surface-variant">O PIX entra na conta da Igreja Batista Nacional da Paz de Guapó, CNPJ 02.930.019/0001-62, que repassa as ofertas à CBN-GO. <a href="/sobre" class="font-bold text-primary underline">Conheça a igreja</a></p>
            </section>
        </div>
    </div>

    @if ($progresso !== null)
        <section aria-labelledby="titulo-cidades" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-20 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-14">
            <div class="lg:col-span-5 space-y-4">
                <h2 id="titulo-cidades" class="text-3xl sm:text-5xl font-extrabold text-on-surface leading-[1.1] tracking-tight">Onde a missão já acontece</h2>
                <p class="text-lg text-on-surface-variant">Cidades com missões apoiadas pela nossa regional da Convenção Batista Nacional de Goiás. Ore por elas pelo nome.</p>
            </div>
            <ul class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-x-10">
                @foreach ($progresso['cidades'] as $cidade)
                    <li class="py-4 border-b-2 border-primary/20 text-2xl font-extrabold text-on-surface">{{ $cidade }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section aria-labelledby="titulo-cbn" class="bg-surface-cream-light border-y border-outline-variant/30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-10 lg:gap-14">
            <div class="space-y-4">
                <h2 id="titulo-cbn" class="text-3xl font-extrabold text-on-surface tracking-tight">Não fazemos isso sozinhos</h2>
                <p class="text-lg text-on-surface-variant">A IBNP faz parte da CBN-GO, que desde 1982 une igrejas batistas nacionais em Goiás. Todo ano, as igrejas ofertam juntas para Missões Estaduais. Nenhuma delas alcançaria o estado inteiro sozinha.</p>
                <p><a href="https://cbngo.org.br/igrejas" target="_blank" rel="noopener noreferrer" class="font-bold text-primary underline">Ver as igrejas da CBN-GO</a></p>
            </div>
            <div class="space-y-3">
                <h2 class="text-3xl font-extrabold text-on-surface tracking-tight">Perguntas</h2>
                @foreach ($perguntas as $pergunta => $resposta)
                    <details class="rounded-2xl bg-surface-pure border border-outline-variant/40 p-5">
                        <summary class="cursor-pointer font-bold text-on-surface">{{ $pergunta }}</summary>
                        <p class="mt-3 text-on-surface-variant">{{ $resposta }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    @if ($situacao !== 'encerrada')
        <section class="bg-on-surface text-white">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 flex flex-col md:flex-row md:items-center justify-between gap-6">
                <div class="max-w-2xl">
                    <h2 class="text-3xl sm:text-4xl font-extrabold tracking-tight">Convide mais gente para ofertar</h2>
                    <p class="mt-3 text-lg text-white/90">Envie a campanha para a família, os amigos e os grupos da igreja.</p>
                </div>
                <a href="{{ $compartilhar }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} shrink-0 bg-[#25D366] text-on-surface hover:bg-[#1ebe5b] focus-visible:outline-white">Compartilhar no WhatsApp</a>
            </div>
        </section>
    @endif

    @if ($aberta)
        @include('components.doacao-script')
    @endif
@endsection

@extends('layouts.app')

@section('title', 'Doe uma cesta básica | IBNP Guapó')
@section('meta_description', 'Ajude famílias cadastradas no CRAS de Guapó. A cada 10 cestas básicas completadas, a igreja compra, doa e recomeça. Doe por PIX a partir de R$ 10.')
@section('og_image', '/assets/images/og-cestas-basicas.jpg')
@section('og_image_alt', 'Ajude a colocar comida na mesa. Campanha de cestas básicas da IBNP Guapó')

@php
    $campo = 'w-full px-4 py-3.5 rounded-xl border bg-surface-pure text-on-surface text-base focus:outline-none focus:ring-2 focus:ring-primary transition-all';
    $borda = static fn (string $nome): string => isset($erros[$nome]) ? 'border-error ring-1 ring-error' : 'border-outline';
    $botao = 'inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl text-lg font-extrabold shadow-md transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2';
    $aberta = $situacao === 'aberta';
    $faltam = $progresso === null ? 0 : $progresso['cestas'] - intdiv($progresso['total']['creditado'], $progresso['preco']);

    // Não usa wa.me: no layout, esse endereço conta como conversão "Contato" no Google Ads
    $compartilhar = 'https://api.whatsapp.com/send?text=' . rawurlencode('Ajude a colocar comida na mesa de famílias cadastradas no CRAS de Guapó. Campanha de cestas básicas da IBNP: https://ibnpguapo.org.br/cestas-basicas');
@endphp

@section('content')
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-14 items-center">
        <div class="space-y-6">
            <h1 class="text-4xl sm:text-6xl font-extrabold text-on-surface leading-[1.05] tracking-tight">Ajude a colocar <span class="text-primary">comida na mesa</span></h1>
            <p class="text-lg sm:text-xl leading-relaxed text-on-surface-variant">Cada cesta básica vai para uma família em vulnerabilidade cadastrada no CRAS de Guapó.</p>
            @if ($aberta)
                <div>
                    <a href="#doar" class="{{ $botao }} w-full sm:w-auto bg-primary text-on-primary hover:bg-on-primary-fixed-variant focus-visible:outline-primary">Quero ajudar</a>
                    <p class="mt-3 text-on-surface-variant">A partir de R$ 10, por PIX.</p>
                </div>
            @elseif ($situacao === 'em_breve')
                <p class="text-xl font-extrabold text-primary">As doações abrem em breve</p>
            @endif
        </div>

        @if ($progresso !== null)
            <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure border border-outline-variant/40 space-y-4">
                <h2 class="text-2xl font-extrabold text-on-surface">{{ $faltam === 1 ? 'Falta 1 cesta' : "Faltam {$faltam} cestas" }} para a próxima entrega</h2>
                @include('components.cestas-progresso', ['p' => $progresso])
            </div>
        @else
            <div role="alert" class="p-6 rounded-2xl bg-error-container text-on-error-container">
                <h2 class="text-xl font-extrabold">Campanha indisponível no momento</h2>
                <p class="mt-1">Não conseguimos carregar as doações agora. Tente novamente em alguns minutos.</p>
            </div>
        @endif
    </section>

    <section aria-labelledby="titulo-video" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12 md:pb-16 grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-14 items-center">
        <div class="lg:col-span-5 space-y-3">
            <h2 id="titulo-video" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">20 cestas já chegaram a famílias de Guapó</h2>
            <p class="text-lg text-on-surface-variant">Foi no Natal Sem Fome, em dezembro de 2026, com as doações da igreja e da comunidade. Veja em 1 minuto. Agora queremos fazer isso o ano todo.</p>
        </div>
        <div class="lg:col-span-7">
            @include('components.video-youtube', ['video' => 'r2M6IOjUKc0', 'titulo' => 'Natal Sem Fome, 20 cestas básicas para famílias de Guapó'])
        </div>
    </section>

    <div class="bg-surface-cream-warm/40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-start">
            @if ($aberta)
                <section id="doar" aria-labelledby="titulo-doar" class="lg:col-span-7">
                    <form id="form-doacao" action="/cestas-basicas/doar" method="POST" class="space-y-7">
                        <h2 id="titulo-doar" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">Quanto você quer doar?</h2>
                        @include('components.doacao-valor', ['ajudaValor' => 'A cesta custa R$ 65. Os R$ 2 a mais cobrem a tarifa do PIX, para a cesta ficar completa.'])
                        @include('components.doacao-dados')
                    </form>
                </section>
            @endif

            <section aria-labelledby="titulo-uso" class="{{ $aberta ? 'lg:col-span-5' : 'lg:col-span-12' }} p-6 sm:p-8 rounded-3xl bg-surface-pure space-y-5">
                <h2 id="titulo-uso" class="text-2xl font-extrabold text-on-surface">O que acontece com a sua doação</h2>
                <ol class="space-y-4 text-on-surface">
                    @foreach (['O PIX entra na conta da igreja, e a barra sobe com o valor recebido, já sem a tarifa do banco.', 'Quando a meta de 10 cestas é atingida, a igreja compra as cestas.', 'As cestas são doadas a famílias cadastradas no CRAS de Guapó.', 'A contagem recomeça. O que passou da meta já vale para as próximas cestas.'] as $passo)
                        <li class="flex gap-3"><span class="shrink-0 w-8 h-8 rounded-full bg-primary text-on-primary font-extrabold flex items-center justify-center" aria-hidden="true">{{ $loop->iteration }}</span><span class="pt-1">{{ $passo }}</span></li>
                    @endforeach
                </ol>
                @if ($progresso !== null && $progresso['cestas_completadas'] > 0)
                    <p class="p-4 rounded-2xl bg-surface-cream-warm/60 text-on-surface"><strong class="text-2xl font-extrabold">{{ $progresso['cestas_completadas'] }}</strong> {{ $progresso['cestas_completadas'] === 1 ? 'cesta completada' : 'cestas completadas' }} desde o começo da campanha.</p>
                @endif
                @if ($progresso !== null && $progresso['entregas'] !== [])
                    <div class="space-y-2">
                        <h3 class="text-lg font-bold text-on-surface">Entregas já feitas</h3>
                        <ul class="space-y-1 text-on-surface-variant">
                            @foreach (array_reverse($progresso['entregas']) as $entrega)
                                <li>{{ implode('/', array_reverse(explode('-', $entrega['data']))) }}: {{ $entrega['cestas'] }} cestas</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <p class="text-on-surface-variant">A campanha é da Igreja Batista Nacional da Paz de Guapó, organização religiosa sem fins lucrativos, fundada em 1999, CNPJ 02.930.019/0001-62. Como igreja, tem imunidade tributária (Constituição, art. 150, VI, b). <a href="/sobre" class="font-bold text-primary underline">Conheça a igreja</a></p>
            </section>
        </div>
    </div>

    <section class="bg-on-surface text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="max-w-2xl">
                <h2 class="text-3xl sm:text-4xl font-extrabold tracking-tight">Dez pessoas completam dez cestas</h2>
                <p class="mt-3 text-lg text-white/90">Convide a família, os amigos e os grupos para doar uma cesta também.</p>
            </div>
            <a href="{{ $compartilhar }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} shrink-0 bg-[#25D366] text-on-surface hover:bg-[#1ebe5b] focus-visible:outline-white">Compartilhar no WhatsApp</a>
        </div>
    </section>

    @if ($aberta)
        @include('components.doacao-script')
    @endif
@endsection

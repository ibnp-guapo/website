{{-- Página comum às campanhas de Missões Estaduais e Mundiais (Spec 30).
     A página filha define $titulo, $chamada, $fundo, $textoBotao, $parceira e $textoCompartilhar, e as seções uso, lugares e parceira --}}
@extends('layouts.app')

@php
    $campo = 'w-full px-4 py-3.5 rounded-xl border bg-surface-pure text-on-surface text-base focus:outline-none focus:ring-2 focus:ring-primary transition-all';
    $borda = static fn (string $nome): string => isset($erros[$nome]) ? 'border-error ring-1 ring-error' : 'border-outline';
    $botao = 'inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl text-lg font-extrabold shadow-md transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2';
    $aberta = $situacao === 'aberta';

    // Não usa wa.me: no layout, esse endereço conta como conversão "Contato" no Google Ads
    $compartilhar = 'https://api.whatsapp.com/send?text=' . rawurlencode("{$textoCompartilhar}: https://ibnpguapo.org.br{$rota}");

    $perguntas = [
        'E se a campanha passar da meta?' => "Continuamos recebendo até o último dia. Tudo o que entrar vai para {$nome}.",
        'Por que a barra sobe um pouco menos do que eu ofertei?' => 'Cada PIX feito aqui tem uma tarifa do processador de pagamento. A barra mostra o valor que entrou de verdade na conta da igreja.',
        'Posso ofertar no culto?' => "Sim. Avise que é para {$nome}. Essas ofertas são somadas à barra quando a igreja atualiza o total.",
        'O que acontece depois do prazo?' => "A página para de gerar PIX e mostra o total. Um PIX gerado antes e pago depois também vai para {$nome}.",
    ];
@endphp

@section('content')
    <section class="{{ $fundo }}">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-20 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-14 items-center">
            <div class="lg:col-span-7 space-y-6 text-white">
                <h1 class="text-5xl sm:text-7xl font-extrabold leading-[1] tracking-tight">{{ $titulo }}</h1>
                <p class="text-lg sm:text-2xl leading-relaxed max-w-2xl">{{ $chamada }}</p>
                @if ($aberta)
                    <div>
                        <a href="#doar" class="{{ $botao }} w-full sm:w-auto {{ $textoBotao }} focus-visible:outline-white">Quero ofertar</a>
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
                        <h2 class="text-2xl font-extrabold text-on-surface">{{ $nome }} {{ $progresso['ano'] }}</h2>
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
                    <form id="form-doacao" action="{{ $rota }}/doar" method="POST" class="space-y-7" data-rotulo="Ofertar com PIX" data-rotulo-valor="Ofertar R$ {valor} com PIX">
                        <h2 id="titulo-doar" class="text-3xl sm:text-4xl font-extrabold text-on-surface tracking-tight">Quanto você quer ofertar?</h2>
                        @include('components.doacao-valor', ['ajudaValor' => 'As contas dos botões já descontam a tarifa do PIX.'])
                        @include('components.doacao-dados', ['rotuloEnvio' => 'Ofertar com PIX'])
                    </form>
                </section>
            @endif

            <section aria-labelledby="titulo-uso" class="{{ $aberta ? 'lg:col-span-5' : 'lg:col-span-12' }} p-6 sm:p-8 rounded-3xl bg-surface-pure space-y-6 text-on-surface">
                <h2 id="titulo-uso" class="text-2xl font-extrabold">Para onde vai a sua oferta</h2>
                @yield('uso')
                <p class="text-on-surface-variant">O PIX entra na conta da Igreja Batista Nacional da Paz de Guapó, CNPJ 02.930.019/0001-62, que repassa as ofertas à {{ $parceira }}. <a href="/sobre" class="font-bold text-primary underline">Conheça a igreja</a></p>
            </section>
        </div>
    </div>

    @yield('lugares')

    <section aria-labelledby="titulo-cbn" class="bg-surface-cream-light border-y border-outline-variant/30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-2 gap-10 lg:gap-14">
            <div class="space-y-4">
                @yield('parceira')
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

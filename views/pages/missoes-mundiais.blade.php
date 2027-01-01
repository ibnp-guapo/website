@extends('layouts.missoes')

@section('title', 'Missões Mundiais com a JAMI: oferte por PIX | IBNP Guapó')
@section('meta_description', 'Ajude a manter missionários batistas nacionais em outros países. Campanha de Missões Mundiais da IBNP Guapó com a JAMI. Oferte por PIX a partir de R$ 10.')
@section('og_image', '/assets/images/og-missoes-mundiais.jpg')
@section('og_image_alt', 'De Guapó até os confins da terra. Missões Mundiais da IBNP Guapó')

@php
    $titulo = 'De Guapó até os confins da terra';
    $chamada = 'Sua oferta ajuda a enviar e manter missionários batistas nacionais em mais de 20 países.';
    $fundo = 'bg-on-surface';
    $textoBotao = 'bg-primary text-on-primary hover:bg-on-primary-fixed-variant';
    $parceira = 'JAMI';
    $textoCompartilhar = 'De Guapó até os confins da terra. Ajude a enviar e manter missionários em outros países';
@endphp

@section('uso')
    <div>
        <h3 class="text-xl font-extrabold text-primary">Enviar e manter missionários</h3>
        <p class="mt-1">Muitos deixaram o Brasil para viver o evangelho junto de outro povo, e precisam de sustento para continuar lá.</p>
    </div>
    <div>
        <h3 class="text-xl font-extrabold text-primary">Apoiar projetos no campo</h3>
        <p class="mt-1">Educação, saúde, serviço às comunidades, formação de líderes e plantação de igrejas.</p>
    </div>
@endsection

@section('lugares')
    @if ($progresso !== null)
        <section aria-labelledby="titulo-paises" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-20 space-y-10">
            <div class="max-w-3xl space-y-4">
                <h2 id="titulo-paises" class="text-3xl sm:text-5xl font-extrabold text-on-surface leading-[1.1] tracking-tight">Escolha um país e ore por ele</h2>
                <p class="text-lg text-on-surface-variant">Estes são alguns dos países onde a JAMI tem missionários. <a href="https://jami.com.br/missionarios/" target="_blank" rel="noopener noreferrer" class="font-bold text-primary underline">Conheça os missionários</a></p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-10 gap-y-10">
                @foreach ($progresso['lugares'] as $continente => $paises)
                    <div>
                        <h3 class="pb-3 border-b-4 border-primary text-lg font-bold text-primary">{{ $continente }}</h3>
                        <ul>
                            @foreach ($paises as $pais)
                                <li class="py-3 border-b border-outline-variant/50 text-xl font-extrabold text-on-surface">{{ $pais }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
@endsection

@section('parceira')
                <h2 id="titulo-cbn" class="text-3xl font-extrabold text-on-surface tracking-tight">Quem envia os missionários</h2>
                <p class="text-lg text-on-surface-variant">A JAMI, Junta Administrativa de Missões, é a agência missionária da Convenção Batista Nacional, da qual a IBNP faz parte. Desde 1995, ela envia e acompanha missionários em outros países, com a oferta de igrejas de todo o Brasil.</p>
                <p><a href="https://jami.com.br/" target="_blank" rel="noopener noreferrer" class="font-bold text-primary underline">Conhecer a JAMI</a></p>
@endsection

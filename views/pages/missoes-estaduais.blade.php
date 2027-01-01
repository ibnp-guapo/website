@extends('layouts.missoes')

@section('title', 'Missões Estaduais em Goiás: oferte por PIX | IBNP Guapó')
@section('meta_description', 'Ajude a sustentar missionários e a plantar igrejas em Goiás. Campanha de Missões Estaduais da IBNP Guapó com a CBN-GO. Oferte por PIX a partir de R$ 10.')
@section('og_image', '/assets/images/og-missoes-estaduais.jpg')
@section('og_image_alt', 'Goiás também é campo missionário. Missões Estaduais da IBNP Guapó')

@php
    $titulo = 'Goiás também é campo missionário';
    $chamada = 'Sua oferta sustenta missionários que já estão no campo e ajuda a plantar novas igrejas no nosso estado.';
    $fundo = 'bg-primary';
    $textoBotao = 'bg-white text-primary hover:bg-surface-cream-light';
    $parceira = 'CBN-GO';
    $textoCompartilhar = 'Goiás também é campo missionário. Ajude a sustentar missionários e a plantar igrejas no nosso estado';
@endphp

@section('uso')
    <div>
        <h3 class="text-xl font-extrabold text-primary">Sustentar quem já foi</h3>
        <p class="mt-1">Missionários que servem hoje em cidades de Goiás e precisam de apoio para continuar.</p>
    </div>
    <div>
        <h3 class="text-xl font-extrabold text-primary">Plantar novas igrejas</h3>
        <p class="mt-1">Começar o trabalho em lugares do estado que ainda precisam de uma igreja por perto.</p>
    </div>
@endsection

@section('lugares')
    @if ($progresso !== null)
        <section aria-labelledby="titulo-cidades" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 md:py-20 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-14">
            <div class="lg:col-span-5 space-y-4">
                <h2 id="titulo-cidades" class="text-3xl sm:text-5xl font-extrabold text-on-surface leading-[1.1] tracking-tight">Onde a missão já acontece</h2>
                <p class="text-lg text-on-surface-variant">Cidades com missões apoiadas pela nossa regional da Convenção Batista Nacional de Goiás. Ore por elas pelo nome.</p>
            </div>
            <ul class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-x-10">
                @foreach ($progresso['lugares'] as $cidade)
                    <li class="py-4 border-b-2 border-primary/20 text-2xl font-extrabold text-on-surface">{{ $cidade }}</li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection

@section('parceira')
                <h2 id="titulo-cbn" class="text-3xl font-extrabold text-on-surface tracking-tight">Não fazemos isso sozinhos</h2>
                <p class="text-lg text-on-surface-variant">A IBNP faz parte da CBN-GO, que desde 1982 une igrejas batistas nacionais em Goiás. Todo ano, as igrejas ofertam juntas para Missões Estaduais. Nenhuma delas alcançaria o estado inteiro sozinha.</p>
                <p><a href="https://cbngo.org.br/igrejas" target="_blank" rel="noopener noreferrer" class="font-bold text-primary underline">Ver as igrejas da CBN-GO</a></p>
@endsection

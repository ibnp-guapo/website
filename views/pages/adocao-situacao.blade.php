@extends('layouts.app')

@section('title', 'Sua adoção do Centro Educacional | IBNP Guapó')
@section('meta_description', 'Situação da sua doação mensal para o Centro Educacional.')

@php
    $botao = 'inline-flex items-center justify-center gap-2 w-full px-6 py-4 rounded-xl text-base font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
    $titulo = 'text-2xl sm:text-3xl font-extrabold text-on-surface';
    $compartilhar = 'https://api.whatsapp.com/send?text=' . rawurlencode('Eu adotei o Centro Educacional da IBNP Guapó, um projeto missionário, com uma doação mensal. Conheça e ajude também: https://ibnpguapo.org.br/adocao-missionaria');
    $semAutorizacao = in_array($autorizacao, ['REFUSED', 'CANCELLED', 'EXPIRED'], true);
@endphp

@section('content')
    <div class="max-w-xl mx-auto px-4 sm:px-6 py-10 md:py-14">
        <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure border border-outline-variant/40 shadow-sm space-y-6 text-center">
            @if ($ambienteDeTeste)
                <p class="p-4 rounded-2xl bg-error-container text-on-error-container font-bold">Ambiente de teste: não faça pagamentos reais.</p>
            @endif

            @if ($situacao === 'devolvida')
                <h1 class="{{ $titulo }}">Este pagamento foi devolvido</h1>
                <p class="text-on-surface-variant">O valor de {{ $valor }} não conta mais na barra.</p>
            @elseif ($situacao === 'aprovada')
                <h1 class="{{ $titulo }}">Você adotou o Centro Educacional. Muito obrigado!</h1>
                @if ($forma === 'mensal')
                    <p class="text-on-surface-variant">Recebemos o primeiro mês, de {{ $valor }}. A cobrança dos próximos chega no seu e-mail, enviada pelo Asaas.</p>
                @elseif ($forma === 'pix_automatico' && $semAutorizacao)
                    <p role="alert" class="p-4 rounded-2xl bg-surface-cream-warm/60 text-on-surface text-left">Recebemos o primeiro mês, de {{ $valor }}, mas a autorização dos próximos não está ativa no seu banco. Para continuar, <a href="{{ $rota }}#adotar" class="font-bold text-primary underline">escolha outra forma de pagamento</a> no mês que vem.</p>
                @elseif ($forma === 'pix_automatico')
                    <p class="text-on-surface-variant">Recebemos o primeiro mês, de {{ $valor }}. {{ $autorizacao === 'ACTIVE' ? 'Os próximos saem da sua conta sozinhos.' : 'Falta o seu banco confirmar a autorização dos próximos. Se não confirmar, esta página avisa.' }}</p>
                @else
                    <p class="text-on-surface-variant">O primeiro mês, de {{ $valor }}, foi aprovado. Os próximos serão cobrados no mesmo cartão.</p>
                @endif
                <p class="text-on-surface-variant">Para cancelar ou mudar o valor, fale com a igreja pelo WhatsApp (62) 99870-0089.</p>
                <a href="{{ $compartilhar }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} bg-[#25D366] text-on-surface hover:bg-[#1ebe5b]">Compartilhar no WhatsApp</a>
            @elseif ($forma === 'cartao')
                <h1 class="{{ $titulo }}">Estamos esperando a confirmação do cartão</h1>
                <p class="text-on-surface-variant">Costuma levar menos de um minuto. Deixe esta página aberta: ela se atualiza sozinha. Se você não terminou o pagamento, volte e comece de novo.</p>
            @elseif ($forma === 'mensal' && $linkCobranca !== null)
                <h1 class="{{ $titulo }}">Falta pagar o primeiro mês</h1>
                <p class="text-on-surface-variant">Abra a cobrança de {{ $valor }} e pague com PIX ou boleto. As próximas chegam no seu e-mail, uma por mês.</p>
                <a href="{{ $linkCobranca }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} bg-primary text-on-primary hover:bg-on-primary-fixed-variant">Abrir a cobrança</a>
                <p class="text-sm text-text-muted">Depois de pagar, volte a esta página. O PIX aparece em instantes, e o boleto pode levar até 3 dias úteis.</p>
            @elseif ($forma === 'pix_automatico' && $semAutorizacao)
                <h1 class="{{ $titulo }}">Este código não vale mais</h1>
                <p class="text-on-surface-variant">Nada foi cobrado. Volte e comece de novo para receber outro código.</p>
            @elseif ($qrCode !== null)
                <h1 class="{{ $titulo }}">Pague o primeiro mês e autorize os próximos</h1>
                <p class="text-on-surface-variant">Leia o QR Code ou cole o código no aplicativo do seu banco. Ele mostra o pagamento de {{ $valor }} e pede a autorização do Pix Automático.</p>
                <img src="data:image/png;base64,{{ $qrCode['encodedImage'] }}" alt="QR Code do Pix Automático de {{ $valor }} por mês" width="256" height="256" class="mx-auto w-64 h-64 object-contain bg-white">
                @include('components.pix-copiar', ['codigo' => $qrCode['payload']])
                <p class="text-sm text-text-muted">O código vale por 24 horas. Depois de pagar, volte a esta página: ela se atualiza sozinha.</p>
            @else
                <h1 class="{{ $titulo }}">A cobrança ainda não carregou</h1>
                <p role="alert" class="text-on-surface-variant">Tente de novo em instantes. Isso não cria outra doação.</p>
                <a href="{{ $rota }}/{{ $id }}" class="{{ $botao }} bg-primary text-on-primary hover:bg-on-primary-fixed-variant">Tentar de novo</a>
            @endif

            <p><a href="{{ $rota }}" class="font-bold text-primary underline">Voltar para a adoção</a></p>
        </div>
    </div>

    @if ($conversao !== null)
        {{-- Conversão "Doação" (Google Ads). O transaction_id evita contar de novo ao recarregar --}}
        <script>gtag('event', 'conversion', {{ \Illuminate\Support\Js::from($conversao) }});</script>
    @endif
    @if ($situacao === 'pendente')
        @include('components.espera-pagamento', ['consulta' => "{$rota}/{$id}/situacao"])
    @endif
@endsection

@extends('layouts.app')

@section('title', 'PIX da sua doação | Centro Educacional - IBNP Guapó')
@section('meta_description', 'QR Code e código PIX da sua doação para terminar as salas do Centro Educacional.')

@php
    $botao = 'inline-flex items-center justify-center gap-2 w-full px-6 py-4 rounded-xl text-base font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp

@section('content')
    <div class="max-w-xl mx-auto px-4 sm:px-6 py-10 md:py-14">
        <div class="p-6 sm:p-8 rounded-3xl bg-surface-pure border border-outline-variant/40 shadow-sm space-y-6 text-center">
            @if ($ambienteDeTeste)
                <p class="p-4 rounded-2xl bg-error-container text-on-error-container font-bold">Ambiente de teste: não faça pagamentos reais.</p>
            @endif

            @if ($estado === 'estornada')
                <h1 class="text-2xl sm:text-3xl font-extrabold text-on-surface">Esta doação foi devolvida</h1>
                <p class="text-on-surface-variant">O valor de {{ $valor }} foi estornado e não conta mais nas barras da campanha.</p>
            @elseif ($estado !== 'pendente')
                <h1 class="text-2xl sm:text-3xl font-extrabold text-on-surface">Recebemos sua doação. Muito obrigado!</h1>
                <p class="text-on-surface-variant">O PIX de {{ $valor }} entrou na conta da igreja, e as barras da campanha já foram atualizadas.</p>
                <p class="text-on-surface">Agora ajude a campanha a chegar a mais gente:</p>
                <a href="https://api.whatsapp.com/send?text={{ rawurlencode('Eu ajudei a terminar o Centro Educacional da IBNP Guapó. Veja como as salas vão ficar e ajude também: https://ibnpguapo.org.br/centro-educacional') }}" target="_blank" rel="noopener noreferrer" class="{{ $botao }} bg-[#25D366] text-on-surface hover:bg-[#1ebe5b]">Compartilhar no WhatsApp</a>
            @elseif ($qrCode === null)
                <h1 class="text-2xl sm:text-3xl font-extrabold text-on-surface">O QR Code ainda não carregou</h1>
                <p role="alert" class="text-on-surface-variant">Sua cobrança de {{ $valor }} foi criada, mas não conseguimos mostrar o código agora. Tente de novo em instantes. Isso não gera outra cobrança.</p>
                <a href="/centro-educacional/pix/{{ $id }}" class="{{ $botao }} bg-primary text-on-primary hover:bg-on-primary-fixed-variant">Tentar de novo</a>
            @else
                <h1 class="text-2xl sm:text-3xl font-extrabold text-on-surface">Pague {{ $valor }} com PIX</h1>
                <p class="text-on-surface-variant">No aplicativo do seu banco, leia o QR Code ou cole o código PIX.</p>
                <img src="data:image/png;base64,{{ $qrCode['encodedImage'] }}" alt="QR Code PIX da doação de {{ $valor }}" width="256" height="256" class="mx-auto w-64 h-64 object-contain bg-white">
                <div class="space-y-3 text-left">
                    <label for="codigo-pix" class="block text-sm font-bold text-on-surface">Código PIX copia-e-cola</label>
                    <textarea id="codigo-pix" readonly rows="4" class="w-full px-4 py-3 rounded-xl border border-outline bg-surface-cream-light text-on-surface text-sm break-all focus:outline-none focus:ring-2 focus:ring-primary">{{ $qrCode['payload'] }}</textarea>
                    <button type="button" id="copiar-pix" class="{{ $botao }} bg-primary text-on-primary hover:bg-on-primary-fixed-variant">
                        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">content_copy</span>
                        Copiar código PIX
                    </button>
                    <p id="aviso-copia" role="status" class="text-sm font-semibold text-on-surface text-center"></p>
                </div>
                @if ($validade)
                    <p class="text-sm text-text-muted">Código válido até {{ $validade }}.</p>
                @endif
                <p class="text-sm text-text-muted">A barra sobe quando o PIX entra na conta da igreja. Ela mostra o valor recebido, já sem a tarifa do banco.</p>
                <a href="/centro-educacional/pix/{{ $id }}" class="{{ $botao }} border border-outline text-on-surface hover:bg-surface-cream-warm/50">Já paguei, atualizar</a>
            @endif

            <p><a href="/centro-educacional" class="font-bold text-primary underline">Voltar para a campanha</a></p>
        </div>
    </div>

    <script>
        (function () {
            var botao = document.getElementById('copiar-pix');
            if (!botao) { return; }
            var codigo = document.getElementById('codigo-pix');
            var aviso = document.getElementById('aviso-copia');
            botao.addEventListener('click', function () {
                function copiado() { aviso.textContent = 'Código copiado. Agora cole no aplicativo do seu banco.'; }
                function manual() {
                    codigo.focus();
                    codigo.select();
                    var ok = false;
                    try { ok = document.execCommand('copy'); } catch (e) {}
                    if (ok) { copiado(); } else { aviso.textContent = 'Não foi possível copiar sozinho. Selecione o código e copie.'; }
                }
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(codigo.value).then(copiado, manual);
                } else {
                    manual();
                }
            });
        })();
    </script>
@endsection

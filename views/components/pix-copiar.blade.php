{{-- Código PIX copia-e-cola com botão. Parâmetros: $codigo e $botao (classes, da página) --}}
<div class="space-y-3 text-left">
    <label for="codigo-pix" class="block text-sm font-bold text-on-surface">Código PIX copia-e-cola</label>
    <textarea id="codigo-pix" readonly rows="4" class="w-full px-4 py-3 rounded-xl border border-outline bg-surface-cream-light text-on-surface text-sm break-all focus:outline-none focus:ring-2 focus:ring-primary">{{ $codigo }}</textarea>
    <button type="button" id="copiar-pix" class="{{ $botao }} bg-primary text-on-primary hover:bg-on-primary-fixed-variant">
        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">content_copy</span>
        Copiar código PIX
    </button>
    <p id="aviso-copia" role="status" class="text-sm font-semibold text-on-surface text-center"></p>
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

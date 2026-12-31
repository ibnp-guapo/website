{{-- Comportamento do formulário das campanhas. Funciona com ou sem escolha de destino --}}
<script>
    (function () {
        var form = document.getElementById('form-doacao');
        if (!form) { return; }

        var destinos = Array.prototype.slice.call(document.querySelectorAll('[name="destino"]'));
        var valor = document.getElementById('valor');
        var botoes = Array.prototype.slice.call(document.querySelectorAll('[data-valor]'));
        var enviar = form.querySelector('[type="submit"]');
        var rotulo = enviar.querySelector('[data-rotulo]');
        var antesDaPorta = null;

        function marcado() {
            return destinos.filter(function (d) { return d.checked; })[0];
        }
        function atualizar() {
            var destino = marcado();
            if (destino) {
                document.getElementById('destino-escolhido').textContent = 'Sua doação vai para: ' + destino.dataset.nome;
            }
            var texto = valor.value.trim().replace(/^R\$\s*/, '');
            botoes.forEach(function (b) {
                b.setAttribute('aria-pressed', texto.replace(/,00$/, '') === b.dataset.valor ? 'true' : 'false');
            });
            rotulo.textContent = /^\d[\d.]*(,\d{1,2})?$/.test(texto) ? 'Doar R$ ' + texto + ' com PIX' : 'Doar com PIX';
        }

        botoes.forEach(function (b) {
            b.addEventListener('click', function () {
                valor.value = b.dataset.valor;
                // A porta tem destino próprio; ao trocar de valor, volta para o destino anterior
                if (b.dataset.destino) {
                    antesDaPorta = antesDaPorta || marcado();
                    destinos.filter(function (d) { return d.value === b.dataset.destino; })[0].checked = true;
                } else if (antesDaPorta) {
                    antesDaPorta.checked = true;
                    antesDaPorta = null;
                }
                atualizar();
            });
        });
        document.getElementById('outro-valor').addEventListener('click', function () {
            valor.value = '';
            atualizar();
            valor.focus();
        });
        valor.addEventListener('input', atualizar);

        destinos.forEach(function (d) {
            d.addEventListener('change', function () { antesDaPorta = null; atualizar(); });
            // Clique com o mouse ou o dedo leva ao formulário; pelo teclado, a pessoa continua na lista
            d.addEventListener('click', function (e) {
                if (e.detail > 0) { document.getElementById('doar').scrollIntoView(); }
            });
        });
        document.getElementById('valores-sugeridos').hidden = false;

        form.addEventListener('submit', function () {
            enviar.disabled = true;
            rotulo.textContent = 'Gerando o PIX...';
        });
        // Também ao voltar pelo navegador, quando o botão precisa funcionar de novo
        window.addEventListener('pageshow', function () {
            enviar.disabled = false;
            atualizar();
        });
        atualizar();

        var resumo = document.getElementById('resumo-erros');
        if (resumo) { resumo.focus(); }
    })();
</script>

{{-- Atualiza a página quando o pagamento é confirmado. Parâmetro: $consulta (endereço que responde {pendente}) --}}
<script>
    // Confere o pagamento a cada 5 segundos, por até 30 minutos, só com a página à vista
    (function () {
        var restantes = 360;
        var consultando = false;
        function conferir() {
            if (document.hidden || consultando || restantes <= 0) { return; }
            restantes--;
            consultando = true;
            fetch('{{ $consulta }}', { cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d.pendente === false) { location.reload(); } })
                .catch(function () {})
                .then(function () { consultando = false; });
        }
        setInterval(conferir, 5000);
        document.addEventListener('visibilitychange', conferir);
    })();
</script>

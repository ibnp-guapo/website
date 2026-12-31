{{-- Vídeo do YouTube, carregado só no clique para não pesar a página. Parâmetros: $video (id) e $titulo --}}
<div class="relative w-full aspect-video rounded-3xl overflow-hidden bg-on-surface elevation-warm-2" data-youtube="{{ $video }}">
    <a href="https://www.youtube.com/watch?v={{ $video }}" target="_blank" rel="noopener noreferrer" class="group absolute inset-0 flex items-end justify-end p-4 sm:p-6" aria-label="Assistir ao vídeo: {{ $titulo }}">
        <img src="https://i.ytimg.com/vi/{{ $video }}/maxresdefault.jpg" alt="" width="1280" height="720" loading="lazy" decoding="async" class="absolute inset-0 w-full h-full object-cover">
        <span class="relative flex items-center justify-center w-16 h-16 sm:w-20 sm:h-20 rounded-full bg-primary text-on-primary shadow-lg group-hover:scale-105 transition-transform">
            <span class="material-symbols-outlined text-[44px]" aria-hidden="true">play_arrow</span>
        </span>
    </a>
</div>
<script>
    (function (box) {
        box.querySelector('a').addEventListener('click', function (e) {
            e.preventDefault();
            var f = document.createElement('iframe');
            f.src = 'https://www.youtube-nocookie.com/embed/' + box.dataset.youtube + '?autoplay=1&rel=0';
            f.title = this.getAttribute('aria-label').replace('Assistir ao vídeo', 'Vídeo');
            f.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
            f.allowFullscreen = true;
            f.className = 'absolute inset-0 w-full h-full border-0';
            box.replaceChildren(f);
        });
    })(document.currentScript.previousElementSibling);
</script>

{{-- Preloader global anti-FOUT / anti-flash (Material Symbols, Dark Mode y transiciones) --}}
<style>
    #setc-preloader {
        position: fixed;
        inset: 0;
        z-index: 99999;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 1rem;
        background-color: #f8fafc;
        color: #0f172a;
        opacity: 1;
        visibility: visible;
        transition: opacity 220ms ease, visibility 220ms ease;
    }
    html.dark #setc-preloader {
        background-color: #070e17;
        color: #f1f5f9;
    }
    #setc-preloader.setc-preloader-hidden {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
    }
    .setc-preloader-ring {
        width: 44px;
        height: 44px;
        border-radius: 9999px;
        border: 3.5px solid rgba(0, 81, 213, 0.18);
        border-top-color: #0051d5;
        animation: setc-spin 0.75s linear infinite;
    }
    html.dark .setc-preloader-ring {
        border-color: rgba(96, 165, 250, 0.2);
        border-top-color: #60a5fa;
    }
    @keyframes setc-spin {
        to { transform: rotate(360deg); }
    }
</style>

<div id="setc-preloader" aria-hidden="true">
    <img src="{{ asset('images/logo.png') }}" alt="SETC" style="height: 44px; width: auto; object-fit: contain;">
    <div class="setc-preloader-ring"></div>
    <span id="setc-preloader-text" style="font-family: system-ui, -apple-system, sans-serif; font-size: 12px; font-weight: 600; letter-spacing: 0.03em; opacity: 0.8;">
        Cargando sistema...
    </span>
</div>

<script>
    (function () {
        const el = document.getElementById('setc-preloader');
        const txt = document.getElementById('setc-preloader-text');
        if (!el) return;

        let hidden = false;
        const hide = () => {
            if (hidden) return;
            hidden = true;
            el.classList.add('setc-preloader-hidden');
        };
        const show = (label) => {
            hidden = false;
            if (txt && label) txt.textContent = label;
            el.classList.remove('setc-preloader-hidden');
        };

        // Esperar a que carguen ventana y fuentes (Material Symbols) con límite máximo de 1.8s
        const winLoad = new Promise((resolve) => {
            if (document.readyState === 'complete') resolve();
            else window.addEventListener('load', resolve, { once: true });
        });
        const fontsReady = (document.fonts && document.fonts.ready)
            ? document.fonts.ready.catch(() => {})
            : Promise.resolve();
        const maxWait = new Promise((resolve) => setTimeout(resolve, 1800));

        Promise.race([Promise.all([winLoad, fontsReady]), maxWait]).then(() => {
            requestAnimationFrame(hide);
        });

        // Al volver con el botón "Atrás" del navegador
        window.addEventListener('pageshow', hide);

        // Mostrar en envíos de formularios (excepto target="_blank" o data-no-loader)
        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (!form || form.target === '_blank' || form.hasAttribute('data-no-loader')) return;
            show('Procesando...');
        });

        // Mostrar al navegar por enlaces internos
        document.addEventListener('click', (e) => {
            if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            const link = e.target.closest('a[href]');
            if (!link) return;
            const href = link.getAttribute('href');
            if (
                !href ||
                href.startsWith('#') ||
                href.startsWith('javascript:') ||
                href.startsWith('mailto:') ||
                href.startsWith('tel:') ||
                link.target === '_blank' ||
                link.hasAttribute('download') ||
                link.hasAttribute('data-no-loader')
            ) {
                return;
            }
            show('Cargando...');
        });
    })();
</script>


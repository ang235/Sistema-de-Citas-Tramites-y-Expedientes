const initLayout = () => {
    const btnSidebar = document.getElementById('btn-sidebar-toggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');

    const toggleSidebar = () => {
        if (!sidebar) {
            return;
        }
        const isClosed = sidebar.classList.contains('-translate-x-full');
        if (isClosed) {
            sidebar.classList.remove('-translate-x-full');
            if (overlay) {
                overlay.classList.remove('hidden');
            }
        } else {
            sidebar.classList.add('-translate-x-full');
            if (overlay) {
                overlay.classList.add('hidden');
            }
        }
    };

    if (btnSidebar) {
        btnSidebar.addEventListener('click', toggleSidebar);
    }
    if (overlay) {
        overlay.addEventListener('click', toggleSidebar);
    }

    document.querySelectorAll('[data-toggle-sidebar]').forEach((btn) => {
        btn.addEventListener('click', toggleSidebar);
    });

    const btnMenu = document.getElementById('btn-mobile-menu');
    const mobileNav = document.getElementById('mobile-menu');
    if (btnMenu && mobileNav) {
        btnMenu.addEventListener('click', () => {
            const isOpen = mobileNav.classList.toggle('hidden');
            btnMenu.setAttribute('aria-expanded', String(!isOpen));
        });
    }

    setTimeout(() => {
        const flash = document.getElementById('flash-messages');
        if (flash) {
            flash.style.transition = 'opacity 400ms ease';
            flash.style.opacity = '0';
            setTimeout(() => flash?.remove(), 400);
        }
    }, 5000);
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLayout);
} else {
    initLayout();
}

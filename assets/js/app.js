// Toggle sidebar on mobile
document.addEventListener('DOMContentLoaded', function () {
    var sidebar = document.getElementById('sidebar');
    var toggle = document.getElementById('menuToggle');
    var overlay = document.getElementById('sidebarOverlay');

    if (toggle && sidebar) {
        toggle.addEventListener('click', function () {
            sidebar.classList.add('open');
            if (overlay) overlay.classList.add('show');
        });
    }
    if (overlay) {
        overlay.addEventListener('click', function () {
            sidebar.classList.remove('open');
            overlay.classList.remove('show');
        });
    }

    // Auto-close sidebar when a nav link is clicked (mobile)
    document.querySelectorAll('.nav a').forEach(function (a) {
        a.addEventListener('click', function () {
            if (window.innerWidth <= 768) {
                sidebar.classList.remove('open');
                overlay.classList.remove('show');
            }
        });
    });

    // Logout: konfirmasi dulu (jangan langsung keluar)
    var logoutBtn = document.getElementById('logoutBtn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', function (e) {
            e.preventDefault();
            window.showConfirm({
                title: 'Konfirmasi Logout',
                msg: 'Apakah Anda yakin ingin keluar dari sistem?',
                confirmLabel: 'Ya, Keluar',
                cancelLabel: 'Batal',
                onConfirm: function () {
                    window.location.href = window.BASE_URL ? window.BASE_URL + '/index.php?page=logout' : 'index.php?page=logout';
                }
            });
        });
    }
});

// Modal helpers
function openModal(id) {
    var m = document.getElementById(id);
    if (m) m.classList.add('open');
}
function closeModal(id) {
    var m = document.getElementById(id);
    if (m) m.classList.remove('open');
}
function closeModalOnBg(e, id) {
    if (e.target === e.currentTarget) closeModal(id);
}

/* ============================================================
   Notifikasi popup (pengganti alert banner)
   - showNotif(type, title, msg): popup sukses/error/warn/info
   - showConfirm(opts): popup konfirmasi (mis. hapus)
   Elemen modal dibuat dinamis agar konsisten di semua halaman.
   ============================================================ */
(function () {
    var iconMap = { success: 'fa-circle-check', danger: 'fa-circle-exclamation', warning: 'fa-triangle-exclamation', info: 'fa-circle-info' };
    var clsMap  = { success: 'ok', danger: 'error', warning: 'warn', info: 'info' };

    function buildNotif(type, title, msg, actionsHtml) {
        var wrap = document.createElement('div');
        wrap.className = 'notif-overlay';
        var ic = iconMap[type] || 'fa-circle-info';
        var icCls = clsMap[type] || 'info';
        wrap.innerHTML =
            '<div class="notif-box ' + (type === 'danger' ? 'confirm-box' : '') + '">' +
                '<div class="notif-icon ' + icCls + '"><i class="fa-solid ' + ic + '"></i></div>' +
                '<h3 class="notif-title">' + title + '</h3>' +
                '<p class="notif-msg">' + msg + '</p>' +
                '<div class="notif-actions">' + actionsHtml + '</div>' +
            '</div>';
        document.body.appendChild(wrap);
        // force reflow lalu show
        void wrap.offsetWidth;
        wrap.classList.add('show');
        return wrap;
    }

    window.showNotif = function (type, title, msg) {
        var okBtn = '<button type="button" class="btn btn-primary" data-notif-ok>OK</button>';
        var wrap = buildNotif(type || 'success', title || 'Berhasil', msg || '', okBtn);
        var box = wrap.querySelector('.notif-box');
        wrap.querySelector('[data-notif-ok]').addEventListener('click', function () {
            wrap.classList.remove('show');
            setTimeout(function () { wrap.remove(); }, 150);
        });
        wrap.addEventListener('click', function (e) { if (e.target === wrap) wrap.querySelector('[data-notif-ok]').click(); });
        // Enter = OK
        document.addEventListener('keydown', function handler(e) {
            if (e.key === 'Escape' || e.key === 'Enter') {
                wrap.querySelector('[data-notif-ok]').click();
                document.removeEventListener('keydown', handler);
            }
        });
    };

    window.showConfirm = function (opts) {
        opts = opts || {};
        var msg = opts.msg || 'Apakah Anda yakin ingin menghapus data ini?';
        var title = opts.title || 'Konfirmasi';
        var confirmLabel = opts.confirmLabel || 'Hapus';
        var cancelLabel = opts.cancelLabel || 'Batal';
        var onConfirm = opts.onConfirm || function () {};
        var actions =
            '<button type="button" class="btn btn-secondary" data-confirm-cancel>' + cancelLabel + '</button>' +
            '<button type="button" class="btn btn-danger" data-confirm-ok>' + confirmLabel + '</button>';
        var wrap = buildNotif('danger', title, msg, actions);
        function close() { wrap.classList.remove('show'); setTimeout(function () { wrap.remove(); }, 150); }
        wrap.querySelector('[data-confirm-cancel]').addEventListener('click', close);
        wrap.querySelector('[data-confirm-ok]').addEventListener('click', function () { close(); onConfirm(); });
        wrap.addEventListener('click', function (e) { if (e.target === wrap) close(); });
    };

    // Auto-trigger dari flash (#flash-notif) bila ada
    function triggerFlashNotif() {
        var el = document.getElementById('flash-notif');
        if (el && el.dataset.msg) {
            window.showNotif(el.dataset.type || 'success', el.dataset.title || 'Berhasil', el.dataset.msg);
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', triggerFlashNotif);
    } else {
        triggerFlashNotif();
    }
})();


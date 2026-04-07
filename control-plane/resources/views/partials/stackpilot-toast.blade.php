{{-- Defines window.showToast before any page inline scripts (deferred Vite loads later). --}}
<script>
(function () {
    'use strict';
    var defaultDuration = 4200;

    function ensureHost() {
        var id = 'sshship-toast-host';
        var h = document.getElementById(id);
        if (!h) {
            h = document.createElement('div');
            h.id = id;
            h.className = 'sshship-toast-host';
            h.setAttribute('aria-live', 'polite');
            document.body.appendChild(h);
        }
        return h;
    }

    // showToast(message, options?) — options.variant: 'success'|'error'|'info', options.duration: ms
    window.showToast = function (message, options) {
        if (!message) return null;
        options = options || {};
        var variant = options.variant || 'info';
        var duration = options.duration === undefined ? defaultDuration : options.duration;

        var h = ensureHost();
        var el = document.createElement('div');
        el.className = 'sshship-toast sshship-toast--' + variant;
        el.setAttribute('role', 'status');
        el.textContent = message;
        h.appendChild(el);

        requestAnimationFrame(function () {
            el.classList.add('sshship-toast--visible');
        });

        if (duration > 0) {
            setTimeout(function () {
                el.classList.remove('sshship-toast--visible');
                setTimeout(function () { el.remove(); }, 220);
            }, duration);
        }
        return el;
    };
})();
</script>

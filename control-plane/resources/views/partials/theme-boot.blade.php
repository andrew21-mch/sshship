{{-- Apply theme before paint. Logged-in: server preference wins; else localStorage; else system. --}}
<script>
(function () {
    try {
        var key = 'sshship-theme';
        var stored = null;
        try { stored = localStorage.getItem(key); } catch (e) {}
        var server = document.documentElement.getAttribute('data-user-theme') || '';
        var pref = (server || stored || 'system').toLowerCase();
        if (pref !== 'light' && pref !== 'dark' && pref !== 'system') pref = 'system';
        var resolved = pref === 'system'
            ? (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark')
            : pref;
        document.documentElement.setAttribute('data-theme', resolved);
        document.documentElement.setAttribute('data-theme-pref', pref);
        document.documentElement.style.colorScheme = resolved;
        try { localStorage.setItem(key, pref); } catch (e) {}
    } catch (e) {}
})();
</script>

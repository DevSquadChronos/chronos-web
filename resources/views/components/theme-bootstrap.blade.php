<script>
    (function () {
        var appearance = null;

        try {
            appearance = localStorage.getItem('appearance');
        } catch (error) {}

        if (appearance !== 'light' && appearance !== 'dark' && appearance !== 'system') {
            appearance = 'light';
        }

        var isDark = appearance === 'dark'
            || (appearance === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        var root = document.documentElement;

        root.classList.toggle('dark', isDark);
        root.dataset.theme = isDark ? 'dark' : 'light';
        root.dataset.appearance = appearance;
        root.style.colorScheme = isDark ? 'dark' : 'light';
    })();
</script>

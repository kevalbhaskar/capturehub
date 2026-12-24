/**
 * CaptureHub Theme System
 * Original Light Theme is active by default.
 * Theme toggle options removed per requirements.
 */
(function () {
    try {
        localStorage.removeItem('capturehub_theme');
        if (document.documentElement.classList.contains('dark-theme')) {
            document.documentElement.classList.remove('dark-theme');
        }
    } catch (e) {}

    document.addEventListener('DOMContentLoaded', function () {
        // Remove any residual toggle buttons from DOM if present
        document.querySelectorAll('.theme-toggle-btn, #floatingThemeToggle, .theme-floating-toggle').forEach(function (el) {
            el.remove();
        });
    });
})();


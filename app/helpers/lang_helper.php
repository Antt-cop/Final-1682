<?php
/**
 * app/helpers/lang_helper.php
 * Bilingual (English <-> Vietnamese) state helper & switcher UI component.
 */

if (!function_exists('get_current_lang')) {
    function get_current_lang(): string {
        static $resolved = null;
        if ($resolved !== null) {
            return $resolved;
        }

        if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'vi'], true)) {
            $lang = $_GET['lang'];
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['dk_lang'] = $lang;
            }
            if (!headers_sent()) {
                setcookie('dk_lang', $lang, time() + (86400 * 30), '/');
            }
            $resolved = $lang;
            return $resolved;
        }

        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['dk_lang']) && in_array($_SESSION['dk_lang'], ['en', 'vi'], true)) {
            $resolved = $_SESSION['dk_lang'];
            return $resolved;
        }

        if (isset($_COOKIE['dk_lang']) && in_array($_COOKIE['dk_lang'], ['en', 'vi'], true)) {
            $resolved = $_COOKIE['dk_lang'];
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['dk_lang'] = $resolved;
            }
            return $resolved;
        }

        $resolved = 'en';
        return $resolved;
    }
}

if (!function_exists('dk_t')) {
    /**
     * Inline PHP bilingual helper when server-side branching is needed.
     */
    function dk_t(string $en, string $vi): string {
        return (get_current_lang() === 'vi') ? $vi : $en;
    }
}

if (!function_exists('render_lang_switcher')) {
    /**
     * Renders a compact EN | VI pill toggle button.
     * @param string $variant 'storefront' | 'admin'
     */
    function render_lang_switcher(string $variant = 'storefront'): string {
        $lang = get_current_lang();
        $enActive = ($lang === 'en') ? ' active' : '';
        $viActive = ($lang === 'vi') ? ' active' : '';
        $cls = ($variant === 'admin') ? 'dk-lang-switch dk-lang-admin' : 'dk-lang-switch dk-lang-storefront';

        return '<div class="' . $cls . ' notranslate" role="group" aria-label="Language switcher">'
            . '<button type="button" class="dk-lang-btn' . $enActive . '" data-lang-btn="en" onclick="window.DKI18n && window.DKI18n.setLang(\'en\')" title="Switch to English">EN</button>'
            . '<button type="button" class="dk-lang-btn' . $viActive . '" data-lang-btn="vi" onclick="window.DKI18n && window.DKI18n.setLang(\'vi\')" title="Chuyển sang Tiếng Việt">VI</button>'
            . '</div>';
    }
}

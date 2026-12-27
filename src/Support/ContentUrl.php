<?php

namespace GP247\Front\Support;

/**
 * Rules for a URL an admin types into front content (banner, menu link) that the storefront prints into an `href`.
 *
 * @aidlc-unit front-admin
 * @aidlc-story US-FADM-001
 * @aidlc-story US-FADM-003
 * @aidlc-adr front-admin_content-input-integrity
 */
final class ContentUrl
{
    /** Schemes a browser runs as code when the link is followed. */
    private const SCRIPT_SCHEMES = ['javascript:', 'vbscript:', 'data:'];

    /**
     * Whether the URL would run code when a visitor follows it.
     *
     * Every Unicode control, format, separator and space character is dropped before comparing: browsers ignore
     * whitespace inside a scheme (`java\tscript:` still runs), and the save boundary (`gp247_text_plain`) strips C1
     * controls and trims no-break spaces AFTER validation, so `java\u{85}script:` would otherwise be stored as
     * `javascript:`. HTML entities (`javascript&#58;…`) are read as the browser reads them. A value that is not valid
     * UTF-8 is treated as a script URL (fail closed). Case is ignored.
     *
     * @param string $url URL as typed by the admin.
     * @return bool True for a `javascript:`, `vbscript:` or `data:` URL.
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-001
     * @aidlc-story US-FADM-003
     */
    public static function isScriptScheme(string $url): bool
    {
        // An entity already in the text is printed as it is, and the browser decodes it in the `href`.
        $decoded = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $stripped = preg_replace('/[\p{C}\p{Z}\s]+/u', '', $decoded);
        if ($stripped === null) {
            return true;
        }
        $compact = mb_strtolower($stripped);
        foreach (self::SCRIPT_SCHEMES as $scheme) {
            if (str_starts_with($compact, $scheme)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validation rule refusing a script URL on the given field, with the shared admin message.
     *
     * @return \Closure(string, mixed, \Closure): void Laravel closure rule.
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-001
     * @aidlc-story US-FADM-003
     */
    public static function rule(): \Closure
    {
        return static function (string $attribute, $value, \Closure $fail): void {
            if (is_string($value) && self::isScriptScheme($value)) {
                $fail(gp247_language_render('admin.content_url.script_scheme'));
            }
        };
    }
}

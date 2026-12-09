<?php

namespace GP247\Front\Support;

use GP247\Core\Models\AdminStore;
use Illuminate\Support\Facades\Storage;

/**
 * Which store an uploaded file belongs to, so front content only points at files of the store that owns it.
 *
 * The file manager keeps a sub-store's files under `<upload root>/<category>/<store id>/…` and the root store's files
 * outside every store folder (`gp247_process_private_folder()` returns the working store, or null for the root store).
 * The upload root is the URL of the configured upload disk (`/storage` by default, the bucket URL on S3).
 *
 * @aidlc-unit front-admin
 * @aidlc-story US-FADM-001
 * @aidlc-story US-FADM-002
 * @aidlc-adr front-admin_content-input-integrity
 */
final class MediaPath
{
    public const OUTSIDE = 'path_outside';
    public const INVALID = 'path_invalid';
    public const OTHER_STORE = 'path_other_store';

    /**
     * Check a path an admin is about to store on a record owned by `$ownerStore`.
     *
     * @param string      $path       Path or URL from the image field.
     * @param string      $ownerStore Store owning the record.
     * @param string|null $stored     Value already saved on the record (null on create); an unchanged value passes,
     *                                so a record saved before this rule (legacy `/data/…` path, CDN URL) stays editable.
     * @return string|null One of the class constants, or null when the path may be stored.
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-001
     * @aidlc-story US-FADM-002
     */
    public static function check(string $path, string $ownerStore, ?string $stored = null): ?string
    {
        $path = trim($path);
        if ($path === '' || ($stored !== null && $path === trim($stored))) {
            return null;
        }

        $relative = self::relativeToUploadRoot($path);
        if ($relative === null) {
            return self::OUTSIDE;
        }
        if (!self::isPlainRelativePath($relative)) {
            return self::INVALID;
        }

        return self::ownerOf($relative) === $ownerStore ? null : self::OTHER_STORE;
    }

    /**
     * Validation rule for an image field of a record owned by `$ownerStore`.
     *
     * @param string|null $ownerStore Store owning the record; null when not known yet (create before a store is picked)
     *                                — the store-required rule reports that case, so nothing is checked here.
     * @param string|null $stored     Value already saved on the record.
     * @return \Closure(string, mixed, \Closure): void Laravel closure rule.
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-001
     * @aidlc-story US-FADM-002
     */
    public static function rule(?string $ownerStore, ?string $stored): \Closure
    {
        return static function (string $attribute, $value, \Closure $fail) use ($ownerStore, $stored): void {
            if ($ownerStore === null || $ownerStore === '' || !is_string($value)) {
                return;
            }
            $error = self::check($value, $ownerStore, $stored);
            if ($error !== null) {
                $fail(gp247_language_render('admin.media.' . $error));
            }
        };
    }

    /**
     * The part of `$path` below the upload root, or null when the path is not under it.
     *
     * @param string $path Path or URL.
     * @return string|null Path below the root, without a leading slash.
     */
    private static function relativeToUploadRoot(string $path): ?string
    {
        try {
            $root = rtrim((string) Storage::disk((string) config('lfm.disk'))->url(''), '/');
        } catch (\Throwable $e) {
            // WHY: a misconfigured upload disk must give a form error, not a 500; nothing can be proven to be under it.
            return null;
        }
        $candidates = [$root . '/'];
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $root)) {
            // WHY: a relative disk URL may also be stored absolute, prefixed with the site's own origin.
            $candidates[] = rtrim((string) url('/'), '/') . '/' . ltrim($root, '/') . '/';
        }
        foreach ($candidates as $prefix) {
            // WHY: scheme and host are case-insensitive; a disk URL of '' leaves '/' (the site root) as the prefix.
            if (strncasecmp($path, $prefix, strlen($prefix)) === 0) {
                return substr($path, strlen($prefix));
            }
        }

        return null;
    }

    /**
     * Whether the path stays inside the folder it names: valid UTF-8, no empty, `.` or `..` segment, no percent-encoding
     * (a browser decodes `%2e%2e` after this check), no backslash, query or fragment, and no Unicode control or format
     * character (the save boundary strips C1 controls after validation, so a segment "U+0085.." would be stored as
     * ".."). Unicode file names and spaces are allowed because the file manager keeps file names as uploaded.
     *
     * @param string $relative Path below the upload root.
     * @return bool
     */
    private static function isPlainRelativePath(string $relative): bool
    {
        // WHY: preg_match returns false (not 0) on invalid UTF-8 — refused as well, fail closed.
        if ($relative === '' || preg_match('/[%\\\\?#\p{C}]/u', $relative) !== 0) {
            return false;
        }
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * Store owning a file: a store's folder right under a category (`<category>/<store>/<file…>`) or at the top for a
     * category whose folder name is empty (the file manager screen: `<store>/<file…>`); else the root store (shared).
     *
     * @param string $relative Plain path below the upload root.
     * @return string Store id.
     */
    private static function ownerOf(string $relative): string
    {
        $segments = explode('/', $relative);
        $root = (string) (defined('GP247_STORE_ID_ROOT') ? GP247_STORE_ID_ROOT : 1);
        foreach ([0 => 2, 1 => 3] as $position => $minimumSegments) {
            if (count($segments) >= $minimumSegments && AdminStore::whereKey((string) $segments[$position])->exists()) {
                return (string) $segments[$position];
            }
        }

        return $root;
    }
}

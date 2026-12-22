<?php

namespace GP247\Front\Support;

use GP247\Core\Models\AdminConfig;
use GP247\Front\Library\SeoAudit;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * The real `public/robots.txt` of a site, when there is one. A web server answers with it
 * before the application is asked, so it takes precedence over the rules written on the
 * "Meta & JSON-LD" screen (`seo.robots_txt`).
 *
 * The file every Laravel project starts with is cleared once per site; any other content
 * is the owner's choice: kept, never overwritten, only pointed out in the admin.
 *
 * @aidlc-unit seo
 * @aidlc-story US-SEO-004, US-SEO-audit
 * @aidlc-adr ADR-seo-robots-static-file
 */
class StaticRobotsFile
{
    /** Lines of the file shipped with a new Laravel project, without case and spacing. */
    private const FRAMEWORK_DEFAULT = ['user-agent:*', 'disallow:'];

    /** Bytes read from the file; crawlers ignore what comes after 500 KiB. */
    private const MAX_BYTES = 512000;

    /**
     * @return string Absolute path, whether or not the file exists.
     */
    public static function path(): string
    {
        return public_path('robots.txt');
    }

    /**
     * @return bool
     */
    public static function exists(): bool
    {
        return is_file(self::path());
    }

    /**
     * @return string|null Null when there is no file or it cannot be read.
     */
    public static function content(): ?string
    {
        if (!self::exists() || !is_readable(self::path())) {
            return null;
        }
        $content = file_get_contents(self::path(), length: self::MAX_BYTES);

        return $content === false ? null : $content;
    }

    /**
     * Delete the file when it is exactly the one shipped with the framework. Left alone when
     * a store has saved rules blocking the whole site: they were harmless while the file hid
     * them, and removing it would take the site out of search engines. Never throws, so an
     * install or update is not stopped by a read-only public directory.
     *
     * @return bool Whether the file was deleted.
     */
    public static function removeFrameworkDefault(): bool
    {
        try {
            $content = self::content();
            if ($content === null || !self::isFrameworkDefault($content) || self::aStoreBlocksItsWholeSite()) {
                return false;
            }

            return File::delete(self::path());
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * @param string $content
     * @return bool
     */
    private static function isFrameworkDefault(string $content): bool
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = array_map(fn (string $line) => strtolower((string) preg_replace('/\s+/', '', $line)), preg_split('/\R/', $content));

        return array_values(array_filter($lines, fn (string $line) => $line !== '')) === self::FRAMEWORK_DEFAULT;
    }

    /**
     * @return bool
     */
    private static function aStoreBlocksItsWholeSite(): bool
    {
        return AdminConfig::query()->where('key', 'seo.robots_txt')->pluck('value')
            ->contains(fn ($rules) => SeoAudit::blocksWholeSite((string) $rules));
    }
}

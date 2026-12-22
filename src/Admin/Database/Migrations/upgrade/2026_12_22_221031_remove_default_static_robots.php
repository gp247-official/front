<?php

use GP247\Front\Support\StaticRobotsFile;
use Illuminate\Database\Migrations\Migration;

/**
 * Deletes public/robots.txt when it is exactly the two-line file shipped with the framework:
 * web servers answered with it, so the rules written in the admin never reached a crawler.
 * A file the site owner wrote is kept. No table and no data is changed.
 *
 * WHY a migration: it runs once per site, so a file the owner puts back later stays.
 *
 * @aidlc-unit seo
 * @aidlc-story US-SEO-004
 * @aidlc-adr ADR-seo-robots-static-file
 */
return new class extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        StaticRobotsFile::removeFrameworkDefault();
    }

    /**
     * Irreversible on purpose: putting the file back would hide the admin's rules again.
     *
     * @return void
     */
    public function down()
    {
    }
};

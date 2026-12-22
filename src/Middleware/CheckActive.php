<?php

namespace GP247\Front\Middleware;

use Closure;
use Illuminate\Http\Response;

/**
 * Maintenance mode of a store (its `active` switch): visitors and crawlers get the
 * maintenance page, a signed-in admin still browses the store under a reminder bar.
 *
 * @aidlc-unit seo
 * @aidlc-story US-SEO-maintenance-status
 * @aidlc-adr ADR-seo-indexing-signals
 */
class CheckActive
{
    /** Seconds after which a crawler is asked to come back. */
    private const RETRY_AFTER_SECONDS = 3600;

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        // WHY robots.txt is let through: search engines read a 5xx on it as "the whole site is off limits".
        if (gp247_store_info('active') != '0' || $request->routeIs('front.robots')) {
            return $next($request);
        }

        if (auth()->guard('admin')->user()) {
            $view = 'GP247TemplatePath::' . gp247_store_info('template') . '.layout.maintenance_note';
            echo view()->exists($view) ? view($view)->render() : $this->maintenanceNote();

            return $next($request);
        }

        return $this->maintenanceResponse();
    }

    /**
     * WHY 503: with a 200 a search engine may store the maintenance page as the content of
     * every URL; 503 means "temporarily unavailable, come back later".
     *
     * @return Response
     */
    private function maintenanceResponse(): Response
    {
        $view = 'GP247TemplatePath::' . gp247_store_info('template') . '.layout.maintenance_content';
        $html = view()->exists($view) ? view($view)->render() : $this->maintenanceContent();

        return response($html, Response::HTTP_SERVICE_UNAVAILABLE, [
            'Content-Type'  => 'text/html; charset=UTF-8',
            'Retry-After'   => (string) self::RETRY_AFTER_SECONDS,
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @return string Reminder bar shown to a signed-in admin.
     */
    private function maintenanceNote(): string
    {
        return '<h1 style="color: #956b6b;
        text-align: center;
        font-size: 25px;
        background: #d3d3d3;
        padding: 5px !important;
        line-height: 30px;">Maintenance Mode</h1>';
    }

    /**
     * @return string The store's own maintenance message (HTML written by the admin).
     */
    private function maintenanceContent(): string
    {
        return '<section>
        <div class="container">
          <div class="row">
            <div id="columns" class="container"  style="color:red;text-align: center;">
              ' . gp247_store_info('maintain_content') . '
            </div>
          </div>
        </div>
      </section>';
    }
}

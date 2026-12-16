<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * 16-12-2026 (round 54, user request "use lazy loading"): which stylesheet a signed-in page loads.
 *  - resources/scss/app.scss (everything) for users with video calls (VSK, Cluster officers) and for any page that
 *    rendered a VSK view (VSK_VIEWS: the VSK pages, verifications, the inspection report's VSK notes, the Video call
 *    report);
 *  - resources/scss/app-lite.scss (no VSK styles, about 100 KB less) for everyone else.
 * The portal layout always loads resources/scss/portal.scss. The three are built from app.scss and purged against
 * their own sources (tools/purge-css.mjs VARIANTS); a new VSK view must match VSK_VIEWS and the lite exclude list there.
 * Rendered view names are recorded by a View composer (AppServiceProvider); the page body renders before the layout
 * head, so the choice sees every view of the page.
 */
class PageCss
{
    public const FULL = 'resources/scss/app.scss';

    public const LITE = 'resources/scss/app-lite.scss';

    public const PORTAL = 'resources/scss/portal.scss';

    /** View name prefixes that need the full stylesheet (keep in step with VARIANTS.lite.exclude). */
    public const VSK_VIEWS = ['vsk.', 'verifications.', 'reports.vsk-calls.', 'partials.vsk-', 'inspections.partials.vsk-'];

    private bool $vsk = false;

    public function seen(string $view): void
    {
        if ($this->vsk) {
            return;
        }
        foreach (self::VSK_VIEWS as $prefix) {
            if (str_starts_with($view, $prefix)) {
                $this->vsk = true;

                return;
            }
        }
    }

    public function sawVsk(): bool
    {
        return $this->vsk;
    }

    /** The stylesheet of a page in the app layout. */
    public function forApp(?Authenticatable $user): string
    {
        return $this->vsk || ($user && method_exists($user, 'can') && $user->can('video_calls')) ? self::FULL : self::LITE;
    }
}

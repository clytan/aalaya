<?php
/**
 * Feature flags.
 *
 * Single place to switch optional surfaces on and off without deleting any
 * code, markup or assets.
 */

/**
 * Founder profile ("Meet Our Founder").
 *
 * false  — hidden everywhere: the Founder tab in the dashboard and the link on
 *          the login page. Nothing is removed; portfolio.php, the shared
 *          partial (includes/founder_profile.php), the fragment endpoint
 *          (user/partials/founder.php), assets/css/founder.css and
 *          assets/js/founder.js all stay exactly as they are.
 * true   — shown again. Flip this one value to restore it.
 *
 * Hidden 2026-09-03 at the client's request.
 */
if (!defined('FEATURE_FOUNDER_PAGE')) {
    define('FEATURE_FOUNDER_PAGE', false);
}

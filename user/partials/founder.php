<?php
/**
 * Founder profile fragment for the dashboard's "Founder" tab.
 *
 * landing.js fetches this and injects the HTML into #landingContent. It returns
 * a bare fragment (no <html> chrome) and uses a lightweight session check rather
 * than user_auth.php, which redirects and runs invoice queries a static
 * fragment does not need.
 */

require_once __DIR__ . '/../../includes/session.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo '<div class="col-12 text-center py-5"><p class="text-muted">Please sign in to view this page.</p></div>';
    exit;
}

header('Content-Type: text/html; charset=utf-8');

// Path back to the project root from /user/partials/ as served to the browser.
$founder_base = '../';

// #landingContent is a Bootstrap .row, so this has to go in a column — a plain
// full-width child would sit outside the row's negative gutter margins and
// overflow the viewport by ~12px each side on mobile.
echo '<div class="col-12">';
require __DIR__ . '/../../includes/founder_profile.php';
echo '</div>';

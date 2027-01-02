<?php
// Rendering the dashboard must never migrate or rewrite itinerary records.
// Booking changes belong to the authenticated, conflict-safe record API.

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$templatePath = __DIR__ . '/index.html';
$html = @file_get_contents($templatePath);
if ($html === false) {
    http_response_code(500);
    echo '<!doctype html><title>Homepage unavailable</title><p>The homepage could not be loaded.</p>';
    exit;
}

$authVersion = @filemtime(__DIR__ . '/auth.js') ?: time();
$dbVersion = @filemtime(__DIR__ . '/db.js') ?: time();
$html = preg_replace('~src="/auth\\.js\\?v=[^"]+"~', 'src="/auth.js?v=' . $authVersion . '"', $html);
$html = preg_replace('~src="/db\\.js\\?v=[^"]+"~', 'src="/db.js?v=' . $dbVersion . '"', $html);

// index.html still references the retired generic "registry" record for the
// Holiday Planner summary. The live planner uses trip-registry via dbLoadRegistry().
// Rewrite that single compatibility call at render time so homepage counts match
// the Trips dashboard without changing or seeding any stored data.
$html = str_replace(
    "const registry = await window.dbLoad('registry');",
    "const registry = { trips: await window.dbLoadRegistry() };",
    $html,
    $registryCount
);
if ($registryCount !== 1) {
    http_response_code(500);
    echo '<!doctype html><title>Homepage unavailable</title><p>The trip summary could not be attached safely.</p>';
    exit;
}

// Share the confirmed travel totals with the Trips dashboard.
$tripsTemplate = @file_get_contents(__DIR__ . '/trips/index.html');
if ($tripsTemplate !== false && preg_match('~const TRAVEL_TOTALS = Object\.freeze\((\{[^}]+\})\);~', $tripsTemplate, $travelMatch)) {
    $travelTotals = json_decode($travelMatch[1], true);
    $travelLabels = ['trips' => 'Trips taken', 'miles' => 'Miles travelled', 'days' => 'Days travelled'];
    $travelStats = '';
    foreach ($travelLabels as $key => $label) {
        if (isset($travelTotals[$key]) && is_int($travelTotals[$key])) {
            $value = number_format($travelTotals[$key]);
            $travelStats .= '<div class="stat"><div class="stat-val">' . $value . '</div><div class="stat-lbl">' . $label . '</div></div>';
        }
    }
    if ($travelStats !== '') {
        $travelAttrs = '';
        foreach (['trips', 'miles', 'days'] as $key) {
            if (isset($travelTotals[$key]) && is_int($travelTotals[$key])) {
                $travelAttrs .= ' data-travel-' . $key . '="' . $travelTotals[$key] . '"';
            }
        }
        $html = preg_replace('~<div class="stats-row">\s*<div class="stat"><div[^>]+id="hp-trips".*?</div>\s*</div>\s*</a>~s',
            '<div class="stats-row travel-totals"' . $travelAttrs . '>' . $travelStats . '</div></a>', $html, 1);
    }
}

$quickLinksPanel = <<<'HTML'
<section class="coming-panel quick-links-panel">
  <div class="section-head">
    <div>
      <div class="section-title">Quick links</div>
      <div class="section-sub">Jump straight to a section</div>
    </div>
  </div>
  <div class="coming-grid">
    <a class="coming-item" href="/trips/">
      <span class="coming-icon"><svg width="21" height="21" viewBox="0 0 512 512" fill="currentColor" aria-hidden="true"><path d="M497.535,14.465c-19.569-19.568-51.395-19.241-70.557,0.726L322.092,124.488L66.131,39.781L12.4,93.513l213.352,131.365L117.796,337.372l-69.231-11.366L0,374.571l101.78,35.649L137.429,512l48.565-48.565l-11.366-69.231l112.494-107.955L418.487,499.6l53.732-53.732l-84.706-255.961L496.808,85.022C516.776,65.86,517.103,34.034,497.535,14.465z"/></svg></span>
      <span class="coming-copy"><span class="coming-label">Trips</span></span>
      <svg class="mini-arrow" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="9 18 15 12 9 6"/></svg>
    </a>
    <a class="coming-item" href="/holidays/">
      <span class="coming-icon orange"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 5h15v3.2c0 5.2-1.35 8.75-4.25 11.3H2.2C4.05 17.2 5 13.75 5 8.2V5Z"/><path d="M5 8.1h15"/><path d="M5 19.5V22h15V8.2"/><path d="M8 2v4M12.5 2v4M17 2v4"/></svg></span>
      <span class="coming-copy"><span class="coming-label">Holiday Tracker</span></span>
      <svg class="mini-arrow" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="9 18 15 12 9 6"/></svg>
    </a>
    <a class="coming-item" href="/concerts/">
      <span class="coming-icon orange"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3z"/><path d="M18 10v1a6 6 0 0 1-12 0v-1"/><line x1="12" y1="17" x2="12" y2="21"/><line x1="8" y1="21" x2="16" y2="21"/></svg></span></span>
      <span class="coming-copy"><span class="coming-label">Concert Log</span></span>
      <svg class="mini-arrow" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="9 18 15 12 9 6"/></svg>
    </a>
    <a class="coming-item" href="/shows/">
      <span class="coming-icon purple"><svg width="24" height="24" viewBox="1 21 510 471" fill="currentColor" stroke="currentColor" stroke-width="15" stroke-linejoin="round" aria-hidden="true"><path d="M212.7 27.8c-1.5 1.7-1.7 7.3-1.7 59.4v57.6l-11.2 4.8c-22.1 9.3-51.8 18.3-75.3 22.8-37 7.1-66.5 7.9-91.5 2.5-5.2-1.2-12.3-2.3-15.8-2.6-5.6-.5-6.6-.3-8.8 1.8-4.6 4.3-4.1 6.7 20.2 97.2 12.4 46.3 23.9 88.2 25.6 93.2 7.2 21.5 22.6 48.6 37.1 65.6 24.4 28.5 57.8 48.6 90.6 54.5 13.2 2.4 38 2.1 50.9-.5 37.4-7.7 67.6-30.5 87.6-65.9 5.3-9.3 13.1-27.5 14.2-33l.5-2.7h22.7c21.5 0 23.3-.1 32.7-2.7 25.7-6.9 46.4-19.4 66-40 25.6-27 42.6-64.2 48-105.3 2.3-17.6 2.3-203-.1-206.3-1.3-1.9-2.4-2.2-7.7-2.2s-7.3.6-14.8 4.5C439.1 52.6 369 61.4 307 52.4c-26.1-3.8-50.1-10.8-69.4-20.5-10.4-5.1-12.7-5.9-17.6-5.9-4.2 0-6.1.5-7.3 1.8M251 61.5c18.9 6.5 39 10.6 66 13.6 17.3 2 65.8 1.7 84.5-.5 32.7-3.8 60.9-10.6 83.3-20.3 1.5-.7 1.8 146.1.2 163.2-6.8 73.6-49.9 130.5-108.4 143.1-8.2 1.8-22.4 2.3-30.9 1.1-4.7-.7-5.7-1.2-5.3-2.4.4-.9 1.2-8.3 1.8-16.5 1.1-14.1.3-36.8-1.9-52.1l-.5-3.7h16c18.7 0 36.4 1.3 54.6 4.1 7.1 1 14.2 1.9 15.7 1.9 10.1 0 13-9.5 6.3-20.6-12.8-21.3-29.8-36.6-48.7-43.7-7.5-2.8-9.5-3.1-22.7-3.4-14.9-.4-22.2.7-32 5l-3.5 1.5-8.4-31.6c-4.7-17.5-8.6-32.2-8.8-32.8-.3-.7 1.2-1.5 3.3-1.9 5.6-1 11.8-4.2 16.8-8.6 6.6-5.8 8.6-9.6 8.6-16.3 0-7.6-2-9.6-9.6-9.6-6.7 0-8.6.9-11.4 5.5-2.2 3.5-9.3 8.5-12.2 8.5-1.2 0-2.9-5.1-6.9-20.1-3.1-11.5-6.2-20.9-7.2-22-1.4-1.5-3.2-1.9-8-1.9-5.9 0-6.5.2-9.8 3.6-4.5 4.8-15.9 14.1-23.5 19.2-6.6 4.4-16.2 10.2-16.9 10.2-.3 0-.5-18-.5-40V54l3.8 1.6c2 .9 9.3 3.6 16.2 5.9M297 210c11.1 41.5 21.2 80.2 22.3 86 3.1 15.8 3 45.3-.1 60.8-12.6 62.4-54.2 104.6-107.3 108.7-32.9 2.6-74.4-17.4-102.1-49.1-14.5-16.6-28.6-41.1-35.7-61.9-1.6-5-11.4-40.3-21.6-78.5s-19.2-71.7-20-74.4l-1.3-4.8 3.6.6c9.1 1.4 46.6 1.8 60.3.7 34.7-3 73.8-12.2 107.9-25.6 22.4-8.8 51.2-24.2 66-35.3 4-3 6.7-4.5 7.1-3.8.4.6 9.8 35.1 20.9 76.6m74.5 38.1c7.6 2.4 14.5 6.4 21.5 12.4 8.8 7.6 8.8 7.7-3.2 6.8-5.7-.4-20.3-.8-32.6-.8h-22.3l-1.4-4.9c-.8-2.7-1.5-5.5-1.5-6.3 0-2.1 13.8-8.2 22-9.6 3.9-.7 10.9.3 17.5 2.4M382 133c-1.5 1.5-2 3.3-2 7.8 0 6.7 2.5 11 10 17.5 6.8 5.7 13.2 7.7 25.5 7.7s18.7-2 25.5-7.7c7.5-6.5 10-10.8 10-17.5 0-7.9-1.9-9.8-9.8-9.8-6.3 0-7.7.7-11.1 5.7-2.9 4.2-10.2 8.5-14.5 8.5-4.7 0-11-3.5-14.2-7.9-4.2-5.7-5.3-6.3-11.6-6.3-4.5 0-6.3.5-7.8 2m-157.2 90.9c-6.3 2.1-14.2 7.4-17.4 11.8-5 6.8-6.8 11.6-6.9 18.6 0 8.6 1.9 10.7 9.9 10.7 6.4 0 9.2-1.9 10.6-7.1 2.2-8.1 13.5-16.3 20.2-14.6 1.3.4 5.2 2.5 8.6 4.8 5.7 3.9 6.6 4.1 11.4 3.7 6.8-.7 8.8-3.1 8.8-10.4 0-4.5-.5-5.9-3.1-8.8-1.7-2-6-5-9.5-6.7-5.8-2.9-7.7-3.3-16.7-3.6-8-.2-11.4.1-15.9 1.6M112 254.2c-7.7 3-16.9 12.3-19.8 20.1-2.8 7.4-2.9 13.6-.1 17.1 1.8 2.3 2.7 2.6 8.3 2.6 7 0 8.7-1.1 10.7-7.1 2.6-7.8 10.4-14.1 17.4-14.1 3.7 0 10.2 3 12.9 6.1 1.6 1.7 3.1 2.1 8.2 2.1 5.6 0 6.5-.3 8.3-2.6 1.5-1.9 2.1-4.1 2.1-7.7 0-4.8-.3-5.4-4.9-9.8-7.1-6.8-13.4-8.9-26.9-8.8-8.4 0-11.9.5-16.2 2.1m139.6 74.9c-28.7 13-66.4 23.3-99.6 27.4-19.8 2.4-19.8 2.4-21.5 4.8-.9 1.3-1.5 4.3-1.5 7.8v5.7l7.6 7.1c13.1 12.3 30 21.9 44.9 25.6 9.5 2.4 29.5 2.4 38.5.1 25.3-6.8 45.6-28.8 56.1-60.8 3.5-10.8 3.7-16.5.8-20.2-1.8-2.3-2.7-2.6-8.2-2.5-5.2.1-8 .9-17.1 5m-3.6 26.5c0 1.8-8.3 12.7-13.5 17.9-10.4 10.4-25.6 16.5-37.3 15-8.9-1.1-22.6-6.3-28.5-10.7-1.7-1.3 0-1.8 14.8-4.6 17.2-3.4 41.2-9.9 55-15 8.9-3.3 9.5-3.5 9.5-2.6"/></svg></span>
      <span class="coming-copy"><span class="coming-label">Show Tracker</span></span>
      <svg class="mini-arrow" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="9 18 15 12 9 6"/></svg>
    </a>
    <a class="coming-item" href="/parks/">
      <span class="coming-icon green"><span class="tracker-glyph" aria-hidden="true" style="-webkit-mask-image:url(/icons/park-roller-coaster.svg?v=12);mask-image:url(/icons/park-roller-coaster.svg?v=12);"></span></span>
      <span class="coming-copy"><span class="coming-label">Theme Parks</span></span>
      <svg class="mini-arrow" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="9 18 15 12 9 6"/></svg>
    </a>
    <a class="coming-item" href="/fitness/">
      <span class="coming-icon fitness"><span class="fitness-glyph" aria-hidden="true"></span></span>
      <span class="coming-copy"><span class="coming-label">Fitness Tracker</span></span>
      <svg class="mini-arrow" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
    </a>
    <a class="coming-item" href="/christmas/" hidden>
      <span class="coming-icon christmas"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M12 8H8.5a2.5 2.5 0 1 1 2.5-2.5L12 8Zm0 0h3.5A2.5 2.5 0 1 0 13 5.5L12 8Z"/></svg></span>
      <span class="coming-copy"><span class="coming-label">Christmas Present Tracker</span></span>
      <svg class="mini-arrow" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
    </a>
  </div>
</section>
<p class="homepage-empty" hidden>All homepage sections are hidden. <a href="/settings">Choose which sections to show</a></p>
HTML;

$html = preg_replace(
    '~<section class="coming-panel">.*?</section>~s',
    $quickLinksPanel,
    $html,
    1,
    $quickLinksCount
);
if ($quickLinksCount !== 1) {
    http_response_code(500);
    echo '<!doctype html><title>Homepage unavailable</title><p>The quick links could not be attached safely.</p>';
    exit;
}

$dashboardPolishStyle = <<<'HTML'
<style id="homepage-dashboard-polish">
  .coming-copy{min-width:0;flex:1;display:block;line-height:1.15}
  .coming-label{display:block;font-size:9.5px;font-weight:700;color:#485357;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .coming-value{display:block;margin-top:4px}
  .coming-meta{display:block;margin-top:3px;font-size:8.5px}

  .quick-links-panel .section-head{padding-bottom:12px;align-items:flex-end;}
  .quick-links-panel .coming-item{min-height:64px;padding:14px 16px;}
  .quick-links-panel .coming-copy{line-height:1.2;}
  .quick-links-panel .coming-label{font-size:12.5px;font-weight:800;color:#263238;line-height:1.2;}
  .quick-links-panel .mini-arrow{margin-left:auto;}

  a.dash-card[href="/parks/"] .card-head-icon,
  a.coming-item[href="/parks/"] .coming-icon{
    color:#6c8966!important;
    background:#edf1ed!important;
  }
  a.dash-card[href="/parks/"] .card-arrow,
  a.dash-card[href="/parks/"] .pill,
  a.dash-card[href="/parks/"] .event-countdown,
  a.dash-card[href="/parks/"] .wide-stats .stat-val,
  a.coming-item[href="/parks/"] .coming-value{
    color:#6c8966!important;
  }
  a.dash-card[href="/parks/"] .pill{background:#edf1ed!important;}
  a.dash-card[href="/parks/"] .media-placeholder.park{
    background:linear-gradient(135deg,#849b7f,#4f684b 75%)!important;
  }

  a.dash-card[href="/holidays/"] .card-head-icon,
  a.dash-card[href="/holidays/"] .initials,
  a.coming-item[href="/holidays/"] .coming-icon{
    color:#76699f!important;
    background:#f0edf7!important;
  }
  a.dash-card[href="/holidays/"] .card-arrow,
  a.dash-card[href="/holidays/"] .allow-stat.used strong,
  a.dash-card[href="/holidays/"] .allow-stat.remain strong,
  a.coming-item[href="/holidays/"] .coming-value{color:#76699f!important;}
  a.dash-card[href="/holidays/"] .progress > span{
    background:linear-gradient(90deg,#76699f,#9182bd)!important;
  }

  a.dash-card[href="/concerts/"] .card-head-icon,
  a.coming-item[href="/concerts/"] .coming-icon{
    color:#c9792b!important;
    background:#fff1e6!important;
  }
  a.dash-card[href="/concerts/"] .card-arrow,
  a.dash-card[href="/concerts/"] .pill,
  a.dash-card[href="/concerts/"] .event-countdown,
  a.dash-card[href="/concerts/"] .wide-stats .stat-val,
  a.coming-item[href="/concerts/"] .coming-value{color:#c9792b!important;}
  a.dash-card[href="/concerts/"] .pill{background:#fff1e6!important;}
  a.dash-card[href="/concerts/"] .media-placeholder.concert{
    background:linear-gradient(135deg,#dc9351,#9f5e22 75%)!important;
  }

  a.dash-card[href="/shows/"] .card-head-icon,
  a.coming-item[href="/shows/"] .coming-icon{
    color:#4f78a8!important;
    background:#eaf1f7!important;
  }
  a.dash-card[href="/shows/"] .card-arrow,
  a.dash-card[href="/shows/"] .pill,
  a.dash-card[href="/shows/"] .event-countdown,
  a.dash-card[href="/shows/"] .wide-stats .stat-val,
  a.coming-item[href="/shows/"] .coming-value{color:#4f78a8!important;}
  a.dash-card[href="/shows/"] .pill{background:#eaf1f7!important;}
  a.dash-card[href="/shows/"] .media-placeholder.show{
    background:linear-gradient(135deg,#6b91bd,#3d5f86 75%)!important;
  }

  .dashboard .coming-item[hidden],.dashboard .dash-card[hidden],.dashboard .quick-links-panel[hidden],.dashboard .main-grid[hidden],.dashboard .homepage-empty[hidden]{display:none!important;}
  .homepage-empty{background:var(--panel);border-radius:var(--radius);padding:20px;line-height:1.5;}
  .travel-totals{grid-template-columns:repeat(auto-fit,minmax(80px,1fr));}
  .travel-totals .stat{min-width:0;}
  .homepage-empty a{color:var(--teal);font-weight:700;}

  /* Compact quick-link navigation: one clean menu on mobile, one row on desktop. */
  .quick-links-panel{padding:0!important;background:transparent!important;border:0!important;box-shadow:none!important;}
  .quick-links-panel .section-head{padding:0 0 12px!important;}
  .quick-links-panel .coming-grid{
    display:grid!important;
    grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr))!important;
    gap:8px!important;
  }
  .quick-links-panel .coming-item{
    min-width:0!important;min-height:54px!important;padding:9px 10px!important;gap:7px!important;
    border-radius:13px!important;background:#fff!important;
  }
  .quick-links-panel .coming-icon{
    width:32px!important;height:32px!important;min-width:32px!important;border-radius:10px!important;
  }
  .quick-links-panel .coming-icon.fitness{background:#e9eaed!important;color:#292b30!important;}
  .quick-links-panel .coming-icon.christmas{background:#F8E8EB!important;color:#A72336!important;}
  .quick-links-panel .fitness-glyph{display:block;width:22px;height:22px;background:currentColor;-webkit-mask:url(/icons/fitness-barbell.png) center/contain no-repeat;mask:url(/icons/fitness-barbell.png) center/contain no-repeat;}
  .quick-links-panel .coming-icon svg{width:22px!important;height:22px!important;}
  .quick-links-panel .coming-icon .tracker-glyph{width:26px!important;height:26px!important;}
  .quick-links-panel .coming-icon img{width:28px!important;height:28px!important;object-fit:contain!important;display:block!important;border-radius:6px!important;}
  .quick-links-panel .coming-icon.tracker-icon{background-color:currentColor!important;background-repeat:no-repeat!important;-webkit-mask-repeat:no-repeat!important;mask-repeat:no-repeat!important;-webkit-mask-position:center!important;mask-position:center!important;-webkit-mask-size:26px 26px!important;mask-size:26px 26px!important;}
  .quick-links-panel .coming-label{font-size:11px!important;}
  .quick-links-panel .mini-arrow{width:11px!important;height:11px!important;}

  /* Shared Concert-style mobile spacing, without touching each section's colour. */
  @media (max-width:800px), (display-mode:standalone) and (max-width:900px) {
    .quick-links-panel{
      padding:0!important;
      width:calc(100% + 18px)!important;
      margin-left:-9px!important;
      margin-right:-9px!important;
      margin-bottom:16px!important;
    }
    .quick-links-panel .section-head{padding:0 11px 10px!important;}
    .quick-links-panel .coming-grid{
      display:block!important;overflow:hidden!important;gap:0!important;
      background:#fff!important;border:1px solid #dfe5e6!important;border-radius:18px!important;
      box-shadow:0 6px 18px rgba(39,54,58,.055)!important;
    }
    .quick-links-panel .coming-item{
      min-height:64px!important;padding:10px 16px!important;gap:14px!important;
      border:0!important;border-radius:0!important;box-shadow:none!important;background:#fff!important;
    }
    .quick-links-panel .coming-item + .coming-item{border-top:1px solid #e8ecec!important;}
    .quick-links-panel .coming-icon{
      width:42px!important;height:42px!important;min-width:42px!important;border-radius:12px!important;
    }
    .quick-links-panel .coming-icon svg{width:24px!important;height:24px!important;}
    .quick-links-panel .coming-icon .tracker-glyph{width:28px!important;height:28px!important;}
    .quick-links-panel .coming-label{font-size:13px!important;font-weight:800!important;color:#263238!important;}
    .quick-links-panel .mini-arrow{margin-left:auto!important;width:12px!important;height:12px!important;}
    .quick-links-panel + .main-grid{margin-top:0!important;}

    .coming-panel{padding:18px!important;}
    .coming-grid{gap:14px!important;}
    .coming-item{padding:16px 18px!important;gap:12px!important;}
    .coming-copy{line-height:1.3!important;}
    .coming-value{margin-top:6px!important;}
    .coming-meta{margin-top:5px!important;line-height:1.4!important;}
    .main-grid{gap:14px!important;}
    .card-head{padding:18px 18px 14px!important;}
    .card-title{line-height:1.24!important;}
    .card-sub{margin-top:5px!important;line-height:1.4!important;}
    .trip-hero{margin-left:18px!important;margin-right:18px!important;padding:18px!important;}
    .trip-name{line-height:1.24!important;}
    .trip-date{margin-top:6px!important;line-height:1.4!important;}
    .stats-row{margin-left:18px!important;margin-right:18px!important;margin-bottom:18px!important;}
    .allowance-wrap{padding-left:18px!important;padding-right:18px!important;padding-bottom:18px!important;}
    .event-card-body{padding-left:18px!important;padding-right:18px!important;}
    .wide-body{padding-left:18px!important;padding-right:18px!important;padding-bottom:18px!important;}
    .event-preview,.wide-preview{gap:14px!important;}
    .event-title{line-height:1.24!important;}
    .event-line{margin-top:6px!important;line-height:1.4!important;}
    .pill{margin-bottom:10px!important;}
  }
</style>
HTML;

$dashboardPolishScript = <<<'HTML'
<script id="homepage-dashboard-polish-runtime">
(() => {
  safeDate = function(d) {
    if (d instanceof Date) return Number.isNaN(d.getTime()) ? null : new Date(d.getTime());
    const s = String(d || '').trim();
    if (!s) return null;
    let m = s.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
    if (m) return new Date(+m[3], +m[2] - 1, +m[1]);
    m = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T\s].*)?$/);
    if (m) return new Date(+m[1], +m[2] - 1, +m[3]);
    const x = new Date(s);
    return Number.isNaN(x.getTime()) ? null : x;
  };

  function setTripHeroPhoto(trip) {
    const hero = document.querySelector('.trip-hero');
    if (!hero) return;
    const photo = String(trip?.photo || trip?.thumbnail || trip?.thumb || '').trim();
    if (!photo) {
      hero.style.removeProperty('background-image');
      hero.style.removeProperty('background-size');
      hero.style.removeProperty('background-position');
      hero.style.removeProperty('background-repeat');
      return;
    }
    hero.style.backgroundImage = `linear-gradient(135deg, rgba(6,49,57,.42), rgba(0,0,0,.58)), url(${JSON.stringify(photo)})`;
    hero.style.backgroundSize = 'cover';
    hero.style.backgroundPosition = 'center';
    hero.style.backgroundRepeat = 'no-repeat';
  }

  loadTrips = async function() {
    try {
      const raw = await window.dbLoadRegistry();
      const trips = (Array.isArray(raw) ? raw : Object.values(raw || {})).filter(t => t && !t.deleted);
      const today = new Date(); today.setHours(0,0,0,0);
      const startOf = t => safeDate(t.dep || t.startDate || t.start || t.date);
      const endOf = t => safeDate(t.ret || t.endDate || t.end || t.dep || t.startDate || t.start || t.date);
      const upcoming = trips.filter(t => { const d = startOf(t); return d && d >= today; }).sort((a,b)=>startOf(a)-startOf(b));
      const completed = trips.filter(t => { const d = endOf(t); return d && d < today; });
      setText('hp-trips', trips.length);
      setText('hp-upcoming', upcoming.length);
      setText('hp-completed', completed.length);

      const next = upcoming[0];
      if (next) {
        const start = startOf(next), end = endOf(next), days = daysUntil(start);
        const name = next.dest || next.name || next.destination || 'Next trip';
        // Older registry entries may pre-date cover-photo synchronisation. If the
        // next trip has no registry thumbnail, read its itinerary cover directly.
        let heroTrip = next;
        if (!(next.photo || next.thumbnail || next.thumb) && next.slug && typeof window.dbLoad === 'function') {
          try {
            const itinerary = await window.dbLoad(next.slug);
            const cover = itinerary?.meta?.coverPhoto || itinerary?.meta?._coverPhoto || itinerary?.coverPhoto || '';
            if (cover) heroTrip = Object.assign({}, next, { photo: cover });
          } catch(e) {}
        }
        setTripHeroPhoto(heroTrip);
        setText('trip-name', name);
        setText('trip-date', end && end.getTime() !== start.getTime() ? `${fmtDate(start)} – ${fmtDate(end)}` : fmtDate(start));
        setText('trip-days', days);
        $('trip-days-label').textContent = `${dayWord(days)} until your trip`;
        setText('cu-trip-value', countdownText(days));
        setText('cu-trip-meta', name);
      } else {
        setTripHeroPhoto(null);
        setText('trip-name', 'No upcoming trip');
        setText('trip-date', 'Add your next itinerary');
        setText('trip-days', '—');
        $('trip-days-label').textContent = 'nothing booked yet';
        setText('cu-trip-value', 'Nothing booked');
        setText('cu-trip-meta', `${trips.length} trips recorded`);
      }
    } catch(e) {
      setTripHeroPhoto(null);
      ['hp-trips','hp-upcoming','hp-completed','trip-name','trip-date','trip-days','cu-trip-value','cu-trip-meta'].forEach(id => setText(id,'—'));
    }
  };

  loadShows = async function() {
    try {
      const rec = await window.dbLoad('shows');
      const list = rec && Array.isArray(rec.list) ? rec.list : [];
      const now = new Date();
      const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
      const monthStart = new Date(now.getFullYear(), now.getMonth(), 1);
      const hasExactShowDay = c => /^\d{1,2}\/\d{1,2}\/\d{4}$/.test(String(c.date || '').trim());
      const isUpcomingShow = c => {
        const d = parseMY(c.date);
        if (!d) return false;
        return hasExactShowDay(c) ? d >= today : d >= monthStart;
      };
      const upcoming = list.filter(isUpcomingShow)
                           .sort((a,b) => parseMY(a.date) - parseMY(b.date));
      const seen = list.filter(c => { const d = parseMY(c.date); return !d || !isUpcomingShow(c); });
      setText('sh-shows', seen.length);
      setText('sh-theatres', new Set(seen.map(c => (c.theatre || '').trim().toLowerCase()).filter(Boolean)).size);
      setText('sh-year', seen.filter(c => (c.date || '').includes(String(now.getFullYear()))).length);
      const latest = seen.filter(c => parseMY(c.date)).sort((a,b) => parseMY(b.date) - parseMY(a.date))[0];
      const next = upcoming[0];
      const lead = next || latest;
      if (lead) {
        const isNext = !!next;
        const d = parseMY(lead.date);
        const exactDay = /^\d{1,2}\/\d{1,2}\/\d{4}$/.test(String(lead.date || '').trim());
        let showCountdown = '';
        if (isNext) {
          if (exactDay) {
            const days = daysUntil(d);
            showCountdown = days === 0 ? 'Today' : days === 1 ? 'Tomorrow' : countdownText(days);
          } else {
            const months = monthsUntil(d);
            showCountdown = months === 0 ? 'This month' : months === 1 ? 'Next month' : countdownText(months, 'month');
          }
        }
        $('show-pill').textContent = isNext ? 'Upcoming' : 'Latest';
        setText('show-name', lead.name || 'Show');
        setText('show-place', [lead.theatre, lead.location].filter(Boolean).join(', '));
        $('show-countdown').textContent = isNext ? showCountdown + ' ·' : '';
        $('show-date').textContent = fmtMY(lead.date);
        if (lead.thumb) setImg('show-img', lead.thumb);
        if (lead.hasPhoto && lead.id) {
          try {
            const photoRec = await window.dbLoad('show-photo-' + lead.id);
            if (photoRec && photoRec.photo) setImg('show-img', photoRec.photo);
          } catch (e) {}
        }
        setText('cu-show-value', isNext ? showCountdown : 'No upcoming');
        setText('cu-show-meta', isNext ? (lead.name || 'Next show') : (latest ? `Latest: ${latest.name || 'Show'}` : 'No shows logged'));
      } else {
        setText('show-name', 'No shows logged');
        setText('show-place', 'Add your next show');
        setText('cu-show-value', 'Nothing booked');
        setText('cu-show-meta', 'Add your next show');
        $('show-countdown').textContent = '';
        $('show-date').textContent = '';
      }
    } catch(e) {
      ['sh-shows','sh-theatres','sh-year','show-name','show-place','cu-show-value','cu-show-meta'].forEach(id => setText(id,'—'));
    }
  };

  async function chooseCoasterHomepageImage() {
  const input=document.createElement('input'); input.type='file'; input.accept='image/*';
  input.onchange=()=>{const file=input.files&&input.files[0];if(!file)return;const reader=new FileReader();reader.onload=async()=>{try{await window.dbSave('homepage-coaster-image',{photo:reader.result});setImg('park-img',reader.result);}catch(e){}};reader.readAsDataURL(file);}; input.click();
}
function enableCoasterImageOverride() {
  const img=$('park-img'); if(!img||img.dataset.overrideReady)return; img.dataset.overrideReady='1';
  const media=img.parentElement;if(!media)return;media.style.position='relative';
  const edit=document.createElement('button');edit.type='button';edit.title='Change coaster image';edit.setAttribute('aria-label','Change coaster image');
  edit.innerHTML='<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>';
  Object.assign(edit.style,{position:'absolute',right:'8px',top:'8px',width:'30px',height:'30px',border:'0',borderRadius:'50%',background:'rgba(255,255,255,.94)',color:'#315b43',display:'flex',alignItems:'center',justifyContent:'center',cursor:'pointer',opacity:'0',transform:'scale(.88)',pointerEvents:'none',transition:'opacity .18s ease, transform .18s ease',zIndex:'4',boxShadow:'0 2px 8px rgba(0,0,0,.18)'});
  media.appendChild(edit);let timer=null;const hide=()=>{clearTimeout(timer);edit.style.opacity='0';edit.style.transform='scale(.88)';edit.style.pointerEvents='none';};
  media.addEventListener('mouseenter',()=>{clearTimeout(timer);timer=setTimeout(()=>{edit.style.opacity='1';edit.style.transform='scale(1)';edit.style.pointerEvents='auto';},2000);});media.addEventListener('mouseleave',hide);
  edit.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();chooseCoasterHomepageImage();});
}
loadParks = async function() {
  try {
    const rec = await window.dbLoad('parks');
    const list = rec && Array.isArray(rec.list) ? rec.list : [];
    const today = new Date(); today.setHours(0,0,0,0);
    const seen = list.filter(v => { const d = parseDMY(v.date); return !d || d <= today; });
    const credits = new Set();
    const coasterName = c => typeof c === 'string'
      ? c.replace(/\s*\*\s*$/, '').trim()
      : String(c?.name || '').trim();
    const creditRows = [];
    seen.forEach((v, visitIndex) => (Array.isArray(v.coasters) ? v.coasters : []).forEach((c, coasterIndex) => {
      const name = coasterName(c);
      if (!name) return;
      credits.add((v.park || '').trim().toLowerCase() + '|' + name.toLowerCase());
      const addedAt = typeof c === 'object' && c?.addedAt ? new Date(c.addedAt) : null;
      creditRows.push({ name, visit: v, date: parseDMY(v.date), addedAt, visitIndex, coasterIndex });
    }));
    setText('pk-parks', new Set(seen.map(v => (v.park || '').trim().toLowerCase()).filter(Boolean)).size);
    setText('pk-credits', credits.size);
    setText('pk-year', seen.filter(v => { const d = parseDMY(v.date); return d && d.getFullYear() === new Date().getFullYear(); }).length);

    // Toxic Garden is the final historical credit. Old addedAt values are not
    // trustworthy because legacy records were timestamped retrospectively.
    // New credits created after this cleanup receive a timestamp later than this
    // cutoff and are the only records allowed to replace Toxic Garden.
    const LEGACY_CREDIT_CUTOFF = new Date('2026-09-30T20:03:42Z');
    const toxicGarden = creditRows.find(c => c.name.trim().toLowerCase() === 'toxic garden');
    const genuinelyNew = creditRows
      .filter(c => c.addedAt && !Number.isNaN(c.addedAt.getTime()) && c.addedAt > LEGACY_CREDIT_CUTOFF)
      .sort((a, b) => b.addedAt - a.addedAt);
    let latestCredit = genuinelyNew[0] || toxicGarden || null;
    if (!latestCredit) {
      latestCredit = creditRows.slice()
        .sort((a, b) => b.visitIndex - a.visitIndex || b.coasterIndex - a.coasterIndex)[0];
    }
    if (latestCredit) {
      const lead = latestCredit.visit;
      $('park-pill').textContent = 'Latest credit';
      setText('park-name', latestCredit.name);
      setText('park-place', lead.park || 'Theme park');
      $('park-countdown').textContent = '';
      // The homepage card tracks the year the latest credit was added,
      // independently of the historical park-visit date.
      const addedYear = latestCredit.addedAt && !Number.isNaN(latestCredit.addedAt.getTime())
        ? latestCredit.addedAt.getFullYear()
        : 2026;
      $('park-date').textContent = String(addedYear);
      // A manually selected homepage coaster image always wins.
      let manualCoasterImage = null;
      try {
        const manualRec = await window.dbLoad('homepage-coaster-image');
        manualCoasterImage = manualRec && manualRec.photo ? manualRec.photo : null;
      } catch (e) {}
      enableCoasterImageOverride();
      if (manualCoasterImage) setImg('park-img', manualCoasterImage);

      // Pull the exact coaster's Wikipedia lead image only.
      // Do not use a broad park search: that can return entrances or unrelated rides.
      let coasterImageFound = !!manualCoasterImage;
      if (!manualCoasterImage) try {
        const title = String(latestCredit.name || '').trim();
        const api = 'https://en.wikipedia.org/w/api.php?action=query&redirects=1'
          + '&prop=pageimages&piprop=thumbnail&pithumbsize=1200&format=json&origin=*&titles='
          + encodeURIComponent(title);
        const res = await fetch(api);
        if (res.ok) {
          const json = await res.json();
          const pages = Object.values(json?.query?.pages || {});
          const hit = pages.find(p => p && !p.missing && p.thumbnail?.source);
          if (hit) {
            setImg('park-img', hit.thumbnail.source);
            coasterImageFound = true;
          }
        }
      } catch (e) {}
      if (!coasterImageFound && lead.thumb) setImg('park-img', lead.thumb);
      if (!coasterImageFound && lead.hasPhoto && lead.id) {
        try {
          const photoRec = await window.dbLoad('park-photo-' + lead.id);
          if (photoRec && photoRec.photo) setImg('park-img', photoRec.photo);
        } catch (e) {}
      }

      // If this particular visit has no thumbnail, reuse another saved image
      // from the same theme park.
      if (!coasterImageFound && !lead.thumb) {
        const samePark = seen.find(v =>
          v.id !== lead.id
          && (v.park || '').trim().toLowerCase() === (lead.park || '').trim().toLowerCase()
          && (v.thumb || v.hasPhoto)
        );
        if (samePark) {
          if (samePark.thumb) setImg('park-img', samePark.thumb);
          if (samePark.hasPhoto && samePark.id) {
            try {
              const photoRec = await window.dbLoad('park-photo-' + samePark.id);
              if (photoRec && photoRec.photo) setImg('park-img', photoRec.photo);
            } catch (e) {}
          }
        }
      }
      setText('cu-park-value', latestCredit.name);
      setText('cu-park-meta', lead.park || 'Theme park');
    } else {
      $('park-pill').textContent = 'No credits';
      setText('park-name', 'No coaster credits logged');
      setText('park-place', 'Add your first coaster');
      setText('cu-park-value', 'Nothing logged');
      setText('cu-park-meta', 'Add your first coaster');
      $('park-countdown').textContent = '';
      $('park-date').textContent = '';
    }
  } catch(e) {
    ['pk-parks','pk-credits','pk-year','park-name','park-place','cu-park-value','cu-park-meta'].forEach(id => setText(id,'—'));
  }
  };

})();
</script>
HTML;

$logoutStyle = <<<'HTML'
<style>
  .home-logout-btn{position:fixed;top:18px;right:100px;z-index:11;height:36px;padding:0 12px;border:0;border-radius:10px;background:rgba(255,255,255,.82);color:#888;display:flex;align-items:center;justify-content:center;gap:7px;font-family:'Montserrat',sans-serif;font-size:11px;font-weight:700;cursor:pointer;box-shadow:0 1px 3px rgba(0,0,0,.08),0 0 0 .5px rgba(0,0,0,.05);transition:color .15s,background .15s,box-shadow .15s,transform .1s;backdrop-filter:blur(8px)}
  .home-logout-btn:hover{color:#e53e3e;background:#fff;box-shadow:0 3px 10px rgba(0,0,0,.1);transform:translateY(-1px)}
  .home-logout-btn:disabled{opacity:.55;cursor:default;transform:none}
  .home-logout-btn svg{flex:0 0 auto}
  @media(max-width:640px){.home-logout-btn{right:100px;width:36px;padding:0}.home-logout-label{display:none}}
</style>
HTML;

$logoutButton = <<<'HTML'
<button class="home-logout-btn" id="home-logout-btn" type="button" title="Log out" aria-label="Log out">
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
  <span class="home-logout-label">Log out</span>
</button>
HTML;

$logoutScript = <<<'HTML'
<script>
(() => {
  const button = document.getElementById('home-logout-btn');
  if (!button) return;

  button.addEventListener('click', async () => {
    if (button.disabled) return;
    button.disabled = true;
    const label = button.querySelector('.home-logout-label');
    if (label) label.textContent = 'Logging out…';

    let token = '';
    try {
      const raw = localStorage.getItem('jh_auth') || sessionStorage.getItem('jh_auth') || 'null';
      token = JSON.parse(raw)?.sessionToken || '';
    } catch {}

    try {
      if (token) {
        await fetch('/auth-v2.php?action=logout', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-Auth-Token': token },
          cache: 'no-store',
          credentials: 'same-origin',
          body: '{}'
        });
      }
    } catch {}

    try { localStorage.removeItem('jh_auth'); } catch {}
    try { sessionStorage.removeItem('jh_auth'); } catch {}
    window._mytripsAuthed = false;

    const existingOverlay = document.getElementById('pin-overlay');
    if (existingOverlay) existingOverlay.remove();
    if (typeof window.showPinOverlay === 'function') {
      window.showPinOverlay();
    } else {
      location.reload();
    }
  });
})();
</script>
HTML;

$homepagePreferencesVersion = @filemtime(__DIR__ . '/homepage-preferences.js') ?: time();
$homepagePreferences = '<script src="/homepage-preferences.js?v=' . $homepagePreferencesVersion . '" defer></script>';

$headCount = 0;
$html = str_replace('</head>', $dashboardPolishStyle . "\n" . $logoutStyle . "\n" . $homepagePreferences . "\n</head>", $html, $headCount);
$bodyOpenCount = 0;
$html = str_replace('<body>', '<body>' . "\n" . $logoutButton, $html, $bodyOpenCount);
$bodyCloseCount = 0;
$html = str_replace('</body>', $dashboardPolishScript . "\n" . $logoutScript . "\n</body>", $html, $bodyCloseCount);
if ($headCount !== 1 || $bodyOpenCount !== 1 || $bodyCloseCount !== 1) {
    http_response_code(500);
    echo '<!doctype html><title>Homepage unavailable</title><p>The homepage controls could not be attached safely.</p>';
    exit;
}

echo $html;

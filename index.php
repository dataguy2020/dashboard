<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Maryland EOC Dashboard 3.0</title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="assets/dashboard.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script></head>
<body class="eoc-v3-polished">
<header class="eoc-header">
  <div class="eoc-brand">
    <div class="brand-mark" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
    <div class="brand-copy">
      <div class="brand-line"><strong>Maryland</strong><span class="brand-divider"></span><h1>EOC Dashboard</h1><span class="version-tag">Version 3</span></div>
      <p>Real-time situational awareness for Maryland</p>
    </div>
  </div>
  <div class="eoc-header-right">
    <div class="header-clock"><span class="clock-icon">◷</span><div><strong id="headerClock">Eastern Time</strong><small id="headerDate">Live operations view</small></div></div>
    <div class="system-pill"><span class="live-dot"></span><span id="systemStatusHeader">Connecting</span></div>
    <div class="header-actions">
      <label class="switch-label compact-control"><input id="autoRefresh" type="checkbox" checked> Auto</label>
      <select id="refreshInterval" aria-label="Refresh interval"><option value="30">30 sec</option><option value="60" selected>60 sec</option><option value="300">5 min</option></select>
      <button id="themeBtn" class="secondary-btn" type="button">Light mode</button>
      <select id="layoutMode" class="secondary-btn" aria-label="Dashboard layout"><option value="operations">Operations</option><option value="aviation">Aviation</option><option value="weather">Weather</option><option value="executive">Executive</option></select>
      <button id="refreshBtn">Refresh now</button>
      <div class="more-actions">
        <button class="secondary-btn more-toggle" type="button" aria-label="More dashboard controls">•••</button>
        <div class="more-menu">
          <button id="exportBtn" class="secondary-btn" type="button">Export JSON</button>
          <button id="printBtn" class="secondary-btn" type="button">Print / PDF</button>
          <label class="switch-label"><input id="soundAlerts" type="checkbox"> Sound alerts</label>
          <button id="resetLayoutBtn" class="secondary-btn" type="button">Reset layout</button>
        </div>
      </div>
      <span id="lastUpdated" class="visually-muted">Loading…</span>
    </div>
  </div>
</header>
<main>
<section class="toolbar"><div class="search-wrap"><span>⌕</span><input id="globalSearch" type="search" aria-label="Global search" placeholder="Search county, airport, alert, or news…"></div><div class="status"><span class="live-dot"></span><span id="systemStatus">Connecting to data services</span></div></section>
<section class="kpis"><article data-jump="outagesPanel"><span>Customers Out</span><strong id="kpiOut">—</strong><small>Click to open map</small></article><article data-jump="outagesPanel"><span>Statewide Outage</span><strong id="kpiPct">—</strong><small>Latest statewide snapshot</small></article><article data-jump="gasPanel"><span>MD Regular Gas</span><strong id="kpiGas">—</strong><small>Per gallon</small></article><article data-jump="alertsPanel"><span>Displayed Weather Alerts</span><strong id="kpiAlerts">—</strong><small id="kpiAlertsDetail">— source records · — event types</small></article><article data-jump="metarPanel"><span>Reporting Airports</span><strong id="kpiAirports">—</strong><small>Latest METAR stations</small></article></section>
<section class="grid" id="dashboardGrid">
<article class="panel span-2" id="outagesPanel" draggable="true"><div class="panel-head"><div><h2>Power Outages by County</h2><div id="outageTime" class="snapshot-time" role="button" tabindex="0" title="Click to switch between detailed and compact time display"><span class="snapshot-label">Latest database snapshot</span><strong id="snapshotClock">—</strong><span id="snapshotDate">—</span><span id="snapshotAge" class="snapshot-age">Age: —</span></div></div><div class="panel-actions"><button id="marylandHome" class="icon-btn maryland-home" type="button" title="Return to the statewide Maryland view" aria-label="Return to Maryland statewide view">⌂ MD</button><select id="outageMetric"><option value="outages">Customers out</option><option value="percent_out">Percent out</option></select><button class="icon-btn fullscreen" data-target="map">⛶</button><button class="icon-btn collapse">−</button></div></div><div class="panel-body"><div class="map-layer-bar" aria-label="Operational map layers"><label><input id="layerOutages" type="checkbox" checked> Outages</label><label><input id="layerAirports" type="checkbox" checked> Airports</label><label><input id="layerFaa" type="checkbox" checked> FAA</label><label><input id="layerAqi" type="checkbox"> AQI</label><label class="disabled-layer" title="Requires a road-closure table"><input type="checkbox" disabled> Roads</label><label><input id="layerRadar" type="checkbox"> Radar</label></div>
<div id="radarControls" class="radar-controls" hidden>
  <div class="radar-control-row">
    <button id="radarPrevious" type="button" title="Previous radar frame" aria-label="Previous radar frame">◀</button>
    <button id="radarPlay" type="button" title="Play radar animation" aria-label="Play radar animation">▶ Play</button>
    <button id="radarNext" type="button" title="Next radar frame" aria-label="Next radar frame">▶</button>
    <input id="radarTimeline" type="range" min="0" max="0" value="0" aria-label="Radar frame">
    <strong id="radarTimestamp">Radar off</strong>
  </div>
  <div class="radar-control-row radar-options">
    <label>Opacity <input id="radarOpacity" type="range" min="10" max="100" value="65" aria-label="Radar opacity"></label>
    <label>Speed <select id="radarSpeed"><option value="700">Slow</option><option value="400" selected>Normal</option><option value="220">Fast</option></select></label>
    <label><input id="radarFollowLatest" type="checkbox" checked> Follow newest</label>
    <span id="radarStatus" class="radar-status">Loading radar…</span>
  </div>
</div><div id="map"></div><div id="countyDetail" class="selection-card">Select a county on the map or table.</div><div class="table-tools"><input id="countyFilter" type="search" placeholder="Filter counties"><button id="clearCounty">Clear selection</button></div><div class="table-wrap"><table><thead><tr><th data-sort="area">County ↕</th><th data-sort="outages">Out ↕</th><th data-sort="customers">Customers ↕</th><th data-sort="percent_out">% Out ↕</th></tr></thead><tbody id="outageRows"></tbody></table></div></div></article>
<article class="panel span-2" id="outageHistoryPanel" draggable="true"><div class="panel-head"><div><h2>Power Outage History</h2><small id="outageHistorySummary">Statewide customers without power</small></div><div class="panel-actions"><select id="outageHistoryScope" aria-label="Outage history area"><option value="STATE">Statewide</option></select><select id="outageHistoryRange" aria-label="Outage history time range"><option value="24h">Last 24 hours</option><option value="7d" selected>Last 7 days</option><option value="30d">Last 30 days</option><option value="90d">Last 90 days</option><option value="all">All history</option></select><button class="icon-btn collapse">−</button></div></div><div class="panel-body"><div class="history-chart-wrap"><canvas id="outageHistoryChart"></canvas></div><div id="outageHistoryStats" class="summary-row"></div></div></article>
<article class="panel" id="gasPanel" draggable="true"><div class="panel-head"><h2>Maryland Gas Prices</h2><div class="panel-actions"><select id="gasMetric"><option value="regular">Regular</option><option value="mid_grade">Mid-grade</option><option value="premium">Premium</option><option value="diesel">Diesel</option></select><button class="icon-btn collapse">−</button></div></div><div class="panel-body"><div id="gasCards" class="gas-grid"></div><canvas id="gasChart"></canvas></div></article>
<article class="panel" id="metarPanel" draggable="true"><div class="panel-head"><h2>Airport Weather (METAR)</h2><button class="icon-btn collapse">−</button></div><div class="panel-body"><div class="filter-row"><input id="airportFilter" type="search" placeholder="Filter airport"><select id="flightFilter"><option value="ALL">All categories</option><option>VFR</option><option>MVFR</option><option>IFR</option><option>LIFR</option></select></div><div id="metarList" class="stack"></div></div></article>
<article class="panel" id="alertsPanel" draggable="true"><div class="panel-head"><div><h2>NWS Watches & Warnings</h2><small id="alertPanelCount">— displayed alerts</small></div><button class="icon-btn collapse">−</button></div><div class="panel-body"><div class="filter-row"><input id="alertFilter" type="search" placeholder="Filter alerts"><select id="severityFilter"><option value="ALL">All severities</option><option>Extreme</option><option>Severe</option><option>Moderate</option><option>Minor</option></select></div><div id="alertList" class="stack"></div></div></article>
<article class="panel" id="faaPanel" draggable="true"><div class="panel-head"><h2>FAA Airport Advisories</h2><button class="icon-btn collapse">−</button></div><div class="panel-body"><div id="faaList" class="stack"></div></div></article>
<article class="panel span-2" id="airPanel" draggable="true"><div class="panel-head"><h2>Air Quality Sensors</h2><div class="panel-actions"><button class="icon-btn fullscreen" data-target="airMap">⛶</button><button class="icon-btn collapse">−</button></div></div><div class="panel-body"><div id="airMap"></div><div id="airSummary" class="summary-row"></div></div></article>
<article class="panel" id="newsPanel" draggable="true"><div class="panel-head"><div><h2>Anne Arundel County News</h2><small id="newsCount">—</small></div><button class="icon-btn collapse">−</button></div><div class="panel-body"><div class="filter-row"><input id="newsFilter" type="search" placeholder="Search county news"><select id="newsDepartment"><option value="ALL">All departments</option></select></div><div id="newsList" class="stack"></div></div></article>
</section></main><div id="toastRegion" class="toast-region" aria-live="polite"></div><footer>Maryland EOC Dashboard 3.0 · Interactive AJAX operations view · Database snapshots shown in America/New_York (EST/EDT)</footer><script src="assets/dashboard.js"></script></body></html>
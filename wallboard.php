<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Chesapeake Operations Wallboard</title>
  <link rel="icon" type="image/svg+xml" href="assets/favicon.svg?v=1">
  <link rel="stylesheet" href="assets/wallboard.css?v=2">
  <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
  <script defer src="assets/wallboard.js?v=2"></script>
</head>
<body>
  <main>
    <header class="wallboard-header">
      <div>
        <p class="eyebrow">READ-ONLY PUBLIC OPERATIONS DISPLAY</p>
        <h1>Chesapeake Operations Wallboard</h1>
        <p class="subtitle">Current regional conditions for PA, MD, DE, VA, WV, and DC</p>
      </div>
      <div class="clock-panel">
        <time id="clock">Loading…</time>
        <small id="updated">Waiting for data…</small>
      </div>
    </header>

    <div id="message" class="message" hidden></div>
    <section id="kpis" aria-label="Current operational summary"></section>

    <section class="wallboard-grid">
      <article class="panel alerts-panel">
        <div class="panel-head"><div><h2>Active Weather Alerts</h2><p>Official NWS alerts currently reported for the region</p></div><b id="alert-count">0</b></div>
        <div id="alerts" class="feed"></div>
      </article>

      <article class="panel chart-panel">
        <div class="panel-head"><div><h2>Maryland Power Outages Over Time</h2><p>Authoritative Maryland county totals for the previous 24 hours</p></div></div>
        <div class="chart-wrap"><canvas id="outage-chart"></canvas></div>
      </article>

      <article class="panel">
        <div class="panel-head"><div><h2>Largest County Outages</h2><p>Latest county outage observation</p></div></div>
        <div id="counties" class="feed"></div>
      </article>

      <article class="panel">
        <div class="panel-head"><div><h2>Regional Rivers &amp; Water</h2><p>Active gauges by flood category</p></div></div>
        <div id="rivers" class="status-grid"></div>
      </article>

      <article class="panel compact-panel">
        <div class="panel-head"><div><h2>Airports</h2><p>Latest reported flight conditions</p></div></div>
        <div id="airports" class="status-grid"></div>
      </article>

      <article class="panel compact-panel">
        <div class="panel-head"><div><h2>Data Status</h2><p>Source timestamps shown in Eastern Time</p></div></div>
        <div id="freshness" class="feed"></div>
      </article>
    </section>

    <footer>Automatically refreshes every 10 minutes · Public operational summary · Dashboard Data Guy 2020</footer>
  </main>
</body>
</html>

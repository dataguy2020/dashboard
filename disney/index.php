<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';
$config = app_config();
$appName = htmlspecialchars($config['app']['name'] ?? 'Disney Wait Times', ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $appName ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
    <script src="assets/js/app.js" defer></script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <div class="brand-mark">WDW</div>
            <div>
                <strong>ParkPulse</strong>
                <span>Wait-time intelligence</span>
            </div>
        </div>

        <nav class="nav" aria-label="Primary navigation">
            <button class="nav-link active" data-view="overview">Overview</button>
            <button class="nav-link" data-view="attractions">Attractions</button>
            <button class="nav-link" data-view="trends">Trends</button>
            <button class="nav-link" data-view="reliability">Reliability</button>
            <button class="nav-link" data-view="schedules">Schedules</button>
        </nav>

        <div class="sidebar-footer">
            <span class="status-dot"></span>
            <div>
                <strong id="dataStatus">Checking database</strong>
                <small id="latestPoll">No poll loaded</small>
            </div>
        </div>
    </aside>

    <main class="main">
        <header class="topbar">
            <button class="menu-button" id="menuButton" aria-label="Toggle navigation">☰</button>
            <div>
                <h1 id="pageTitle">Overview</h1>
                <p id="pageSubtitle">Live conditions across Walt Disney World</p>
            </div>
            <button class="refresh-button" id="refreshButton">Refresh</button>
        </header>

        <section class="view active" id="view-overview">
            <div class="metric-grid">
                <article class="metric-card">
                    <span>Average wait</span>
                    <strong id="metricAverageWait">—</strong>
                    <small>Across reporting attractions</small>
                </article>
                <article class="metric-card">
                    <span>Operating</span>
                    <strong id="metricOperating">—</strong>
                    <small>Currently open</small>
                </article>
                <article class="metric-card">
                    <span>Temporarily down</span>
                    <strong id="metricDown">—</strong>
                    <small>Down or temporarily closed</small>
                </article>
                <article class="metric-card">
                    <span>Longest wait</span>
                    <strong id="metricLongest">—</strong>
                    <small>Current maximum</small>
                </article>
            </div>

            <div class="content-grid two">
                <article class="panel">
                    <div class="panel-heading">
                        <div>
                            <h2>Park status</h2>
                            <p>Current operating and wait-time summary</p>
                        </div>
                    </div>
                    <div id="parkCards" class="park-grid"></div>
                </article>

                <article class="panel">
                    <div class="panel-heading">
                        <div>
                            <h2>Longest waits now</h2>
                            <p>Highest current standby waits</p>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Attraction</th><th>Status</th><th>Wait</th></tr></thead>
                            <tbody id="topWaitsBody"></tbody>
                        </table>
                    </div>
                </article>
            </div>

            <article class="panel">
                <div class="panel-heading">
                    <div>
                        <h2>Park average trend</h2>
                        <p>Recent daily average wait time</p>
                    </div>
                </div>
                <div class="chart-wrap"><canvas id="overviewTrendChart"></canvas></div>
            </article>
        </section>

        <section class="view" id="view-attractions">
            <article class="panel">
                <div class="filters">
                    <label>Park<select id="attractionPark"><option value="">All parks</option></select></label>
                    <label>Status<select id="attractionStatus">
                        <option value="">All statuses</option>
                        <option value="OPERATING">Operating</option>
                        <option value="DOWN">Down</option>
                        <option value="TEMPORARILY_CLOSED">Temporarily closed</option>
                        <option value="CLOSED">Closed</option>
                        <option value="REFURBISHMENT">Refurbishment</option>
                    </select></label>
                    <label class="search-label">Search<input id="attractionSearch" type="search" placeholder="Search attractions"></label>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr>
                            <th>Attraction</th><th>Park</th><th>Status</th><th>Standby</th>
                            <th>Single rider</th><th>Return window</th><th>Updated</th>
                        </tr></thead>
                        <tbody id="attractionsBody"></tbody>
                    </table>
                </div>
            </article>
        </section>

        <section class="view" id="view-trends">
            <article class="panel">
                <div class="filters">
                    <label>Park<select id="trendPark"><option value="">All parks</option></select></label>
                    <label>Attraction<select id="trendAttraction"><option value="">Park-wide average</option></select></label>
                    <label>Period<select id="trendPeriod">
                        <option value="hourly">Hourly</option>
                        <option value="daily" selected>Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                        <option value="yearly">Yearly</option>
                    </select></label>
                </div>
                <div class="chart-wrap large"><canvas id="trendChart"></canvas></div>
            </article>
            <div class="content-grid two">
                <article class="panel">
                    <div class="panel-heading"><div><h2>Wait range</h2><p>Minimum, average, and maximum waits</p></div></div>
                    <div class="chart-wrap"><canvas id="rangeChart"></canvas></div>
                </article>
                <article class="panel">
                    <div class="panel-heading"><div><h2>Operating percentage</h2><p>Availability for the selected period</p></div></div>
                    <div class="chart-wrap"><canvas id="availabilityChart"></canvas></div>
                </article>
            </div>
        </section>

        <section class="view" id="view-reliability">
            <div class="content-grid two">
                <article class="panel">
                    <div class="panel-heading">
                        <div><h2>Attraction reliability</h2><p>Lowest operating percentage first</p></div>
                        <label class="inline-control">Window<select id="reliabilityDays">
                            <option value="7">7 days</option>
                            <option value="14">14 days</option>
                            <option value="30" selected>30 days</option>
                            <option value="90">90 days</option>
                        </select></label>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Attraction</th><th>Park</th><th>Operating</th><th>Avg wait</th><th>Down samples</th></tr></thead>
                            <tbody id="reliabilityBody"></tbody>
                        </table>
                    </div>
                </article>
                <article class="panel">
                    <div class="panel-heading"><div><h2>Status events</h2><p>Recent closures and downtime intervals</p></div></div>
                    <div id="eventsList" class="event-list"></div>
                </article>
            </div>
        </section>

        <section class="view" id="view-schedules">
            <article class="panel">
                <div class="panel-heading"><div><h2>Upcoming park schedules</h2><p>Operating hours from the schedule feed</p></div></div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Date</th><th>Park</th><th>Type</th><th>Opening</th><th>Closing</th><th>Description</th></tr></thead>
                        <tbody id="schedulesBody"></tbody>
                    </table>
                </div>
            </article>
        </section>

        <div class="toast" id="toast" role="status" aria-live="polite"></div>
    </main>
</div>
</body>
</html>

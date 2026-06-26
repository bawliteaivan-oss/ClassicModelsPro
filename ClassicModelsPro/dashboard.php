<?php
$dw = new mysqli("localhost", "root", "", "classicmodels_pro_dw");
if ($dw->connect_error) die("Connection failed: " . $dw->connect_error);

// Get date range
$dateRange = $dw->query("SELECT MIN(full_date) as min_d, MAX(full_date) as max_d FROM dim_date")->fetch_assoc();

// Filters
$dateFrom  = (isset($_GET['date_from']) && $_GET['date_from'] !== '') ? $_GET['date_from'] : ($dateRange['min_d'] ?? '2003-01-01');
$dateTo    = (isset($_GET['date_to'])   && $_GET['date_to']   !== '') ? $_GET['date_to']   : ($dateRange['max_d'] ?? '2005-12-31');
$period    = isset($_GET['period'])   ? $_GET['period']   : 'quarterly';
$location  = isset($_GET['location']) ? $dw->real_escape_string($_GET['location']) : '';
$loyalty   = isset($_GET['loyalty'])  ? $dw->real_escape_string($_GET['loyalty'])  : '';

// WHERE clauses
$dateW    = "d.full_date BETWEEN '$dateFrom' AND '$dateTo'";
$locW     = $location ? "AND c.city = '$location'" : '';
$loyaltyW = $loyalty  ? "AND c.loyalty_tier = '$loyalty'" : '';

// Cities for dropdown
$citiesQ = $dw->query("SELECT DISTINCT city FROM dim_customer ORDER BY city");
$cityList = [];
while($r = $citiesQ->fetch_assoc()) $cityList[] = $r['city'];

// Q1: Sales by City
$q1 = $dw->query("SELECT c.city, SUM(f.total_sales) AS total FROM fact_sales f JOIN dim_customer c ON f.customer_key=c.customer_key JOIN dim_date d ON f.date_key=d.date_key WHERE $dateW $locW $loyaltyW GROUP BY c.city ORDER BY total DESC LIMIT 10");
$q1data = []; while($r=$q1->fetch_assoc()) $q1data[]=$r;

// Q2: Sales by Product
$q2 = $dw->query("SELECT p.product_name, SUM(f.total_sales) AS total FROM fact_sales f JOIN dim_product p ON f.product_key=p.product_key JOIN dim_customer c ON f.customer_key=c.customer_key JOIN dim_date d ON f.date_key=d.date_key WHERE $dateW $locW $loyaltyW GROUP BY p.product_name ORDER BY total DESC LIMIT 10");
$q2data = []; while($r=$q2->fetch_assoc()) $q2data[]=$r;

// Q3: Sales by Office
$q3 = $dw->query("SELECT o.city AS office_city, SUM(f.total_sales) AS total FROM fact_sales f JOIN dim_office o ON f.office_key=o.office_key JOIN dim_customer c ON f.customer_key=c.customer_key JOIN dim_date d ON f.date_key=d.date_key WHERE $dateW $locW $loyaltyW GROUP BY o.city ORDER BY total DESC");
$q3data = []; while($r=$q3->fetch_assoc()) $q3data[]=$r;

// Q4: Sales by Employee
$q4 = $dw->query("SELECT e.full_name, SUM(f.total_sales) AS total FROM fact_sales f JOIN dim_employee e ON f.employee_key=e.employee_key JOIN dim_customer c ON f.customer_key=c.customer_key JOIN dim_date d ON f.date_key=d.date_key WHERE $dateW $locW $loyaltyW GROUP BY e.full_name ORDER BY total DESC LIMIT 10");
$q4data = []; while($r=$q4->fetch_assoc()) $q4data[]=$r;

// Q5: Revenue trend
if($period==='annually') { $grp="d.year"; $lbl="CONCAT(d.year)"; $ord="d.year"; }
elseif($period==='semi_annually') { $grp="d.year,CEIL(d.month/6)"; $lbl="CONCAT(d.year,' H',CEIL(d.month/6))"; $ord="d.year,CEIL(d.month/6)"; }
else { $grp="d.year,d.quarter"; $lbl="CONCAT(d.year,' Q',d.quarter)"; $ord="d.year,d.quarter"; }
$q5 = $dw->query("SELECT $lbl AS period_label, SUM(f.total_sales) AS total FROM fact_sales f JOIN dim_date d ON f.date_key=d.date_key JOIN dim_customer c ON f.customer_key=c.customer_key WHERE $dateW $locW $loyaltyW GROUP BY $grp ORDER BY $ord");
$q5data = []; while($r=$q5->fetch_assoc()) $q5data[]=$r;

// Q6: Sales by Region (new)
$q6 = $dw->query("SELECT c.region_name, SUM(f.total_sales) AS total FROM fact_sales f JOIN dim_customer c ON f.customer_key=c.customer_key JOIN dim_date d ON f.date_key=d.date_key WHERE $dateW $locW $loyaltyW GROUP BY c.region_name ORDER BY total DESC");
$q6data = []; while($r=$q6->fetch_assoc()) $q6data[]=$r;

// Q7: Sales by Loyalty Tier (new)
$q7 = $dw->query("SELECT c.loyalty_tier, SUM(f.total_sales) AS total, COUNT(DISTINCT c.customer_key) AS customers FROM fact_sales f JOIN dim_customer c ON f.customer_key=c.customer_key JOIN dim_date d ON f.date_key=d.date_key WHERE $dateW $locW $loyaltyW GROUP BY c.loyalty_tier ORDER BY FIELD(c.loyalty_tier,'Platinum','Gold','Silver','Bronze')");
$q7data = []; while($r=$q7->fetch_assoc()) $q7data[]=$r;

// KPIs
$totalSales  = array_sum(array_column($q1data,'total'));
$bestCity    = $q1data[0] ?? ['city'=>'N/A','total'=>0];
$bestProduct = $q2data[0] ?? ['product_name'=>'N/A','total'=>0];
$bestOffice  = $q3data[0] ?? ['office_city'=>'N/A','total'=>0];
$bestEmp     = $q4data[0] ?? ['full_name'=>'N/A','total'=>0];
$bestPeriod  = !empty($q5data) ? array_reduce($q5data,fn($c,$r)=>$r['total']>($c['total']??0)?$r:$c,[]) : ['period_label'=>'N/A','total'=>0];
$bestRegion  = $q6data[0] ?? ['region_name'=>'N/A','total'=>0];
$topLoyalty  = $q7data[0] ?? ['loyalty_tier'=>'N/A','total'=>0];

// Total orders count
$ordCnt = $dw->query("SELECT COUNT(*) AS c FROM fact_sales f JOIN dim_date d ON f.date_key=d.date_key JOIN dim_customer c ON f.customer_key=c.customer_key WHERE $dateW $locW $loyaltyW")->fetch_assoc()['c'];

$dw->close();

function j($a){return json_encode($a,JSON_NUMERIC_CHECK);}
$periodLabel=['quarterly'=>'Quarterly','semi_annually'=>'Semi-Annual','annually'=>'Annual'][$period];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>ClassicModels Pro — BI Dashboard</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>
  <style>
    :root {
      --bg: #f5f6fa;
      --sidebar: #ffffff;
      --card: #ffffff;
      --border: #eaecf2;
      --text: #1c1e2d;
      --muted: #9496a8;
      --accent: #5b6af0;
      --accent2: #22c993;
      --accent3: #f7b731;
      --accent4: #fc5c65;
      --accent5: #45aaf2;
      --accent6: #a55eea;
      --accent7: #fd9644;
    }
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',system-ui,sans-serif;background:var(--bg);color:var(--text);display:flex;min-height:100vh}

    /* ── Sidebar ── */
    .sidebar{width:230px;min-height:100vh;background:var(--sidebar);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;z-index:200}
    .sb-logo{padding:22px 20px 18px;border-bottom:1px solid var(--border)}
    .sb-logo .logo-badge{display:inline-flex;align-items:center;gap:8px}
    .sb-logo .logo-icon{width:32px;height:32px;background:var(--accent);border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:16px}
    .sb-logo .logo-text{font-size:14px;font-weight:700;color:var(--text);line-height:1.2}
    .sb-logo .logo-sub{font-size:10px;color:var(--muted);font-weight:400}
    .sb-section{padding:16px 12px 4px;font-size:10px;text-transform:uppercase;letter-spacing:1.2px;color:var(--muted);font-weight:600}
    .sb-item{display:flex;align-items:center;gap:10px;padding:9px 12px;margin:1px 8px;border-radius:8px;font-size:13px;color:#555;cursor:pointer;transition:all .15s;text-decoration:none;border:none;background:none;width:calc(100% - 16px)}
    .sb-item:hover{background:var(--bg);color:var(--text)}
    .sb-item.active{background:#eff1fd;color:var(--accent);font-weight:600}
    .sb-item .icon{font-size:15px;width:20px;text-align:center;flex-shrink:0}
    .sb-footer{margin-top:auto;padding:16px;border-top:1px solid var(--border)}
    .sb-footer small{font-size:11px;color:var(--muted)}

    /* ETL button in sidebar */
    .etl-btn{display:flex;align-items:center;gap:10px;margin:8px;padding:10px 12px;border-radius:8px;background:linear-gradient(135deg,var(--accent),#7c3aed);color:#fff;font-size:13px;font-weight:600;cursor:pointer;border:none;width:calc(100% - 16px);transition:opacity .2s}
    .etl-btn:hover{opacity:.88}
    .etl-btn .icon{font-size:15px}

    /* ── Main ── */
    .main{margin-left:230px;flex:1;display:flex;flex-direction:column;min-height:100vh}

    /* ── Topbar ── */
    .topbar{background:var(--card);border-bottom:1px solid var(--border);padding:14px 28px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
    .topbar-left h1{font-size:18px;font-weight:700;color:var(--text)}
    .topbar-left p{font-size:12px;color:var(--muted);margin-top:2px}
    .topbar-right{display:flex;align-items:center;gap:12px}
    .stat-chip{background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:6px 14px;font-size:12px;color:var(--muted)}
    .stat-chip strong{color:var(--text)}
    .total-chip{background:#eff1fd;border:1px solid #d0d5ff;border-radius:8px;padding:6px 14px;font-size:12px;color:var(--accent);font-weight:700}

    /* ── Filter bar ── */
    .filterbar{background:var(--card);border-bottom:1px solid var(--border);padding:10px 28px;display:flex;align-items:center;gap:16px;flex-wrap:wrap}
    .fg{display:flex;align-items:center;gap:6px}
    .fg label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--muted);white-space:nowrap}
    .fg input[type=date],.fg select{border:1px solid var(--border);border-radius:7px;padding:6px 10px;font-size:12px;color:var(--text);background:var(--bg);font-family:inherit}
    .fg input:focus,.fg select:focus{outline:none;border-color:var(--accent)}
    .period-group{display:flex}
    .period-group button{border:1px solid var(--border);background:var(--bg);padding:6px 12px;font-size:12px;font-weight:600;color:#666;cursor:pointer;transition:all .15s;font-family:inherit}
    .period-group button:first-child{border-radius:7px 0 0 7px}
    .period-group button:last-child{border-radius:0 7px 7px 0;border-left:none}
    .period-group button:not(:first-child):not(:last-child){border-left:none}
    .period-group button.active{background:var(--accent);color:#fff;border-color:var(--accent)}
    .vsep{width:1px;height:24px;background:var(--border)}
    .apply-btn{background:var(--text);color:#fff;border:none;border-radius:7px;padding:7px 16px;font-size:12px;font-weight:700;cursor:pointer;font-family:inherit;transition:opacity .15s}
    .apply-btn:hover{opacity:.85}
    .reset-link{font-size:12px;color:var(--muted);text-decoration:none;padding:7px 10px;border-radius:7px;border:1px solid var(--border);background:var(--bg)}
    .reset-link:hover{color:var(--text)}

    /* ── Page body ── */
    .page{padding:24px 28px 40px}

    /* Active filters */
    .filter-pills{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px}
    .pill{background:#eff1fd;border:1px solid #c7d0ff;border-radius:20px;padding:3px 12px;font-size:11px;color:var(--accent);font-weight:600}
    /* ── Charts ── */
    .charts-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}
    .chart-card{background:var(--card);border:1px solid var(--border);border-radius:12px;padding:22px;transition:box-shadow .2s}
    .chart-card:hover{box-shadow:0 4px 20px rgba(0,0,0,0.07)}
    .chart-card.wide{grid-column:span 2}
    .chart-card.third{grid-column:span 1}
    .cc-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px}
    .cc-title{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#666}
    .cc-badge{font-size:10px;color:var(--muted);background:var(--bg);border:1px solid var(--border);border-radius:20px;padding:2px 8px}
    .chart-wrap{position:relative;width:100%}
    .h220{height:220px} .h260{height:260px} .h300{height:300px} .h180{height:180px}
    .no-data{display:flex;align-items:center;justify-content:center;height:100%;color:#ccc;font-size:13px}

    /* ETL modal */
    .etl-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:999;align-items:center;justify-content:center}
    .etl-overlay.show{display:flex}
    .etl-modal{background:#fff;border-radius:16px;padding:36px 40px;min-width:380px;max-width:480px;box-shadow:0 20px 60px rgba(0,0,0,0.2)}
    .etl-modal h2{font-size:18px;font-weight:700;color:var(--text);margin-bottom:6px}
    .etl-modal p{font-size:13px;color:var(--muted);margin-bottom:24px}
    .etl-steps{list-style:none;margin-bottom:24px}
    .etl-step{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--border);font-size:13px;color:#555}
    .etl-step:last-child{border-bottom:none}
    .step-icon{width:24px;height:24px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;flex-shrink:0}
    .step-icon.wait{background:#f0f0f0;color:#999}
    .step-icon.done{background:#e8faf3;color:var(--accent2)}
    .step-icon.spin{background:#eff1fd;color:var(--accent);animation:spin 1s linear infinite}
    @keyframes spin{to{transform:rotate(360deg)}}
    .etl-progress{height:6px;background:var(--bg);border-radius:3px;overflow:hidden;margin-bottom:16px}
    .etl-bar{height:100%;background:linear-gradient(90deg,var(--accent),var(--accent2));width:0%;border-radius:3px;transition:width .4s ease}
    .etl-done-msg{background:#e8faf3;border:1px solid #b2edd8;border-radius:8px;padding:12px 16px;font-size:13px;font-weight:700;color:#1a7a4a;display:none;margin-bottom:16px}
    .etl-close-btn{background:var(--text);color:#fff;border:none;border-radius:8px;padding:10px 20px;font-size:13px;font-weight:700;cursor:pointer;width:100%;display:none;font-family:inherit}
    .etl-close-btn:hover{opacity:.85}

    /* toast */
    .toast{position:fixed;bottom:24px;right:24px;background:var(--text);color:#fff;padding:12px 20px;border-radius:10px;font-size:13px;font-weight:600;z-index:9999;opacity:0;transform:translateY(10px);transition:all .3s;pointer-events:none}
    .toast.show{opacity:1;transform:translateY(0)}
  </style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar">
  <div class="sb-logo">
    <div class="logo-badge">
      <div class="logo-icon">📊</div>
      <div>
        <div class="logo-text">ClassicModels Pro</div>
        <div class="logo-sub">Business Intelligence</div>
      </div>
    </div>
  </div>
  <div class="sb-section">Analytics</div>
  <a class="sb-item active" href="#"><span class="icon">🏠</span> Dashboard</a>
  <div class="sb-section">Data Views</div>
  <a class="sb-item" href="#chart-city"><span class="icon">🏙️</span> By City</a>
  <a class="sb-item" href="#chart-product"><span class="icon">📦</span> By Product</a>
  <a class="sb-item" href="#chart-office"><span class="icon">🏢</span> By Office</a>
  <a class="sb-item" href="#chart-employee"><span class="icon">👤</span> By Employee</a>
  <a class="sb-item" href="#chart-trend"><span class="icon">📈</span> Revenue Trend</a>
  <a class="sb-item" href="#chart-region"><span class="icon">🌍</span> By Region</a>
  <a class="sb-item" href="#chart-loyalty"><span class="icon">⭐</span> By Loyalty Tier</a>
  <div class="sb-section">Pipeline</div>
  <button class="etl-btn" onclick="openETL()">
    <span class="icon">⚙️</span> Run ETL
  </button>
  <div class="sb-footer">
    <small>Source: classicmodels_pro<br>Warehouse: classicmodels_pro_dw</small>
  </div>
</div>

<!-- Main -->
<div class="main">

  <!-- Topbar -->
  <div class="topbar">
    <div class="topbar-left">
      <h1>Sales Analytics Dashboard</h1>
      <p>classicmodels_pro_dw — <?= $dateFrom ?> to <?= $dateTo ?></p>
    </div>
    <div class="topbar-right">
      <div class="stat-chip">Orders: <strong><?= number_format($ordCnt) ?></strong></div>
      <div class="total-chip">Total Sales: $<?= number_format($totalSales,2) ?></div>
    </div>
  </div>

  <!-- Filter bar -->
  <form method="GET" id="fForm">
    <div class="filterbar">
      <div class="fg"><label>From</label><input type="date" name="date_from" value="<?= $dateFrom ?>"></div>
      <div class="fg"><label>To</label><input type="date" name="date_to" value="<?= $dateTo ?>"></div>
      <div class="vsep"></div>
      <div class="fg">
        <label>View</label>
        <div class="period-group">
          <button type="button" class="<?= $period==='quarterly'?'active':'' ?>" onclick="setPeriod('quarterly',this)">Quarterly</button>
          <button type="button" class="<?= $period==='semi_annually'?'active':'' ?>" onclick="setPeriod('semi_annually',this)">Semi-Annual</button>
          <button type="button" class="<?= $period==='annually'?'active':'' ?>" onclick="setPeriod('annually',this)">Annual</button>
        </div>
        <input type="hidden" name="period" id="periodInput" value="<?= $period ?>">
      </div>
      <div class="vsep"></div>
      <div class="fg">
        <label>Location</label>
        <select name="location">
          <option value="">All Cities</option>
          <?php foreach($cityList as $city): ?>
          <option value="<?= htmlspecialchars($city) ?>" <?= $location===$city?'selected':'' ?>><?= htmlspecialchars($city) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fg">
        <label>Loyalty</label>
        <select name="loyalty">
          <option value="">All Tiers</option>
          <?php foreach(['Platinum','Gold','Silver','Bronze'] as $t): ?>
          <option value="<?= $t ?>" <?= $loyalty===$t?'selected':'' ?>><?= $t ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="apply-btn">Apply</button>
      <a href="dashboard.php" class="reset-link">Reset</a>
    </div>
  </form>

  <!-- Page -->
  <div class="page">

    <!-- Pills -->
    <?php $hasFilter = $location||$loyalty||$dateFrom!==$dateRange['min_d']||$dateTo!==$dateRange['max_d']; ?>
    <?php if($hasFilter): ?>
    <div class="filter-pills">
      <?php if($location): ?><div class="pill">📍 <?= htmlspecialchars($location) ?></div><?php endif; ?>
      <?php if($loyalty): ?><div class="pill">⭐ <?= htmlspecialchars($loyalty) ?></div><?php endif; ?>
      <?php if($dateFrom!==$dateRange['min_d']||$dateTo!==$dateRange['max_d']): ?>
      <div class="pill">📅 <?= $dateFrom ?> → <?= $dateTo ?></div>
      <?php endif; ?>
      <div class="pill">🔄 <?= $periodLabel ?></div>
    </div>
    <?php endif; ?>


    <!-- Charts -->
    <div class="charts-grid">

      <!-- Q1 City -->
      <div class="chart-card" id="chart-city">
        <div class="cc-head"><div class="cc-title">a. Sales by City</div><div class="cc-badge">Top 10</div></div>
        <div class="chart-wrap h260"><?php if(empty($q1data)): ?><div class="no-data">No data</div><?php else: ?><canvas id="c1"></canvas><?php endif; ?></div>
      </div>

      <!-- Q3 Office -->
      <div class="chart-card" id="chart-office">
        <div class="cc-head"><div class="cc-title">c. Sales by Office</div><div class="cc-badge">All offices</div></div>
        <div class="chart-wrap h260"><?php if(empty($q3data)): ?><div class="no-data">No data</div><?php else: ?><canvas id="c3"></canvas><?php endif; ?></div>
      </div>

      <!-- Q2 Product (wide) -->
      <div class="chart-card wide" id="chart-product">
        <div class="cc-head"><div class="cc-title">b. Sales by Product</div><div class="cc-badge">Top 10</div></div>
        <div class="chart-wrap h300"><?php if(empty($q2data)): ?><div class="no-data">No data</div><?php else: ?><canvas id="c2"></canvas><?php endif; ?></div>
      </div>

      <!-- Q4 Employee -->
      <div class="chart-card" id="chart-employee">
        <div class="cc-head"><div class="cc-title">d. Sales by Employee</div><div class="cc-badge">Top 10</div></div>
        <div class="chart-wrap h260"><?php if(empty($q4data)): ?><div class="no-data">No data</div><?php else: ?><canvas id="c4"></canvas><?php endif; ?></div>
      </div>

      <!-- Q5 Trend -->
      <div class="chart-card" id="chart-trend">
        <div class="cc-head"><div class="cc-title">e. Revenue Trend</div><div class="cc-badge"><?= $periodLabel ?></div></div>
        <div class="chart-wrap h260"><?php if(empty($q5data)): ?><div class="no-data">No data</div><?php else: ?><canvas id="c5"></canvas><?php endif; ?></div>
      </div>

      <!-- Q6 Region -->
      <div class="chart-card" id="chart-region">
        <div class="cc-head"><div class="cc-title">f. Sales by Region</div><div class="cc-badge">All regions</div></div>
        <div class="chart-wrap h260"><?php if(empty($q6data)): ?><div class="no-data">No data</div><?php else: ?><canvas id="c6"></canvas><?php endif; ?></div>
      </div>

      <!-- Q7 Loyalty (wide) -->
      <div class="chart-card wide" id="chart-loyalty">
        <div class="cc-head"><div class="cc-title">g. Sales by Loyalty Tier</div><div class="cc-badge">All tiers</div></div>
        <div class="chart-wrap h180"><?php if(empty($q7data)): ?><div class="no-data">No data</div><?php else: ?><canvas id="c7"></canvas><?php endif; ?></div>
      </div>

    </div>
  </div>
</div>

<!-- ETL Modal -->
<div class="etl-overlay" id="etlOverlay">
  <div class="etl-modal">
    <h2>⚙️ Run ETL Pipeline</h2>
    <p>This will extract data from <strong>classicmodels_pro</strong>, transform it, and load it into <strong>classicmodels_pro_dw</strong>.</p>
    <div class="etl-progress"><div class="etl-bar" id="etlBar"></div></div>
    <ul class="etl-steps" id="etlSteps">
      <li class="etl-step" id="step-product"><div class="step-icon wait" id="si-product">○</div> Loading dim_product...</li>
      <li class="etl-step" id="step-customer"><div class="step-icon wait" id="si-customer">○</div> Loading dim_customer...</li>
      <li class="etl-step" id="step-employee"><div class="step-icon wait" id="si-employee">○</div> Loading dim_employee...</li>
      <li class="etl-step" id="step-office"><div class="step-icon wait" id="si-office">○</div> Loading dim_office...</li>
      <li class="etl-step" id="step-date"><div class="step-icon wait" id="si-date">○</div> Loading dim_date...</li>
      <li class="etl-step" id="step-promo"><div class="step-icon wait" id="si-promo">○</div> Loading dim_promotion...</li>
      <li class="etl-step" id="step-fact"><div class="step-icon wait" id="si-fact">○</div> Loading fact_sales...</li>
    </ul>
    <div class="etl-done-msg" id="etlDoneMsg">✅ ETL Complete! All tables loaded successfully.</div>
    <button class="etl-close-btn" id="etlCloseBtn" onclick="closeETL()">← Back to Dashboard</button>
    <button class="apply-btn" id="etlRunBtn" onclick="runETL()" style="width:100%;padding:12px;font-size:14px">Run ETL Now</button>
  </div>
</div>

<!-- Toast -->
<div class="toast" id="toast"></div>

<script>
// ── Chart defaults
Chart.register(ChartDataLabels);
Chart.defaults.set('plugins.datalabels', {display:false});
const PAL = ['#5b6af0','#22c993','#f7b731','#fc5c65','#45aaf2','#a55eea','#fd9644','#2bcbba','#eb3b5a','#20bf6b'];
const fmtMoney = v => '$'+Number(v).toLocaleString('en-US',{maximumFractionDigits:0});
const yTk = {callback:v=>'$'+(v>=1000?(v/1000).toFixed(0)+'k':v)};

// Returns a datalabels formatter that prints "$value (pct%)" using the
// dataset's own total, so the percentage is always tied to the real numbers.
function pctLabel(dataArr){
  const total = dataArr.reduce((s,v)=>s+Number(v),0) || 1;
  return v => fmtMoney(v) + ' (' + (Number(v)/total*100).toFixed(1) + '%)';
}
// Tooltip that also shows value + percent of that chart's total
function pctTip(dataArr){
  const total = dataArr.reduce((s,v)=>s+Number(v),0) || 1;
  return {callbacks:{label:c=>' '+fmtMoney(c.raw)+' ('+(Number(c.raw)/total*100).toFixed(1)+'%)'}};
}
const base = {responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}}};

<?php if(!empty($q1data)): ?>
const q1vals=<?=j(array_column($q1data,'total'))?>;
new Chart(document.getElementById('c1'),{type:'bar',data:{labels:<?=j(array_column($q1data,'city'))?>,datasets:[{data:q1vals,backgroundColor:'#5b6af0',borderRadius:6,borderSkipped:false}]},options:{...base,layout:{padding:{top:18}},scales:{x:{ticks:{font:{size:10}}},y:{ticks:yTk,grid:{color:'#f0f2f7'}}},plugins:{...base.plugins,tooltip:pctTip(q1vals),datalabels:{display:true,anchor:'end',align:'top',color:'#3a44b3',font:{size:9,weight:'bold'},formatter:pctLabel(q1vals)}}}});
<?php endif; ?>

<?php if(!empty($q2data)): ?>
const q2vals=<?=j(array_column($q2data,'total'))?>;
new Chart(document.getElementById('c2'),{type:'bar',data:{labels:<?=j(array_column($q2data,'product_name'))?>,datasets:[{data:q2vals,backgroundColor:'#22c993',borderRadius:5,borderSkipped:false}]},options:{...base,indexAxis:'y',scales:{x:{ticks:{...yTk,font:{size:10}},grid:{color:'#f0f2f7'}},y:{ticks:{font:{size:10}}}},plugins:{...base.plugins,tooltip:pctTip(q2vals),datalabels:{display:true,anchor:'end',align:'right',color:'#178f63',font:{size:9,weight:'bold'},formatter:pctLabel(q2vals)}}}});
<?php endif; ?>

<?php if(!empty($q3data)): ?>
const q3vals=<?=j(array_column($q3data,'total'))?>;
new Chart(document.getElementById('c3'),{type:'doughnut',data:{labels:<?=j(array_column($q3data,'office_city'))?>,datasets:[{data:q3vals,backgroundColor:PAL,borderWidth:2,borderColor:'#fff'}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'right',labels:{font:{size:10},boxWidth:10,padding:8}},tooltip:pctTip(q3vals),datalabels:{display:true,color:'#fff',font:{size:10,weight:'bold'},formatter:pctLabel(q3vals),textStrokeColor:'rgba(0,0,0,0.25)',textStrokeWidth:2}}}});
<?php endif; ?>

<?php if(!empty($q4data)): ?>
const q4vals=<?=j(array_column($q4data,'total'))?>;
new Chart(document.getElementById('c4'),{type:'bar',data:{labels:<?=j(array_column($q4data,'full_name'))?>,datasets:[{data:q4vals,backgroundColor:'#f7b731',borderRadius:6,borderSkipped:false}]},options:{...base,layout:{padding:{top:18}},scales:{x:{ticks:{font:{size:9}}},y:{ticks:yTk,grid:{color:'#f0f2f7'}}},plugins:{...base.plugins,tooltip:pctTip(q4vals),datalabels:{display:true,anchor:'end',align:'top',color:'#a87900',font:{size:9,weight:'bold'},formatter:pctLabel(q4vals)}}}});
<?php endif; ?>

<?php if(!empty($q5data)): ?>
const q5vals=<?=j(array_column($q5data,'total'))?>;
new Chart(document.getElementById('c5'),{type:'line',data:{labels:<?=j(array_column($q5data,'period_label'))?>,datasets:[{data:q5vals,borderColor:'#fc5c65',backgroundColor:'rgba(252,92,101,0.07)',borderWidth:2.5,pointRadius:4,pointBackgroundColor:'#fc5c65',fill:true,tension:0.35}]},options:{...base,layout:{padding:{top:18}},scales:{x:{ticks:{font:{size:10}}},y:{ticks:yTk,grid:{color:'#f0f2f7'}}},plugins:{...base.plugins,tooltip:pctTip(q5vals),datalabels:{display:true,align:'top',offset:8,color:'#c43d45',font:{size:9,weight:'bold'},formatter:pctLabel(q5vals)}}}});
<?php endif; ?>

<?php if(!empty($q6data)): ?>
const q6vals=<?=j(array_column($q6data,'total'))?>;
new Chart(document.getElementById('c6'),{type:'polarArea',data:{labels:<?=j(array_column($q6data,'region_name'))?>,datasets:[{data:q6vals,backgroundColor:PAL.map(c=>c+'cc'),borderColor:PAL,borderWidth:1}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'right',labels:{font:{size:10},boxWidth:10}},tooltip:pctTip(q6vals),datalabels:{display:true,color:'#fff',font:{size:10,weight:'bold'},formatter:pctLabel(q6vals),textStrokeColor:'rgba(0,0,0,0.3)',textStrokeWidth:2}}}});
<?php endif; ?>

<?php if(!empty($q7data)): ?>
const loyaltyColors={'Platinum':'#a55eea','Gold':'#f7b731','Silver':'#a0a0b0','Bronze':'#cd7f32'};
const q7vals=<?=j(array_column($q7data,'total'))?>;
new Chart(document.getElementById('c7'),{type:'bar',data:{labels:<?=j(array_column($q7data,'loyalty_tier'))?>,datasets:[{data:q7vals,backgroundColor:<?=j(array_column($q7data,'loyalty_tier'))?>.map(t=>loyaltyColors[t]||'#ccc'),borderRadius:8,borderSkipped:false}]},options:{...base,scales:{x:{ticks:{font:{size:13,weight:'bold'}}},y:{ticks:yTk,grid:{color:'#f0f2f7'}}},plugins:{...base.plugins,tooltip:pctTip(q7vals),datalabels:{display:true,anchor:'end',align:'top',color:'#444',font:{size:11,weight:'bold'},formatter:pctLabel(q7vals)}}}});
<?php endif; ?>

// ── Period toggle
function setPeriod(val,btn){
  document.getElementById('periodInput').value=val;
  document.querySelectorAll('.period-group button').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
}

// ── ETL Modal
function openETL(){
  document.getElementById('etlOverlay').classList.add('show');
  // Reset
  ['product','customer','employee','office','date','promo','fact'].forEach(k=>{
    document.getElementById('si-'+k).className='step-icon wait';
    document.getElementById('si-'+k).textContent='○';
  });
  document.getElementById('etlBar').style.width='0%';
  document.getElementById('etlDoneMsg').style.display='none';
  document.getElementById('etlCloseBtn').style.display='none';
  document.getElementById('etlRunBtn').style.display='block';
}

function closeETL(){
  document.getElementById('etlOverlay').classList.remove('show');
  window.location.reload();
}

async function runETL(){
  document.getElementById('etlRunBtn').style.display='none';
  const steps=['product','customer','employee','office','date','promo','fact'];
  const total=steps.length;

  for(let i=0;i<steps.length;i++){
    const k=steps[i];
    const si=document.getElementById('si-'+k);
    si.className='step-icon spin';
    si.textContent='↻';
    document.getElementById('etlBar').style.width=((i/total)*100)+'%';
    await new Promise(r=>setTimeout(r,400));
  }

  // actual ETL call
  try{
    const res=await fetch('etl.php?ajax=1');
    const data=await res.json();
    if(data.success){
      steps.forEach(k=>{
        const si=document.getElementById('si-'+k);
        si.className='step-icon done';
        si.textContent='✓';
      });
      document.getElementById('etlBar').style.width='100%';
      document.getElementById('etlDoneMsg').style.display='block';
      document.getElementById('etlCloseBtn').style.display='block';
      showToast('ETL complete in '+data.elapsed+'s ✅');
    }
  }catch(e){
    showToast('ETL failed. Check connection ❌');
  }
}

function showToast(msg){
  const t=document.getElementById('toast');
  t.textContent=msg;
  t.classList.add('show');
  setTimeout(()=>t.classList.remove('show'),3500);
}

// Auto-show ETL done toast
<?php if(isset($_GET['etl_done'])): ?>
window.addEventListener('load',()=>showToast('ETL completed successfully ✅'));
<?php endif; ?>
</script>
</body>
</html>
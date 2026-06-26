# ClassicModels Pro — Sales Analytics Dashboard

A Business Intelligence special project built on top of the classic ClassicModels sample database. The project implements a full **ETL (Extract, Transform, Load) pipeline** that moves data from an operational database into a data warehouse, and a **PHP dashboard** that visualizes that warehouse data with interactive charts — including a clickable "Run ETL" button right on the dashboard itself.

## Project Info

- **Name:** Aivan Gabriel C. Bawlite
- **Course & Section:** DIT 2-1
- **Subject:** Business Intelligence
- **Professor:** Lady Modesto

## What's in this repo

| File | Purpose |
|---|---|
| `setup.sql` | Builds the source operational database (`classicmodels_pro`) — customers, orders, products, employees, payments, etc. |
| `setup_dw.sql` | Builds the empty data warehouse structure (`classicmodels_pro_dw`) — dimension tables and the fact table, no data yet. |
| `etl.php` | The ETL script. Extracts data from `classicmodels_pro`, transforms it into a star schema, and loads it into `classicmodels_pro_dw`. Can be run directly or triggered from the dashboard. |
| `dashboard.php` | The front-end dashboard. Reads from the warehouse and displays sales charts (by city, product, office, employee, region, loyalty tier, and revenue trend), with a built-in **Run ETL** button. |

## How it works

1. `setup.sql` creates the raw business data (the "before" state, like a real company's database).
2. `setup_dw.sql` creates an empty warehouse, structured for reporting instead of transactions.
3. Clicking **Run ETL** on the dashboard runs `etl.php`, which pulls data from the source database and loads it into the warehouse.
4. `dashboard.php` reads only from the warehouse, so the charts update the moment the ETL finishes.

## Setup (local — XAMPP/WAMP/MAMP)

1. Start Apache and MySQL.
2. In phpMyAdmin, import `setup.sql`, then import `setup_dw.sql`.
3. Place `etl.php` and `dashboard.php` inside your web root, e.g. `htdocs/ClassicModelsPro/`.
4. Visit `http://localhost/ClassicModelsPro/dashboard.php` in your browser.
5. Click **Run ETL** to populate the warehouse and see the charts fill in with real data.

## Tech used

- PHP + MySQLi
- MySQL / MariaDB
- Chart.js + chartjs-plugin-datalabels (loaded via CDN)
- phpMyAdmin for database management

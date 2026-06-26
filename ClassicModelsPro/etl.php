<?php
$src = new mysqli("localhost", "root", "", "classicmodels_pro");
if ($src->connect_error) die("Source connection failed: " . $src->connect_error);
$dw = new mysqli("localhost", "root", "", "classicmodels_pro_dw");
if ($dw->connect_error) die("DW connection failed: " . $dw->connect_error);

// Track timing
$startTime = microtime(true);
$counts = [];

// Clear all tables
$dw->query("SET FOREIGN_KEY_CHECKS=0");
foreach(['fact_sales','dim_product','dim_customer','dim_employee','dim_office','dim_date','dim_promotion'] as $t) {
    $dw->query("TRUNCATE TABLE $t");
}
$dw->query("SET FOREIGN_KEY_CHECKS=1");

// dim_product
$r = $src->query("SELECT productCode,productName,productLine,productScale,productVendor,weight_kg,stock_threshold FROM products");
$c = 0;
while($row = $r->fetch_assoc()) {
    $s = $dw->prepare("INSERT IGNORE INTO dim_product (product_code,product_name,product_line,product_scale,product_vendor,weight_kg,stock_threshold) VALUES(?,?,?,?,?,?,?)");
    $s->bind_param("sssssdi",$row['productCode'],$row['productName'],$row['productLine'],$row['productScale'],$row['productVendor'],$row['weight_kg'],$row['stock_threshold']);
    $s->execute(); $s->close(); $c++;
}
$counts['dim_product'] = $c;

// dim_customer
$r = $src->query("SELECT c.customerNumber,c.customerName,c.city,c.country,c.loyalty_tier,r.region_name FROM customers c LEFT JOIN regions r ON c.region_id=r.region_id");
$c = 0;
while($row = $r->fetch_assoc()) {
    $s = $dw->prepare("INSERT IGNORE INTO dim_customer (customer_number,customer_name,city,country,loyalty_tier,region_name) VALUES(?,?,?,?,?,?)");
    $s->bind_param("isssss",$row['customerNumber'],$row['customerName'],$row['city'],$row['country'],$row['loyalty_tier'],$row['region_name']);
    $s->execute(); $s->close(); $c++;
}
$counts['dim_customer'] = $c;

// dim_employee
$r = $src->query("SELECT employeeNumber,firstName,lastName,jobTitle,salary,hire_date FROM employees");
$c = 0;
while($row = $r->fetch_assoc()) {
    $full = $row['firstName']." ".$row['lastName'];
    $s = $dw->prepare("INSERT IGNORE INTO dim_employee (employee_number,full_name,job_title,salary,hire_date) VALUES(?,?,?,?,?)");
    $s->bind_param("issds",$row['employeeNumber'],$full,$row['jobTitle'],$row['salary'],$row['hire_date']);
    $s->execute(); $s->close(); $c++;
}
$counts['dim_employee'] = $c;

// dim_office
$r = $src->query("SELECT officeCode,city,country FROM offices");
$c = 0;
while($row = $r->fetch_assoc()) {
    $s = $dw->prepare("INSERT IGNORE INTO dim_office (office_code,city,country) VALUES(?,?,?)");
    $s->bind_param("sss",$row['officeCode'],$row['city'],$row['country']);
    $s->execute(); $s->close(); $c++;
}
$counts['dim_office'] = $c;

// dim_date
$r = $src->query("SELECT DISTINCT orderDate FROM orders");
$c = 0;
while($row = $r->fetch_assoc()) {
    $date = $row['orderDate'];
    $day = (int)date('d',strtotime($date));
    $month = (int)date('m',strtotime($date));
    $quarter = (int)ceil($month/3);
    $year = (int)date('Y',strtotime($date));
    $monthName = date('F',strtotime($date));
    $s = $dw->prepare("INSERT IGNORE INTO dim_date (full_date,day,month,quarter,year,month_name) VALUES(?,?,?,?,?,?)");
    $s->bind_param("siiiss",$date,$day,$month,$quarter,$year,$monthName);
    $s->execute(); $s->close(); $c++;
}
$counts['dim_date'] = $c;

// dim_promotion
$r = $src->query("SELECT promo_id,promo_code,promo_name,discount_pct FROM promotions");
$c = 0;
// Insert a NULL/no-promo entry first
$dw->query("INSERT INTO dim_promotion (promo_id,promo_code,promo_name,discount_pct) VALUES(0,'NONE','No Promotion',0)");
while($row = $r->fetch_assoc()) {
    $s = $dw->prepare("INSERT IGNORE INTO dim_promotion (promo_id,promo_code,promo_name,discount_pct) VALUES(?,?,?,?)");
    $s->bind_param("issd",$row['promo_id'],$row['promo_code'],$row['promo_name'],$row['discount_pct']);
    $s->execute(); $s->close(); $c++;
}
$counts['dim_promotion'] = $c;

// fact_sales
$query = "
    SELECT od.quantityOrdered, od.priceEach,
           od.quantityOrdered * od.priceEach AS total_sales,
           p.productCode, c.customerNumber,
           e.employeeNumber, o.officeCode,
           ord.orderDate, ord.shipping_cost,
           COALESCE(ord.promo_id, 0) AS promo_id
    FROM orderdetails od
    JOIN orders ord ON od.orderNumber = ord.orderNumber
    JOIN products p ON od.productCode = p.productCode
    JOIN customers c ON ord.customerNumber = c.customerNumber
    JOIN employees e ON c.salesRepEmployeeNumber = e.employeeNumber
    JOIN offices o ON e.officeCode = o.officeCode";

$r = $src->query($query);
$c = 0;
while($row = $r->fetch_assoc()) {
    $pk = $dw->query("SELECT product_key FROM dim_product WHERE product_code='{$row['productCode']}'")->fetch_assoc()['product_key'];
    $ck = $dw->query("SELECT customer_key FROM dim_customer WHERE customer_number='{$row['customerNumber']}'")->fetch_assoc()['customer_key'];
    $ek = $dw->query("SELECT employee_key FROM dim_employee WHERE employee_number='{$row['employeeNumber']}'")->fetch_assoc()['employee_key'];
    $ok = $dw->query("SELECT office_key FROM dim_office WHERE office_code='{$row['officeCode']}'")->fetch_assoc()['office_key'];
    $dk = $dw->query("SELECT date_key FROM dim_date WHERE full_date='{$row['orderDate']}'")->fetch_assoc()['date_key'];
    $prk = $dw->query("SELECT promo_key FROM dim_promotion WHERE promo_id='{$row['promo_id']}'")->fetch_assoc()['promo_key'];
    $s = $dw->prepare("INSERT INTO fact_sales (product_key,customer_key,employee_key,office_key,date_key,promo_key,quantity_ordered,price_each,total_sales,shipping_cost) VALUES(?,?,?,?,?,?,?,?,?,?)");
    $s->bind_param("iiiiiidddd",$pk,$ck,$ek,$ok,$dk,$prk,$row['quantityOrdered'],$row['priceEach'],$row['total_sales'],$row['shipping_cost']);
    $s->execute(); $s->close(); $c++;
}
$counts['fact_sales'] = $c;

$elapsed = round(microtime(true) - $startTime, 2);
$src->close(); $dw->close();

// Return JSON if AJAX
if(isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    echo json_encode(['success'=>true,'counts'=>$counts,'elapsed'=>$elapsed]);
    exit;
}
?>
<!DOCTYPE html>
<html><head><title>ETL Complete</title></head>
<body>
<script>
window.location.href = 'dashboard.php?etl_done=1';
</script>
</body></html>

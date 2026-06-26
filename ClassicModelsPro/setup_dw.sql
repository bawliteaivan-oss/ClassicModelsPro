-- ============================================================
-- classicmodels_pro_dw — Upgraded Data Warehouse
-- ============================================================
DROP DATABASE IF EXISTS classicmodels_pro_dw;
CREATE DATABASE classicmodels_pro_dw;
USE classicmodels_pro_dw;

CREATE TABLE dim_product (
  product_key INT AUTO_INCREMENT PRIMARY KEY,
  product_code VARCHAR(15),
  product_name VARCHAR(70),
  product_line VARCHAR(50),
  product_scale VARCHAR(10),
  product_vendor VARCHAR(50),
  weight_kg DECIMAL(5,2),
  stock_threshold SMALLINT
);

CREATE TABLE dim_customer (
  customer_key INT AUTO_INCREMENT PRIMARY KEY,
  customer_number INT,
  customer_name VARCHAR(50),
  city VARCHAR(50),
  country VARCHAR(50),
  loyalty_tier VARCHAR(20),
  region_name VARCHAR(50)
);

CREATE TABLE dim_employee (
  employee_key INT AUTO_INCREMENT PRIMARY KEY,
  employee_number INT,
  full_name VARCHAR(100),
  job_title VARCHAR(50),
  salary DECIMAL(10,2),
  hire_date DATE
);

CREATE TABLE dim_office (
  office_key INT AUTO_INCREMENT PRIMARY KEY,
  office_code VARCHAR(10),
  city VARCHAR(50),
  country VARCHAR(50)
);

CREATE TABLE dim_date (
  date_key INT AUTO_INCREMENT PRIMARY KEY,
  full_date DATE,
  day INT,
  month INT,
  quarter INT,
  year INT,
  month_name VARCHAR(20)
);

CREATE TABLE dim_promotion (
  promo_key INT AUTO_INCREMENT PRIMARY KEY,
  promo_id INT,
  promo_code VARCHAR(20),
  promo_name VARCHAR(100),
  discount_pct DECIMAL(5,2)
);

CREATE TABLE fact_sales (
  sales_id INT AUTO_INCREMENT PRIMARY KEY,
  product_key INT,
  customer_key INT,
  employee_key INT,
  office_key INT,
  date_key INT,
  promo_key INT,
  quantity_ordered INT,
  price_each DECIMAL(10,2),
  total_sales DECIMAL(10,2),
  shipping_cost DECIMAL(10,2),
  FOREIGN KEY (product_key) REFERENCES dim_product(product_key),
  FOREIGN KEY (customer_key) REFERENCES dim_customer(customer_key),
  FOREIGN KEY (employee_key) REFERENCES dim_employee(employee_key),
  FOREIGN KEY (office_key) REFERENCES dim_office(office_key),
  FOREIGN KEY (date_key) REFERENCES dim_date(date_key),
  FOREIGN KEY (promo_key) REFERENCES dim_promotion(promo_key)
);

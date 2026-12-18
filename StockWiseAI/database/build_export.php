<?php
/**
 * Builds database/stockwise_ai.sql (complete export: database + schema + demo data) from schema.sql and demo_data.sql.
 * Usage: php database/build_export.php
 */
declare(strict_types=1);

$dir = __DIR__;
$out = "-- =====================================================================\n"
     . "-- StockWise AI – Intelligent Warehouse and Inventory Management System\n"
     . "-- Complete SQL export: database, schema and \"StockWise Demo Warehouse\" demo data\n"
     . "-- Generated: " . date('Y-m-d H:i') . "\n"
     . "-- Import in phpMyAdmin (Import tab) or: mysql -u root < stockwise_ai.sql\n"
     . "-- Compatible with MySQL 8.0+ and MariaDB 10.4+ (XAMPP)\n"
     . "-- =====================================================================\n\n"
     . "SET NAMES utf8mb4;\n"
     . "SET time_zone = '+01:00';\n\n"
     . "CREATE DATABASE IF NOT EXISTS stockwise_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
     . "USE stockwise_ai;\n\n"
     . file_get_contents("$dir/schema.sql") . "\n\n"
     . file_get_contents("$dir/demo_data.sql");
file_put_contents("$dir/stockwise_ai.sql", $out);
echo "Written database/stockwise_ai.sql (" . number_format(strlen($out)) . " bytes)\n";

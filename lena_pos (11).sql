-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 09, 2026 at 04:07 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `lena_pos`
--

-- --------------------------------------------------------

--
-- Table structure for table `brands`
--

CREATE TABLE `brands` (
  `id` int(11) NOT NULL,
  `brand_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `brands`
--

INSERT INTO `brands` (`id`, `brand_name`, `created_at`) VALUES
(1, 'Samsung', '2026-03-14 07:55:07');

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `id` int(11) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`id`, `customer_name`, `phone`, `email`, `address`, `created_at`) VALUES
(1, 'Ravi Kumar', '9876543210', 'ravikumar@gmail.com', 'Karaikudi, Tamil Nadu', '2026-03-14 10:19:06'),
(2, 'Brindha', '8500250089', 'brindha@gmail.com', 'Main Road , Puthukottai', '2026-04-09 02:19:29'),
(3, 'kavin Kumar', '8967567788', NULL, NULL, '2026-04-27 11:29:34');

-- --------------------------------------------------------

--
-- Table structure for table `customer_requests`
--

CREATE TABLE `customer_requests` (
  `id` int(11) NOT NULL,
  `request_no` varchar(50) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `customer_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `address` text DEFAULT NULL,
  `requested_product` varchar(255) NOT NULL,
  `product_model_id` int(11) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `barcode` varchar(50) DEFAULT NULL,
  `serial_no` varchar(50) DEFAULT NULL,
  `imei_no` varchar(50) DEFAULT NULL,
  `request_date` date NOT NULL,
  `store_id` int(11) NOT NULL,
  `status` enum('pending','ordered','completed','cancelled') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customer_requests`
--

INSERT INTO `customer_requests` (`id`, `request_no`, `customer_id`, `customer_name`, `phone`, `address`, `requested_product`, `product_model_id`, `quantity`, `total_amount`, `barcode`, `serial_no`, `imei_no`, `request_date`, `store_id`, `status`, `notes`, `created_by`, `created_at`) VALUES
(1, 'REQ202603140001', 1, 'Ravi Kumar', '9876523210', NULL, 'Samsung Galaxy S24 256GB', NULL, 1, 0.00, NULL, NULL, NULL, '2026-03-14', 1, 'ordered', 'Customer asked for black color', 4, '2026-03-14 10:53:22'),
(3, 'REQ202603190003', 1, 'Ravi Kumar', '9876543210', NULL, 'iPhone 15', NULL, 1, 0.00, NULL, NULL, NULL, '2026-03-19', 2, 'pending', 'Customer wants this model urgently', 7, '2026-03-19 05:37:59'),
(4, 'REQ202603190004', NULL, 'Ragul', '9876543210', 'Kattur, Trichy', 'iPhone 15', NULL, 2, 24000.00, NULL, NULL, NULL, '2026-03-19', 1, 'completed', 'Need urgent delivery', 7, '2026-03-19 06:03:00'),
(5, 'REQ202603190005', NULL, 'Ragul', '9876543210', 'Kattur, Trichy', 'iPhone 15', 1, 1, 12000.00, 'BAR1008', 'SER1008', 'IMEI1008', '2026-03-19', 1, 'completed', 'Need urgent delivery', 7, '2026-03-19 06:24:41'),
(6, 'REQ202603190006', NULL, 'Ragul', '9876543210', 'Kattur, Trichy', 'iPhone 15', 1, 1, 12000.00, NULL, NULL, NULL, '2026-03-19', 1, 'pending', 'Customer asked for delivery tomorrow', 7, '2026-03-19 06:31:21');

-- --------------------------------------------------------

--
-- Table structure for table `product_models`
--

CREATE TABLE `product_models` (
  `id` int(11) NOT NULL,
  `brand_id` int(11) NOT NULL,
  `model_name` varchar(100) NOT NULL,
  `color` varchar(50) DEFAULT NULL,
  `ram` varchar(50) DEFAULT NULL,
  `storage` varchar(50) DEFAULT NULL,
  `purchase_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sale_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `gst` decimal(5,2) NOT NULL DEFAULT 0.00,
  `reorder_level` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_models`
--

INSERT INTO `product_models` (`id`, `brand_id`, `model_name`, `color`, `ram`, `storage`, `purchase_price`, `sale_price`, `gst`, `reorder_level`, `created_at`) VALUES
(1, 1, 'iPhone 15', 'green', '8GB', '128GB', 20000.00, 22000.00, 18.00, 5, '2026-03-16 05:03:24'),
(3, 1, 'iPhone 13', 'orange', '8GB', '128GB', 5000.00, 6500.00, 0.00, 5, '2026-03-16 15:26:51'),
(4, 1, 'iPhone 17', 'orange', '8GB', '128GB', 5000.00, 2000.00, 0.00, 5, '2026-03-16 16:25:16'),
(5, 1, 'samsung note 12', 'orange', '8GB', '128GB', 10000.00, 12000.00, 0.00, 5, '2026-03-19 10:20:25'),
(6, 1, 'iPhone 13', 'Black', '4GB', '128GB', 50000.00, 55000.00, 18.00, 5, '2026-04-01 06:52:33'),
(7, 1, 'iPhone 13', 'Red', '4GB', '128GB', 50000.00, 56000.00, 18.00, 5, '2026-04-01 06:52:33'),
(8, 1, 'Samsung S22', 'White', '8GB', '256GB', 45000.00, 52000.00, 18.00, 3, '2026-04-01 06:53:40');

-- --------------------------------------------------------

--
-- Table structure for table `purchases`
--

CREATE TABLE `purchases` (
  `id` int(11) NOT NULL,
  `purchase_no` varchar(50) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `store_id` int(11) NOT NULL,
  `invoice_no` varchar(100) DEFAULT NULL,
  `purchase_date` date NOT NULL,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `excess_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `gst` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchases`
--

INSERT INTO `purchases` (`id`, `purchase_no`, `supplier_id`, `store_id`, `invoice_no`, `purchase_date`, `total_amount`, `paid_amount`, `balance_amount`, `excess_amount`, `gst`, `payment_status`, `created_by`, `created_at`) VALUES
(1, 'PUR-20260316-0001', 1, 1, 'INV-101', '2026-03-16', 89000.00, 0.00, 0.00, 0.00, 0.00, 'unpaid', 1, '2026-03-16 15:28:28'),
(3, 'PUR-20260316-0002', 1, 1, 'INV-200', '2026-03-16', 130000.00, 0.00, 0.00, 0.00, 0.00, 'unpaid', 1, '2026-03-16 16:52:59'),
(5, 'PUR-20260316-0003', 1, 1, 'INV-200', '2026-03-16', 130000.00, 0.00, 0.00, 0.00, 0.00, 'unpaid', 1, '2026-03-16 16:55:30'),
(6, 'PUR-20260316-0004', 1, 1, 'INV-207', '2026-03-16', 130000.00, 0.00, 0.00, 0.00, 0.00, 'unpaid', 1, '2026-03-16 17:00:16'),
(7, 'PUR-20260317-0001', 1, 1, 'INV-1002', '2026-03-17', 25000.00, 0.00, 0.00, 0.00, 0.00, 'paid', 1, '2026-03-17 05:34:05'),
(8, 'PUR-20260317-0002', 1, 2, 'INV-1002', '2026-03-17', 25000.00, 0.00, 0.00, 0.00, 0.00, 'paid', 1, '2026-03-17 07:54:58'),
(9, 'PUR-20260319-0001', 1, 2, 'INV-1002', '2026-03-17', 29500.00, 0.00, 0.00, 0.00, 4500.00, 'paid', 1, '2026-03-19 10:36:12'),
(10, 'PUR-20260401-0001', 1, 1, NULL, '2026-04-17', 48600.00, 48600.00, 0.00, 49200.00, 3600.00, 'paid', 1, '2026-04-01 07:16:17');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_items`
--

CREATE TABLE `purchase_items` (
  `id` int(11) NOT NULL,
  `purchase_id` int(11) NOT NULL,
  `product_model_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `purchase_price` decimal(10,2) NOT NULL,
  `sale_price` decimal(10,2) NOT NULL,
  `gst` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchase_items`
--

INSERT INTO `purchase_items` (`id`, `purchase_id`, `product_model_id`, `quantity`, `purchase_price`, `sale_price`, `gst`, `total`) VALUES
(1, 1, 1, 3, 15000.00, 17000.00, 0.00, 45000.00),
(2, 1, 3, 2, 22000.00, 25000.00, 0.00, 44000.00),
(3, 3, 1, 2, 65000.00, 72000.00, 0.00, 130000.00),
(5, 5, 4, 2, 5000.00, 2000.00, 0.00, 130000.00),
(6, 6, 1, 2, 15000.00, 22000.00, 0.00, 130000.00),
(7, 7, 1, 2, 10000.00, 12000.00, 0.00, 20000.00),
(8, 7, 3, 1, 5000.00, 6500.00, 0.00, 5000.00),
(9, 8, 1, 2, 10000.00, 12000.00, 0.00, 20000.00),
(10, 8, 3, 1, 5000.00, 6500.00, 0.00, 5000.00),
(11, 9, 1, 2, 10000.00, 12000.00, 18.00, 23600.00),
(12, 9, 3, 1, 5000.00, 6500.00, 18.00, 5900.00),
(13, 10, 3, 1, 5000.00, 6500.00, 0.00, 5000.00),
(14, 10, 1, 1, 20000.00, 22000.00, 18.00, 23600.00),
(15, 10, 5, 2, 10000.00, 12000.00, 0.00, 20000.00);

-- --------------------------------------------------------

--
-- Table structure for table `purchase_payments`
--

CREATE TABLE `purchase_payments` (
  `id` int(11) UNSIGNED NOT NULL,
  `purchase_id` int(11) UNSIGNED NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(50) DEFAULT NULL COMMENT 'cash, bank_transfer, cheque, upi, etc.',
  `reference_no` varchar(100) DEFAULT NULL COMMENT 'cheque no, transaction ref, etc.',
  `notes` text DEFAULT NULL,
  `created_by` int(11) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchase_payments`
--

INSERT INTO `purchase_payments` (`id`, `purchase_id`, `amount`, `payment_method`, `reference_no`, `notes`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 10, 28600.00, 'cash', NULL, NULL, 1, '2026-04-08 20:57:41', NULL),
(2, 10, 15000.00, 'cash', NULL, NULL, 1, '2026-04-08 20:57:51', NULL),
(3, 10, 5000.00, 'cash', NULL, NULL, 1, '2026-04-08 20:58:03', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `name`) VALUES
(1, 'admin'),
(2, 'manager'),
(3, 'sales'),
(4, 'technician');

-- --------------------------------------------------------

--
-- Table structure for table `sales`
--

CREATE TABLE `sales` (
  `id` int(11) NOT NULL,
  `sale_no` varchar(50) NOT NULL,
  `invoice_no` varchar(50) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `store_id` int(11) NOT NULL,
  `sold_by` int(11) NOT NULL,
  `sale_date` date NOT NULL,
  `payment_mode` enum('cash','card','upi','bank') NOT NULL,
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discount_type` enum('amount','percentage') DEFAULT 'amount',
  `tax_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('pending','partial','completed','cancelled') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sales`
--

INSERT INTO `sales` (`id`, `sale_no`, `invoice_no`, `customer_id`, `store_id`, `sold_by`, `sale_date`, `payment_mode`, `subtotal`, `discount`, `discount_type`, `tax_amount`, `total_amount`, `paid_amount`, `balance_amount`, `status`, `created_at`) VALUES
(1, 'SAL-20260319-0001', 'INV-20260319-0001', 1, 1, 7, '2026-03-19', 'cash', 6500.00, 100.00, 'amount', 0.00, 6400.00, 6400.00, 0.00, 'completed', '2026-03-19 16:14:08'),
(2, 'SAL-20260319-0002', 'INV-20260319-0002', 1, 2, 8, '2026-03-19', 'cash', 12000.00, 100.00, 'amount', 2160.00, 14060.00, 14060.00, 0.00, 'completed', '2026-03-19 16:18:18'),
(3, 'SAL-20260319-0003', 'INV-20260319-0003', 1, 2, 8, '2026-03-19', 'cash', 12000.00, 100.00, 'amount', 2160.00, 14060.00, 14100.00, 0.00, 'completed', '2026-03-19 16:46:58'),
(4, 'SAL-20260319-0004', 'INV-20260319-0004', 1, 2, 8, '2026-03-19', 'cash', 6500.00, 100.00, 'amount', 1170.00, 7570.00, 7600.00, 30.00, 'completed', '2026-03-19 16:56:48'),
(5, 'SAL-20260320-0001', 'INV-20260320-0001', 1, 2, 8, '2026-03-19', 'card', 24000.00, 100.00, 'amount', 0.00, 23900.00, 23900.00, 0.00, 'completed', '2026-03-20 05:28:21'),
(6, 'SAL-20260320-0002', 'INV-20260320-0002', 1, 1, 7, '2026-03-19', 'cash', 2000.00, 100.00, 'amount', 0.00, 1900.00, 2000.00, 100.00, 'completed', '2026-03-20 06:49:12'),
(8, 'SAL20260401007', 'INV20260401007', 1, 1, 2, '2026-04-01', 'cash', 6500.00, 325.00, 'percentage', 0.00, 6175.00, 6175.00, 0.00, 'completed', '2026-04-01 11:27:45'),
(11, 'SAL20260401008', 'INV20260401008', 1, 1, 2, '2026-04-01', 'cash', 22000.00, 2596.00, 'percentage', 3960.00, 23364.00, 23364.00, 0.00, 'completed', '2026-04-01 11:38:04'),
(12, 'SAL20260409009', 'INV20260409009', 1, 2, 8, '2026-04-09', 'cash', 6500.00, 0.00, 'amount', 0.00, 6500.00, 0.00, 0.00, 'pending', '2026-04-09 01:05:27'),
(16, 'SAL20260409010', 'INV20260409010', 1, 2, 8, '2026-04-09', 'cash', 72000.00, 0.00, 'amount', 0.00, 72000.00, 0.00, 0.00, 'pending', '2026-04-09 02:16:45');

-- --------------------------------------------------------

--
-- Table structure for table `sales_payments`
--

CREATE TABLE `sales_payments` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_mode` enum('cash','card','upi','bank') NOT NULL,
  `paid_on` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `sales_payments`
--

INSERT INTO `sales_payments` (`id`, `invoice_id`, `amount`, `payment_mode`, `paid_on`) VALUES
(1, 5, 50.00, 'upi', '2026-04-09 11:19:53'),
(2, 5, 50.00, 'upi', '2026-04-09 11:34:40'),
(3, 5, 10.00, 'upi', '2026-04-09 11:34:55'),
(4, 5, 10.00, 'upi', '2026-04-09 11:37:45'),
(5, 5, 10.00, 'upi', '2026-04-09 11:41:17'),
(6, 5, 10.00, 'upi', '2026-04-09 11:41:36'),
(7, 5, 10.00, 'upi', '2026-04-09 11:44:02'),
(8, 5, 350.00, 'card', '2026-04-09 12:30:08');

-- --------------------------------------------------------

--
-- Table structure for table `sale_items`
--

CREATE TABLE `sale_items` (
  `id` int(11) NOT NULL,
  `sale_id` int(11) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `product_model_id` int(11) NOT NULL,
  `imei_no` varchar(50) DEFAULT NULL,
  `serial_no` varchar(50) DEFAULT NULL,
  `barcode` varchar(50) DEFAULT NULL,
  `qty` int(11) NOT NULL DEFAULT 1,
  `price` decimal(10,2) NOT NULL,
  `gst` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL,
  `final_total` decimal(12,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sale_items`
--

INSERT INTO `sale_items` (`id`, `sale_id`, `stock_id`, `product_model_id`, `imei_no`, `serial_no`, `barcode`, `qty`, `price`, `gst`, `tax_amount`, `total`, `final_total`) VALUES
(1, 1, 15, 3, 'IMEI1009', 'SER1009', 'BAR1009', 1, 6500.00, 0.00, 0.00, 6500.00, 6500.00),
(2, 2, 19, 1, 'IMEI1013', 'SER1013', 'BAR1013', 1, 12000.00, 18.00, 2160.00, 12000.00, 14160.00),
(3, 3, 20, 1, 'IMEI1014', 'SER1014', 'BAR1014', 1, 12000.00, 18.00, 2160.00, 12000.00, 14160.00),
(4, 4, 21, 3, 'IMEI1015', 'SER1015', 'BAR1015', 1, 6500.00, 18.00, 1170.00, 6500.00, 7670.00),
(5, 5, 16, 1, 'IMEI1010', 'SER1010', 'BAR1010', 1, 12000.00, 0.00, 0.00, 12000.00, 12000.00),
(6, 5, 17, 1, 'IMEI1011', 'SER1011', 'BAR1011', 1, 12000.00, 0.00, 0.00, 12000.00, 12000.00),
(7, 6, 10, 4, 'IMEI1004', 'SER1004', 'BAR1004', 1, 2000.00, 0.00, 0.00, 2000.00, 2000.00),
(8, 8, 22, 3, 'IMEI1018', 'SER1018', 'BAR1018', 1, 6500.00, 0.00, 0.00, 6500.00, 6500.00),
(9, 11, 23, 1, 'IMEI1019', 'SER1019', 'BAR1019', 1, 22000.00, 18.00, 3960.00, 22000.00, 25960.00),
(10, 12, 18, 3, 'IMEI1012', 'SER1012', 'BAR1012', 1, 6500.00, 0.00, 0.00, 6500.00, 6500.00),
(11, 16, 7, 1, 'IMEI1002', 'SER1002', 'BAR1002', 1, 72000.00, 0.00, 0.00, 72000.00, 72000.00);

-- --------------------------------------------------------

--
-- Table structure for table `service_categories`
--

CREATE TABLE `service_categories` (
  `id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1 COMMENT '1=active, 0=inactive',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_categories`
--

INSERT INTO `service_categories` (`id`, `category_name`, `description`, `status`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Display', 'Screen replacement or display issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(2, 'Battery', 'Battery replacement or charging backup issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(3, 'Charging Section', 'Charging port or charging IC issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(4, 'Motherboard', 'Motherboard level repair', 1, NULL, '2026-04-02 08:18:50', NULL),
(5, 'Camera', 'Front or rear camera issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(6, 'Speaker', 'Speaker or sound output issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(7, 'Mic', 'Microphone issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(8, 'Network', 'Signal or network related issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(9, 'Software', 'OS install, update, unlock, flashing', 1, NULL, '2026-04-02 08:18:50', NULL),
(10, 'Water Damage', 'Water affected device repair', 1, NULL, '2026-04-02 08:18:50', NULL),
(11, 'Body / Housing', 'Physical body damage or replacement', 1, NULL, '2026-04-02 08:18:50', NULL),
(12, 'Buttons', 'Power button / volume button issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(13, 'Fingerprint / Face ID', 'Biometric issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(14, 'Bluetooth / WiFi', 'Connectivity issues', 1, NULL, '2026-04-02 08:18:50', NULL),
(15, 'General Service', 'Cleaning or minor repair', 1, NULL, '2026-04-02 08:18:50', NULL),
(16, 'Accessories', 'Charger, cable, earphones', 1, NULL, '2026-04-02 08:18:50', NULL),
(17, 'Other', 'Miscellaneous services', 1, NULL, '2026-04-02 08:18:50', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `service_diagnosis`
--

CREATE TABLE `service_diagnosis` (
  `id` int(11) NOT NULL,
  `service_job_id` int(11) DEFAULT NULL,
  `diagnosed_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `estimated_cost` decimal(12,2) DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `diagnosed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `final_cost` decimal(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_diagnosis`
--

INSERT INTO `service_diagnosis` (`id`, `service_job_id`, `diagnosed_by`, `notes`, `estimated_cost`, `status`, `diagnosed_at`, `approved_by`, `approved_at`, `rejection_reason`, `final_cost`) VALUES
(1, 3, 9, 'Display IC damaged, need replacement', 2500.00, 'approved', '2026-04-03 15:02:10', 5, '2026-04-03 15:31:27', NULL, 2800.00),
(2, 1, 9, 'Display IC damaged, need replacement', 3000.00, 'approved', '2026-04-03 15:21:02', 5, '2026-04-04 06:51:53', NULL, 3800.00),
(3, 6, 12, 'Board Needs to Replaced', 5000.00, 'approved', '2026-04-08 05:22:29', 1, '2026-04-08 05:23:17', NULL, 5000.00),
(4, 7, 12, 'Problem', 8000.00, 'approved', '2026-04-09 05:11:09', 1, '2026-04-09 07:29:00', NULL, 8000.00);

-- --------------------------------------------------------

--
-- Table structure for table `service_invoices`
--

CREATE TABLE `service_invoices` (
  `id` int(11) NOT NULL,
  `service_job_id` int(11) DEFAULT NULL,
  `diagnosis_amount` decimal(12,2) DEFAULT 0.00,
  `parts_amount` decimal(12,2) DEFAULT 0.00,
  `invoice_no` varchar(50) DEFAULT NULL,
  `invoice_date` datetime DEFAULT current_timestamp(),
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `total_amount` decimal(12,2) DEFAULT NULL,
  `paid_amount` decimal(12,2) DEFAULT NULL,
  `balance_amount` decimal(12,2) DEFAULT NULL,
  `payment_status` enum('pending','partial','paid') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_invoices`
--

INSERT INTO `service_invoices` (`id`, `service_job_id`, `diagnosis_amount`, `parts_amount`, `invoice_no`, `invoice_date`, `created_at`, `updated_at`, `total_amount`, `paid_amount`, `balance_amount`, `payment_status`) VALUES
(1, 3, 2800.00, 3540.00, 'INV-20260403185610', '2026-04-09 10:53:43', '2026-04-09 10:53:43', '2026-04-09 10:53:43', 6340.00, 6340.00, 0.00, 'paid'),
(2, 1, 3800.00, 6416.00, 'INV-20260404085800', '2026-04-09 10:53:43', '2026-04-09 10:53:43', '2026-04-09 10:53:43', 10216.00, 3040.00, 7176.00, 'partial'),
(3, 6, 5000.00, 3080.00, 'INV-20260408100422', '2026-04-09 10:53:43', '2026-04-09 10:53:43', '2026-04-09 10:53:43', 8080.00, 7180.00, 900.00, 'partial');

-- --------------------------------------------------------

--
-- Table structure for table `service_jobs`
--

CREATE TABLE `service_jobs` (
  `id` int(11) NOT NULL,
  `job_no` varchar(50) DEFAULT NULL,
  `customer_name` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `brand_id` int(11) DEFAULT NULL,
  `model_id` int(11) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `imei_no` varchar(50) DEFAULT NULL,
  `problem_description` text DEFAULT NULL,
  `initial_notes` text DEFAULT NULL,
  `status` enum('received','diagnosis','waiting_parts','in_progress','completed','delivered') DEFAULT 'received',
  `assigned_to` int(11) DEFAULT NULL,
  `store_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `delivered_at` datetime DEFAULT NULL,
  `delivered_by` int(11) DEFAULT NULL,
  `final_cost` decimal(12,2) DEFAULT NULL,
  `completion_notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_jobs`
--

INSERT INTO `service_jobs` (`id`, `job_no`, `customer_name`, `phone`, `brand_id`, `model_id`, `category_id`, `imei_no`, `problem_description`, `initial_notes`, `status`, `assigned_to`, `store_id`, `created_by`, `created_at`, `delivered_at`, `delivered_by`, `final_cost`, `completion_notes`) VALUES
(1, 'JOB-20260403-0001', 'guru', '9888543210', 1, 2, 1, '123456789012345', 'Display not working', NULL, 'received', 9, 1, 1, '2026-04-03 10:48:38', NULL, NULL, NULL, NULL),
(2, 'JOB-20260403-0002', 'guru', '9888543210', 1, 2, 1, '123456789012345', 'Display not working', NULL, 'diagnosis', 9, 1, 1, '2026-04-03 10:51:15', NULL, NULL, NULL, NULL),
(3, 'JOB-20260403-0003', 'guru', '9888543210', 1, 2, 1, '123456789012345', 'Display black', NULL, 'completed', 9, 1, 1, '2026-04-03 10:51:55', '2026-04-03 23:03:06', 2, NULL, NULL),
(4, 'JOB-20260407-0001', 'Karthika Mohan', '8954454545', 1, 18, 17, '778899556697887', 'Sound Problem', NULL, 'received', NULL, 1, 1, '2026-04-07 20:54:29', NULL, NULL, NULL, NULL),
(5, 'JOB-20260407-0002', 'hari', '8545454545', 1, 18, 17, '878877788877878', 'hf sfhshfdsf hfjshfjh', NULL, 'received', 12, 2, 1, '2026-04-07 21:55:18', NULL, NULL, NULL, NULL),
(6, 'JOB-20260408-0001', 'David', '8745454578', 1, 15, 9, '787874178454554', 'Software Problem', NULL, 'delivered', 12, 2, 1, '2026-04-08 03:13:37', '2026-04-08 12:09:45', 1, 5000.00, 'ds dsds'),
(7, 'JOB-20260409-0001', 'Ashok', '7897877877', 1, 18, 17, '789454545444545', 'Sound Problem', NULL, 'in_progress', 12, 2, 8, '2026-04-09 05:01:00', NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `service_models`
--

CREATE TABLE `service_models` (
  `id` int(11) NOT NULL,
  `brand_id` int(11) NOT NULL,
  `model_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_models`
--

INSERT INTO `service_models` (`id`, `brand_id`, `model_name`, `created_at`) VALUES
(1, 1, 'S26 Ultra 60', '2026-04-02 08:19:34'),
(2, 1, 'Samsung S22', '2026-04-02 08:19:34'),
(3, 1, 'Samsung S23', '2026-04-02 08:19:34'),
(4, 1, 'Samsung S24', '2026-04-02 08:19:34'),
(5, 1, 'Samsung A10', '2026-04-02 08:19:34'),
(6, 1, 'Samsung A20', '2026-04-02 08:19:34'),
(7, 1, 'Samsung A30', '2026-04-02 08:19:34'),
(8, 1, 'Samsung A50', '2026-04-02 08:19:34'),
(9, 1, 'Samsung A70', '2026-04-02 08:19:34'),
(10, 1, 'Samsung M30', '2026-04-02 08:19:34'),
(11, 1, 'Samsung M31', '2026-04-02 08:19:34'),
(12, 1, 'Samsung Note 10', '2026-04-02 08:19:34'),
(13, 1, 'Samsung Note 20', '2026-04-02 08:19:34'),
(14, 1, 'Samsung Z Fold 5', '2026-04-02 08:19:34'),
(15, 1, 'Samsung Z Flip 5', '2026-04-02 08:19:34'),
(16, 1, 'S25 Ultra', '2026-04-02 08:44:00'),
(17, 1, 'Samsung A55', '2026-04-07 05:16:09'),
(18, 1, 'Samsung Air pods', '2026-04-07 15:49:42');

-- --------------------------------------------------------

--
-- Table structure for table `service_parts_used`
--

CREATE TABLE `service_parts_used` (
  `id` int(11) NOT NULL,
  `service_job_id` int(11) DEFAULT NULL,
  `stock_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `qty` int(11) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `total` decimal(12,2) DEFAULT NULL,
  `gst_percent` decimal(5,2) DEFAULT 0.00,
  `gst_amount` decimal(10,2) DEFAULT 0.00,
  `total_with_gst` decimal(12,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_parts_used`
--

INSERT INTO `service_parts_used` (`id`, `service_job_id`, `stock_id`, `product_id`, `qty`, `price`, `total`, `gst_percent`, `gst_amount`, `total_with_gst`) VALUES
(1, 3, 6, 3, 1, 6500.00, 6500.00, 0.00, 0.00, 6500.00),
(2, 3, 7, 3, 1, 6500.00, 6500.00, 0.00, 0.00, 6500.00),
(3, 3, 8, 3, 1, 3000.00, 3000.00, 18.00, 540.00, 3540.00),
(4, 1, 3, 2, 1, 5000.00, 5000.00, 0.00, 0.00, 5000.00),
(5, 1, 10, 3, 1, 1200.00, 1200.00, 18.00, 216.00, 1416.00),
(6, 6, 14, 6, 1, 700.00, 700.00, 120.00, 840.00, 1540.00),
(7, 6, 15, 6, 1, 700.00, 700.00, 120.00, 840.00, 1540.00);

-- --------------------------------------------------------

--
-- Table structure for table `service_payments`
--

CREATE TABLE `service_payments` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) DEFAULT NULL,
  `amount` decimal(12,2) DEFAULT NULL,
  `payment_mode` enum('cash','card','upi','bank') DEFAULT NULL,
  `paid_on` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_payments`
--

INSERT INTO `service_payments` (`id`, `invoice_id`, `amount`, `payment_mode`, `paid_on`) VALUES
(1, 1, 2000.00, 'cash', '2026-04-03 22:48:45'),
(2, 1, 2000.00, 'cash', '2026-04-03 22:50:51'),
(3, 1, 2000.00, 'cash', '2026-04-03 22:58:51'),
(4, 1, 340.00, 'cash', '2026-04-03 22:59:01'),
(5, 2, 3040.00, 'cash', '2026-04-04 12:30:30'),
(6, 3, 6080.00, 'cash', '2026-04-08 16:24:01'),
(7, 3, 999.98, 'card', '2026-04-08 16:24:56'),
(8, 3, 100.02, 'card', '2026-04-08 16:33:09');

-- --------------------------------------------------------

--
-- Table structure for table `service_products`
--

CREATE TABLE `service_products` (
  `id` int(11) NOT NULL,
  `product_name` varchar(150) NOT NULL,
  `brand_id` int(11) NOT NULL,
  `model_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `purchase_price` decimal(10,2) DEFAULT 0.00,
  `sale_price` decimal(10,2) DEFAULT 0.00,
  `gst` decimal(5,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_products`
--

INSERT INTO `service_products` (`id`, `product_name`, `brand_id`, `model_id`, `category_id`, `purchase_price`, `sale_price`, `gst`, `created_at`) VALUES
(1, 'Samsung S22 Display', 1, 2, 1, 5000.00, 6500.00, 18.00, '2026-04-02 08:22:09'),
(2, 'Samsung S22 Charging Section', 1, 2, 3, 1000.00, 1200.00, 18.00, '2026-04-02 08:22:17'),
(3, 'Samsung S22 Motherboard', 1, 2, 4, 1000.00, 1200.00, 18.02, '2026-04-02 08:22:17'),
(4, 'Charger', 1, 17, 17, 500.00, 700.00, 18.00, '2026-04-07 06:02:34'),
(5, 'Samsung Air pods Bluetooth / WiFi', 1, 18, 14, 500.00, 670.00, 18.00, '2026-04-07 15:50:48'),
(6, 'Samsung S22 Camera', 1, 2, 5, 5000.00, 700.00, 120.00, '2026-04-07 16:07:08'),
(7, 'Samsung S22', 1, 18, 2, 3000.00, 3500.00, 12.00, '2026-04-07 16:07:08'),
(8, 'samsung1 bluetooth service', 1, 16, 14, 500.00, 600.00, 12.00, '2026-04-10 10:08:31');

-- --------------------------------------------------------

--
-- Table structure for table `service_purchases`
--

CREATE TABLE `service_purchases` (
  `id` int(11) NOT NULL,
  `purchase_no` varchar(50) DEFAULT NULL,
  `supplier_id` int(11) NOT NULL,
  `store_id` int(11) NOT NULL,
  `purchase_date` date DEFAULT NULL,
  `total_amount` decimal(12,2) DEFAULT 0.00,
  `paid_amount` decimal(12,2) DEFAULT 0.00,
  `balance_amount` decimal(12,2) DEFAULT 0.00,
  `payment_status` enum('unpaid','partial','paid') DEFAULT 'unpaid',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_purchases`
--

INSERT INTO `service_purchases` (`id`, `purchase_no`, `supplier_id`, `store_id`, `purchase_date`, `total_amount`, `paid_amount`, `balance_amount`, `payment_status`, `created_by`, `created_at`) VALUES
(2, 'SPUR-20260402-0001', 1, 1, '2026-04-02', 2000.00, 2000.00, 0.00, 'paid', 1, '2026-04-02 09:59:37'),
(3, 'SPUR-20260402-0002', 1, 1, '2026-04-02', 4000.00, 2000.00, 2000.00, 'partial', 1, '2026-04-02 16:03:34'),
(4, 'SPUR-20260402-0003', 1, 1, '2026-04-02', 10000.00, 6000.00, 4000.00, 'partial', 1, '2026-04-02 16:10:46'),
(7, 'SPUR-20260404-0001', 1, 1, '2026-04-05', 2000.00, 500.00, 1500.00, 'partial', 1, '2026-04-04 05:02:38'),
(13, 'SPUR-20260407-0001', 1, 1, '2026-04-07', 112000.00, 93250.00, 18750.00, 'partial', 1, '2026-04-07 18:17:14'),
(14, 'SPUR-20260407-0002', 1, 1, '2026-04-07', 84000.00, 84000.00, 0.00, 'paid', 1, '2026-04-07 18:23:54'),
(15, 'SPUR-20260408-0001', 1, 2, '2026-04-08', 22000.00, 12000.00, 10000.00, 'partial', 1, '2026-04-08 06:29:02'),
(16, 'SPUR-20260410-0001', 3, 1, '2026-04-10', 3360.00, 1359.99, 2000.01, 'partial', 1, '2026-04-10 10:44:09');

-- --------------------------------------------------------

--
-- Table structure for table `service_purchase_items`
--

CREATE TABLE `service_purchase_items` (
  `id` int(11) NOT NULL,
  `purchase_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `qty` int(11) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `total` decimal(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_purchase_items`
--

INSERT INTO `service_purchase_items` (`id`, `purchase_id`, `product_id`, `qty`, `price`, `total`) VALUES
(2, 2, 1, 2, 1000.00, 2000.00),
(5, 4, 3, 2, 1000.00, 10000.00),
(7, 3, 3, 1, 1000.00, 4000.00),
(8, 3, 3, 1, 1000.00, 3000.00),
(9, 7, 2, 1, 1000.00, 1000.00),
(10, 7, 3, 1, 1000.00, 1000.00),
(11, 13, 6, 2, 75000.00, 112000.00),
(12, 14, 6, 1, 75000.00, 84000.00),
(13, 15, 6, 2, 5000.00, 22000.00),
(14, 16, 7, 1, 3000.00, 3360.00);

-- --------------------------------------------------------

--
-- Table structure for table `service_sales`
--

CREATE TABLE `service_sales` (
  `id` int(11) NOT NULL,
  `sale_no` varchar(50) DEFAULT NULL,
  `customer_name` varchar(100) DEFAULT NULL,
  `store_id` int(11) DEFAULT NULL,
  `sold_by` int(11) DEFAULT NULL,
  `sale_date` date DEFAULT NULL,
  `total_amount` decimal(12,2) DEFAULT NULL,
  `paid_amount` decimal(12,2) DEFAULT NULL,
  `balance_amount` decimal(12,2) DEFAULT NULL,
  `status` enum('pending','partial','completed') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `service_sale_items`
--

CREATE TABLE `service_sale_items` (
  `id` int(11) NOT NULL,
  `sale_id` int(11) DEFAULT NULL,
  `stock_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `qty` int(11) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `total` decimal(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `service_stock`
--

CREATE TABLE `service_stock` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `supplier_id` int(11) DEFAULT NULL,
  `store_id` int(11) NOT NULL,
  `imei_no` varchar(50) DEFAULT NULL,
  `serial_no` varchar(50) DEFAULT NULL,
  `barcode` varchar(50) DEFAULT NULL,
  `quantity` int(11) DEFAULT 1,
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `sale_price` decimal(10,2) DEFAULT NULL,
  `gst` decimal(5,2) DEFAULT 0.00,
  `stock_status` enum('in_stock','used','sold','damaged') DEFAULT 'in_stock',
  `added_on` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `purchase_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_stock`
--

INSERT INTO `service_stock` (`id`, `product_id`, `supplier_id`, `store_id`, `imei_no`, `serial_no`, `barcode`, `quantity`, `purchase_price`, `sale_price`, `gst`, `stock_status`, `added_on`, `created_at`, `purchase_id`) VALUES
(1, 1, 1, 1, 'IMEI001', 'SER001', 'BAR001', 1, 1000.00, NULL, 0.00, 'in_stock', '2026-04-02', '2026-04-02 09:59:37', NULL),
(2, 1, 1, 1, 'IMEI002', 'SER002', 'BAR002', 1, 1000.00, NULL, 0.00, 'in_stock', '2026-04-02', '2026-04-02 09:59:37', NULL),
(3, 2, 1, 1, 'IMEI003', 'SER003', 'BAR003', 1, 4500.00, 5000.00, 0.00, 'used', '2026-04-02', '2026-04-02 16:03:34', NULL),
(4, 2, 1, 1, 'IMEI004', 'SER004', 'BAR004', 1, 4500.00, NULL, 0.00, 'in_stock', '2026-04-02', '2026-04-02 16:03:34', NULL),
(6, 3, 1, 1, 'IMEI006', 'SER006', 'BAR006', 1, 5000.00, 6500.00, 18.00, 'used', '2026-04-02', '2026-04-02 16:10:46', 4),
(7, 3, 1, 1, 'IMEI007', 'SER007', 'BAR007', 1, 5000.00, 6500.00, 18.00, 'used', '2026-04-02', '2026-04-02 16:10:46', 4),
(8, 3, 1, 1, 'IMEI005', 'SER005', 'BAR005', 1, 2000.00, 3000.00, 18.00, 'used', '2026-04-02', '2026-04-02 16:27:51', 3),
(9, 2, 1, 1, '111111', 'S1', 'B1', 1, 1000.00, 1200.00, 18.00, 'used', '2026-04-05', '2026-04-04 05:02:38', 7),
(10, 3, 1, 1, 'IMEI1002', 's2', 'B2', 1, 1000.00, 1200.00, 18.02, 'used', '2026-04-05', '2026-04-04 05:02:38', 7),
(11, 6, 1, 1, 'IMEI5001', 'SER5001', 'BAR5001', 1, 50000.00, 80000.00, 12.00, 'in_stock', '2026-04-07', '2026-04-07 18:17:14', 13),
(12, 6, 1, 1, 'IMEI5002', 'SER5002', 'BAR5002', 1, 50000.00, 80000.00, 12.00, 'in_stock', '2026-04-07', '2026-04-07 18:17:14', 13),
(13, 6, 1, 1, 'IMEI6001', 'SER6001', 'BAR6001', 1, 75000.00, 85000.00, 12.00, 'used', '2026-04-07', '2026-04-07 18:23:54', 14),
(14, 6, 1, 2, 'IMEI71', 'SER71', 'BAR71', 1, 5000.00, 700.00, 120.00, 'used', '2026-04-08', '2026-04-08 06:29:02', 15),
(15, 6, 1, 2, 'IMEI72', 'SER72', 'BAR72', 1, 5000.00, 700.00, 120.00, 'used', '2026-04-08', '2026-04-08 06:29:02', 15),
(16, 7, 3, 1, 'IMEI201', 'SER201', 'BAR201', 1, 3000.00, 3500.00, 12.00, 'in_stock', '2026-04-10', '2026-04-10 10:44:09', 16);

-- --------------------------------------------------------

--
-- Table structure for table `service_stock_logs`
--

CREATE TABLE `service_stock_logs` (
  `id` int(11) NOT NULL,
  `stock_id` int(11) DEFAULT NULL,
  `action` varchar(50) DEFAULT NULL,
  `old_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_data`)),
  `new_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_data`)),
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `service_stock_logs`
--

INSERT INTO `service_stock_logs` (`id`, `stock_id`, `action`, `old_data`, `new_data`, `updated_by`, `created_at`) VALUES
(1, 8, 'update', '{\"id\":8,\"product_id\":3,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"IMEI005\",\"serial_no\":\"SER005\",\"barcode\":\"BAR005\",\"quantity\":1,\"purchase_price\":\"3000.00\",\"sale_price\":\"4500.00\",\"gst\":\"18.00\",\"stock_status\":\"in_stock\",\"added_on\":\"2026-04-02\",\"created_at\":\"2026-04-02 21:57:51\",\"purchase_id\":3}', '{\"product_id\":3,\"price\":2000,\"sale_price\":3000,\"gst\":16,\"status\":\"in_stock\"}', 1, '2026-04-03 05:50:17'),
(2, 10, 'update', '{\"id\":10,\"product_id\":3,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"222222\",\"serial_no\":\"S2\",\"barcode\":\"B2\",\"quantity\":1,\"purchase_price\":\"1000.00\",\"sale_price\":\"1200.00\",\"gst\":\"18.00\",\"stock_status\":\"used\",\"added_on\":\"2026-04-05\",\"created_at\":\"2026-04-04 10:32:38\",\"purchase_id\":7}', '{\"product_id\":3,\"price\":1000,\"sale_price\":1200,\"gst\":18,\"status\":\"used\"}', 1, '2026-04-07 07:26:41'),
(3, 9, 'update', '{\"id\":9,\"product_id\":2,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"111111\",\"serial_no\":\"S1\",\"barcode\":\"B1\",\"quantity\":1,\"purchase_price\":\"1000.00\",\"sale_price\":\"1200.00\",\"gst\":\"18.00\",\"stock_status\":\"in_stock\",\"added_on\":\"2026-04-05\",\"created_at\":\"2026-04-04 10:32:38\",\"purchase_id\":7}', '{\"product_id\":2,\"price\":1000,\"sale_price\":1200,\"gst\":18,\"status\":\"used\"}', 1, '2026-04-07 07:26:58'),
(4, 10, 'update', '{\"id\":10,\"product_id\":3,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"222222\",\"serial_no\":\"S2\",\"barcode\":\"B2\",\"quantity\":1,\"purchase_price\":\"1000.00\",\"sale_price\":\"1200.00\",\"gst\":\"18.00\",\"stock_status\":\"used\",\"added_on\":\"2026-04-05\",\"created_at\":\"2026-04-04 10:32:38\",\"purchase_id\":7}', '{\"product_id\":3,\"price\":1000,\"sale_price\":1200,\"gst\":18.02,\"status\":\"used\"}', 1, '2026-04-07 07:31:10'),
(5, 10, 'update', '{\"id\":10,\"product_id\":3,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"IMEI1002\",\"serial_no\":\"S2\",\"barcode\":\"B2\",\"quantity\":1,\"purchase_price\":\"1000.00\",\"sale_price\":\"1200.00\",\"gst\":\"18.02\",\"stock_status\":\"used\",\"added_on\":\"2026-04-05\",\"created_at\":\"2026-04-04 10:32:38\",\"purchase_id\":7}', '{\"product_id\":3,\"price\":1000,\"sale_price\":1200,\"gst\":18.02,\"status\":\"used\"}', 1, '2026-04-07 07:31:36'),
(6, 10, 'update', '{\"id\":10,\"product_id\":3,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"IMEI1002\",\"serial_no\":\"S2\",\"barcode\":\"B2\",\"quantity\":1,\"purchase_price\":\"1000.00\",\"sale_price\":\"1200.00\",\"gst\":\"18.02\",\"stock_status\":\"used\",\"added_on\":\"2026-04-05\",\"created_at\":\"2026-04-04 10:32:38\",\"purchase_id\":7}', '{\"product_id\":3,\"price\":1000,\"sale_price\":1200,\"gst\":18.02,\"status\":\"used\"}', 1, '2026-04-07 07:38:29'),
(7, 10, 'update', '{\"id\":10,\"product_id\":3,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"IMEI1002\",\"serial_no\":\"s2\",\"barcode\":\"B2\",\"quantity\":1,\"purchase_price\":\"1000.00\",\"sale_price\":\"1200.00\",\"gst\":\"18.02\",\"stock_status\":\"used\",\"added_on\":\"2026-04-05\",\"created_at\":\"2026-04-04 10:32:38\",\"purchase_id\":7}', '{\"product_id\":3,\"price\":1000,\"sale_price\":1200,\"gst\":18.02,\"status\":\"used\"}', 1, '2026-04-07 07:42:31'),
(8, 13, 'update', '{\"id\":13,\"product_id\":6,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"IMEI6001\",\"serial_no\":\"SER6001\",\"barcode\":\"BAR6001\",\"quantity\":1,\"purchase_price\":\"75000.00\",\"sale_price\":\"85000.00\",\"gst\":\"12.00\",\"stock_status\":\"in_stock\",\"added_on\":\"2026-04-07\",\"created_at\":\"2026-04-07 23:53:54\",\"purchase_id\":14}', '{\"product_id\":6,\"price\":75000,\"sale_price\":85000,\"gst\":12,\"status\":\"in_stock\"}', 1, '2026-04-07 18:54:25'),
(9, 13, 'update', '{\"id\":13,\"product_id\":6,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"IMEI6001\",\"serial_no\":\"SER6001\",\"barcode\":\"BAR6001\",\"quantity\":1,\"purchase_price\":\"75000.00\",\"sale_price\":\"85000.00\",\"gst\":\"12.00\",\"stock_status\":\"in_stock\",\"added_on\":\"2026-04-07\",\"created_at\":\"2026-04-07 23:53:54\",\"purchase_id\":14}', '{\"product_id\":6,\"price\":75000,\"sale_price\":85000,\"gst\":12,\"status\":\"used\"}', 1, '2026-04-07 20:18:17'),
(10, 10, 'update', '{\"id\":10,\"product_id\":3,\"supplier_id\":1,\"store_id\":1,\"imei_no\":\"IMEI1002\",\"serial_no\":\"s2\",\"barcode\":\"B2\",\"quantity\":1,\"purchase_price\":\"1000.00\",\"sale_price\":\"1200.00\",\"gst\":\"18.02\",\"stock_status\":\"used\",\"added_on\":\"2026-04-05\",\"created_at\":\"2026-04-04 10:32:38\",\"purchase_id\":7}', '{\"product_id\":3,\"price\":1000,\"sale_price\":1200,\"gst\":18.02,\"status\":\"used\"}', 1, '2026-04-09 07:36:46');

-- --------------------------------------------------------

--
-- Table structure for table `stock`
--

CREATE TABLE `stock` (
  `id` int(11) NOT NULL,
  `product_model_id` int(11) NOT NULL,
  `supplier_id` int(11) DEFAULT NULL,
  `store_id` int(11) NOT NULL,
  `imei_no` varchar(50) DEFAULT NULL,
  `serial_no` varchar(50) DEFAULT NULL,
  `barcode` varchar(50) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `purchase_price` decimal(10,2) NOT NULL,
  `sale_price` decimal(10,2) NOT NULL,
  `gst` decimal(5,2) NOT NULL DEFAULT 0.00,
  `stock_status` enum('in_stock','sold','transferred','damaged') NOT NULL DEFAULT 'in_stock',
  `added_on` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stock`
--

INSERT INTO `stock` (`id`, `product_model_id`, `supplier_id`, `store_id`, `imei_no`, `serial_no`, `barcode`, `quantity`, `purchase_price`, `sale_price`, `gst`, `stock_status`, `added_on`, `created_at`) VALUES
(1, 1, 1, 1, NULL, NULL, NULL, 1, 15000.00, 17000.00, 0.00, 'in_stock', '2026-03-16', '2026-03-16 15:28:28'),
(2, 1, 1, 1, NULL, NULL, NULL, 1, 15000.00, 17000.00, 0.00, 'in_stock', '2026-03-16', '2026-03-16 15:28:28'),
(3, 1, 1, 1, NULL, NULL, NULL, 1, 15000.00, 17000.00, 0.00, 'in_stock', '2026-03-16', '2026-03-16 15:28:28'),
(4, 3, 1, 1, NULL, NULL, NULL, 1, 22000.00, 25000.00, 0.00, 'in_stock', '2026-03-16', '2026-03-16 15:28:28'),
(5, 3, 1, 1, NULL, NULL, NULL, 1, 22000.00, 25000.00, 0.00, 'in_stock', '2026-03-16', '2026-03-16 15:28:28'),
(6, 1, 1, 2, 'IMEI1001', 'SER1001', 'BAR1001', 1, 65000.00, 75000.00, 0.00, 'transferred', '2026-03-16', '2026-03-16 16:52:59'),
(7, 1, 1, 2, 'IMEI1002', 'SER1002', 'BAR1002', 0, 65000.00, 72000.00, 0.00, 'sold', '2026-03-16', '2026-03-16 16:52:59'),
(9, 4, 1, 1, 'IMEI1003', 'SER1003', 'BAR1003', 1, 5000.00, 2000.00, 0.00, 'in_stock', '2026-03-16', '2026-03-16 16:55:30'),
(10, 4, 1, 1, 'IMEI1004', 'SER1004', 'BAR1004', 0, 5000.00, 2000.00, 0.00, 'sold', '2026-03-16', '2026-03-16 16:55:30'),
(11, 1, 1, 1, 'IMEI1005', 'SER1005', 'BAR1005', 1, 15000.00, 22000.00, 0.00, 'in_stock', '2026-03-16', '2026-03-16 17:00:16'),
(12, 1, 1, 1, 'IMEI1006', 'SER1006', 'BAR1006', 1, 15000.00, 22000.00, 0.00, 'in_stock', '2026-03-16', '2026-03-16 17:00:16'),
(13, 1, 1, 1, 'IMEI1007', 'SER1007', 'BAR1007', 1, 10000.00, 12000.00, 0.00, 'in_stock', '2026-03-17', '2026-03-17 05:34:05'),
(14, 1, 1, 1, 'IMEI1008', 'SER1008', 'BAR1008', 0, 10000.00, 12000.00, 0.00, 'sold', '2026-03-17', '2026-03-17 05:34:05'),
(15, 3, 1, 1, 'IMEI1009', 'SER1009', 'BAR1009', 0, 5000.00, 6500.00, 0.00, 'sold', '2026-03-17', '2026-03-17 05:34:05'),
(16, 1, 1, 2, 'IMEI1010', 'SER1010', 'BAR1010', 0, 10000.00, 12000.00, 0.00, 'sold', '2026-03-17', '2026-03-17 07:54:58'),
(17, 1, 1, 2, 'IMEI1011', 'SER1011', 'BAR1011', 0, 10000.00, 12000.00, 0.00, 'sold', '2026-03-17', '2026-03-17 07:54:58'),
(18, 3, 1, 2, 'IMEI1012', 'SER1012', 'BAR1012', 0, 5000.00, 6500.00, 0.00, 'sold', '2026-03-17', '2026-03-17 07:54:58'),
(19, 1, 1, 2, 'IMEI1013', 'SER1013', 'BAR1013', 0, 10000.00, 12000.00, 18.00, 'sold', '2026-03-17', '2026-03-19 10:36:12'),
(20, 1, 1, 2, 'IMEI1014', 'SER1014', 'BAR1014', 0, 10000.00, 12000.00, 18.00, 'sold', '2026-03-17', '2026-03-19 10:36:12'),
(21, 3, 1, 2, 'IMEI1015', 'SER1015', 'BAR1015', 0, 5000.00, 6500.00, 18.00, 'sold', '2026-03-17', '2026-03-19 10:36:12'),
(22, 3, 1, 1, 'IMEI1018', 'SER1018', 'BAR1018', 0, 5000.00, 6500.00, 0.00, 'sold', '2026-04-17', '2026-04-01 07:16:17'),
(23, 1, 1, 1, 'IMEI1019', 'SER1019', 'BAR1019', 0, 20000.00, 22000.00, 18.00, 'sold', '2026-04-17', '2026-04-01 07:16:17'),
(24, 5, 1, 1, 'IMEI1020', 'SER1020', 'BAR1020', 1, 10000.00, 12000.00, 0.00, 'in_stock', '2026-04-17', '2026-04-01 07:16:17'),
(25, 5, 1, 3, 'IMEI1021', 'SER1021', 'BAR1021', 1, 10000.00, 12000.00, 0.00, 'in_stock', '2026-04-17', '2026-04-01 07:16:17');

-- --------------------------------------------------------

--
-- Table structure for table `stock_transfers`
--

CREATE TABLE `stock_transfers` (
  `id` int(11) NOT NULL,
  `transfer_no` varchar(50) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `from_store_id` int(11) NOT NULL,
  `to_store_id` int(11) NOT NULL,
  `transfer_date` date NOT NULL,
  `status` enum('pending','completed') NOT NULL DEFAULT 'completed',
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stock_transfers`
--

INSERT INTO `stock_transfers` (`id`, `transfer_no`, `stock_id`, `from_store_id`, `to_store_id`, `transfer_date`, `status`, `created_by`, `created_at`) VALUES
(1, 'TRF-20260317-0001', 6, 1, 2, '2026-03-17', 'completed', 1, '2026-03-17 10:05:59'),
(2, 'TRF-20260317-0002', 7, 1, 2, '2026-03-17', 'completed', 1, '2026-03-17 10:12:58'),
(3, 'TRF-20260408-0001', 25, 1, 3, '2026-04-08', 'completed', 1, '2026-04-08 11:53:55');

-- --------------------------------------------------------

--
-- Table structure for table `stores`
--

CREATE TABLE `stores` (
  `id` int(11) NOT NULL,
  `store_name` varchar(100) NOT NULL,
  `gstin` varchar(30) DEFAULT NULL,
  `branch_code` varchar(30) NOT NULL,
  `city` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stores`
--

INSERT INTO `stores` (`id`, `store_name`, `gstin`, `branch_code`, `city`, `address`, `phone`, `status`, `created_at`) VALUES
(1, 'Karaikudi Store', NULL, 'KAR01', 'Karaikudi', 'Main Road Karaikudi', '9999999999', 1, '2026-03-14 07:15:51'),
(2, 'Madurai Store', NULL, 'MAD01', 'Madurai', 'Anna Nagar', '9876543211', 1, '2026-03-14 07:15:51'),
(3, 'Trichy Store', NULL, 'TRY01', 'Trichy', 'Central Bus Stand', '9876543212', 1, '2026-03-14 07:15:51'),
(4, 'chennai store', NULL, 'CH001', 'Chennai', 'No.10, Anna Nagar, Chennai', '9666543210', 1, '2026-03-17 11:35:57');

-- --------------------------------------------------------

--
-- Table structure for table `suppliers`
--

CREATE TABLE `suppliers` (
  `id` int(11) NOT NULL,
  `supplier_name` varchar(100) NOT NULL,
  `contact_person` varchar(100) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `suppliers`
--

INSERT INTO `suppliers` (`id`, `supplier_name`, `contact_person`, `phone`, `email`, `address`, `created_at`) VALUES
(1, 'A2B Mobiles', 'Ramesh kumar', '8744567865', 'abcmobiles@gmail.com', 'No 12, Main Road, Chennai', '2026-03-16 06:55:03'),
(3, 'Kiruba Mobiles', 'Joshua', '7898989925', 'josh@gmail.com', 'Main Road , Madurai', '2026-04-08 11:42:12');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `store_id` int(11) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `username` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `role_id`, `store_id`, `name`, `username`, `email`, `phone`, `password`, `status`, `created_at`) VALUES
(1, 1, NULL, 'qads', 'qads', 'qads@gmail.com', '9876543210', '$2y$10$v5YmSnuyhipGuHImJrCNN.q7lOiOzuAQ9wZsOOTQyCUZ6h9uu1PVW', 1, '2026-03-14 06:45:11'),
(2, 3, 1, 'ragul', 'ragul', 'ragul@gmail.com', '9976543210', '$2y$10$PPInOmNqCzl2B1HMtV6QR.YFzOMNZ35nuthyQ1Tlyxp/ZGI3NomXC', 1, '2026-03-14 06:45:48'),
(4, 3, 1, 'bala', 'bala', 'bala@gmail.com', '9811111210', '$2y$10$4SynpBJyPab1n7Lr/0A50exwCy/e8rvgVt4UBnTCVuZXBIW.dgU8S', 1, '2026-03-14 07:24:54'),
(5, 2, 1, 'manager1', 'manager1', 'manager1@gmail.com', '9178543213', '$2y$10$4iY2oexs3cuhUI6nGAOq4.NXt9xxYN2YlYynkkoTWB6yFXAM0XkBa', 1, '2026-03-17 06:56:51'),
(6, 2, 2, 'manager2', 'manager2', 'manager2@gmail.com', '9118543213', '$2y$10$6F4HDJzc6GsQJYfgB1x72ersq7MMB3sAUyG.IMKwUiyuvIXbIhnye', 1, '2026-03-17 07:52:11'),
(7, 3, 1, 'siva', 'siva', 'siva@gmail.com', '9076541211', '$2y$10$FQ1L3n1q0zZgz1JlT8AmuevCNTRHsW6/HS2elH/YtwcUEqTsgfOPe', 1, '2026-03-19 05:35:49'),
(8, 3, 2, 'manoj', 'manoj', 'manoj@gmail.com', '9071141211', '$2y$10$f00zBkcPvS/jpyVXXSPa8uA.tczW9ACyl1ekennNjRfDEPBsnB3R6', 1, '2026-03-19 16:16:41'),
(9, 4, 1, 'Tech', '', 'tech1@gmail.com', '9111543210', '$2y$10$I8awlRl1VcTED7OyoqV49O1jcdfxN.beKNr/UhkkMc1G0Ywd0jBH6', 1, '2026-04-03 09:44:12'),
(11, 4, 2, 'Tech2', NULL, 'tech2@gmail.com', '9099999999', '$2y$10$C7DYRQlnlzolOfguoQkU/eOcb43KHqX/JTxPBqd2mM4Wh7IgZ8Q4C', 1, '2026-04-03 12:18:54'),
(12, 4, 2, 'SanjuDevi', 'sanju123', 'sanju@gmail.com', '7854545454', '$2y$10$N1fujN9/8f.zPKFzAtSCquVSolTqH5xFsydDh30ZapIyEoDsyYmiK', 1, '2026-04-07 09:40:37'),
(13, 3, 2, 'Sriram Kumar', NULL, 'sriram@gmail.com', '8799008877', '$2y$10$bWPYv/8PqjeH/DhpPlzDVub8OMF7eocedJRcEjPEHc22jcB21p.oq', 1, '2026-04-27 11:18:26'),
(14, 3, 1, 'somu ram', NULL, 'somu1@gmail.com', '7867545654', '$2y$10$KR0gyZ2low/fbvxTbqVxbeWtjBrX.z2UgQjTEMjfxh1uHzqbwL5u2', 1, '2026-04-27 11:27:08');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `brands`
--
ALTER TABLE `brands`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `brand_name` (`brand_name`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `customer_requests`
--
ALTER TABLE `customer_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `request_no` (`request_no`),
  ADD KEY `fk_customer_requests_customer` (`customer_id`),
  ADD KEY `fk_customer_requests_store` (`store_id`),
  ADD KEY `fk_customer_requests_user` (`created_by`);

--
-- Indexes for table `product_models`
--
ALTER TABLE `product_models`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_product_models_brand` (`brand_id`);

--
-- Indexes for table `purchases`
--
ALTER TABLE `purchases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `purchase_no` (`purchase_no`),
  ADD KEY `fk_purchases_supplier` (`supplier_id`),
  ADD KEY `fk_purchases_store` (`store_id`),
  ADD KEY `fk_purchases_user` (`created_by`);

--
-- Indexes for table `purchase_items`
--
ALTER TABLE `purchase_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_purchase_items_purchase` (`purchase_id`),
  ADD KEY `fk_purchase_items_model` (`product_model_id`);

--
-- Indexes for table `purchase_payments`
--
ALTER TABLE `purchase_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_purchase_id` (`purchase_id`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_created_by` (`created_by`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sale_no` (`sale_no`),
  ADD UNIQUE KEY `invoice_no` (`invoice_no`),
  ADD KEY `fk_sales_customer` (`customer_id`),
  ADD KEY `fk_sales_store` (`store_id`),
  ADD KEY `fk_sales_user` (`sold_by`);

--
-- Indexes for table `sales_payments`
--
ALTER TABLE `sales_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_invoice_id` (`invoice_id`);

--
-- Indexes for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sale_items_sale` (`sale_id`),
  ADD KEY `fk_sale_items_stock` (`stock_id`),
  ADD KEY `fk_sale_items_model` (`product_model_id`);

--
-- Indexes for table `service_categories`
--
ALTER TABLE `service_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `category_name` (`category_name`);

--
-- Indexes for table `service_diagnosis`
--
ALTER TABLE `service_diagnosis`
  ADD PRIMARY KEY (`id`),
  ADD KEY `service_job_id` (`service_job_id`);

--
-- Indexes for table `service_invoices`
--
ALTER TABLE `service_invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_no` (`invoice_no`),
  ADD KEY `service_job_id` (`service_job_id`);

--
-- Indexes for table `service_jobs`
--
ALTER TABLE `service_jobs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `job_no` (`job_no`),
  ADD KEY `assigned_to` (`assigned_to`),
  ADD KEY `store_id` (`store_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_brand_id` (`brand_id`),
  ADD KEY `idx_model_id` (`model_id`),
  ADD KEY `idx_category_id` (`category_id`);

--
-- Indexes for table `service_models`
--
ALTER TABLE `service_models`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `brand_id` (`brand_id`,`model_name`);

--
-- Indexes for table `service_parts_used`
--
ALTER TABLE `service_parts_used`
  ADD PRIMARY KEY (`id`),
  ADD KEY `service_job_id` (`service_job_id`),
  ADD KEY `stock_id` (`stock_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `service_payments`
--
ALTER TABLE `service_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `invoice_id` (`invoice_id`);

--
-- Indexes for table `service_products`
--
ALTER TABLE `service_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sp_brand` (`brand_id`),
  ADD KEY `fk_sp_model` (`model_id`),
  ADD KEY `fk_sp_category` (`category_id`);

--
-- Indexes for table `service_purchases`
--
ALTER TABLE `service_purchases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `purchase_no` (`purchase_no`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `store_id` (`store_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `service_purchase_items`
--
ALTER TABLE `service_purchase_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `purchase_id` (`purchase_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `service_sales`
--
ALTER TABLE `service_sales`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sale_no` (`sale_no`),
  ADD KEY `store_id` (`store_id`),
  ADD KEY `sold_by` (`sold_by`);

--
-- Indexes for table `service_sale_items`
--
ALTER TABLE `service_sale_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sale_id` (`sale_id`),
  ADD KEY `stock_id` (`stock_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `service_stock`
--
ALTER TABLE `service_stock`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `imei_no` (`imei_no`),
  ADD UNIQUE KEY `serial_no` (`serial_no`),
  ADD UNIQUE KEY `barcode` (`barcode`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `store_id` (`store_id`);

--
-- Indexes for table `service_stock_logs`
--
ALTER TABLE `service_stock_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `stock`
--
ALTER TABLE `stock`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `imei_no` (`imei_no`),
  ADD KEY `fk_stock_model` (`product_model_id`),
  ADD KEY `fk_stock_supplier` (`supplier_id`),
  ADD KEY `fk_stock_store` (`store_id`);

--
-- Indexes for table `stock_transfers`
--
ALTER TABLE `stock_transfers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `transfer_no` (`transfer_no`),
  ADD KEY `fk_stock_transfers_stock` (`stock_id`),
  ADD KEY `fk_stock_transfers_from_store` (`from_store_id`),
  ADD KEY `fk_stock_transfers_to_store` (`to_store_id`),
  ADD KEY `fk_stock_transfers_user` (`created_by`);

--
-- Indexes for table `stores`
--
ALTER TABLE `stores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `branch_code` (`branch_code`);

--
-- Indexes for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `fk_users_role` (`role_id`),
  ADD KEY `fk_users_store` (`store_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `brands`
--
ALTER TABLE `brands`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `customer_requests`
--
ALTER TABLE `customer_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `product_models`
--
ALTER TABLE `product_models`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `purchases`
--
ALTER TABLE `purchases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `purchase_items`
--
ALTER TABLE `purchase_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `purchase_payments`
--
ALTER TABLE `purchase_payments`
  MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `sales`
--
ALTER TABLE `sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `sales_payments`
--
ALTER TABLE `sales_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `sale_items`
--
ALTER TABLE `sale_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `service_categories`
--
ALTER TABLE `service_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `service_diagnosis`
--
ALTER TABLE `service_diagnosis`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `service_invoices`
--
ALTER TABLE `service_invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `service_jobs`
--
ALTER TABLE `service_jobs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `service_models`
--
ALTER TABLE `service_models`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `service_parts_used`
--
ALTER TABLE `service_parts_used`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `service_payments`
--
ALTER TABLE `service_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `service_products`
--
ALTER TABLE `service_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `service_purchases`
--
ALTER TABLE `service_purchases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `service_purchase_items`
--
ALTER TABLE `service_purchase_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `service_sales`
--
ALTER TABLE `service_sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `service_sale_items`
--
ALTER TABLE `service_sale_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `service_stock`
--
ALTER TABLE `service_stock`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `service_stock_logs`
--
ALTER TABLE `service_stock_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `stock`
--
ALTER TABLE `stock`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `stock_transfers`
--
ALTER TABLE `stock_transfers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `stores`
--
ALTER TABLE `stores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `suppliers`
--
ALTER TABLE `suppliers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `customer_requests`
--
ALTER TABLE `customer_requests`
  ADD CONSTRAINT `fk_customer_requests_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  ADD CONSTRAINT `fk_customer_requests_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `fk_customer_requests_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `product_models`
--
ALTER TABLE `product_models`
  ADD CONSTRAINT `fk_product_models_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`);

--
-- Constraints for table `purchases`
--
ALTER TABLE `purchases`
  ADD CONSTRAINT `fk_purchases_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `fk_purchases_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  ADD CONSTRAINT `fk_purchases_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `purchase_items`
--
ALTER TABLE `purchase_items`
  ADD CONSTRAINT `fk_purchase_items_model` FOREIGN KEY (`product_model_id`) REFERENCES `product_models` (`id`),
  ADD CONSTRAINT `fk_purchase_items_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `sales`
--
ALTER TABLE `sales`
  ADD CONSTRAINT `fk_sales_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  ADD CONSTRAINT `fk_sales_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `fk_sales_user` FOREIGN KEY (`sold_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD CONSTRAINT `fk_sale_items_model` FOREIGN KEY (`product_model_id`) REFERENCES `product_models` (`id`),
  ADD CONSTRAINT `fk_sale_items_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sale_items_stock` FOREIGN KEY (`stock_id`) REFERENCES `stock` (`id`);

--
-- Constraints for table `service_diagnosis`
--
ALTER TABLE `service_diagnosis`
  ADD CONSTRAINT `service_diagnosis_ibfk_1` FOREIGN KEY (`service_job_id`) REFERENCES `service_jobs` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `service_invoices`
--
ALTER TABLE `service_invoices`
  ADD CONSTRAINT `service_invoices_ibfk_1` FOREIGN KEY (`service_job_id`) REFERENCES `service_jobs` (`id`);

--
-- Constraints for table `service_jobs`
--
ALTER TABLE `service_jobs`
  ADD CONSTRAINT `fk_jobs_assigned_to` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_jobs_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_jobs_category` FOREIGN KEY (`category_id`) REFERENCES `service_categories` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_jobs_model` FOREIGN KEY (`model_id`) REFERENCES `service_models` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `service_jobs_ibfk_2` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `service_jobs_ibfk_3` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `service_jobs_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `service_models`
--
ALTER TABLE `service_models`
  ADD CONSTRAINT `service_models_ibfk_1` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `service_parts_used`
--
ALTER TABLE `service_parts_used`
  ADD CONSTRAINT `service_parts_used_ibfk_1` FOREIGN KEY (`service_job_id`) REFERENCES `service_jobs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `service_parts_used_ibfk_2` FOREIGN KEY (`stock_id`) REFERENCES `service_stock` (`id`),
  ADD CONSTRAINT `service_parts_used_ibfk_3` FOREIGN KEY (`product_id`) REFERENCES `service_products` (`id`);

--
-- Constraints for table `service_payments`
--
ALTER TABLE `service_payments`
  ADD CONSTRAINT `service_payments_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `service_invoices` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `service_products`
--
ALTER TABLE `service_products`
  ADD CONSTRAINT `fk_sp_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sp_category` FOREIGN KEY (`category_id`) REFERENCES `service_categories` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sp_model` FOREIGN KEY (`model_id`) REFERENCES `service_models` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `service_purchases`
--
ALTER TABLE `service_purchases`
  ADD CONSTRAINT `service_purchases_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  ADD CONSTRAINT `service_purchases_ibfk_2` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `service_purchases_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `service_purchase_items`
--
ALTER TABLE `service_purchase_items`
  ADD CONSTRAINT `service_purchase_items_ibfk_1` FOREIGN KEY (`purchase_id`) REFERENCES `service_purchases` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `service_purchase_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `service_products` (`id`);

--
-- Constraints for table `service_sales`
--
ALTER TABLE `service_sales`
  ADD CONSTRAINT `service_sales_ibfk_1` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `service_sales_ibfk_2` FOREIGN KEY (`sold_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `service_sale_items`
--
ALTER TABLE `service_sale_items`
  ADD CONSTRAINT `service_sale_items_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `service_sales` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `service_sale_items_ibfk_2` FOREIGN KEY (`stock_id`) REFERENCES `service_stock` (`id`),
  ADD CONSTRAINT `service_sale_items_ibfk_3` FOREIGN KEY (`product_id`) REFERENCES `service_products` (`id`);

--
-- Constraints for table `service_stock`
--
ALTER TABLE `service_stock`
  ADD CONSTRAINT `service_stock_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `service_products` (`id`),
  ADD CONSTRAINT `service_stock_ibfk_2` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  ADD CONSTRAINT `service_stock_ibfk_3` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`);

--
-- Constraints for table `stock`
--
ALTER TABLE `stock`
  ADD CONSTRAINT `fk_stock_model` FOREIGN KEY (`product_model_id`) REFERENCES `product_models` (`id`),
  ADD CONSTRAINT `fk_stock_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `fk_stock_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`);

--
-- Constraints for table `stock_transfers`
--
ALTER TABLE `stock_transfers`
  ADD CONSTRAINT `fk_stock_transfers_from_store` FOREIGN KEY (`from_store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `fk_stock_transfers_stock` FOREIGN KEY (`stock_id`) REFERENCES `stock` (`id`),
  ADD CONSTRAINT `fk_stock_transfers_to_store` FOREIGN KEY (`to_store_id`) REFERENCES `stores` (`id`),
  ADD CONSTRAINT `fk_stock_transfers_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`),
  ADD CONSTRAINT `fk_users_store` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

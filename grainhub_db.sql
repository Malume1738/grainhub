create database grainhub_db;
use grainhub_db;

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('super_admin','admin') DEFAULT 'admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `first_name`, `last_name`, `email`, `phone`, `password`, `role`, `created_at`, `updated_at`) VALUES
(1, 'Tazan', 'Admin', 'admin@grainhub.co.tz', '+255789456123', '$2y$10$YourHashedPasswordHere', 'super_admin', '2025-12-14 23:32:12', '2025-12-14 23:32:12'),
(2, 'John', 'Manager', 'manager@grainhub.co.tz', '+255714567890', '$2y$10$YourHashedPasswordHere', 'admin', '2025-12-14 23:32:12', '2025-12-14 23:32:12'),
(3, 'admin', 'admin', 'admin@123', '+25577777777', '$2y$10$7Ge1F8icjU6GT7WR99hTguCcs0YRZbOvy75aLCiuWhFM1hPB0FQCO', 'admin', '2025-12-15 10:01:13', '2025-12-15 10:01:13');

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `address` text NOT NULL,
  `city` varchar(50) DEFAULT NULL,
  `region` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`id`, `name`, `email`, `phone`, `address`, `city`, `region`, `created_at`) VALUES
(6, 'TADEO JUMANNE', '', '0789645642', 'sabasaba, ubungo, Dar es Salaam, Tanzania', 'ubungo', 'Dar es Salaam', '2025-12-18 13:36:12'),
(7, 'TADEO JUMANNE', '', '0789645642', 'magomeni, ubungo, Dar es Salaam, Tanzania', 'ubungo', 'Dar es Salaam', '2025-12-18 13:37:24'),
(8, 'TADEO JUMANNE', '', '0789645642', 'mabibo, ubungo, Dar es Salaam, Tanzania', 'ubungo', 'Dar es Salaam', '2025-12-18 13:38:39');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `order_number` varchar(50) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `delivery_fee` decimal(10,2) DEFAULT 0.00,
  `tracking_number` varchar(100) DEFAULT NULL,
  `delivery_date` date DEFAULT NULL,
  `estimated_delivery` date DEFAULT NULL,
  `status` enum('pending','processing','delivered','cancelled') DEFAULT 'pending',
  `payment_method` varchar(50) DEFAULT 'bank_transfer',
  `shipping_method` varchar(50) DEFAULT NULL,
  `receipt_file` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `delivery_address` text DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `order_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `customer_id`, `order_number`, `total_amount`, `subtotal`, `delivery_fee`, `tracking_number`, `delivery_date`, `estimated_delivery`, `status`, `payment_method`, `shipping_method`, `receipt_file`, `notes`, `delivery_address`, `admin_notes`, `order_date`, `updated_at`) VALUES
(6, 6, 'GH202512182128', '6500.00', '1500.00', '5000.00', NULL, NULL, NULL, 'delivered', 'bank_transfer', NULL, '6944034cbcaea_1766064972.png', '', NULL, NULL, '2025-12-18 13:36:12', '2025-12-18 13:36:23'),
(7, 7, 'GH202512187658', '17000.00', '12000.00', '5000.00', NULL, NULL, NULL, 'processing', 'bank_transfer', NULL, '6944039481b84_1766065044.png', '', NULL, NULL, '2025-12-18 13:37:24', '2025-12-18 13:37:30'),
(8, 8, 'GH202512189108', '280000.00', '280000.00', '0.00', NULL, NULL, NULL, 'cancelled', 'bank_transfer', NULL, '694403dfaa4d0_1766065119.png', '', NULL, NULL, '2025-12-18 13:38:39', '2025-12-18 13:38:45');

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `quantity` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `quantity`, `price`) VALUES
(6, 6, 22, 1, '1500.00'),
(7, 7, 17, 10, '1200.00'),
(8, 8, 13, 100, '2800.00');

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `category` varchar(50) DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `stock` int(11) DEFAULT 0,
  `image` varchar(255) DEFAULT NULL,
  `origin` varchar(100) DEFAULT NULL,
  `featured` tinyint(1) DEFAULT 0,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `name`, `description`, `category`, `price`, `stock`, `image`, `origin`, `featured`, `status`, `created_at`, `updated_at`) VALUES
(13, 'ANIMAL FEED', 'Chiken food', 'Animal Feed', '2800.00', 22900, '6943fe61c2118_1766063713.jpg', 'dar es salaam', 0, 'active', '2025-12-18 13:15:13', '2025-12-18 13:38:39'),
(14, 'BEANS', 'Super beans from Mbeya', 'Legumes', '3500.00', 30000, '6943ff7d86e83_1766063997.jpg', 'dar es salaam', 1, 'active', '2025-12-18 13:19:57', '2025-12-18 13:24:22'),
(15, 'PREMIUM RICE', 'super rice from morogoro', 'Cereals', '2500.00', 7500, '69440009a5a4e_1766064137.jpg', 'dar es salaam', 1, 'active', '2025-12-18 13:22:17', '2025-12-18 13:24:07'),
(16, 'WHEAT', 'Wheat from ukrain', 'Cereals', '1800.00', 5400, '694400be15935_1766064318.jpg', 'dar es salaam', 1, 'active', '2025-12-18 13:25:18', '2025-12-18 13:25:18'),
(17, 'MAIZE', 'Super maize', 'Cereals', '1200.00', 39990, '694400f525d87_1766064373.jpg', 'dar es salaam', 1, 'active', '2025-12-18 13:26:13', '2025-12-18 13:37:24'),
(18, 'COFFEE', 'Goods coffe for best sleepers', 'Seeds', '3700.00', 23500, '694401395288d_1766064441.jpg', 'dar es salaam', 1, 'active', '2025-12-18 13:27:21', '2025-12-18 13:27:21'),
(19, 'SUNFLOWER  OIL', 'Oil from singida', 'Seeds', '4500.00', 2000, '6944017058728_1766064496.jpg', 'dar es salaam', 0, 'active', '2025-12-18 13:28:16', '2025-12-18 13:28:16'),
(20, 'RICE', 'Super bilian from zanzibar', 'Cereals', '3500.00', 3500, '694401b4c1901_1766064564.jpg', 'dar es salaam', 1, 'active', '2025-12-18 13:29:24', '2025-12-18 13:29:24'),
(21, 'SOYA', 'good food', 'Legumes', '3000.00', 50000, '694401df751c5_1766064607.jpg', 'dar es salaam', 1, 'active', '2025-12-18 13:30:07', '2025-12-18 13:30:07'),
(22, 'SUPER SEMBE', 'Sembe gunia 30000', 'Flour', '1500.00', 5699, '694402a23cc34_1766064802.jpg', 'dar es salaam', 1, 'active', '2025-12-18 13:33:22', '2025-12-18 13:36:12'),
(23, 'KUNDE', 'Kunde best food for add calcium in bones', 'Legumes', '2400.00', 4000, '694402f0ba764_1766064880.jpg', 'dar es salaam', 0, 'active', '2025-12-18 13:34:40', '2025-12-18 13:34:40');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_customer_phone` (`phone`),
  ADD KEY `idx_customer_email` (`email`),
  ADD KEY `idx_customers_region` (`region`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_number` (`order_number`),
  ADD KEY `idx_order_number` (`order_number`),
  ADD KEY `idx_order_status` (`status`),
  ADD KEY `idx_order_date` (`order_date`),
  ADD KEY `idx_orders_customer` (`customer_id`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `idx_order_items_order` (`order_id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_products_category` (`category`),
  ADD KEY `idx_products_featured` (`featured`),
  ADD KEY `idx_products_stock` (`stock`),
  ADD KEY `idx_products_price` (`price`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL;
COMMIT;


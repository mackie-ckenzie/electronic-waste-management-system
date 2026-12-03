-- Create the database if it doesn't exist
CREATE DATABASE IF NOT EXISTS `ewms_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ewms_db`;

-- Drop existing tables to start fresh
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `inventory_log`;
DROP TABLE IF EXISTS `station_inventory`;
DROP TABLE IF EXISTS `contact_messages`;
DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `referrals`;
DROP TABLE IF EXISTS `station_reviews`;
DROP TABLE IF EXISTS `agent_ratings`;
DROP TABLE IF EXISTS `system_ratings`;
DROP TABLE IF EXISTS `points_history`;
DROP TABLE IF EXISTS `user_points`;
DROP TABLE IF EXISTS `system_logs`;
DROP TABLE IF EXISTS `processing_outcomes`;
DROP TABLE IF EXISTS `assignments`;
DROP TABLE IF EXISTS `e_waste_reports`;
DROP TABLE IF EXISTS `station_services`;
DROP TABLE IF EXISTS `recycling_stations`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. users
CREATE TABLE `users` (
    `user_id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20),
    `address` TEXT,
    `user_type` ENUM('admin', 'household', 'agent', 'staff', 'recycler', 'user') NOT NULL,
    `approval_status` ENUM('pending', 'approved', 'rejected') DEFAULT 'approved',
    `station_id` INT NULL,
    `position` VARCHAR(50) NULL,
    `employee_id` VARCHAR(50) NULL,
    `hire_date` DATE NULL,
    `is_active` BOOLEAN DEFAULT TRUE,
    `last_login` TIMESTAMP NULL,
    `avg_rating` DECIMAL(3,2) DEFAULT 0.00,
    `total_ratings` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- 2. categories
CREATE TABLE `categories` (
    `category_id` INT AUTO_INCREMENT PRIMARY KEY,
    `category_name` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `hazard_level` ENUM('Low', 'Medium', 'High', 'Critical') NOT NULL DEFAULT 'Low',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. recycling_stations
CREATE TABLE `recycling_stations` (
    `station_id` INT AUTO_INCREMENT PRIMARY KEY,
    `station_name` VARCHAR(100) NOT NULL,
    `station_code` VARCHAR(20) NOT NULL UNIQUE,
    `description` TEXT,
    `address` TEXT NOT NULL,
    `phone` VARCHAR(20),
    `email` VARCHAR(100),
    `website` VARCHAR(255),
    `operating_hours` VARCHAR(100),
    `manager_name` VARCHAR(100),
    `manager_phone` VARCHAR(20),
    `manager_email` VARCHAR(100),
    `capacity` INT NULL,
    `latitude` DECIMAL(10,8) NULL,
    `longitude` DECIMAL(11,8) NULL,
    `status` ENUM('active', 'inactive', 'maintenance') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 4. station_services
CREATE TABLE `station_services` (
    `service_id` INT AUTO_INCREMENT PRIMARY KEY,
    `station_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `accepts` TEXT,
    `price_per_kg` DECIMAL(10,2) DEFAULT 0.00,
    `special_instructions` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`station_id`) REFERENCES `recycling_stations`(`station_id`) ON DELETE CASCADE,
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`category_id`) ON DELETE CASCADE
);

-- 5. e_waste_reports
CREATE TABLE `e_waste_reports` (
    `report_id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `station_id` INT NULL,
    `category_id` INT NOT NULL,
    `quantity` DECIMAL(10,2) NOT NULL,
    `quantity_unit` ENUM('kg', 'pcs', 'tons') DEFAULT 'kg',
    `description` TEXT,
    `pickup_address` TEXT NULL,
    `preferred_date` DATE NULL,
    `preferred_time` VARCHAR(50) NULL,
    `status` ENUM('pending', 'assigned', 'collected', 'processed', 'completed', 'cancelled') DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`),
    FOREIGN KEY (`station_id`) REFERENCES `recycling_stations`(`station_id`),
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`category_id`)
);

-- 6. assignments
CREATE TABLE `assignments` (
    `assignment_id` INT AUTO_INCREMENT PRIMARY KEY,
    `report_id` INT NOT NULL,
    `station_id` INT NULL,
    `agent_id` INT NOT NULL,
    `assigned_by` INT NOT NULL,
    `status` ENUM('pending', 'in_progress', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
    `assigned_date` DATE NULL,
    `scheduled_date` DATE NULL,
    `scheduled_time` VARCHAR(50) NULL,
    `completed_date` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`report_id`) REFERENCES `e_waste_reports`(`report_id`) ON DELETE CASCADE,
    FOREIGN KEY (`station_id`) REFERENCES `recycling_stations`(`station_id`),
    FOREIGN KEY (`agent_id`) REFERENCES `users`(`user_id`),
    FOREIGN KEY (`assigned_by`) REFERENCES `users`(`user_id`)
);

-- 7. processing_outcomes
CREATE TABLE `processing_outcomes` (
    `outcome_id` INT AUTO_INCREMENT PRIMARY KEY,
    `assignment_id` INT NULL,
    `recycler_id` INT NOT NULL,
    `processing_method` VARCHAR(100),
    `weight_processed` DECIMAL(10,2),
    `recyclable_material` DECIMAL(10,2),
    `hazardous_material` DECIMAL(10,2),
    `certificate_number` VARCHAR(100),
    `notes` TEXT,
    `processed_date` DATE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`assignment_id`) REFERENCES `assignments`(`assignment_id`),
    FOREIGN KEY (`recycler_id`) REFERENCES `users`(`user_id`)
);

-- 8. system_logs
CREATE TABLE `system_logs` (
    `log_id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `action` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `ip_address` VARCHAR(45),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
);

-- 9. user_points
CREATE TABLE `user_points` (
    `user_id` INT PRIMARY KEY,
    `total_points` INT DEFAULT 0,
    `lifetime_points` INT DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
);

-- 10. points_history
CREATE TABLE `points_history` (
    `history_id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `points` INT NOT NULL,
    `action` VARCHAR(100),
    `description` TEXT,
    `reference_id` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
);

-- 11. system_ratings
CREATE TABLE `system_ratings` (
    `system_rating_id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `rating` INT NOT NULL CHECK(rating BETWEEN 1 AND 5),
    `feedback` TEXT,
    `feature_suggestions` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
);

-- 12. agent_ratings
CREATE TABLE `agent_ratings` (
    `rating_id` INT AUTO_INCREMENT PRIMARY KEY,
    `agent_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `assignment_id` INT NOT NULL,
    `rating` INT NOT NULL CHECK(rating BETWEEN 1 AND 5),
    `review` TEXT,
    `punctuality` INT DEFAULT 0,
    `professionalism` INT DEFAULT 0,
    `communication` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`agent_id`) REFERENCES `users`(`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`),
    FOREIGN KEY (`assignment_id`) REFERENCES `assignments`(`assignment_id`)
);

-- 13. station_reviews
CREATE TABLE `station_reviews` (
    `review_id` INT AUTO_INCREMENT PRIMARY KEY,
    `station_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `rating` INT NOT NULL CHECK(rating BETWEEN 1 AND 5),
    `review` TEXT,
    `visited_date` DATE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`station_id`) REFERENCES `recycling_stations`(`station_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`)
);

-- 14. referrals
CREATE TABLE `referrals` (
    `referral_id` INT AUTO_INCREMENT PRIMARY KEY,
    `referrer_user_id` INT NOT NULL,
    `referred_email` VARCHAR(100) NOT NULL,
    `referred_name` VARCHAR(100),
    `referral_code` VARCHAR(50),
    `status` ENUM('pending', 'completed') DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`referrer_user_id`) REFERENCES `users`(`user_id`)
);

-- 15. password_resets
CREATE TABLE `password_resets` (
    `reset_id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `token` VARCHAR(255) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE
);

-- 16. contact_messages
CREATE TABLE `contact_messages` (
    `message_id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20),
    `subject` VARCHAR(255),
    `message` TEXT NOT NULL,
    `status` ENUM('unread', 'read', 'replied', 'closed') DEFAULT 'unread',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 17. station_inventory
CREATE TABLE `station_inventory` (
    `inventory_id` INT AUTO_INCREMENT PRIMARY KEY,
    `station_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `quantity` DECIMAL(10,2) DEFAULT 0.00,
    `unit` ENUM('kg', 'pcs', 'tons') DEFAULT 'kg',
    `notes` TEXT,
    `updated_by` INT,
    `last_updated` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`station_id`) REFERENCES `recycling_stations`(`station_id`),
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`category_id`),
    FOREIGN KEY (`updated_by`) REFERENCES `users`(`user_id`)
);

-- 18. inventory_log
CREATE TABLE `inventory_log` (
    `log_id` INT AUTO_INCREMENT PRIMARY KEY,
    `station_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `quantity` DECIMAL(10,2) NOT NULL,
    `unit` ENUM('kg', 'pcs', 'tons') DEFAULT 'kg',
    `action` VARCHAR(50),
    `reason` TEXT,
    `performed_by` INT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`station_id`) REFERENCES `recycling_stations`(`station_id`),
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`category_id`),
    FOREIGN KEY (`performed_by`) REFERENCES `users`(`user_id`)
);

-- Add missing foreign keys since table order caused dependencies later
ALTER TABLE `users` ADD CONSTRAINT `fk_station` FOREIGN KEY (`station_id`) REFERENCES `recycling_stations`(`station_id`) ON DELETE SET NULL;

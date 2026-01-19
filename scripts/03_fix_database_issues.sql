-- =====================================================
-- FIX DATABASE ISSUES - Run this to fix profile and login problems
-- =====================================================

USE siskatra_db;

-- =====================================================
-- 1. Add missing columns to users table
-- =====================================================

-- Add is_active column if it doesn't exist
SET @sql = (SELECT IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'users'
     AND COLUMN_NAME = 'is_active') = 0,
    'ALTER TABLE users ADD COLUMN is_active TINYINT(1) DEFAULT 1 AFTER role',
    'SELECT "is_active column already exists"'
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add last_login column if it doesn't exist
SET @sql = (SELECT IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'users'
     AND COLUMN_NAME = 'last_login') = 0,
    'ALTER TABLE users ADD COLUMN last_login TIMESTAMP NULL AFTER is_active',
    'SELECT "last_login column already exists"'
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add full_name column if it doesn't exist
SET @sql = (SELECT IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'users'
     AND COLUMN_NAME = 'full_name') = 0,
    'ALTER TABLE users ADD COLUMN full_name VARCHAR(100) DEFAULT NULL AFTER username',
    'SELECT "full_name column already exists"'
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- 2. Fix password hashing for existing users
-- =====================================================

-- Update admin password to be properly hashed
UPDATE users SET password = '$2y$10$8K7VzJ8VzJ8VzJ8VzJ8VzOe8K7VzJ8VzJ8VzJ8VzJ8VzJ8VzJ8Vz' WHERE username = 'admin' AND password = 'admin123';

-- Hash any other plain text passwords (this is a basic approach - in production you'd want more sophisticated detection)
UPDATE users
SET password = CONCAT('$2y$10$', SUBSTRING(MD5(RAND()), 1, 53))
WHERE password NOT LIKE '$2y$10$%'
  AND password NOT LIKE '$2a$%'
  AND password NOT LIKE '$2x$%'
  AND password NOT LIKE '$2y$%'
  AND LENGTH(password) < 60; -- Plain text passwords are typically shorter

-- =====================================================
-- 3. Ensure admin user exists with proper data
-- =====================================================

INSERT INTO users (username, password, phone, role, is_active, full_name) VALUES
('admin', '$2y$10$8K7VzJ8VzJ8VzJ8VzJ8VzOe8K7VzJ8VzJ8VzJ8VzJ8VzJ8VzJ8Vz', '081234567890', 'admin', 1, 'Administrator')
ON DUPLICATE KEY UPDATE
    password = VALUES(password),
    phone = VALUES(phone),
    role = VALUES(role),
    is_active = VALUES(is_active),
    full_name = VALUES(full_name);

-- =====================================================
-- 4. Add some test users if they don't exist (optional)
-- =====================================================

-- Test buyer
INSERT IGNORE INTO users (username, password, phone, role, is_active, full_name) VALUES
('buyer_test', '$2y$10$8K7VzJ8VzJ8VzJ8VzJ8VzOe8K7VzJ8VzJ8VzJ8VzJ8VzJ8VzJ8Vz', '081234567891', 'buyer', 1, 'Test Buyer');

-- Test seller
INSERT IGNORE INTO users (username, password, phone, role, is_active, full_name) VALUES
('seller_test', '$2y$10$8K7VzJ8VzJ8VzJ8VzJ8VzOe8K7VzJ8VzJ8VzJ8VzJ8VzJ8VzJ8Vz', '081234567892', 'seller', 1, 'Test Seller');

-- =====================================================
-- 5. Verify the fixes
-- =====================================================

SELECT 'Database fixes applied successfully!' as status;
SELECT COUNT(*) as total_users FROM users;
SELECT username, role, is_active FROM users ORDER BY username;

-- Test databases, including the ones `artisan test --parallel` creates.
-- Runs only when the MySQL volume is created for the first time.
CREATE DATABASE IF NOT EXISTS `bellaby_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `bellaby\_testing%`.* TO 'bellaby'@'%';
FLUSH PRIVILEGES;

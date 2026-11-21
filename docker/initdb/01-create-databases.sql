-- Dijalankan sekali saat MariaDB pertama kali inisialisasi.
-- skynet-billing = SATU perusahaan, SATU database.
CREATE DATABASE IF NOT EXISTS `skynet_billing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `skynet_billing`.* TO 'skynet'@'%';
FLUSH PRIVILEGES;

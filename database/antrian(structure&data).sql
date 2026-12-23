/*
 Navicat Premium Dump SQL

 Source Server         : Localhost
 Source Server Type    : MySQL
 Source Server Version : 100418 (10.4.18-MariaDB)
 Source Host           : localhost:3306
 Source Schema         : antrian

 Target Server Type    : MySQL
 Target Server Version : 100418 (10.4.18-MariaDB)
 File Encoding         : 65001

 Date: 11/12/2026 15:33:10
*/

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for categories
-- ----------------------------
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
  `is_active` tinyint(1) NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 4 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Records of categories
-- ----------------------------
INSERT INTO `categories` VALUES (1, 'A', 'Case Counter', 'Layanan transaksi pengiriman JNE', 1, '2026-11-06 15:56:01', '2026-12-08 16:47:57');
INSERT INTO `categories` VALUES (2, 'B', 'Take Self', 'Pengambilan paket secara mandiri sesuai resi', 0, '2026-12-08 14:19:23', '2026-12-08 17:20:01');
INSERT INTO `categories` VALUES (3, 'C', 'Walk In Customer', 'Layanan khusus pelanggan yang datang langsung', 0, '2026-12-08 15:16:46', '2026-12-08 17:20:04');

-- ----------------------------
-- Table structure for counters
-- ----------------------------
DROP TABLE IF EXISTS `counters`;
CREATE TABLE `counters`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `category_id` int NULL DEFAULT NULL,
  `user_id` int NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  `locked_by_token` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `locked_at` datetime NULL DEFAULT NULL,
  `last_heartbeat` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `fk_counter_user`(`user_id` ASC) USING BTREE,
  INDEX `fk_counter_category`(`category_id` ASC) USING BTREE,
  CONSTRAINT `fk_counter_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_counter_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB AUTO_INCREMENT = 9 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Records of counters
-- ----------------------------
INSERT INTO `counters` VALUES (1, 'Loket 1', 1, 1, '2026-12-07 22:22:57', '74fb56b9-ba67-46f2-bb55-bb227303f84d', '2026-12-10 22:53:25', '2026-12-10 22:57:44');
INSERT INTO `counters` VALUES (2, 'Loket 2', 1, NULL, '2026-12-07 22:23:07', NULL, NULL, NULL);
INSERT INTO `counters` VALUES (3, 'Loket 3', 1, NULL, '2026-11-04 12:39:55', NULL, NULL, NULL);
INSERT INTO `counters` VALUES (4, 'Loket 4', 1, NULL, '2026-11-04 12:39:55', NULL, NULL, NULL);
INSERT INTO `counters` VALUES (5, 'Loket 5', 1, NULL, '2026-12-07 22:12:31', NULL, NULL, NULL);
INSERT INTO `counters` VALUES (6, 'Loket 6', 1, NULL, '2026-12-07 22:12:42', NULL, NULL, NULL);

-- ----------------------------
-- Table structure for promo_videos
-- ----------------------------
DROP TABLE IF EXISTS `promo_videos`;
CREATE TABLE `promo_videos`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `video_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `is_active` tinyint(1) NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 9 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Records of promo_videos
-- ----------------------------
INSERT INTO `promo_videos` VALUES (1, 'CORE VALUE JNE', '/videos/CORE VALUE JNE.mp4', 1, '2026-11-06 13:54:09', '2026-11-07 13:25:31');
INSERT INTO `promo_videos` VALUES (2, 'Hari Bahagia Bersama', '/videos/Hari Bahagia Bersama.mp4', 1, '2026-11-07 13:26:10', '2026-11-19 15:57:14');
INSERT INTO `promo_videos` VALUES (3, 'Hari Batik Nasional', '/videos/Hari Batik Nasional.mp4', 1, '2026-11-07 13:26:41', '2026-11-07 13:26:41');
INSERT INTO `promo_videos` VALUES (4, 'Hari Pelanggan Nasional', '/videos/Hari Pelanggan Nasional.mp4', 1, '2026-11-07 13:27:12', '2026-11-07 13:27:12');
INSERT INTO `promo_videos` VALUES (5, 'JNE - Selamat Hari Pelanggan', '/videos/JNE - Selamat Hari Pelanggan 2024.mp4', 1, '2026-11-07 13:27:41', '2026-11-07 13:27:41');
INSERT INTO `promo_videos` VALUES (6, 'Selamat Hari Bahagia Bersama', '/videos/Selamat Hari Bahagia Bersama.mp4', 1, '2026-11-07 13:28:06', '2026-11-07 13:28:06');
INSERT INTO `promo_videos` VALUES (7, 'Selamat Hari Pelanggan Nasional 2025', '/videos/Selamat Hari Pelanggan Nasional 2025.mp4', 1, '2026-11-07 13:28:28', '2026-11-07 13:28:28');
INSERT INTO `promo_videos` VALUES (8, 'Selamat Hari Pendidikan Nasional', '/videos/Selamat Hari Pendidikan Nasional.mp4', 1, '2026-11-07 13:28:56', '2026-11-07 13:28:56');

-- ----------------------------
-- Table structure for promotions
-- ----------------------------
DROP TABLE IF EXISTS `promotions`;
CREATE TABLE `promotions`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT 'Judul utama informasi promosi',
  `subtitle` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'Subjudul atau tagline singkat',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL COMMENT 'Detail syarat, ketentuan, atau isi promosi',
  `image_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'Path/URL poster atau banner promosi',
  `badge_text` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'Label highlight (misal: PROMO, DISKON 20%, BARU)',
  `display_order` int NOT NULL DEFAULT 0 COMMENT 'Urutan tampil slide/card promosi',
  `start_date` datetime NULL DEFAULT NULL COMMENT 'Tanggal & jam mulai tayang (NULL = langsung tayang)',
  `end_date` datetime NULL DEFAULT NULL COMMENT 'Tanggal & jam berakhir tayang (NULL = tanpa batas waktu)',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_promo_active_dates`(`is_active` ASC, `start_date` ASC, `end_date` ASC) USING BTREE,
  INDEX `idx_promo_order`(`display_order` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Records of promotions
-- ----------------------------

-- ----------------------------
-- Table structure for queue_logs
-- ----------------------------
DROP TABLE IF EXISTS `queue_logs`;
CREATE TABLE `queue_logs`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `queue_id` int NOT NULL,
  `counter_id` int NULL DEFAULT NULL,
  `user_id` int NULL DEFAULT NULL COMMENT 'Petugas casecounter yang memproses saat log ini dibuat',
  `status` enum('calling','serving','completed','skipped') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `started_at` datetime NOT NULL COMMENT 'Waktu mulai status (misal: mulai calling atau mulai serving)',
  `ended_at` datetime NULL DEFAULT NULL COMMENT 'Waktu selesai status (diisi saat pindah ke status berikutnya atau selesai)',
  `notes` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_qlog_queue`(`queue_id` ASC) USING BTREE,
  INDEX `idx_qlog_counter`(`counter_id` ASC) USING BTREE,
  INDEX `idx_qlog_user`(`user_id` ASC) USING BTREE,
  INDEX `idx_qlog_started`(`started_at` ASC) USING BTREE,
  CONSTRAINT `fk_qlog_counter` FOREIGN KEY (`counter_id`) REFERENCES `counters` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_qlog_queue` FOREIGN KEY (`queue_id`) REFERENCES `queues` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_qlog_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB AUTO_INCREMENT = 30 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Records of queue_logs
-- ----------------------------
INSERT INTO `queue_logs` VALUES (1, 30, NULL, 1, 'calling', '2026-11-19 14:54:08', '2026-11-19 15:05:25', 'Recall / Panggil ulang', '2026-11-19 14:54:08');
INSERT INTO `queue_logs` VALUES (2, 30, NULL, 1, 'calling', '2026-11-19 15:05:25', NULL, 'Recall / Panggil ulang', '2026-11-19 15:05:25');
INSERT INTO `queue_logs` VALUES (3, 44, NULL, 1, 'calling', '2026-12-08 14:36:31', '2026-12-08 14:49:58', 'Panggilan pertama', '2026-12-08 14:36:31');
INSERT INTO `queue_logs` VALUES (4, 45, 1, 1, 'calling', '2026-12-08 14:39:39', '2026-12-08 14:40:08', 'Panggilan pertama', '2026-12-08 14:39:39');
INSERT INTO `queue_logs` VALUES (5, 45, 1, 1, 'completed', '2026-12-08 14:40:08', '2026-12-08 14:40:08', 'Auto-completed saat memanggil antrian berikutnya', '2026-12-08 14:40:08');
INSERT INTO `queue_logs` VALUES (6, 46, 1, 1, 'calling', '2026-12-08 14:40:08', '2026-12-08 14:40:36', 'Panggilan pertama', '2026-12-08 14:40:08');
INSERT INTO `queue_logs` VALUES (7, 46, 1, 1, 'completed', '2026-12-08 14:40:36', '2026-12-08 14:40:36', 'Auto-completed saat memanggil antrian berikutnya', '2026-12-08 14:40:36');
INSERT INTO `queue_logs` VALUES (8, 47, 1, 1, 'calling', '2026-12-08 14:40:36', '2026-12-08 14:46:12', 'Panggilan pertama', '2026-12-08 14:40:36');
INSERT INTO `queue_logs` VALUES (9, 47, 1, 1, 'completed', '2026-12-08 14:46:12', '2026-12-08 14:46:12', 'Auto-completed saat memanggil antrian berikutnya', '2026-12-08 14:46:12');
INSERT INTO `queue_logs` VALUES (10, 50, 1, 1, 'calling', '2026-12-08 14:48:34', '2026-12-08 15:33:58', 'Panggilan pertama', '2026-12-08 14:48:34');
INSERT INTO `queue_logs` VALUES (11, 51, 2, 1, 'calling', '2026-12-08 14:49:01', '2026-12-08 14:49:29', 'Panggilan pertama', '2026-12-08 14:49:01');
INSERT INTO `queue_logs` VALUES (12, 51, 2, 1, 'completed', '2026-12-08 14:49:29', '2026-12-08 14:49:29', 'Auto-completed saat memanggil antrian berikutnya', '2026-12-08 14:49:29');
INSERT INTO `queue_logs` VALUES (13, 44, NULL, 1, 'completed', '2026-12-08 14:49:58', '2026-12-08 14:49:58', 'Auto-completed saat memanggil antrian berikutnya', '2026-12-08 14:49:58');
INSERT INTO `queue_logs` VALUES (14, 48, NULL, 1, 'calling', '2026-12-08 14:49:58', '2026-12-08 14:50:25', 'Panggilan pertama', '2026-12-08 14:49:58');
INSERT INTO `queue_logs` VALUES (15, 48, NULL, 1, 'completed', '2026-12-08 14:50:25', '2026-12-08 14:50:25', 'Auto-completed saat memanggil antrian berikutnya', '2026-12-08 14:50:25');
INSERT INTO `queue_logs` VALUES (16, 49, NULL, 1, 'calling', '2026-12-08 14:50:25', '2026-12-08 14:51:52', 'Panggilan pertama', '2026-12-08 14:50:25');
INSERT INTO `queue_logs` VALUES (17, 49, NULL, 1, 'calling', '2026-12-08 14:51:52', '2026-12-08 14:52:33', 'Recall / Panggil ulang', '2026-12-08 14:51:52');
INSERT INTO `queue_logs` VALUES (18, 49, NULL, 1, 'calling', '2026-12-08 14:52:33', '2026-12-08 14:52:46', 'Recall / Panggil ulang', '2026-12-08 14:52:33');
INSERT INTO `queue_logs` VALUES (19, 49, NULL, 1, 'calling', '2026-12-08 14:52:46', '2026-12-08 15:39:11', 'Recall / Panggil ulang', '2026-12-08 14:52:46');
INSERT INTO `queue_logs` VALUES (20, 50, 1, 1, 'calling', '2026-12-08 15:33:58', '2026-12-08 15:41:51', 'Recall / Panggil ulang', '2026-12-08 15:33:58');
INSERT INTO `queue_logs` VALUES (21, 52, NULL, 1, 'calling', '2026-12-08 15:38:23', '2026-12-08 15:38:38', 'Panggilan pertama', '2026-12-08 15:38:23');
INSERT INTO `queue_logs` VALUES (22, 52, NULL, 1, 'calling', '2026-12-08 15:38:38', '2026-12-08 15:38:56', 'Recall / Panggil ulang', '2026-12-08 15:38:38');
INSERT INTO `queue_logs` VALUES (23, 52, NULL, 1, 'calling', '2026-12-08 15:38:56', NULL, 'Recall / Panggil ulang', '2026-12-08 15:38:56');
INSERT INTO `queue_logs` VALUES (24, 49, NULL, 1, 'calling', '2026-12-08 15:39:11', NULL, 'Recall / Panggil ulang', '2026-12-08 15:39:11');
INSERT INTO `queue_logs` VALUES (25, 50, 1, 1, 'completed', '2026-12-08 15:41:51', '2026-12-08 15:41:51', 'Auto-completed saat memanggil antrian berikutnya', '2026-12-08 15:41:51');
INSERT INTO `queue_logs` VALUES (26, 53, 3, 1, 'calling', '2026-12-08 15:42:08', '2026-12-08 15:50:16', 'Panggilan pertama', '2026-12-08 15:42:08');
INSERT INTO `queue_logs` VALUES (27, 53, 3, 1, 'calling', '2026-12-08 15:50:16', '2026-12-08 15:50:16', 'Recall / Panggil ulang', '2026-12-08 15:50:16');
INSERT INTO `queue_logs` VALUES (28, 53, 3, 1, 'calling', '2026-12-08 15:50:16', '2026-12-08 15:50:16', 'Recall / Panggil ulang', '2026-12-08 15:50:16');
INSERT INTO `queue_logs` VALUES (29, 53, 3, 1, 'calling', '2026-12-08 15:50:16', NULL, 'Recall / Panggil ulang', '2026-12-08 15:50:16');

-- ----------------------------
-- Table structure for queues
-- ----------------------------
DROP TABLE IF EXISTS `queues`;
CREATE TABLE `queues`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `category_id` int NOT NULL,
  `queue_number` int NOT NULL,
  `full_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `status` enum('waiting','calling','serving','completed','skipped') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT 'waiting',
  `counter_id` int NULL DEFAULT NULL,
  `called_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `fk_queue_category`(`category_id` ASC) USING BTREE,
  INDEX `fk_queue_counter`(`counter_id` ASC) USING BTREE,
  CONSTRAINT `fk_queue_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_queue_counter` FOREIGN KEY (`counter_id`) REFERENCES `counters` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE = InnoDB AUTO_INCREMENT = 54 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Records of queues
-- ----------------------------
INSERT INTO `queues` VALUES (1, 1, 1, 'A-001', 'completed', NULL, '2026-11-05 13:52:34', '2026-11-05 13:53:04', '2026-11-04 12:39:55');
INSERT INTO `queues` VALUES (2, 1, 2, 'A-002', 'skipped', NULL, '2026-11-05 13:53:25', '2026-11-05 13:53:36', '2026-11-04 12:39:55');
INSERT INTO `queues` VALUES (3, 2, 1, 'B-001', 'completed', NULL, '2026-11-04 13:44:24', '2026-11-04 13:49:06', '2026-11-04 12:39:55');
INSERT INTO `queues` VALUES (4, 3, 1, 'C-001', 'completed', NULL, '2026-11-05 13:53:52', '2026-11-05 13:54:08', '2026-11-04 12:39:55');
INSERT INTO `queues` VALUES (5, 1, 3, 'A-003', 'skipped', NULL, '2026-11-05 13:54:23', '2026-11-05 13:54:31', '2026-11-04 13:35:57');
INSERT INTO `queues` VALUES (6, 1, 4, 'A-004', 'completed', NULL, '2026-11-05 13:54:39', '2026-11-05 13:54:43', '2026-11-04 13:49:10');
INSERT INTO `queues` VALUES (7, 2, 2, 'B-002', 'skipped', NULL, '2026-11-05 13:54:49', '2026-11-05 13:54:59', '2026-11-04 13:49:17');
INSERT INTO `queues` VALUES (8, 3, 2, 'C-002', 'skipped', NULL, '2026-11-05 13:55:00', '2026-11-05 13:55:07', '2026-11-04 13:49:24');
INSERT INTO `queues` VALUES (9, 2, 1, 'B-001', 'skipped', NULL, '2026-11-05 15:08:12', '2026-11-05 15:08:21', '2026-11-05 14:33:07');
INSERT INTO `queues` VALUES (10, 3, 1, 'C-001', 'completed', NULL, '2026-11-05 14:34:40', '2026-11-05 14:34:49', '2026-11-05 14:33:17');
INSERT INTO `queues` VALUES (11, 1, 1, 'A-001', 'completed', NULL, '2026-11-05 15:08:45', '2026-11-05 15:08:53', '2026-11-05 14:33:22');
INSERT INTO `queues` VALUES (12, 1, 2, 'A-002', 'completed', NULL, '2026-11-05 15:08:53', '2026-11-05 15:09:17', '2026-11-05 14:47:16');
INSERT INTO `queues` VALUES (13, 1, 3, 'A-003', 'completed', NULL, '2026-11-05 15:10:38', '2026-11-05 15:10:55', '2026-11-05 15:10:06');
INSERT INTO `queues` VALUES (14, 1, 4, 'A-004', 'completed', NULL, '2026-11-05 15:17:03', '2026-11-05 15:17:12', '2026-11-05 15:14:16');
INSERT INTO `queues` VALUES (15, 1, 5, 'A-005', 'completed', NULL, '2026-11-05 15:17:12', '2026-11-05 15:17:20', '2026-11-05 15:14:33');
INSERT INTO `queues` VALUES (16, 1, 6, 'A-006', 'completed', NULL, '2026-11-05 15:17:20', '2026-11-05 15:22:01', '2026-11-05 15:14:44');
INSERT INTO `queues` VALUES (17, 1, 7, 'A-007', 'completed', NULL, '2026-11-05 15:19:57', '2026-11-05 15:20:14', '2026-11-05 15:18:48');
INSERT INTO `queues` VALUES (18, 1, 8, 'A-008', 'completed', NULL, '2026-11-05 15:20:14', '2026-11-05 15:20:30', '2026-11-05 15:19:08');
INSERT INTO `queues` VALUES (19, 1, 9, 'A-009', 'skipped', NULL, '2026-11-05 15:31:08', '2026-11-05 15:31:26', '2026-11-05 15:30:09');
INSERT INTO `queues` VALUES (20, 1, 10, 'A-010', 'skipped', NULL, '2026-11-05 15:31:18', '2026-11-05 15:32:04', '2026-11-05 15:30:18');
INSERT INTO `queues` VALUES (21, 1, 11, 'A-011', 'skipped', NULL, '2026-11-05 15:31:34', '2026-11-05 15:31:46', '2026-11-05 15:30:33');
INSERT INTO `queues` VALUES (22, 1, 12, 'A-012', 'completed', NULL, '2026-11-06 07:47:54', '2026-11-06 07:48:12', '2026-11-05 15:38:02');
INSERT INTO `queues` VALUES (23, 1, 13, 'A-013', 'completed', NULL, '2026-11-06 07:46:42', '2026-11-06 07:47:12', '2026-11-05 15:38:08');
INSERT INTO `queues` VALUES (24, 1, 14, 'A-014', 'completed', 3, '2026-11-05 15:40:07', '2026-12-08 14:20:32', '2026-11-05 15:38:25');
INSERT INTO `queues` VALUES (25, 1, 15, 'A-015', 'completed', 4, '2026-11-05 15:40:21', '2026-12-08 14:20:32', '2026-11-05 15:38:33');
INSERT INTO `queues` VALUES (26, 1, 16, 'A-016', 'completed', NULL, '2026-11-07 11:19:53', '2026-11-07 11:20:26', '2026-11-05 15:38:54');
INSERT INTO `queues` VALUES (27, 1, 17, 'A-017', 'completed', NULL, '2026-11-06 07:48:12', '2026-11-06 07:48:19', '2026-11-05 15:39:01');
INSERT INTO `queues` VALUES (28, 1, 1, 'A-001', 'completed', NULL, '2026-11-06 07:48:19', '2026-11-06 07:48:29', '2026-11-06 07:46:59');
INSERT INTO `queues` VALUES (29, 1, 2, 'A-002', 'completed', NULL, '2026-11-07 14:52:51', '2026-12-08 14:20:32', '2026-11-06 15:39:05');
INSERT INTO `queues` VALUES (30, 1, 3, 'A-003', 'completed', NULL, '2026-11-19 15:05:25', '2026-12-08 14:20:32', '2026-11-06 16:30:14');
INSERT INTO `queues` VALUES (31, 1, 4, 'A-004', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-06 16:47:39');
INSERT INTO `queues` VALUES (32, 1, 5, 'A-005', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-06 16:48:42');
INSERT INTO `queues` VALUES (33, 1, 6, 'A-006', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-06 16:53:42');
INSERT INTO `queues` VALUES (34, 1, 7, 'A-007', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-06 16:53:50');
INSERT INTO `queues` VALUES (35, 1, 8, 'A-008', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-06 16:53:57');
INSERT INTO `queues` VALUES (36, 1, 1, 'A-001', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-07 11:22:34');
INSERT INTO `queues` VALUES (37, 1, 2, 'A-002', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-07 11:58:25');
INSERT INTO `queues` VALUES (38, 1, 3, 'A-003', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-07 12:02:58');
INSERT INTO `queues` VALUES (39, 1, 4, 'A-004', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-07 14:29:24');
INSERT INTO `queues` VALUES (40, 1, 1, 'A-001', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-09 16:20:11');
INSERT INTO `queues` VALUES (41, 1, 2, 'A-002', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-09 21:56:30');
INSERT INTO `queues` VALUES (42, 1, 3, 'A-003', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-09 21:58:07');
INSERT INTO `queues` VALUES (43, 1, 4, 'A-004', 'completed', NULL, NULL, '2026-12-08 14:20:32', '2026-11-09 22:00:47');
INSERT INTO `queues` VALUES (44, 2, 1, 'B-001', 'completed', NULL, '2026-12-08 14:36:31', '2026-12-08 14:49:58', '2026-12-08 14:36:03');
INSERT INTO `queues` VALUES (45, 1, 1, 'A-001', 'completed', 1, '2026-12-08 14:39:39', '2026-12-08 14:40:08', '2026-12-08 14:36:59');
INSERT INTO `queues` VALUES (46, 1, 2, 'A-002', 'completed', 1, '2026-12-08 14:40:08', '2026-12-08 14:40:36', '2026-12-08 14:37:28');
INSERT INTO `queues` VALUES (47, 2, 2, 'B-002', 'completed', 1, '2026-12-08 14:40:36', '2026-12-08 14:46:12', '2026-12-08 14:38:14');
INSERT INTO `queues` VALUES (48, 2, 3, 'B-003', 'completed', NULL, '2026-12-08 14:49:58', '2026-12-08 14:50:25', '2026-12-08 14:46:40');
INSERT INTO `queues` VALUES (49, 2, 4, 'B-004', 'completed', NULL, '2026-12-08 15:39:11', '2026-12-11 15:25:05', '2026-12-08 14:47:09');
INSERT INTO `queues` VALUES (50, 1, 3, 'A-003', 'completed', 1, '2026-12-08 15:33:58', '2026-12-08 15:41:51', '2026-12-08 14:47:37');
INSERT INTO `queues` VALUES (51, 1, 4, 'A-004', 'completed', 2, '2026-12-08 14:49:01', '2026-12-08 14:49:29', '2026-12-08 14:48:05');
INSERT INTO `queues` VALUES (52, 3, 1, 'C-001', 'completed', NULL, '2026-12-08 15:38:56', '2026-12-11 15:25:05', '2026-12-08 15:36:26');
INSERT INTO `queues` VALUES (53, 1, 5, 'A-005', 'completed', 3, '2026-12-08 15:50:16', '2026-12-11 15:25:05', '2026-12-08 15:42:02');

-- ----------------------------
-- Table structure for running_texts
-- ----------------------------
DROP TABLE IF EXISTS `running_texts`;
CREATE TABLE `running_texts`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `text_content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `is_active` tinyint(1) NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 2 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Records of running_texts
-- ----------------------------
INSERT INTO `running_texts` VALUES (1, 'Selamat Datang di Kantor Perwakilan JNE Ciliwung Surabaya — Jam Operasional: Senin - Sabtu (07:00 - 22:00 WIB) — Gunakan layanan YES (Yakin Esok Sampai) & Reguler untuk kemudahan pengiriman Anda.', 1, '2026-11-06 14:30:08', '2026-11-06 14:30:08');

-- ----------------------------
-- Table structure for users
-- ----------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `nik` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'Nomor Induk Karyawan / ID Petugas',
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `role` enum('admin','casecounter') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'casecounter',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uk_users_username`(`username` ASC) USING BTREE,
  UNIQUE INDEX `uk_users_nik`(`nik` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 7 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Records of users
-- ----------------------------
INSERT INTO `users` VALUES (1, '100001', 'Administrator', 'admin', '$2y$12$18LSMVzu6.mGpvq2aPw8YeFrAL.wklqEGlO5yFuMqkG3/7mk2K4Cm', 'admin', 1, '2026-11-19 14:37:41', '2026-12-07 19:40:04');
INSERT INTO `users` VALUES (2, '100101', 'Budi Santoso', 'budi.cc', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'casecounter', 1, '2026-11-19 14:37:41', '2026-11-19 14:37:41');
INSERT INTO `users` VALUES (3, '100102', 'Siti Rahmawati', 'siti.cc', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'casecounter', 1, '2026-11-19 14:37:41', '2026-11-19 14:37:41');
INSERT INTO `users` VALUES (4, '100103', 'Rizky Pratama', 'rizky.cc', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'casecounter', 1, '2026-11-19 14:37:41', '2026-11-19 14:37:41');
INSERT INTO `users` VALUES (5, '100104', 'Dewi Anggraini', 'dewi.cc', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'casecounter', 1, '2026-11-19 14:37:41', '2026-11-19 14:37:41');
INSERT INTO `users` VALUES (6, '100105', 'Andi Wijaya', 'andi.cc', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'casecounter', 1, '2026-11-19 14:37:41', '2026-11-19 16:09:04');

SET FOREIGN_KEY_CHECKS = 1;

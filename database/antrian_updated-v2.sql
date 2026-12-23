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

 Date: 19/11/2026 13:51:00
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
) ENGINE = InnoDB AUTO_INCREMENT = 2 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of categories
-- ----------------------------
INSERT INTO `categories` VALUES (1, 'A', 'Cash Counter', 'Layanan transaksi tunai, non-tunai, dan pengiriman JNE', 1, '2026-11-06 15:56:01', '2026-11-06 15:56:01');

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
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for counters
-- ----------------------------
DROP TABLE IF EXISTS `counters`;
CREATE TABLE `counters`  (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `user_id` int NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp,
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `fk_counter_user`(`user_id` ASC) USING BTREE,
  CONSTRAINT `fk_counter_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB AUTO_INCREMENT = 5 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of counters
-- ----------------------------
INSERT INTO `counters` VALUES (1, 'Loket 1', NULL, '2026-11-04 12:39:55');
INSERT INTO `counters` VALUES (2, 'Loket 2', NULL, '2026-11-04 12:39:55');
INSERT INTO `counters` VALUES (3, 'Loket 3', NULL, '2026-11-04 12:39:55');
INSERT INTO `counters` VALUES (4, 'Loket 4', NULL, '2026-11-04 12:39:55');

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
) ENGINE = InnoDB AUTO_INCREMENT = 9 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of promo_videos
-- ----------------------------
INSERT INTO `promo_videos` VALUES (1, 'CORE VALUE JNE', '/videos/CORE VALUE JNE.mp4', 1, '2026-11-06 13:54:09', '2026-11-07 13:25:31');
INSERT INTO `promo_videos` VALUES (2, 'Hari Bahagia Bersama', '/videos/Hari Bahagia Bersama.mp4', 1, '2026-11-07 13:26:10', '2026-11-07 13:26:10');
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
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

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
) ENGINE = InnoDB AUTO_INCREMENT = 44 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of queues
-- ----------------------------
INSERT INTO `queues` VALUES (1, 1, 1, 'A-001', 'completed', 1, '2026-11-05 13:52:34', '2026-11-05 13:53:04', '2026-11-04 12:39:55');
INSERT INTO `queues` VALUES (2, 1, 2, 'A-002', 'skipped', 1, '2026-11-05 13:53:25', '2026-11-05 13:53:36', '2026-11-04 12:39:55');
INSERT INTO `queues` VALUES (3, 2, 1, 'B-001', 'completed', 1, '2026-11-04 13:44:24', '2026-11-04 13:49:06', '2026-11-04 12:39:55');
INSERT INTO `queues` VALUES (4, 3, 1, 'C-001', 'completed', 1, '2026-11-05 13:53:52', '2026-11-05 13:54:08', '2026-11-04 12:39:55');
INSERT INTO `queues` VALUES (5, 1, 3, 'A-003', 'skipped', 1, '2026-11-05 13:54:23', '2026-11-05 13:54:31', '2026-11-04 13:35:57');
INSERT INTO `queues` VALUES (6, 1, 4, 'A-004', 'completed', 1, '2026-11-05 13:54:39', '2026-11-05 13:54:43', '2026-11-04 13:49:10');
INSERT INTO `queues` VALUES (7, 2, 2, 'B-002', 'skipped', 1, '2026-11-05 13:54:49', '2026-11-05 13:54:59', '2026-11-04 13:49:17');
INSERT INTO `queues` VALUES (8, 3, 2, 'C-002', 'skipped', 1, '2026-11-05 13:55:00', '2026-11-05 13:55:07', '2026-11-04 13:49:24');
INSERT INTO `queues` VALUES (9, 2, 1, 'B-001', 'skipped', 1, '2026-11-05 15:08:12', '2026-11-05 15:08:21', '2026-11-05 14:33:07');
INSERT INTO `queues` VALUES (10, 3, 1, 'C-001', 'completed', 2, '2026-11-05 14:34:40', '2026-11-05 14:34:49', '2026-11-05 14:33:17');
INSERT INTO `queues` VALUES (11, 1, 1, 'A-001', 'completed', 2, '2026-11-05 15:08:45', '2026-11-05 15:08:53', '2026-11-05 14:33:22');
INSERT INTO `queues` VALUES (12, 1, 2, 'A-002', 'completed', 2, '2026-11-05 15:08:53', '2026-11-05 15:09:17', '2026-11-05 14:47:16');
INSERT INTO `queues` VALUES (13, 1, 3, 'A-003', 'completed', 2, '2026-11-05 15:10:38', '2026-11-05 15:10:55', '2026-11-05 15:10:06');
INSERT INTO `queues` VALUES (14, 1, 4, 'A-004', 'completed', 1, '2026-11-05 15:17:03', '2026-11-05 15:17:12', '2026-11-05 15:14:16');
INSERT INTO `queues` VALUES (15, 1, 5, 'A-005', 'completed', 1, '2026-11-05 15:17:12', '2026-11-05 15:17:20', '2026-11-05 15:14:33');
INSERT INTO `queues` VALUES (16, 1, 6, 'A-006', 'completed', 1, '2026-11-05 15:17:20', '2026-11-05 15:22:01', '2026-11-05 15:14:44');
INSERT INTO `queues` VALUES (17, 1, 7, 'A-007', 'completed', 2, '2026-11-05 15:19:57', '2026-11-05 15:20:14', '2026-11-05 15:18:48');
INSERT INTO `queues` VALUES (18, 1, 8, 'A-008', 'completed', 2, '2026-11-05 15:20:14', '2026-11-05 15:20:30', '2026-11-05 15:19:08');
INSERT INTO `queues` VALUES (19, 1, 9, 'A-009', 'skipped', 1, '2026-11-05 15:31:08', '2026-11-05 15:31:26', '2026-11-05 15:30:09');
INSERT INTO `queues` VALUES (20, 1, 10, 'A-010', 'skipped', 2, '2026-11-05 15:31:18', '2026-11-05 15:32:04', '2026-11-05 15:30:18');
INSERT INTO `queues` VALUES (21, 1, 11, 'A-011', 'skipped', 1, '2026-11-05 15:31:34', '2026-11-05 15:31:46', '2026-11-05 15:30:33');
INSERT INTO `queues` VALUES (22, 1, 12, 'A-012', 'completed', 1, '2026-11-06 07:47:54', '2026-11-06 07:48:12', '2026-11-05 15:38:02');
INSERT INTO `queues` VALUES (23, 1, 13, 'A-013', 'completed', 2, '2026-11-06 07:46:42', '2026-11-06 07:47:12', '2026-11-05 15:38:08');
INSERT INTO `queues` VALUES (24, 1, 14, 'A-014', 'calling', 3, '2026-11-05 15:40:07', NULL, '2026-11-05 15:38:25');
INSERT INTO `queues` VALUES (25, 1, 15, 'A-015', 'calling', 4, '2026-11-05 15:40:21', NULL, '2026-11-05 15:38:33');
INSERT INTO `queues` VALUES (26, 1, 16, 'A-016', 'completed', 2, '2026-11-07 11:19:53', '2026-11-07 11:20:26', '2026-11-05 15:38:54');
INSERT INTO `queues` VALUES (27, 1, 17, 'A-017', 'completed', 1, '2026-11-06 07:48:12', '2026-11-06 07:48:19', '2026-11-05 15:39:01');
INSERT INTO `queues` VALUES (28, 1, 1, 'A-001', 'completed', 1, '2026-11-06 07:48:19', '2026-11-06 07:48:29', '2026-11-06 07:46:59');
INSERT INTO `queues` VALUES (29, 1, 2, 'A-002', 'calling', 2, '2026-11-07 14:52:51', NULL, '2026-11-06 15:39:05');
INSERT INTO `queues` VALUES (30, 1, 3, 'A-003', 'calling', 1, '2026-11-10 16:38:24', NULL, '2026-11-06 16:30:14');
INSERT INTO `queues` VALUES (31, 1, 4, 'A-004', 'waiting', NULL, NULL, NULL, '2026-11-06 16:47:39');
INSERT INTO `queues` VALUES (32, 1, 5, 'A-005', 'waiting', NULL, NULL, NULL, '2026-11-06 16:48:42');
INSERT INTO `queues` VALUES (33, 1, 6, 'A-006', 'waiting', NULL, NULL, NULL, '2026-11-06 16:53:42');
INSERT INTO `queues` VALUES (34, 1, 7, 'A-007', 'waiting', NULL, NULL, NULL, '2026-11-06 16:53:50');
INSERT INTO `queues` VALUES (35, 1, 8, 'A-008', 'waiting', NULL, NULL, NULL, '2026-11-06 16:53:57');
INSERT INTO `queues` VALUES (36, 1, 1, 'A-001', 'waiting', NULL, NULL, NULL, '2026-11-07 11:22:34');
INSERT INTO `queues` VALUES (37, 1, 2, 'A-002', 'waiting', NULL, NULL, NULL, '2026-11-07 11:58:25');
INSERT INTO `queues` VALUES (38, 1, 3, 'A-003', 'waiting', NULL, NULL, NULL, '2026-11-07 12:02:58');
INSERT INTO `queues` VALUES (39, 1, 4, 'A-004', 'waiting', NULL, NULL, NULL, '2026-11-07 14:29:24');
INSERT INTO `queues` VALUES (40, 1, 1, 'A-001', 'waiting', NULL, NULL, NULL, '2026-11-09 16:20:11');
INSERT INTO `queues` VALUES (41, 1, 2, 'A-002', 'waiting', NULL, NULL, NULL, '2026-11-09 21:56:30');
INSERT INTO `queues` VALUES (42, 1, 3, 'A-003', 'waiting', NULL, NULL, NULL, '2026-11-09 21:58:07');
INSERT INTO `queues` VALUES (43, 1, 4, 'A-004', 'waiting', NULL, NULL, NULL, '2026-11-09 22:00:47');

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
  CONSTRAINT `fk_qlog_queue` FOREIGN KEY (`queue_id`) REFERENCES `queues` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_qlog_counter` FOREIGN KEY (`counter_id`) REFERENCES `counters` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_qlog_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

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
) ENGINE = InnoDB AUTO_INCREMENT = 2 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Records of running_texts
-- ----------------------------
INSERT INTO `running_texts` VALUES (1, 'Selamat Datang di Kantor Perwakilan JNE Ciliwung Surabaya — Jam Operasional: Senin - Sabtu (07:00 - 22:00 WIB) — Gunakan layanan YES (Yakin Esok Sampai) & Reguler untuk kemudahan pengiriman Anda.', 1, '2026-11-06 14:30:08', '2026-11-06 14:30:08');

SET FOREIGN_KEY_CHECKS = 1;

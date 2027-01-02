-- Tạo 10 bảng trống cho website nvduy, dùng cho lần cài đầu tiên.
-- Trong phpMyAdmin: tạo cơ sở dữ liệu `nvduy` (utf8mb4_unicode_ci), chọn nó rồi nhập file này.
-- File dừng lại và báo lỗi nếu bảng đã có, nên không ghi đè dữ liệu cũ.
-- Không kèm dữ liệu mẫu hay tài khoản. Cách tạo tài khoản quản trị nằm trong README.

SET NAMES utf8mb4;

-- Tài khoản quản trị
CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `failed_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Danh mục bài viết
CREATE TABLE `categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(120) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chuỗi bài
CREATE TABLE `series` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(220) NOT NULL UNIQUE,
  `description` TEXT NOT NULL,
  `status` ENUM('Đang viết', 'Hoàn thành', 'Sắp tới', 'Ẩn') NOT NULL DEFAULT 'Đang viết',
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_series_status_sort` (`status`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bài viết
CREATE TABLE `posts` (
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(255) NOT NULL UNIQUE,
  `category_id` INT UNSIGNED NULL,
  `series_id` INT UNSIGNED NULL DEFAULT NULL,
  `series_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `summary` TEXT NOT NULL,
  `content` LONGTEXT NOT NULL,
  `status` ENUM('nháp', 'đăng') NOT NULL DEFAULT 'nháp',
  `read_time` SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  `views` INT UNSIGNED NOT NULL DEFAULT 0,
  `published_at` DATETIME NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_posts_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT `fk_posts_series`
    FOREIGN KEY (`series_id`) REFERENCES `series`(`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  INDEX `idx_posts_series_order` (`series_id`, `series_order`),
  INDEX `idx_posts_home` (`status`,`is_featured`,`published_at`,`id`),
  INDEX `idx_posts_status_pub` (`status`, `published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dự án
CREATE TABLE `projects` (
  `demo_key` VARCHAR(24) NOT NULL DEFAULT '' COMMENT 'cards, history, digest hoặc để trống',
  `is_public` TINYINT(1) NOT NULL DEFAULT 1,
  `show_on_cv` TINYINT(1) NOT NULL DEFAULT 1,
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `status` VARCHAR(50) NOT NULL DEFAULT 'Đang làm',
  `time_range` VARCHAR(100) NOT NULL DEFAULT '',
  `short_desc` TEXT NOT NULL,
  `problem` TEXT NOT NULL,
  `data_desc` TEXT NOT NULL,
  `my_role` TEXT NOT NULL,
  `result` TEXT NOT NULL,
  `link` VARCHAR(255) NULL DEFAULT NULL,
  `cover_image` VARCHAR(255) NULL DEFAULT NULL,
  `categories_json` TEXT NULL COMMENT 'JSON mảng nhóm lọc: Dữ liệu, Web, Môn học, Ngoài lớp',
  `tags_json` TEXT NULL COMMENT 'JSON mảng thẻ công nghệ hiển thị trên thẻ dự án',
  `is_group` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0: Dự án cá nhân, 1: Dự án nhóm',
  `progress_step` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1: Ý tưởng, 2: Dữ liệu, 3: Phân tích, 4: Bài viết',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: Hiển thị ở khối Dự án tiêu biểu trên Trang chủ',
  `featured_metrics_json` TEXT NULL COMMENT 'JSON 4 số liệu ở khối Dự án tiêu biểu',
  `post_slug` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Slug bài viết liên quan (nếu có)',
  `sort_order` INT NOT NULL DEFAULT 0,
  KEY idx_projects_list (is_public,sort_order,id),
  KEY idx_projects_cv (is_public,show_on_cv,sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hồ sơ, CV và cài đặt, mỗi dòng một cặp khóa và giá trị
CREATE TABLE `profile` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(100) NOT NULL UNIQUE,
  `value` LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tệp đính kèm của bài viết
CREATE TABLE `files` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `original_name` VARCHAR(255) NOT NULL,
  `stored_name` VARCHAR(255) NOT NULL UNIQUE,
  `size` INT UNSIGNED NOT NULL DEFAULT 0,
  `post_id` INT UNSIGNED NULL,
  `uploaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_files_post`
    FOREIGN KEY (`post_id`) REFERENCES `posts`(`id`)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nội dung và cấu hình mô phỏng
CREATE TABLE `ai_labs` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(180) NOT NULL,
  slug VARCHAR(191) NOT NULL UNIQUE,
  category VARCHAR(100) NOT NULL,
  short_summary TEXT NOT NULL,
  theory_markdown LONGTEXT NOT NULL,
  engine_key VARCHAR(64) NOT NULL,
  config_json TEXT NOT NULL,
  is_featured_home TINYINT UNSIGNED NULL DEFAULT NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lab_feature (is_featured_home),
  KEY idx_lab_list (status, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Thư viện ảnh
CREATE TABLE `media_assets` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `stored_name` VARCHAR(255) NOT NULL UNIQUE,
  `original_name` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vị trí hiển thị của từng ảnh
CREATE TABLE `media_slots` (
  `slot_key` VARCHAR(64) NOT NULL COMMENT 'hero, about, cv, project:1, post:2...',
  `variant` ENUM('base', 'dark') NOT NULL DEFAULT 'base' COMMENT 'base: ảnh chung, dark: ảnh riêng cho nền tối',
  `asset_id` INT UNSIGNED NOT NULL,
  `alt_text` VARCHAR(255) NOT NULL DEFAULT '',
  `focal_x` TINYINT UNSIGNED NOT NULL DEFAULT 50,
  `focal_y` TINYINT UNSIGNED NOT NULL DEFAULT 50,
  `fit` ENUM('cover', 'contain') NOT NULL DEFAULT 'cover',
  PRIMARY KEY (`slot_key`, `variant`),
  CONSTRAINT `fk_media_slots_asset`
    FOREIGN KEY (`asset_id`) REFERENCES `media_assets`(`id`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

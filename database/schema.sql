CREATE DATABASE IF NOT EXISTS returnpoint CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE returnpoint;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    student_number VARCHAR(40) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(40) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'admin') NOT NULL DEFAULT 'student',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_student_number (student_number),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role_active (role, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS found_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ref_no VARCHAR(24) NOT NULL,
    title VARCHAR(140) NOT NULL,
    category ENUM('electronics', 'ids_documents', 'bags_clothing', 'keys_other') NOT NULL,
    public_description VARCHAR(500) NOT NULL,
    private_details TEXT NULL,
    location VARCHAR(160) NOT NULL,
    found_date DATE NOT NULL,
    status ENUM('open', 'matched', 'returned', 'archived') NOT NULL DEFAULT 'open',
    photo_file VARCHAR(64) NULL,
    posted_by BIGINT UNSIGNED NULL,
    returned_to BIGINT UNSIGNED NULL,
    returned_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_found_items_ref (ref_no),
    KEY idx_found_items_listing (status, category, found_date),
    KEY idx_found_items_location (location),
    CONSTRAINT fk_found_items_posted_by FOREIGN KEY (posted_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_found_items_returned_to FOREIGN KEY (returned_to) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lost_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    category ENUM('electronics', 'ids_documents', 'bags_clothing', 'keys_other') NOT NULL,
    title VARCHAR(140) NOT NULL,
    description TEXT NOT NULL,
    private_details TEXT NULL,
    location VARCHAR(160) NOT NULL,
    date_lost DATE NOT NULL,
    photo_file VARCHAR(64) NULL,
    status ENUM('open', 'matched', 'closed') NOT NULL DEFAULT 'open',
    matched_item_id BIGINT UNSIGNED NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_lost_reports_user_status (user_id, status, created_at),
    KEY idx_lost_reports_category_date (category, date_lost),
    CONSTRAINT fk_lost_reports_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_lost_reports_match FOREIGN KEY (matched_item_id) REFERENCES found_items (id) ON DELETE SET NULL,
    CONSTRAINT fk_lost_reports_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS claims (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    item_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    proof_text TEXT NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_claim_item_user (item_id, user_id),
    KEY idx_claims_status_created (status, created_at),
    CONSTRAINT fk_claims_item FOREIGN KEY (item_id) REFERENCES found_items (id) ON DELETE CASCADE,
    CONSTRAINT fk_claims_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_claims_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS item_handoffs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    finder_id BIGINT UNSIGNED NOT NULL,
    category ENUM('electronics', 'ids_documents', 'bags_clothing', 'keys_other') NOT NULL,
    item_description VARCHAR(500) NOT NULL,
    found_location VARCHAR(160) NOT NULL,
    found_date DATE NOT NULL,
    finder_note VARCHAR(500) NULL,
    status ENUM('pending', 'received', 'declined') NOT NULL DEFAULT 'pending',
    found_item_id BIGINT UNSIGNED NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_handoffs_finder_status (finder_id, status, created_at),
    KEY idx_handoffs_pending (status, created_at),
    CONSTRAINT fk_handoffs_finder FOREIGN KEY (finder_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_handoffs_item FOREIGN KEY (found_item_id) REFERENCES found_items (id) ON DELETE SET NULL,
    CONSTRAINT fk_handoffs_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS awards (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    handoff_id BIGINT UNSIGNED NULL,
    award_code ENUM('good_neighbor', 'campus_helper', 'return_champion') NOT NULL,
    title VARCHAR(120) NOT NULL,
    points SMALLINT UNSIGNED NOT NULL,
    awarded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_award_user_code (user_id, award_code),
    KEY idx_awards_user_date (user_id, awarded_at),
    CONSTRAINT fk_awards_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_awards_handoff FOREIGN KEY (handoff_id) REFERENCES item_handoffs (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS contact_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    subject VARCHAR(100) NOT NULL,
    body TEXT NOT NULL,
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_messages_unread (read_at, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    message VARCHAR(500) NOT NULL,
    target_url VARCHAR(255) NULL,
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notifications_user_unread (user_id, read_at, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    actor_id BIGINT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(40) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    detail VARCHAR(500) NULL,
    ip_hash CHAR(64) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_activity_created (created_at),
    KEY idx_activity_entity (entity_type, entity_id),
    CONSTRAINT fk_activity_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS password_resets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_password_reset_token (token_hash),
    KEY idx_password_reset_user (user_id, expires_at),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS auth_throttles (
    throttle_key CHAR(64) NOT NULL PRIMARY KEY,
    failures TINYINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    locked_until DATETIME NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_auth_throttles_window (window_started_at),
    KEY idx_auth_throttles_lock (locked_until)
) ENGINE=InnoDB;

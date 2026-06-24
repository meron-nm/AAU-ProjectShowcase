-- ═══════════════════════════════════════════════════════════════
--  AAU Showcase — Migration v2
--  Run once in phpMyAdmin SQL tab on the aau_showcase database
-- ═══════════════════════════════════════════════════════════════

-- 1. rejection_reason (may already exist)
ALTER TABLE projects
    ADD COLUMN IF NOT EXISTS rejection_reason TEXT NULL AFTER status;

-- 2. github_link (may already exist)
ALTER TABLE projects
    ADD COLUMN IF NOT EXISTS github_link VARCHAR(255) NULL;

-- 3. project_type (may already exist)
ALTER TABLE projects
    ADD COLUMN IF NOT EXISTS project_type ENUM('individual','team') NOT NULL DEFAULT 'individual';

-- 4. draft status — extend the ENUM
ALTER TABLE projects
    MODIFY COLUMN status ENUM('draft','pending','approved','rejected') DEFAULT 'pending';

-- 5. download_count column
ALTER TABLE projects
    ADD COLUMN IF NOT EXISTS download_count INT NOT NULL DEFAULT 0;

-- 6. Team members table
CREATE TABLE IF NOT EXISTS project_members (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    user_id    INT NULL,            -- NULL = unregistered member
    name       VARCHAR(120) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE SET NULL
);

-- 7. Likes table
CREATE TABLE IF NOT EXISTS project_likes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    user_id    INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_like (project_id, user_id),
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
);

-- 8. Comments table
CREATE TABLE IF NOT EXISTS project_comments (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    user_id    INT NOT NULL,
    comment    TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
);

-- 9. Password reset requests
CREATE TABLE IF NOT EXISTS reset_requests (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT NOT NULL,
    message      TEXT NULL,
    temp_password VARCHAR(255) NULL,          -- bcrypt hash of temp pw
    status       ENUM('pending','resolved') NOT NULL DEFAULT 'pending',
    require_change TINYINT(1) NOT NULL DEFAULT 0,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at  TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 10. Track which sessions have already viewed a project (done in PHP session, not DB)
--     No schema change needed — handled via $_SESSION['viewed_projects']

-- 11. Uploads .htaccess hint (reminder — create this file manually):
--     Place a file at  uploads/.htaccess  with this content:
--       php_flag engine off
--       Options -ExecCGI
--       AddType text/plain .php .php3 .php4 .php5 .phtml .pht

-- ═══════════════════════════════════════════════════════════════
--  AAU Showcase — Migration v3
-- ═══════════════════════════════════════════════════════════════

-- 12. Profile avatar path
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS avatar_path VARCHAR(255) NULL;

-- 13. Full name (if not already added by register.php self-heal)
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS full_name VARCHAR(120) NULL AFTER username;

-- 14. Secure password reset token & expiry
ALTER TABLE reset_requests
    ADD COLUMN IF NOT EXISTS reset_token VARCHAR(64) NULL,
    ADD COLUMN IF NOT EXISTS token_expires DATETIME NULL,
    ADD COLUMN IF NOT EXISTS token_used TINYINT(1) NOT NULL DEFAULT 0;
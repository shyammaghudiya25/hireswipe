-- Hireswipe: brings ANY older Hireswipe database up to date and keeps your data.
-- Back up first (phpMyAdmin: Export). Then select your database, Import tab, choose this file, Go.
-- Safe to run more than once. Do not run it on a new install.

-- 1. Missing columns
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employers' AND COLUMN_NAME = 'website') = 0,
  'ALTER TABLE employers ADD COLUMN website VARCHAR(255) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employers' AND COLUMN_NAME = 'about') = 0,
  'ALTER TABLE employers ADD COLUMN about TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'skills') = 0,
  'ALTER TABLE employees ADD COLUMN skills JSON NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'nationality') = 0,
  'ALTER TABLE employees ADD COLUMN nationality VARCHAR(100) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'employment_type') = 0,
  'ALTER TABLE employees ADD COLUMN employment_type ENUM(''full_time'',''part_time'',''contract'',''internship'',''freelance'',''remote'') NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'resume_url') = 0,
  'ALTER TABLE employees ADD COLUMN resume_url TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'is_actively_looking') = 0,
  'ALTER TABLE employees ADD COLUMN is_actively_looking BOOLEAN NOT NULL DEFAULT TRUE', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- 2. Fields that may be left empty
ALTER TABLE employers MODIFY position VARCHAR(150) NULL, MODIFY employment_type ENUM('full_time','part_time','contract','internship','freelance','remote') NULL;
ALTER TABLE employees MODIFY full_name VARCHAR(255) NOT NULL, MODIFY qualification VARCHAR(255) NULL;

-- 3. Missing tables
-- One row per employer and candidate: accepted or rejected
CREATE TABLE IF NOT EXISTS employer_decisions (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_user_id BIGINT UNSIGNED NOT NULL,
    employee_id      BIGINT UNSIGNED NOT NULL,
    decision         ENUM('accepted','rejected') NOT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_employer_candidate (employer_user_id, employee_id),
    KEY idx_decisions_employee (employee_id),
    CONSTRAINT fk_decisions_user     FOREIGN KEY (employer_user_id) REFERENCES users(id)     ON DELETE CASCADE,
    CONSTRAINT fk_decisions_employee FOREIGN KEY (employee_id)      REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Jobs an employer has posted
CREATE TABLE IF NOT EXISTS job_posts (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_user_id BIGINT UNSIGNED NOT NULL,
    title            VARCHAR(150) NOT NULL,
    location         VARCHAR(255) NOT NULL,
    industry         VARCHAR(100) NOT NULL,
    employment_type  ENUM('full_time','part_time','contract','internship','freelance','remote') NOT NULL,
    salary_min       DECIMAL(12,2) NULL,
    salary_max       DECIMAL(12,2) NULL,
    salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
    description      TEXT NULL,
    skills           JSON NULL,
    status           ENUM('open','closed') NOT NULL DEFAULT 'open',
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_job_posts_employer (employer_user_id, status),
    CONSTRAINT fk_job_posts_user FOREIGN KEY (employer_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Interviews with accepted candidates
CREATE TABLE IF NOT EXISTS interviews (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employer_user_id BIGINT UNSIGNED NOT NULL,
    employee_id      BIGINT UNSIGNED NOT NULL,
    job_post_id      BIGINT UNSIGNED NULL,
    scheduled_at     DATETIME NOT NULL,
    mode             ENUM('video','phone','in_person') NOT NULL DEFAULT 'video',
    location_or_link VARCHAR(500) NULL,
    notes            TEXT NULL,
    status           ENUM('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_interviews_employer (employer_user_id, scheduled_at),
    KEY idx_interviews_employee (employee_id, scheduled_at),
    KEY idx_interviews_job (job_post_id),
    CONSTRAINT fk_interviews_user     FOREIGN KEY (employer_user_id) REFERENCES users(id)     ON DELETE CASCADE,
    CONSTRAINT fk_interviews_employee FOREIGN KEY (employee_id)      REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_interviews_job      FOREIGN KEY (job_post_id)      REFERENCES job_posts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- "Forgot your password?" links. Only a hash of the link's token is stored.
CREATE TABLE IF NOT EXISTS password_resets (
    user_id          BIGINT UNSIGNED PRIMARY KEY,
    token_hash       CHAR(64) NOT NULL,
    created_at       DATETIME NOT NULL,
    expires_at       DATETIME NOT NULL,
    KEY idx_resets_token (token_hash),
    CONSTRAINT fk_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. The role each employer entered at sign-up becomes their first job post
INSERT INTO job_posts (employer_user_id, title, location, industry, employment_type, salary_min, salary_max, salary_currency, status)
SELECT e.user_id, e.position, e.location, e.industry, e.employment_type, e.salary_min, e.salary_max, e.salary_currency, IF(e.is_active, 'open', 'closed')
FROM employers e
WHERE e.position IS NOT NULL AND e.position <> '' AND e.employment_type IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM job_posts j WHERE j.employer_user_id = e.user_id);

-- Hireswipe: complete database, no demo data
-- Works with MySQL 8 and MariaDB 10.4 or newer (XAMPP).
--
-- NEW INSTALL ONLY. phpMyAdmin: Import tab, choose this file, Go.
-- It creates the database "hireswipe" itself. If those tables already exist it stops with
-- "Table 'users' already exists" and changes nothing. To update an older database, use upgrade.sql.

CREATE DATABASE IF NOT EXISTS hireswipe CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hireswipe;
SET NAMES utf8mb4;

-- Sign-in accounts (employers and job seekers)
CREATE TABLE users (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email            VARCHAR(255) NOT NULL,
    password_hash    VARCHAR(255) NOT NULL,
    role             ENUM('employer','employee') NOT NULL,
    is_verified      BOOLEAN NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Company profile of an employer account
CREATE TABLE employers (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          BIGINT UNSIGNED NOT NULL,
    company_name     VARCHAR(255) NOT NULL,
    company_logo_url TEXT NULL,
    website          VARCHAR(255) NULL,
    about            TEXT NULL,
    location         VARCHAR(255) NOT NULL,
    industry         VARCHAR(100) NOT NULL,
    position         VARCHAR(150) NULL,
    employment_type  ENUM('full_time','part_time','contract','internship','freelance','remote') NULL,
    salary_min       DECIMAL(12,2) NULL,
    salary_max       DECIMAL(12,2) NULL,
    salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
    job_details      JSON NOT NULL,
    is_active        BOOLEAN NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_employers_user (user_id),
    KEY idx_employers_industry (industry),
    CONSTRAINT fk_employers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Job seeker profile: this is what the candidate badge shows
CREATE TABLE employees (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          BIGINT UNSIGNED NOT NULL,
    full_name        VARCHAR(255) NOT NULL,
    picture_url      TEXT NULL,
    date_of_birth    DATE NOT NULL,
    location         VARCHAR(255) NOT NULL,
    nationality      VARCHAR(100) NULL,
    qualification    VARCHAR(255) NULL,
    experience_years DECIMAL(4,1) NOT NULL DEFAULT 0,
    expected_salary  DECIMAL(12,2) NULL,
    salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
    employment_type  ENUM('full_time','part_time','contract','internship','freelance','remote') NULL,
    industries       JSON NOT NULL,
    skills           JSON NULL,
    resume_url       TEXT NULL,
    is_actively_looking BOOLEAN NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_employees_user (user_id),
    KEY idx_employees_experience (experience_years),
    KEY idx_employees_created (created_at),
    CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per employer and candidate: accepted or rejected
CREATE TABLE employer_decisions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jobs an employer has posted
CREATE TABLE job_posts (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Interviews with accepted candidates
CREATE TABLE interviews (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Forgot your password?" links. Only a hash of the link's token is stored.
CREATE TABLE password_resets (
    user_id          BIGINT UNSIGNED PRIMARY KEY,
    token_hash       CHAR(64) NOT NULL,
    created_at       DATETIME NOT NULL,
    expires_at       DATETIME NOT NULL,
    KEY idx_resets_token (token_hash),
    CONSTRAINT fk_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

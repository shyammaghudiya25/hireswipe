-- Hireswipe: complete database with demo data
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

-- ==================================================================
-- DEMO DATA. Every account below uses the password:  Password@123
--   Employer:    employer@example.com
--   Job seeker:  employee@example.com
-- For a real website import hireswipe_empty.sql instead.
-- ==================================================================

SET @pw = '$2y$10$6qupZlb1tWwfs9FSI4Nj5unVRZksuTqjMp7GFEQguZqWhGLMqugk6';

INSERT INTO users (id, email, password_hash, role) VALUES
(1, 'employer@example.com', @pw, 'employer'),
(2, 'employee@example.com', @pw, 'employee'),
(3, 'aarav.shah@example.com', @pw, 'employee'),
(4, 'priya.patel@example.com', @pw, 'employee'),
(5, 'rohan.mehta@example.com', @pw, 'employee'),
(6, 'sneha.iyer@example.com', @pw, 'employee'),
(7, 'kabir.verma@example.com', @pw, 'employee'),
(8, 'ananya.deshmukh@example.com', @pw, 'employee'),
(9, 'vikram.singh@example.com', @pw, 'employee'),
(10, 'pooja.sharma@example.com', @pw, 'employee'),
(11, 'aditya.nair@example.com', @pw, 'employee'),
(12, 'diya.joshi@example.com', @pw, 'employee'),
(13, 'karan.desai@example.com', @pw, 'employee'),
(14, 'neha.verma@example.com', @pw, 'employee'),
(15, 'vikram.joshi@example.com', @pw, 'employee'),
(16, 'isha.nair@example.com', @pw, 'employee'),
(17, 'manav.trivedi@example.com', @pw, 'employee'),
(18, 'diya.kapoor@example.com', @pw, 'employee'),
(19, 'ankit.sharma@example.com', @pw, 'employee'),
(20, 'meera.reddy@example.com', @pw, 'employee'),
(21, 'harsh.pandya@example.com', @pw, 'employee'),
(22, 'tanvi.kulkarni@example.com', @pw, 'employee'),
(23, 'arjun.singh@example.com', @pw, 'employee'),
(24, 'kavya.menon@example.com', @pw, 'employee'),
(25, 'rahul.gupta@example.com', @pw, 'employee'),
(26, 'pooja.bhatt@example.com', @pw, 'employee'),
(27, 'sandeep.rao@example.com', @pw, 'employee'),
(28, 'ritika.jain@example.com', @pw, 'employee'),
(29, 'nikhil.bose@example.com', @pw, 'employee'),
(30, 'aditi.rathod@example.com', @pw, 'employee'),
(31, 'yash.parmar@example.com', @pw, 'employee'),
(32, 'simran.kaur@example.com', @pw, 'employee'),
(33, 'dev.malhotra@example.com', @pw, 'employee'),
(34, 'anjali.dixit@example.com', @pw, 'employee'),
(35, 'faisal.khan@example.com', @pw, 'employee'),
(36, 'bhavna.solanki@example.com', @pw, 'employee'),
(37, 'chirag.doshi@example.com', @pw, 'employee'),
(38, 'mitali.sen@example.com', @pw, 'employee');

INSERT INTO employers (id, user_id, company_name, website, about, location, industry, job_details) VALUES
(1, 1, 'TechCorp Solutions', 'https://techcorp.example.com', 'We build web and mobile products for growing businesses.', 'Ahmedabad', 'Technology', '{}');

INSERT INTO employees (id, user_id, full_name, date_of_birth, location, qualification, experience_years, expected_salary, employment_type, industries, skills, created_at) VALUES
(1, 2, 'Parth Darji', '2005-09-06', 'Ahmedabad', 'Master of Computer Applications (MCA)', 1.5, 550000, 'full_time', '["Technology", "Software"]', '["PHP", "MySQL", "JavaScript", "CSS", "Python"]', NOW() - INTERVAL 259 HOUR),
(2, 3, 'Aarav Shah', '1998-04-12', 'Ahmedabad', 'B.Tech Computer Science', 3.0, 700000, 'full_time', '["Technology", "Fintech"]', '["PHP", "Laravel", "MySQL", "Git"]', NOW() - INTERVAL 252 HOUR),
(3, 4, 'Priya Patel', '2000-08-22', 'Ahmedabad', 'MCA', 2.0, 500000, 'full_time', '["Technology"]', '["JavaScript", "React", "Node.js", "CSS"]', NOW() - INTERVAL 245 HOUR),
(4, 5, 'Rohan Mehta', '1996-01-15', 'Gandhinagar', 'B.E. Information Technology', 5.0, 1100000, 'full_time', '["Software", "Cloud"]', '["AWS", "Docker", "Python", "MySQL"]', NOW() - INTERVAL 238 HOUR),
(5, 6, 'Sneha Iyer', '1999-11-03', 'Ahmedabad', 'BCA', 1.0, 400000, 'full_time', '["Design", "Technology"]', '["UI/UX", "Figma", "HTML", "CSS"]', NOW() - INTERVAL 231 HOUR),
(6, 7, 'Kabir Verma', '1995-07-19', 'Vadodara', 'M.Tech Computer Engineering', 6.5, 1400000, 'full_time', '["Technology", "Data"]', '["Machine Learning", "Python", "PostgreSQL"]', NOW() - INTERVAL 224 HOUR),
(7, 8, 'Ananya Deshmukh', '2001-03-30', 'Surat', 'B.Sc Computer Science', 1.0, 380000, 'full_time', '["Technology"]', '["PHP", "CodeIgniter", "MySQL"]', NOW() - INTERVAL 217 HOUR),
(8, 9, 'Vikram Singh', '1997-09-14', 'Ahmedabad', 'BCA', 4.0, 850000, 'full_time', '["Finance", "Fintech"]', '["Full Stack", "REST API", "JavaScript"]', NOW() - INTERVAL 210 HOUR),
(9, 10, 'Pooja Sharma', '2000-12-05', 'Rajkot', 'MCA', 2.5, 600000, 'full_time', '["Software"]', '["React Native", "Android", "Java"]', NOW() - INTERVAL 203 HOUR),
(10, 11, 'Aditya Nair', '1998-06-25', 'Ahmedabad', 'B.Tech IT', 3.5, 750000, 'full_time', '["Technology"]', '["Node.js", "Express", "MongoDB"]', NOW() - INTERVAL 196 HOUR),
(11, 12, 'Diya Joshi', '2002-02-18', 'Gandhinagar', 'BCA', 0.5, 300000, 'full_time', '["Technology"]', '["HTML5", "CSS3", "JavaScript"]', NOW() - INTERVAL 189 HOUR),
(12, 13, 'Karan Desai', '1994-11-09', 'Pune, India', 'MCA', 5.0, 1200000, 'contract', '["Software"]', '["Node.js","React","PostgreSQL","AWS","Docker"]', NOW() - INTERVAL 182 HOUR),
(13, 14, 'Neha Verma', '2001-02-14', 'Delhi, India', 'B.Sc Nursing', 0.5, 320000, 'full_time', '["Healthcare"]', '["Patient Care","First Aid","Medical Records"]', NOW() - INTERVAL 175 HOUR),
(14, 15, 'Vikram Joshi', '1990-07-30', 'Hyderabad, India', 'M.Tech Data Science', 8.0, 2000000, 'full_time', '["Software","Fintech"]', '["Python","Machine Learning","SQL","Power BI"]', NOW() - INTERVAL 168 HOUR),
(15, 16, 'Isha Nair', '1997-12-05', 'Remote', 'B.A. English, TEFL', 4.0, 450000, 'freelance', '["Education"]', '["Curriculum Design","Online Teaching","Content Writing"]', NOW() - INTERVAL 161 HOUR),
(16, 17, 'Manav Trivedi', '2000-03-21', 'Ahmedabad, India', 'BBA', 1.0, 360000, 'part_time', '["E-commerce","Marketing"]', '["Customer Support","Shopify","Social Media"]', NOW() - INTERVAL 154 HOUR),
(17, 18, 'Diya Kapoor', '1995-08-16', 'Mumbai, India', 'M.Sc Psychology', 3.0, 650000, 'full_time', '["Healthcare","Education"]', '["Counselling","Recruitment","Communication"]', NOW() - INTERVAL 147 HOUR),
(18, 19, 'Ankit Sharma', '1993-02-11', 'Jaipur, India', 'B.Tech Mechanical', 6.0, 950000, 'full_time', '["Manufacturing"]', '["AutoCAD", "SolidWorks", "Quality Control"]', NOW() - INTERVAL 140 HOUR),
(19, 20, 'Meera Reddy', '1996-07-22', 'Hyderabad, India', 'M.Sc Biotechnology', 3.5, 720000, 'full_time', '["Healthcare"]', '["Lab Analysis", "Research", "Documentation"]', NOW() - INTERVAL 133 HOUR),
(20, 21, 'Harsh Pandya', '1999-10-02', 'Ahmedabad, India', 'BCA', 1.5, 380000, 'full_time', '["Software"]', '["HTML", "CSS", "JavaScript", "React"]', NOW() - INTERVAL 126 HOUR),
(21, 22, 'Tanvi Kulkarni', '1994-03-17', 'Pune, India', 'MBA Finance', 5.5, 1300000, 'full_time', '["Fintech"]', '["Risk Analysis", "Excel", "SQL"]', NOW() - INTERVAL 119 HOUR),
(22, 23, 'Arjun Singh', '1991-12-28', 'Delhi, India', 'B.Tech Civil', 9.0, 1500000, 'full_time', '["Construction"]', '["Site Management", "Estimation", "AutoCAD"]', NOW() - INTERVAL 112 HOUR),
(23, 24, 'Kavya Menon', '1998-05-09', 'Bengaluru, India', 'B.Des Graphic Design', 2.5, 550000, 'full_time', '["Design"]', '["Photoshop", "Illustrator", "Branding"]', NOW() - INTERVAL 105 HOUR),
(24, 25, 'Rahul Gupta', '1995-09-14', 'Mumbai, India', 'B.Com', 4.5, 600000, 'full_time', '["Retail", "E-commerce"]', '["Inventory", "Sales", "Customer Support"]', NOW() - INTERVAL 98 HOUR),
(25, 26, 'Pooja Bhatt', '2000-01-30', 'Surat, India', 'B.Sc IT', 1.0, 340000, 'internship', '["Software"]', '["Python", "SQL", "Git"]', NOW() - INTERVAL 91 HOUR),
(26, 27, 'Sandeep Rao', '1989-06-06', 'Chennai, India', 'M.Tech Electronics', 10.0, 2200000, 'full_time', '["Manufacturing", "Software"]', '["Embedded Systems", "C++", "IoT"]', NOW() - INTERVAL 84 HOUR),
(27, 28, 'Ritika Jain', '1997-11-19', 'Indore, India', 'MA Journalism', 3.0, 480000, 'full_time', '["Media"]', '["Copywriting", "Video Editing", "SEO"]', NOW() - INTERVAL 77 HOUR),
(28, 29, 'Nikhil Bose', '1992-04-04', 'Kolkata, India', 'CA', 7.5, 1600000, 'full_time', '["Fintech"]', '["Taxation", "Audit", "Tally", "GST"]', NOW() - INTERVAL 70 HOUR),
(29, 30, 'Aditi Rathod', '1999-08-25', 'Vadodara, India', 'B.Ed', 2.0, 300000, 'part_time', '["Education"]', '["Teaching", "Lesson Planning", "Communication"]', NOW() - INTERVAL 63 HOUR),
(30, 31, 'Yash Parmar', '1996-02-08', 'Rajkot, India', 'B.Tech IT', 4.0, 850000, 'remote', '["Software"]', '["Node.js", "MongoDB", "Express", "AWS"]', NOW() - INTERVAL 56 HOUR),
(31, 32, 'Simran Kaur', '1998-12-12', 'Chandigarh, India', 'BBA HR', 2.0, 420000, 'full_time', '["Human Resources"]', '["Recruitment", "Onboarding", "Payroll"]', NOW() - INTERVAL 49 HOUR),
(32, 33, 'Dev Malhotra', '1990-10-21', 'Gurugram, India', 'MBA Marketing', 8.5, 1800000, 'full_time', '["Marketing", "E-commerce"]', '["Brand Strategy", "Google Ads", "Analytics"]', NOW() - INTERVAL 42 HOUR),
(33, 34, 'Anjali Dixit', '2001-06-03', 'Lucknow, India', 'B.Pharm', 0.5, 300000, 'full_time', '["Healthcare"]', '["Pharmacy", "Inventory", "Patient Counselling"]', NOW() - INTERVAL 35 HOUR),
(34, 35, 'Faisal Khan', '1995-01-15', 'Bhopal, India', 'B.Tech Computer Science', 5.0, 1100000, 'contract', '["Software"]', '["Java", "Spring Boot", "MySQL", "Docker"]', NOW() - INTERVAL 28 HOUR),
(35, 36, 'Bhavna Solanki', '1997-03-27', 'Ahmedabad, India', 'M.Des UX', 3.0, 780000, 'full_time', '["Design", "Software"]', '["Figma", "UX Research", "Wireframing"]', NOW() - INTERVAL 21 HOUR),
(36, 37, 'Chirag Doshi', '1993-08-08', 'Surat, India', 'B.E. Textile', 6.5, 900000, 'full_time', '["Manufacturing"]', '["Production Planning", "Quality Assurance", "Lean"]', NOW() - INTERVAL 14 HOUR),
(37, 38, 'Mitali Sen', '1996-05-23', 'Remote', 'B.A. Economics', 3.5, 700000, 'freelance', '["Education", "Media"]', '["Content Writing", "Research", "Editing"]', NOW() - INTERVAL 7 HOUR);

INSERT INTO job_posts (id, employer_user_id, title, location, industry, employment_type, salary_min, salary_max, description, skills, status) VALUES
(1, 1, 'PHP Full Stack Developer', 'Ahmedabad', 'Technology', 'full_time', 500000, 900000, 'Build backend services and the web screens that use them.', '["PHP", "MySQL", "JavaScript", "CSS"]', 'open'),
(2, 1, 'Frontend UI/UX Developer', 'Remote', 'Technology', 'full_time', 450000, 850000, 'Design and build responsive web applications.', '["JavaScript", "CSS", "React", "HTML5"]', 'open');

INSERT INTO employer_decisions (employer_user_id, employee_id, decision) VALUES (1, 1, 'accepted');

INSERT INTO interviews (employer_user_id, employee_id, job_post_id, scheduled_at, mode, location_or_link, notes) VALUES
(1, 1, 1, CURDATE() + INTERVAL 2 DAY + INTERVAL 11 HOUR, 'video', 'https://meet.example.com/techcorp-parth', 'Technical discussion for the PHP Full Stack role.');

-- =====================================================================
-- EduSphere Course Management System — MySQL / MariaDB schema
-- Compatible with MySQL 5.7+/8.x and MariaDB 10.4+ (XAMPP)
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `cms_lms` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `cms_lms`;

DROP TABLE IF EXISTS audit_logs, learning_activity, course_views, bookmarks, discussions, notifications, announcements,
  reviews, certificates, quiz_answers, quiz_attempts, quiz_options, quiz_questions, quizzes, assignment_submissions,
  assignments, course_materials, enrollments, lesson_progress, lessons, course_modules, courses, categories,
  password_resets, instructor_profiles, student_profiles, users, departments, settings;

-- ---------------------------------------------------------------------
-- Organisation
-- ---------------------------------------------------------------------
CREATE TABLE departments (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,
  code         VARCHAR(20)  NOT NULL,
  description  VARCHAR(500) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_departments_code (code),
  UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(100) NOT NULL,
  slug         VARCHAR(120) NOT NULL,
  description  VARCHAR(500) NULL,
  icon         VARCHAR(50)  NOT NULL DEFAULT 'book-open',
  color        VARCHAR(7)   NOT NULL DEFAULT '#2f5bea',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_categories_slug (slug),
  UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Users & profiles
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role           ENUM('admin','instructor','student') NOT NULL DEFAULT 'student',
  name           VARCHAR(120) NOT NULL,
  email          VARCHAR(190) NOT NULL,
  password       VARCHAR(255) NOT NULL,
  phone          VARCHAR(20)  NULL,
  avatar         VARCHAR(255) NULL,
  bio            TEXT NULL,
  status         ENUM('active','inactive','pending') NOT NULL DEFAULT 'active',
  theme          ENUM('light','dark') NOT NULL DEFAULT 'light',
  last_login_at  DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role, status),
  KEY idx_users_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_profiles (
  user_id        INT UNSIGNED PRIMARY KEY,
  department_id  INT UNSIGNED NULL,
  enrollment_no  VARCHAR(40)  NULL,
  semester       TINYINT UNSIGNED NULL,
  date_of_birth  DATE NULL,
  interests      VARCHAR(255) NULL COMMENT 'comma separated category ids',
  address        VARCHAR(255) NULL,
  UNIQUE KEY uq_student_enrollment_no (enrollment_no),
  CONSTRAINT fk_sp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_sp_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE instructor_profiles (
  user_id          INT UNSIGNED PRIMARY KEY,
  department_id    INT UNSIGNED NULL,
  designation      VARCHAR(100) NULL,
  qualification    VARCHAR(150) NULL,
  experience_years TINYINT UNSIGNED NULL,
  expertise        VARCHAR(255) NULL,
  website          VARCHAR(255) NULL,
  CONSTRAINT fk_ip_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ip_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pr_token (token_hash),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Courses & curriculum
-- ---------------------------------------------------------------------
CREATE TABLE courses (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title             VARCHAR(180) NOT NULL,
  slug              VARCHAR(200) NOT NULL,
  short_description VARCHAR(300) NULL,
  description       TEXT NULL,
  thumbnail         VARCHAR(255) NULL,
  banner            VARCHAR(255) NULL,
  category_id       INT UNSIGNED NULL,
  department_id     INT UNSIGNED NULL,
  instructor_id     INT UNSIGNED NOT NULL,
  level             ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  duration_hours    DECIMAL(5,1) NOT NULL DEFAULT 0,
  price             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  objectives        TEXT NULL COMMENT 'one objective per line',
  prerequisites     TEXT NULL COMMENT 'one prerequisite per line',
  max_students      INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = unlimited',
  status            ENUM('draft','pending','published','archived') NOT NULL DEFAULT 'draft',
  rejection_reason  VARCHAR(500) NULL,
  is_sequential     TINYINT(1) NOT NULL DEFAULT 1,
  is_featured       TINYINT(1) NOT NULL DEFAULT 0,
  published_at      DATETIME NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_courses_slug (slug),
  KEY idx_courses_status (status),
  KEY idx_courses_category (category_id),
  KEY idx_courses_instructor (instructor_id),
  FULLTEXT KEY ft_courses_search (title, short_description),
  CONSTRAINT fk_courses_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_courses_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_courses_instructor FOREIGN KEY (instructor_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT chk_courses_price CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE course_modules (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id    INT UNSIGNED NOT NULL,
  title        VARCHAR(180) NOT NULL,
  description  VARCHAR(500) NULL,
  sort_order   SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_modules_course (course_id, sort_order),
  CONSTRAINT fk_modules_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lessons (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  module_id         INT UNSIGNED NOT NULL,
  course_id         INT UNSIGNED NOT NULL,
  title             VARCHAR(180) NOT NULL,
  type              ENUM('video','document','text') NOT NULL DEFAULT 'text',
  content           MEDIUMTEXT NULL,
  video_url         VARCHAR(500) NULL,
  file_path         VARCHAR(255) NULL,
  file_name         VARCHAR(200) NULL,
  duration_minutes  SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  sort_order        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lessons_module (module_id, sort_order),
  KEY idx_lessons_course (course_id),
  CONSTRAINT fk_lessons_module FOREIGN KEY (module_id) REFERENCES course_modules(id) ON DELETE CASCADE,
  CONSTRAINT fk_lessons_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE enrollments (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  course_id       INT UNSIGNED NOT NULL,
  status          ENUM('active','completed','dropped') NOT NULL DEFAULT 'active',
  progress        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_lesson_id  INT UNSIGNED NULL,
  payment_status  ENUM('free','paid','pending') NOT NULL DEFAULT 'free',
  amount_paid     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  payment_ref     VARCHAR(64) NULL,
  enrolled_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at    DATETIME NULL,
  UNIQUE KEY uq_enrollment (user_id, course_id),
  KEY idx_enrollments_course (course_id, status),
  KEY idx_enrollments_date (enrolled_at),
  CONSTRAINT fk_enr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_enr_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_enr_lesson FOREIGN KEY (last_lesson_id) REFERENCES lessons(id) ON DELETE SET NULL,
  CONSTRAINT chk_enr_progress CHECK (progress <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lesson_progress (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  lesson_id       INT UNSIGNED NOT NULL,
  course_id       INT UNSIGNED NOT NULL,
  status          ENUM('started','completed') NOT NULL DEFAULT 'started',
  started_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at    DATETIME NULL,
  last_viewed_at  DATETIME NULL,
  UNIQUE KEY uq_lesson_progress (user_id, lesson_id),
  KEY idx_lp_course (user_id, course_id, status),
  KEY idx_lp_completed (completed_at),
  CONSTRAINT fk_lp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_lp_lesson FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
  CONSTRAINT fk_lp_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE course_materials (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id    INT UNSIGNED NOT NULL,
  uploaded_by  INT UNSIGNED NULL,
  title        VARCHAR(180) NOT NULL,
  description  VARCHAR(500) NULL,
  file_path    VARCHAR(255) NOT NULL,
  file_name    VARCHAR(200) NOT NULL,
  file_type    VARCHAR(10)  NOT NULL,
  file_size    INT UNSIGNED NOT NULL DEFAULT 0,
  downloads    INT UNSIGNED NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_materials_course (course_id),
  CONSTRAINT fk_materials_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_materials_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Assignments
-- ---------------------------------------------------------------------
CREATE TABLE assignments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id     INT UNSIGNED NOT NULL,
  title         VARCHAR(180) NOT NULL,
  description   TEXT NULL,
  attachment    VARCHAR(255) NULL,
  attachment_name VARCHAR(200) NULL,
  max_marks     DECIMAL(6,2) NOT NULL DEFAULT 100,
  due_date      DATETIME NOT NULL,
  allow_late    TINYINT(1) NOT NULL DEFAULT 1,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_assignments_course (course_id, due_date),
  CONSTRAINT fk_assignments_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_assignments_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_assign_marks CHECK (max_marks > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE assignment_submissions (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  assignment_id    INT UNSIGNED NOT NULL,
  user_id          INT UNSIGNED NOT NULL,
  submission_text  TEXT NULL,
  file_path        VARCHAR(255) NULL,
  file_name        VARCHAR(200) NULL,
  submitted_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  is_late          TINYINT(1) NOT NULL DEFAULT 0,
  status           ENUM('submitted','graded','returned') NOT NULL DEFAULT 'submitted',
  marks            DECIMAL(6,2) NULL,
  feedback         TEXT NULL,
  graded_by        INT UNSIGNED NULL,
  graded_at        DATETIME NULL,
  UNIQUE KEY uq_submission (assignment_id, user_id),
  KEY idx_submissions_status (status),
  CONSTRAINT fk_sub_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
  CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_sub_grader FOREIGN KEY (graded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Quizzes
-- ---------------------------------------------------------------------
CREATE TABLE quizzes (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id           INT UNSIGNED NOT NULL,
  title               VARCHAR(180) NOT NULL,
  description         TEXT NULL,
  time_limit_minutes  SMALLINT UNSIGNED NOT NULL DEFAULT 15 COMMENT '0 = no limit',
  pass_percentage     TINYINT UNSIGNED NOT NULL DEFAULT 50,
  max_attempts        TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT '0 = unlimited',
  shuffle_questions   TINYINT(1) NOT NULL DEFAULT 0,
  status              ENUM('draft','published') NOT NULL DEFAULT 'draft',
  created_by          INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_quizzes_course (course_id, status),
  CONSTRAINT fk_quizzes_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_quizzes_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_quiz_pass CHECK (pass_percentage BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_questions (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_id      INT UNSIGNED NOT NULL,
  question     TEXT NOT NULL,
  type         ENUM('mcq','true_false') NOT NULL DEFAULT 'mcq',
  points       TINYINT UNSIGNED NOT NULL DEFAULT 1,
  explanation  TEXT NULL,
  sort_order   SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  KEY idx_questions_quiz (quiz_id, sort_order),
  CONSTRAINT fk_questions_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_options (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id  INT UNSIGNED NOT NULL,
  option_text  VARCHAR(500) NOT NULL,
  is_correct   TINYINT(1) NOT NULL DEFAULT 0,
  sort_order   TINYINT UNSIGNED NOT NULL DEFAULT 1,
  KEY idx_options_question (question_id),
  CONSTRAINT fk_options_question FOREIGN KEY (question_id) REFERENCES quiz_questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_attempts (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_id       INT UNSIGNED NOT NULL,
  user_id       INT UNSIGNED NOT NULL,
  started_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_at  DATETIME NULL,
  score         DECIMAL(6,2) NOT NULL DEFAULT 0,
  total_points  DECIMAL(6,2) NOT NULL DEFAULT 0,
  percentage    DECIMAL(5,2) NOT NULL DEFAULT 0,
  passed        TINYINT(1) NOT NULL DEFAULT 0,
  status        ENUM('in_progress','submitted','expired') NOT NULL DEFAULT 'in_progress',
  KEY idx_attempts_user (user_id, quiz_id),
  KEY idx_attempts_quiz (quiz_id, status),
  CONSTRAINT fk_attempts_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
  CONSTRAINT fk_attempts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_answers (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attempt_id      INT UNSIGNED NOT NULL,
  question_id     INT UNSIGNED NOT NULL,
  option_id       INT UNSIGNED NULL,
  is_correct      TINYINT(1) NOT NULL DEFAULT 0,
  points_awarded  DECIMAL(6,2) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_answer (attempt_id, question_id),
  CONSTRAINT fk_answers_attempt FOREIGN KEY (attempt_id) REFERENCES quiz_attempts(id) ON DELETE CASCADE,
  CONSTRAINT fk_answers_question FOREIGN KEY (question_id) REFERENCES quiz_questions(id) ON DELETE CASCADE,
  CONSTRAINT fk_answers_option FOREIGN KEY (option_id) REFERENCES quiz_options(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Certificates & reviews
-- ---------------------------------------------------------------------
CREATE TABLE certificates (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  certificate_code  VARCHAR(40) NOT NULL,
  user_id           INT UNSIGNED NOT NULL,
  course_id         INT UNSIGNED NOT NULL,
  enrollment_id     INT UNSIGNED NULL,
  status            ENUM('valid','revoked') NOT NULL DEFAULT 'valid',
  issued_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_certificate_code (certificate_code),
  UNIQUE KEY uq_certificate_user_course (user_id, course_id),
  CONSTRAINT fk_cert_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cert_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_cert_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reviews (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id   INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  rating      TINYINT UNSIGNED NOT NULL,
  comment     TEXT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_review (course_id, user_id),
  CONSTRAINT fk_reviews_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Communication
-- ---------------------------------------------------------------------
CREATE TABLE announcements (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id   INT UNSIGNED NULL COMMENT 'NULL = platform-wide (admin)',
  user_id     INT UNSIGNED NULL,
  title       VARCHAR(180) NOT NULL,
  body        TEXT NOT NULL,
  audience    ENUM('all','students','instructors') NOT NULL DEFAULT 'all',
  is_pinned   TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_announcements_course (course_id, created_at),
  CONSTRAINT fk_ann_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_ann_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  type        VARCHAR(30) NOT NULL DEFAULT 'system',
  title       VARCHAR(180) NOT NULL,
  message     VARCHAR(500) NULL,
  link        VARCHAR(255) NULL,
  is_read     TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notifications_user (user_id, is_read, created_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE discussions (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id    INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  parent_id    INT UNSIGNED NULL COMMENT 'NULL = thread, otherwise reply',
  title        VARCHAR(180) NULL,
  body         TEXT NOT NULL,
  is_pinned    TINYINT(1) NOT NULL DEFAULT 0,
  is_resolved  TINYINT(1) NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_discussions_course (course_id, parent_id, created_at),
  KEY idx_discussions_parent (parent_id),
  CONSTRAINT fk_disc_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_disc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_disc_parent FOREIGN KEY (parent_id) REFERENCES discussions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Engagement tracking
-- ---------------------------------------------------------------------
CREATE TABLE bookmarks (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  course_id   INT UNSIGNED NOT NULL,
  lesson_id   INT UNSIGNED NULL COMMENT 'NULL = course wishlist',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bookmark (user_id, course_id, lesson_id),
  CONSTRAINT fk_bm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_bm_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_bm_lesson FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE course_views (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  course_id   INT UNSIGNED NOT NULL,
  view_count  INT UNSIGNED NOT NULL DEFAULT 1,
  viewed_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_course_view (user_id, course_id),
  KEY idx_views_recent (user_id, viewed_at),
  CONSTRAINT fk_views_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_views_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE learning_activity (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  activity_type  VARCHAR(30) NOT NULL,
  course_id      INT UNSIGNED NULL,
  reference_id   INT UNSIGNED NULL,
  description    VARCHAR(255) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_activity_user (user_id, created_at),
  KEY idx_activity_type (activity_type),
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NULL,
  action       VARCHAR(60) NOT NULL,
  entity_type  VARCHAR(40) NULL,
  entity_id    INT UNSIGNED NULL,
  details      VARCHAR(1000) NULL,
  ip_address   VARCHAR(45) NULL,
  user_agent   VARCHAR(255) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_user (user_id),
  KEY idx_audit_action (action, created_at),
  KEY idx_audit_ip (ip_address, action, created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  setting_key    VARCHAR(60) PRIMARY KEY,
  setting_value  TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

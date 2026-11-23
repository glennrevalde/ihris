-- =====================================================================
--  G-SMaRT HRIS upgrade to database version 30 (Recruitment and Hiring: vacancies, applicants, applications, interviews, job offers, onboarding; employee document expiry)
--  Target: MySQL 5.5+ / MariaDB 5.5+.  Safe to run more than once; keeps all existing data.
--  Select your HRIS database first (e.g. hris_web), then import this file.
--  Not needed if you simply open the updated site: index.php upgrades the database automatically.
-- =====================================================================
SET NAMES utf8mb4;
SET time_zone = '+08:00';
SET FOREIGN_KEY_CHECKS = 0;

-- job_vacancies
CREATE TABLE IF NOT EXISTS job_vacancies (
  id INT NOT NULL AUTO_INCREMENT,
  vacancy_no VARCHAR(30) NOT NULL,
  title VARCHAR(150) NOT NULL,
  job_id INT NULL COMMENT 'Position (Job Title table)',
  position VARCHAR(100) NULL,
  org_unit_id INT NULL COMMENT 'Department',
  branch_id INT NULL COMMENT 'Company / branch',
  employment_type VARCHAR(30) NOT NULL DEFAULT 'probationary',
  slots INT NOT NULL DEFAULT 1,
  salary_min DECIMAL(12,2) NULL,
  salary_max DECIMAL(12,2) NULL,
  show_salary TINYINT(1) NOT NULL DEFAULT 0,
  work_location VARCHAR(150) NULL,
  description TEXT NULL,
  qualifications TEXT NULL,
  requirements TEXT NULL COMMENT 'Documents asked from the applicants',
  deadline DATE NULL,
  status ENUM('draft','open','closed','filled') NOT NULL DEFAULT 'draft',
  is_public TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Shown on the public careers page while open',
  opened_at DATETIME NULL,
  closed_at DATETIME NULL,
  created_by INT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_vacancy_no (vacancy_no),
  KEY idx_vacancy_status (status, deadline),
  KEY idx_vacancy_unit (org_unit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- applicants
CREATE TABLE IF NOT EXISTS applicants (
  id INT NOT NULL AUTO_INCREMENT,
  applicant_no VARCHAR(30) NOT NULL,
  last_name VARCHAR(60) NOT NULL,
  first_name VARCHAR(60) NOT NULL,
  middle_name VARCHAR(60) NULL,
  suffix VARCHAR(10) NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(40) NULL,
  address VARCHAR(255) NULL,
  birth_date DATE NULL,
  gender ENUM('male','female') NULL,
  civil_status VARCHAR(20) NULL,
  education_level VARCHAR(30) NULL,
  school VARCHAR(150) NULL,
  course VARCHAR(150) NULL,
  year_graduated VARCHAR(10) NULL,
  years_experience DECIMAL(4,1) NULL,
  current_employer VARCHAR(150) NULL,
  current_position VARCHAR(100) NULL,
  skills TEXT NULL COMMENT 'Skills, licenses and certifications',
  expected_salary DECIMAL(12,2) NULL,
  source VARCHAR(30) NULL COMMENT 'careers, referral, walk_in, job_board, social_media, agency, other',
  referred_by VARCHAR(120) NULL,
  remarks VARCHAR(500) NULL,
  employee_id INT NULL COMMENT 'Employee record once hired',
  consent_at DATETIME NULL COMMENT 'Data privacy consent given on the careers page',
  created_by INT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_applicant_no (applicant_no),
  KEY idx_applicant_email (email),
  KEY idx_applicant_name (last_name, first_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- applicant_documents
CREATE TABLE IF NOT EXISTS applicant_documents (
  id INT NOT NULL AUTO_INCREMENT,
  applicant_id INT NOT NULL,
  application_id INT NULL,
  doc_type VARCHAR(30) NOT NULL DEFAULT 'other' COMMENT 'resume, cover_letter, government_id, certificate, transcript, clearance, other',
  title VARCHAR(150) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  file_size INT NOT NULL DEFAULT 0,
  uploaded_by INT NULL COMMENT 'NULL = the applicant (careers page)',
  uploaded_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_appdoc_applicant (applicant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- job_applications
CREATE TABLE IF NOT EXISTS job_applications (
  id INT NOT NULL AUTO_INCREMENT,
  application_no VARCHAR(30) NOT NULL,
  applicant_id INT NOT NULL,
  vacancy_id INT NOT NULL,
  stage ENUM('submitted','screening','shortlisted','interview','offer','hired','rejected','withdrawn') NOT NULL DEFAULT 'submitted',
  applied_at DATETIME NULL,
  stage_at DATETIME NULL COMMENT 'When the application entered its stage',
  cover_letter TEXT NULL,
  screening_notes TEXT NULL,
  screening_rating TINYINT NULL COMMENT '1 to 5',
  recommendation VARCHAR(10) NULL COMMENT 'hire, hold, reject',
  recommendation_notes TEXT NULL,
  recommended_by INT NULL,
  recommended_at DATETIME NULL,
  reject_reason VARCHAR(255) NULL,
  hired_employee_id INT NULL,
  hired_at DATETIME NULL,
  created_by INT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_application_no (application_no),
  UNIQUE KEY uq_application_once (applicant_id, vacancy_id),
  KEY idx_application_stage (vacancy_id, stage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- application_events
CREATE TABLE IF NOT EXISTS application_events (
  id INT NOT NULL AUTO_INCREMENT,
  application_id INT NOT NULL,
  from_stage VARCHAR(20) NULL,
  to_stage VARCHAR(20) NULL,
  event VARCHAR(30) NOT NULL DEFAULT 'stage' COMMENT 'stage, note, interview, evaluation, offer, document, hire',
  note VARCHAR(500) NULL,
  user_id INT NULL,
  created_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_appevent_app (application_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- interviews
CREATE TABLE IF NOT EXISTS interviews (
  id INT NOT NULL AUTO_INCREMENT,
  application_id INT NOT NULL,
  round_name VARCHAR(60) NOT NULL DEFAULT 'Interview',
  scheduled_at DATETIME NOT NULL,
  duration_min INT NOT NULL DEFAULT 60,
  mode ENUM('onsite','phone','video') NOT NULL DEFAULT 'onsite',
  location VARCHAR(255) NULL COMMENT 'Room, address or meeting link',
  status ENUM('scheduled','completed','cancelled','no_show') NOT NULL DEFAULT 'scheduled',
  notes VARCHAR(500) NULL,
  created_by INT NULL,
  created_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_interview_app (application_id),
  KEY idx_interview_when (scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- interview_panel
CREATE TABLE IF NOT EXISTS interview_panel (
  id INT NOT NULL AUTO_INCREMENT,
  interview_id INT NOT NULL,
  user_id INT NOT NULL COMMENT 'Interviewer (user account)',
  rating TINYINT NULL COMMENT '1 to 5',
  recommendation VARCHAR(10) NULL COMMENT 'hire, hold, reject',
  strengths TEXT NULL,
  concerns TEXT NULL,
  evaluated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_panel (interview_id, user_id),
  KEY idx_panel_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- job_offers
CREATE TABLE IF NOT EXISTS job_offers (
  id INT NOT NULL AUTO_INCREMENT,
  offer_no VARCHAR(30) NOT NULL,
  application_id INT NOT NULL,
  position VARCHAR(100) NOT NULL,
  job_id INT NULL,
  org_unit_id INT NULL,
  branch_id INT NULL,
  employment_type VARCHAR(30) NOT NULL DEFAULT 'probationary',
  rate_type ENUM('monthly','daily') NOT NULL DEFAULT 'monthly',
  salary DECIMAL(12,2) NOT NULL DEFAULT 0,
  allowances VARCHAR(255) NULL,
  start_date DATE NULL,
  respond_by DATE NULL,
  terms TEXT NULL,
  status ENUM('draft','sent','accepted','declined','withdrawn') NOT NULL DEFAULT 'draft',
  sent_at DATETIME NULL,
  responded_at DATETIME NULL,
  response_note VARCHAR(255) NULL,
  created_by INT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_offer_no (offer_no),
  KEY idx_offer_app (application_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- onboarding_templates
CREATE TABLE IF NOT EXISTS onboarding_templates (
  id INT NOT NULL AUTO_INCREMENT,
  category VARCHAR(20) NOT NULL DEFAULT 'requirements' COMMENT 'requirements, contract, orientation, equipment, account, other',
  title VARCHAR(150) NOT NULL,
  description VARCHAR(255) NULL,
  due_days INT NOT NULL DEFAULT 0 COMMENT 'Days from the start date (negative = before)',
  needs_document TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'A file is uploaded to the 201 file',
  employee_can_upload TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'The new hire may upload it in My Onboarding',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- onboarding_tasks
CREATE TABLE IF NOT EXISTS onboarding_tasks (
  id INT NOT NULL AUTO_INCREMENT,
  employee_id INT NOT NULL,
  application_id INT NULL,
  template_id INT NULL,
  category VARCHAR(20) NOT NULL DEFAULT 'requirements',
  title VARCHAR(150) NOT NULL,
  description VARCHAR(255) NULL,
  due_date DATE NULL,
  needs_document TINYINT(1) NOT NULL DEFAULT 0,
  employee_can_upload TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('pending','done','waived') NOT NULL DEFAULT 'pending',
  assigned_to INT NULL COMMENT 'User in charge',
  document_id INT NULL COMMENT 'employee_documents row',
  notes VARCHAR(255) NULL,
  completed_at DATETIME NULL,
  completed_by INT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_onb_emp (employee_id, status),
  KEY idx_onb_due (status, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP PROCEDURE IF EXISTS ihris_add_column;
DELIMITER $$
CREATE PROCEDURE ihris_add_column(IN p_table VARCHAR(64), IN p_column VARCHAR(64), IN p_def TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = p_table AND column_name = p_column) THEN
    SET @ihris_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_def);
    PREPARE ihris_stmt FROM @ihris_sql;
    EXECUTE ihris_stmt;
    DEALLOCATE PREPARE ihris_stmt;
  END IF;
END$$
DELIMITER ;

CALL ihris_add_column('employee_documents', 'expires_on', 'DATE NULL COMMENT \'v38: expiry of an ID, clearance, license or contract\'');
CALL ihris_add_column('employee_documents', 'remarks', 'VARCHAR(255) NULL');
CALL ihris_add_column('employee_documents', 'source', 'VARCHAR(20) NULL COMMENT \'v38: hr, employee (My Onboarding), recruitment\'');
DROP PROCEDURE IF EXISTS ihris_add_column;

ALTER TABLE `employee_documents` MODIFY COLUMN `doc_type` ENUM('pre_employment','contract','appraisal','government_id','clearance','memo','resume','certificate','onboarding','other') NOT NULL DEFAULT 'other';

INSERT IGNORE INTO settings (skey, svalue, label, grp, input_type, help, sort_order) VALUES
('careers_enabled','1','Public careers page (job openings and online applications)','recruitment','bool','index.php?p=careers','1'),
('careers_title','Careers','Title of the careers page','recruitment','text','','2'),
('careers_intro','Join our team. Browse the open positions below and apply online.','Introduction of the careers page','recruitment','textarea','','3'),
('careers_privacy','I consent to the collection and processing of my personal information for recruitment purposes, in accordance with the Data Privacy Act of 2012 (RA 10173).','Data privacy consent of the application form','recruitment','textarea','','4'),
('recruitment_notify_email','','E-mail notified of new applications (blank = the HR notification e-mail)','recruitment','text','','5'),
('recruitment_ack_email','1','E-mail the applicant an acknowledgment of the application','recruitment','bool','','6');

DROP PROCEDURE IF EXISTS ihris_seed;
DELIMITER $$
CREATE PROCEDURE ihris_seed()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM `onboarding_templates`) THEN
    INSERT INTO onboarding_templates (category, title, description, due_days, needs_document, employee_can_upload, is_active, sort_order) VALUES
     ('requirements', 'SSS number (E-1 / SS card)', 'Copy of the SSS E-1 form, SS card or UMID', 0, 1, 1, 1, 10),
     ('requirements', 'PhilHealth number (MDR)', 'PhilHealth Member Data Record', 0, 1, 1, 1, 20),
     ('requirements', 'Pag-IBIG MID number', 'Pag-IBIG Member ID / registration slip', 0, 1, 1, 1, 30),
     ('requirements', 'TIN / BIR Form 1902 or 2316', 'TIN card, BIR 1902 for a first job, BIR 2316 of the previous employer', 0, 1, 1, 1, 40),
     ('requirements', 'NBI clearance', 'Valid NBI clearance', 0, 1, 1, 1, 50),
     ('requirements', 'Medical certificate', 'Pre-employment medical examination result', 0, 1, 1, 1, 60),
     ('requirements', 'PSA birth certificate', '', 7, 1, 1, 1, 70),
     ('requirements', 'Diploma / transcript of records', '', 14, 1, 1, 1, 80),
     ('requirements', '2x2 ID pictures', '', 0, 0, 0, 1, 90),
     ('contract', 'Employment contract signed', 'Signed contract filed in the 201 file', 0, 1, 0, 1, 100),
     ('contract', 'Job description acknowledged', '', 0, 0, 0, 1, 110),
     ('orientation', 'Company orientation (policies, code of conduct)', '', 1, 0, 0, 1, 120),
     ('orientation', 'Department orientation with the immediate superior', '', 3, 0, 0, 1, 130),
     ('equipment', 'Company ID issued', '', 3, 0, 0, 1, 140),
     ('equipment', 'Uniform / equipment / tools issued', '', 3, 0, 0, 1, 150),
     ('account', 'Biometric enrollment', 'Register the biometric ID on the device', 0, 0, 0, 1, 160),
     ('account', 'HRIS account (My Workspace)', 'Self-service account for the time clock, payslips and leaves', 0, 0, 0, 1, 170),
     ('account', 'Payroll bank account', 'Bank account / ATM card for the payroll', 7, 0, 0, 1, 180);
  END IF;
END$$
DELIMITER ;
CALL ihris_seed();
DROP PROCEDURE IF EXISTS ihris_seed;


INSERT INTO settings (skey, svalue, label, grp, input_type, sort_order) VALUES ('db_version', '30', 'Database version', 'system', 'hidden', 0)
  ON DUPLICATE KEY UPDATE svalue = GREATEST(svalue + 0, VALUES(svalue) + 0);
SET FOREIGN_KEY_CHECKS = 1;

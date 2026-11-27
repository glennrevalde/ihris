-- =====================================================================
--  G-SMaRT HRIS upgrade to database version 31 (Ladderized approval of leave, overtime, pass slips and undertime: approval levels and approvers per employee, bypass of approval)
--  Target: MySQL 5.5+ / MariaDB 5.5+.  Safe to run more than once; keeps all existing data.
--  Select your HRIS database first (e.g. hris_web), then import this file.
--  Not needed if you simply open the updated site: index.php upgrades the database automatically.
-- =====================================================================
SET NAMES utf8mb4;
SET time_zone = '+08:00';
SET FOREIGN_KEY_CHECKS = 0;

-- employee_approvers
CREATE TABLE IF NOT EXISTS employee_approvers (
  id INT NOT NULL AUTO_INCREMENT,
  employee_id INT NOT NULL COMMENT 'The employee whose requests are approved',
  level TINYINT NOT NULL COMMENT '1 = first approver, up to the highest level',
  approver_id INT NOT NULL COMMENT 'Approver (employee)',
  title VARCHAR(100) NULL COMMENT 'Position the approver signs as (blank = his position)',
  PRIMARY KEY (id),
  UNIQUE KEY uq_emp_level (employee_id, level),
  KEY idx_approver (approver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- request_approvals
CREATE TABLE IF NOT EXISTS request_approvals (
  id INT NOT NULL AUTO_INCREMENT,
  req_type VARCHAR(10) NOT NULL COMMENT 'ot, pass, ut',
  request_id INT NOT NULL,
  level TINYINT NOT NULL,
  approver_id INT NULL COMMENT 'Approver (employee)',
  approver_user_id INT NULL,
  approver_name VARCHAR(150) NULL,
  approver_title VARCHAR(100) NULL,
  approver_email VARCHAR(150) NULL,
  can_bypass TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Highest level with Allow bypass of approval',
  status ENUM('waiting','pending','approved','rejected','bypassed','cancelled') NOT NULL DEFAULT 'waiting',
  remarks VARCHAR(255) NULL,
  acted_by INT NULL COMMENT 'User who acted (the approver, or HR on his behalf)',
  acted_at DATETIME NULL,
  created_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_req (req_type, request_id),
  KEY idx_user (approver_user_id, status)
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

CALL ihris_add_column('employees', 'approval_levels', 'TINYINT NOT NULL DEFAULT 1 COMMENT \'v40: number of approvers of the leave, overtime, pass slips and undertime\'');
CALL ihris_add_column('employees', 'approval_bypass', 'TINYINT(1) NOT NULL DEFAULT 0 COMMENT \'v40: the highest approver may approve at once\'');
CALL ihris_add_column('overtime_requests', 'approval_levels', 'TINYINT NOT NULL DEFAULT 0 COMMENT \'v40: 0 = single approval (team / HR), else the levels of request_approvals\'');
CALL ihris_add_column('overtime_requests', 'current_level', 'TINYINT NOT NULL DEFAULT 0');
CALL ihris_add_column('pass_slips', 'approval_levels', 'TINYINT NOT NULL DEFAULT 0 COMMENT \'v40: 0 = single approval, else the levels of request_approvals\'');
CALL ihris_add_column('pass_slips', 'current_level', 'TINYINT NOT NULL DEFAULT 0');
CALL ihris_add_column('undertime_apps', 'approval_levels', 'TINYINT NOT NULL DEFAULT 0 COMMENT \'v40: 0 = single approval, else the levels of request_approvals\'');
CALL ihris_add_column('undertime_apps', 'current_level', 'TINYINT NOT NULL DEFAULT 0');
CALL ihris_add_column('leave_approval_steps', 'approver_title', 'VARCHAR(100) NULL COMMENT \'v40: position of the approver (ladder)\'');
CALL ihris_add_column('leave_approval_steps', 'can_bypass', 'TINYINT(1) NOT NULL DEFAULT 0 COMMENT \'v40: highest level with Allow bypass of approval\'');
CALL ihris_add_column('leave_approval_steps', 'acted_by', 'INT NULL COMMENT \'v40: user who acted (the approver, or HR on his behalf)\'');
DROP PROCEDURE IF EXISTS ihris_add_column;

ALTER TABLE `leave_approval_steps` MODIFY COLUMN `approver_role` ENUM('supervisor','dept_head','hr','approver') NOT NULL;
ALTER TABLE `leave_approval_steps` MODIFY COLUMN `status` ENUM('waiting','pending','approved','returned','disallowed','skipped','cancelled','bypassed') NOT NULL DEFAULT 'waiting';


INSERT INTO settings (skey, svalue, label, grp, input_type, sort_order) VALUES ('db_version', '31', 'Database version', 'system', 'hidden', 0)
  ON DUPLICATE KEY UPDATE svalue = GREATEST(svalue + 0, VALUES(svalue) + 0);
SET FOREIGN_KEY_CHECKS = 1;

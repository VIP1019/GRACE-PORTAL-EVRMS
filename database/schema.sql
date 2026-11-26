-- EVRMS schema (MySQL 8 / MariaDB 10.4+ compatible). Run: mysql -u root < database/schema.sql
CREATE DATABASE IF NOT EXISTS evrms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE evrms;

CREATE TABLE role (role_id TINYINT UNSIGNED PRIMARY KEY, role_name VARCHAR(40) NOT NULL UNIQUE);

CREATE TABLE user_account (
  user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role_id TINYINT UNSIGNED NOT NULL,
  full_name VARCHAR(150) NULL,
  account_status ENUM('unverified','active','disabled','locked') NOT NULL DEFAULT 'active',
  failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (role_id) REFERENCES role(role_id)
) ENGINE=InnoDB;

CREATE TABLE college (
  college_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  college_code VARCHAR(15) NOT NULL UNIQUE,
  college_name VARCHAR(150) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE program (
  program_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  college_id INT UNSIGNED NOT NULL,
  program_name VARCHAR(150) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (college_id, program_name),
  FOREIGN KEY (college_id) REFERENCES college(college_id)
) ENGINE=InnoDB;

CREATE TABLE file_asset (
  file_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  original_name VARCHAR(255) NOT NULL,
  stored_name CHAR(40) NOT NULL UNIQUE,
  storage_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  sha256 CHAR(64) NOT NULL,
  uploaded_by INT UNSIGNED NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (uploaded_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE volunteer (
  volunteer_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  volunteer_code VARCHAR(20) NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  first_name VARCHAR(80) NOT NULL,
  middle_name VARCHAR(80) NULL,
  last_name VARCHAR(80) NOT NULL,
  suffix VARCHAR(10) NULL,
  contact_number VARCHAR(20) NOT NULL,
  email VARCHAR(190) NOT NULL,
  birth_date DATE NULL,
  address VARCHAR(255) NULL,
  emergency_name VARCHAR(120) NULL,
  emergency_contact VARCHAR(20) NULL,
  photo_file_id INT UNSIGNED NULL,
  cover_file_id INT UNSIGNED NULL,
  volunteer_type ENUM('student','non_teaching') NOT NULL,
  college_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NULL,
  student_number VARCHAR(30) NULL,
  year_level TINYINT UNSIGNED NULL,
  designation VARCHAR(120) NULL,
  office_unit VARCHAR(120) NULL,
  registration_status ENUM('draft','pending','needs_correction','accepted','rejected') NOT NULL DEFAULT 'accepted',
  active_status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  status_remark VARCHAR(500) NULL,
  privacy_consent_at DATETIME NULL,
  submitted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES user_account(user_id),
  FOREIGN KEY (college_id) REFERENCES college(college_id),
  FOREIGN KEY (program_id) REFERENCES program(program_id),
  FOREIGN KEY (photo_file_id) REFERENCES file_asset(file_id),
  INDEX idx_filter (college_id, volunteer_type, year_level, registration_status, active_status),
  INDEX idx_name (last_name, first_name)
) ENGINE=InnoDB;

CREATE TABLE volunteer_status_history (
  history_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  volunteer_id INT UNSIGNED NOT NULL,
  old_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NOT NULL,
  remark VARCHAR(500) NULL,
  changed_by INT UNSIGNED NOT NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (volunteer_id) REFERENCES volunteer(volunteer_id),
  FOREIGN KEY (changed_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE skill_category (category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, category_name VARCHAR(80) NOT NULL UNIQUE) ENGINE=InnoDB;

CREATE TABLE skill (
  skill_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  skill_name VARCHAR(100) NOT NULL UNIQUE,
  description VARCHAR(300) NULL,
  approval_status ENUM('approved','suggested') NOT NULL DEFAULT 'approved',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (category_id) REFERENCES skill_category(category_id)
) ENGINE=InnoDB;

CREATE TABLE volunteer_skill (
  volunteer_skill_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  volunteer_id INT UNSIGNED NOT NULL,
  skill_id INT UNSIGNED NOT NULL,
  proficiency ENUM('beginner','intermediate','advanced') NOT NULL,
  experience_notes VARCHAR(500) NULL,
  contribution_areas VARCHAR(500) NULL,
  verification_status ENUM('claimed','supported','verified') NOT NULL DEFAULT 'claimed',
  verified_by INT UNSIGNED NULL,
  verified_at DATETIME NULL,
  UNIQUE (volunteer_id, skill_id),
  FOREIGN KEY (volunteer_id) REFERENCES volunteer(volunteer_id),
  FOREIGN KEY (skill_id) REFERENCES skill(skill_id),
  FOREIGN KEY (verified_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE training (
  training_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  provider VARCHAR(200) NULL,
  UNIQUE (title, provider)
) ENGINE=InnoDB;

CREATE TABLE training_skill (
  training_id INT UNSIGNED NOT NULL,
  skill_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (training_id, skill_id),
  FOREIGN KEY (training_id) REFERENCES training(training_id),
  FOREIGN KEY (skill_id) REFERENCES skill(skill_id)
) ENGINE=InnoDB;

CREATE TABLE volunteer_training (
  volunteer_training_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  volunteer_id INT UNSIGNED NOT NULL,
  training_id INT UNSIGNED NOT NULL,
  training_date DATE NULL,
  training_year SMALLINT UNSIGNED NOT NULL,
  verification_status ENUM('unverified','verified','rejected') NOT NULL DEFAULT 'unverified',
  verified_by INT UNSIGNED NULL,
  remark VARCHAR(300) NULL,
  file_id INT UNSIGNED NULL,
  FOREIGN KEY (volunteer_id) REFERENCES volunteer(volunteer_id),
  FOREIGN KEY (training_id) REFERENCES training(training_id),
  FOREIGN KEY (verified_by) REFERENCES user_account(user_id),
  FOREIGN KEY (file_id) REFERENCES file_asset(file_id)
) ENGINE=InnoDB;

CREATE TABLE volunteer_availability (
  availability_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  volunteer_id INT UNSIGNED NOT NULL,
  day_of_week TINYINT UNSIGNED NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  FOREIGN KEY (volunteer_id) REFERENCES volunteer(volunteer_id)
) ENGINE=InnoDB;

CREATE TABLE extension_activity (
  activity_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_code VARCHAR(20) NOT NULL UNIQUE,
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  college_id INT UNSIGNED NULL,
  team_lead_user_id INT UNSIGNED NULL,
  team_lead_volunteer_id INT UNSIGNED NULL,
  team_lead_name VARCHAR(150) NULL,
  venue VARCHAR(255) NULL,
  cover_file_id INT UNSIGNED NULL,
  cert_file_id INT UNSIGNED NULL,
  cert_name_x TINYINT UNSIGNED NOT NULL DEFAULT 50,
  cert_name_y TINYINT UNSIGNED NOT NULL DEFAULT 50,
  cert_name_size TINYINT UNSIGNED NOT NULL DEFAULT 44,
  cert_name_color VARCHAR(10) NOT NULL DEFAULT '#2D030B',
  volunteers_needed SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  allow_applications TINYINT(1) NOT NULL DEFAULT 0,
  instructions TEXT NULL,
  status ENUM('draft','open','ongoing','completed','cancelled','postponed') NOT NULL DEFAULT 'draft',
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (college_id) REFERENCES college(college_id),
  FOREIGN KEY (team_lead_user_id) REFERENCES user_account(user_id),
  FOREIGN KEY (team_lead_volunteer_id) REFERENCES volunteer(volunteer_id),
  FOREIGN KEY (cover_file_id) REFERENCES file_asset(file_id),
  FOREIGN KEY (created_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE activity_session (
  session_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  start_time TIME NULL,
  end_time TIME NULL,
  FOREIGN KEY (activity_id) REFERENCES extension_activity(activity_id)
) ENGINE=InnoDB;

CREATE TABLE activity_requirement (
  requirement_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activity_id INT UNSIGNED NOT NULL,
  skill_id INT UNSIGNED NOT NULL,
  min_proficiency ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  volunteers_needed SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE (activity_id, skill_id),
  FOREIGN KEY (activity_id) REFERENCES extension_activity(activity_id),
  FOREIGN KEY (skill_id) REFERENCES skill(skill_id)
) ENGINE=InnoDB;

CREATE TABLE volunteer_assignment (
  assignment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  volunteer_id INT UNSIGNED NOT NULL,
  activity_id INT UNSIGNED NOT NULL,
  assigned_role VARCHAR(100) NOT NULL DEFAULT 'Volunteer',
  source ENUM('assigned','applied') NOT NULL DEFAULT 'assigned',
  status ENUM('pending','assigned','accepted','declined','completed','cancelled') NOT NULL DEFAULT 'assigned',
  remarks VARCHAR(500) NULL,
  assigned_by INT UNSIGNED NULL,
  assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (volunteer_id, activity_id),
  FOREIGN KEY (volunteer_id) REFERENCES volunteer(volunteer_id),
  FOREIGN KEY (activity_id) REFERENCES extension_activity(activity_id),
  FOREIGN KEY (assigned_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE attendance (
  attendance_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  assignment_id INT UNSIGNED NOT NULL,
  session_id INT UNSIGNED NOT NULL,
  status ENUM('present','late','absent','excused') NOT NULL,
  time_in TIME NULL,
  time_out TIME NULL,
  remarks VARCHAR(300) NULL,
  recorded_by INT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (assignment_id, session_id),
  FOREIGN KEY (assignment_id) REFERENCES volunteer_assignment(assignment_id),
  FOREIGN KEY (session_id) REFERENCES activity_session(session_id),
  FOREIGN KEY (recorded_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE activity_progress (
  progress_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  assignment_id INT UNSIGNED NOT NULL,
  progress_status ENUM('not_started','in_progress','completed') NOT NULL,
  percent_complete TINYINT UNSIGNED NULL,
  note VARCHAR(500) NULL,
  recorded_by INT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (assignment_id) REFERENCES volunteer_assignment(assignment_id),
  FOREIGN KEY (recorded_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE certificate (
  certificate_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  volunteer_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  issuer VARCHAR(200) NOT NULL,
  issued_date DATE NOT NULL,
  volunteer_training_id INT UNSIGNED NULL,
  activity_id INT UNSIGNED NULL,
  file_id INT UNSIGNED NOT NULL,
  uploaded_by INT UNSIGNED NOT NULL,
  FOREIGN KEY (volunteer_id) REFERENCES volunteer(volunteer_id),
  FOREIGN KEY (volunteer_training_id) REFERENCES volunteer_training(volunteer_training_id),
  FOREIGN KEY (activity_id) REFERENCES extension_activity(activity_id),
  FOREIGN KEY (file_id) REFERENCES file_asset(file_id),
  FOREIGN KEY (uploaded_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE announcement (
  announcement_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  body TEXT NOT NULL,
  activity_id INT UNSIGNED NULL,
  audience ENUM('all','accepted','activity') NOT NULL DEFAULT 'accepted',
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (activity_id) REFERENCES extension_activity(activity_id),
  FOREIGN KEY (created_by) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE notification (
  notification_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL,
  title VARCHAR(200) NOT NULL,
  body VARCHAR(500) NULL,
  link VARCHAR(255) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  emailed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, is_read),
  FOREIGN KEY (user_id) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE message (
  message_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sender_id INT UNSIGNED NOT NULL,
  recipient_id INT UNSIGNED NOT NULL,
  subject VARCHAR(200) NOT NULL,
  body TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (sender_id) REFERENCES user_account(user_id),
  FOREIGN KEY (recipient_id) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  audit_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(60) NOT NULL,
  entity_id INT UNSIGNED NULL,
  old_values TEXT NULL,
  new_values TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (entity, entity_id)
) ENGINE=InnoDB;

CREATE TABLE report_log (
  report_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  report_name VARCHAR(80) NOT NULL,
  filters TEXT NULL,
  format ENUM('view','csv','pdf') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES user_account(user_id)
) ENGINE=InnoDB;

CREATE TABLE system_setting (
  setting_key VARCHAR(60) PRIMARY KEY,
  setting_value VARCHAR(500) NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- Seed data ----------
INSERT INTO role VALUES (1,'Extension Coordinator'),(2,'Extension Office Personnel'),(3,'Volunteer');
INSERT INTO college (college_code,college_name,is_enabled) VALUES
 ('CCMS','College of Computing and Multimedia Studies (Main Campus, Daet)',1),
 ('CAS','College of Arts and Sciences (Main Campus, Daet)',1),
 ('CBPA','College of Business and Public Administration (Main Campus, Daet)',1),
 ('COE','College of Engineering (Main Campus, Daet)',1),
 ('GS','Graduate School (Main Campus, Daet)',1),
 ('COED','College of Education (Abaño Campus, Daet)',1),
 ('CFAST','College of Fisheries, Aquatic Sciences, and Technology (Mercedes Campus)',1),
 ('CANR','College of Agriculture and Natural Resources (Labo Campus)',1),
 ('CTT','College of Trades and Technology (Jose Panganiban Campus)',1),
 ('RJACEC','Ret. Judge Antonio C. Entienza Campus (Sta. Elena)',1);
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Information Technology' FROM college WHERE college_code='CCMS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Information Systems' FROM college WHERE college_code='CCMS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Master in Information Technology' FROM college WHERE college_code='CCMS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Development Communication' FROM college WHERE college_code='CAS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Applied Mathematics' FROM college WHERE college_code='CAS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Psychology' FROM college WHERE college_code='CAS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Biology' FROM college WHERE college_code='CAS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Arts in English Language Studies' FROM college WHERE college_code='CAS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Arts in History' FROM college WHERE college_code='CAS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Arts in Sociology' FROM college WHERE college_code='CAS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Public Administration' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Hospitality Management' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Accountancy' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Office Administration' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Entrepreneurship' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Business Administration Major in Business Economics' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Business Administration Major in Marketing Management' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Business Administration Major in Human Resource Management' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Business Administration Major in Financial Management' FROM college WHERE college_code='CBPA';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Civil Engineering' FROM college WHERE college_code='COE';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Electrical Engineering' FROM college WHERE college_code='COE';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Mechanical Engineering' FROM college WHERE college_code='COE';
INSERT INTO program (college_id,program_name) SELECT college_id,'Doctor in Business Administration' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Doctor of Public Administration' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Doctor of Education' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Master in Business Administration' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Master in Public Administration' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Master in Management Major in Educational Planning and Management' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Master in Management Major in Human Resource Management' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Master of Arts in Education Major in Educational Leadership and Management' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Master of Arts in Education Major in Teaching Filipino Language' FROM college WHERE college_code='GS';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Secondary Education Major in English' FROM college WHERE college_code='COED';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Secondary Education Major in Filipino' FROM college WHERE college_code='COED';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Secondary Education Major in Mathematics' FROM college WHERE college_code='COED';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Secondary Education Major in Science' FROM college WHERE college_code='COED';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Secondary Education Major in Social Studies' FROM college WHERE college_code='COED';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Elementary Education' FROM college WHERE college_code='COED';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Technology and Livelihood Education' FROM college WHERE college_code='COED';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Physical Education' FROM college WHERE college_code='COED';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Fisheries' FROM college WHERE college_code='CFAST';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Agriculture Major in Crop Science' FROM college WHERE college_code='CANR';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Agriculture Major in Animal Science' FROM college WHERE college_code='CANR';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Environmental Science' FROM college WHERE college_code='CANR';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Agricultural and Biosystems Engineering' FROM college WHERE college_code='CANR';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Agricultural Technology' FROM college WHERE college_code='CANR';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Technical-Vocational Teacher Education Major in Garments and Fashion Design' FROM college WHERE college_code='CTT';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Technical-Vocational Teacher Education Major in Food and Service Management' FROM college WHERE college_code='CTT';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Technical-Vocational Teacher Education Major in Automotive Technology' FROM college WHERE college_code='CTT';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Technical-Vocational Teacher Education Major in Electrical Technology' FROM college WHERE college_code='CTT';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Industrial Technology Major in Electrical Technology' FROM college WHERE college_code='CTT';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Industrial Technology Major in Computer Technology' FROM college WHERE college_code='CTT';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Industrial Technology Major in Electronics Technology' FROM college WHERE college_code='CTT';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Secondary Education Major in English' FROM college WHERE college_code='RJACEC';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Secondary Education Major in Mathematics' FROM college WHERE college_code='RJACEC';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Elementary Education' FROM college WHERE college_code='RJACEC';
INSERT INTO program (college_id,program_name) SELECT college_id,'Bachelor of Science in Entrepreneurship' FROM college WHERE college_code='RJACEC';
INSERT INTO skill_category (category_name) VALUES ('Technical'),('Creative / Media'),('Communication & Teaching'),('Organization');
INSERT INTO skill (category_id,skill_name) VALUES
 (1,'Programming'),(1,'Web Development'),(1,'Computer Troubleshooting'),
 (2,'Graphic Design'),(2,'Photography'),(2,'Video Editing'),
 (3,'Documentation'),(3,'Teaching or Training'),(3,'Communication'),
 (4,'Event Organization');
INSERT INTO system_setting VALUES ('allow_personnel_accept','0',NULL,NOW());

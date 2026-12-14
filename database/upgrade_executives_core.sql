-- ระยะ 2: เลือกฐานข้อมูลเดิมใน phpMyAdmin แล้ว Import ไฟล์นี้ครั้งเดียว
-- เพิ่มเฉพาะตารางใหม่ ไม่แก้หรือลบ users / ทะเบียนลาเดิม
SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;

CREATE TABLE executives (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(200) NOT NULL,
 national_id CHAR(13) NULL,
 position_number VARCHAR(50) NOT NULL DEFAULT '',
 position_type VARCHAR(200) NOT NULL DEFAULT '',
 job_title VARCHAR(200) NOT NULL DEFAULT '',
 position_level VARCHAR(200) NOT NULL DEFAULT '',
 org_id BIGINT UNSIGNED NULL,
 org_ass_id BIGINT UNSIGNED NULL,
 birth_date DATE NULL,
 service_start_date DATE NULL,
 department_start_date DATE NULL,
 position_start_date DATE NULL,
 level_start_date DATE NULL,
 retirement_date DATE NULL,
 previous_level_start_date DATE NULL,
 previous_position_type VARCHAR(200) NOT NULL DEFAULT '',
 previous_position_level VARCHAR(200) NOT NULL DEFAULT '',
 education_text TEXT NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_executive_national_id(national_id),
 INDEX ix_executive_name(full_name),
 INDEX ix_executive_active(active,id),
 FOREIGN KEY(org_id) REFERENCES reference_values(id),
 FOREIGN KEY(org_ass_id) REFERENCES reference_values(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 FOREIGN KEY(updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE executive_career_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 executive_id BIGINT UNSIGNED NOT NULL,
 movement_date DATE NULL,
 movement_type VARCHAR(200) NOT NULL DEFAULT '',
 job_title VARCHAR(200) NOT NULL DEFAULT '',
 position_level VARCHAR(200) NOT NULL DEFAULT '',
 position_number VARCHAR(50) NOT NULL DEFAULT '',
 org_label VARCHAR(200) NOT NULL DEFAULT '',
 department_label VARCHAR(200) NOT NULL DEFAULT '',
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(executive_id) REFERENCES executives(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 FOREIGN KEY(updated_by) REFERENCES users(id),
 INDEX ix_executive_career(executive_id,movement_date,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

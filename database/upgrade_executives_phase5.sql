-- Import ครั้งเดียวหลังระยะ 4 ไม่แก้ข้อมูลบุคคลหรือทะเบียนลาเดิม
SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;
CREATE TABLE executive_position_groups (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(200) NOT NULL,
 layout ENUM('deputy','legal','internal','expert') NOT NULL,
 sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(created_by) REFERENCES users(id),
 FOREIGN KEY(updated_by) REFERENCES users(id),
 INDEX ix_executive_group_order(active,sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE executive_positions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 group_id BIGINT UNSIGNED NOT NULL,
 unit_label VARCHAR(200) NOT NULL DEFAULT '',
 management_title VARCHAR(200) NOT NULL,
 job_title VARCHAR(200) NOT NULL DEFAULT '',
 position_level VARCHAR(200) NOT NULL DEFAULT '',
 position_number VARCHAR(50) NOT NULL DEFAULT '',
 specialization VARCHAR(200) NOT NULL DEFAULT '',
 affiliation VARCHAR(200) NOT NULL DEFAULT '',
 holder_id BIGINT UNSIGNED NULL,
 acting_id BIGINT UNSIGNED NULL,
 holder_display_title VARCHAR(200) NOT NULL DEFAULT '',
 acting_display_title VARCHAR(200) NOT NULL DEFAULT '',
 acting_label VARCHAR(100) NOT NULL DEFAULT 'รักษาการ',
 vacancy_date DATE NULL,
 note TEXT NOT NULL,
 sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(group_id) REFERENCES executive_position_groups(id),
 FOREIGN KEY(holder_id) REFERENCES executives(id),
 FOREIGN KEY(acting_id) REFERENCES executives(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 FOREIGN KEY(updated_by) REFERENCES users(id),
 INDEX ix_executive_position_order(group_id,active,sort_order,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

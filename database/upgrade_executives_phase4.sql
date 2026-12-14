-- สำรองฐานข้อมูลก่อน และ Import ครั้งเดียวหลังระยะ 3
SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE executive_education_history ADD COLUMN note TEXT NULL;
ALTER TABLE executive_career_history ADD COLUMN note TEXT NULL;

-- เก็บเฉพาะ JPEG ที่ย่อและบีบอัดแล้ว ไม่มีไฟล์ต้นฉบับหรือ public upload directory
CREATE TABLE executive_photos (
 executive_id BIGINT UNSIGNED PRIMARY KEY,
 photo_data MEDIUMBLOB NOT NULL,
 byte_size INT UNSIGNED NOT NULL,
 width SMALLINT UNSIGNED NOT NULL,
 height SMALLINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(executive_id) REFERENCES executives(id),
 FOREIGN KEY(updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- หนึ่งแฟ้มลาเป็นของบุคคลเดียว ไม่เชื่อมให้หลายผู้บริหารโดยเผลอ
CREATE TABLE executive_leave_links (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 executive_id BIGINT UNSIGNED NOT NULL,
 case_id BIGINT UNSIGNED NOT NULL,
 include_in_report TINYINT(1) NOT NULL DEFAULT 1,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_executive_link_case(case_id),
 INDEX ix_executive_links(executive_id,id),
 FOREIGN KEY(executive_id) REFERENCES executives(id),
 FOREIGN KEY(case_id) REFERENCES leave_cases(id) ON DELETE CASCADE,
 FOREIGN KEY(created_by) REFERENCES users(id),
 FOREIGN KEY(updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

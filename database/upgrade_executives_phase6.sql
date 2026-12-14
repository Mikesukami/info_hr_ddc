-- สำรอง DB แล้ว Import ครั้งเดียวหลังระยะ 5
SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE executives ADD COLUMN report_sequence INT UNSIGNED NOT NULL DEFAULT 0;
CREATE TABLE executive_report_versions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 executive_id BIGINT UNSIGNED NOT NULL,
 version_no INT UNSIGNED NOT NULL,
 title VARCHAR(200) NOT NULL,
 as_of DATE NOT NULL,
 source_revision INT UNSIGNED NOT NULL,
 content_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 report_payload MEDIUMTEXT NOT NULL,
 photo_data MEDIUMBLOB NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_executive_report_number(executive_id,version_no),
 UNIQUE KEY uq_executive_report_content(executive_id,content_hash),
 FOREIGN KEY(executive_id) REFERENCES executives(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 INDEX ix_executive_report_created(executive_id,created_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

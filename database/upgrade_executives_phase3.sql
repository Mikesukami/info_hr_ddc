-- สำหรับผู้ที่ติดตั้ง executives ระยะ 2 แล้ว: Import ครั้งเดียวในฐานข้อมูลเดิม
-- ย้ายข้อความการศึกษาเดิมเป็นหนึ่งรายการ โดยไม่เดาแยกบรรทัด/ระดับ
SET NAMES utf8mb4 COLLATE utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS executive_education_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 executive_id BIGINT UNSIGNED NOT NULL,
 description TEXT NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(executive_id) REFERENCES executives(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 FOREIGN KEY(updated_by) REFERENCES users(id),
 INDEX ix_executive_education(executive_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

START TRANSACTION;
INSERT INTO executive_education_history(executive_id,description,created_by,updated_by,created_at,updated_at)
 SELECT x.id,x.education_text,x.created_by,x.updated_by,x.created_at,x.updated_at
 FROM executives x
 WHERE TRIM(x.education_text)<>''
 AND NOT EXISTS (
  SELECT 1 FROM executive_education_history e
  WHERE e.executive_id=x.id AND BINARY e.description=BINARY x.education_text
 );

-- ล้างสำเนาเดิมเฉพาะเมื่อมีข้อความครบตรงกันในตารางใหม่แล้ว
-- เพื่อให้แก้/ลบประวัติแล้วไม่มีข้อความเก่าซ่อนค้างในตารางบุคคล
UPDATE executives x
 JOIN executive_education_history e
 ON e.executive_id=x.id AND BINARY e.description=BINARY x.education_text
 SET x.education_text=''
 WHERE TRIM(x.education_text)<>'';
COMMIT;

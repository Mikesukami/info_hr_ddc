-- Apply once after upgrade_executives_phase6.sql. This step retains existing image bytes.
-- Run app/migrate_executive_photo_files.php --apply afterwards to move legacy photos.
ALTER TABLE executive_photos
 MODIFY COLUMN photo_data MEDIUMBLOB NULL,
 ADD COLUMN photo_file VARCHAR(48) CHARACTER SET ascii NULL AFTER photo_data;

ALTER TABLE executive_report_versions
 ADD COLUMN photo_file VARCHAR(48) CHARACTER SET ascii NULL AFTER photo_data;

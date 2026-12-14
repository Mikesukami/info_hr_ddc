<?php
declare(strict_types=1);
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}
if ($argc > 2 || ($argc === 2 && $argv[1] !== "--apply")) {
    fwrite(STDERR, "Usage: php app/migrate_executive_photo_files.php [--apply]\n");
    exit(1);
}

define("APP_ENTRY", true);
require __DIR__ . "/bootstrap.php";
require __DIR__ . "/executive_photo_storage.php";
session_destroy();

$targets = [
    "profiles" => ["executive_photos", "executive_id"],
    "reports" => ["executive_report_versions", "id"],
];

try {
    foreach ($targets as [$table]) executive_photo_require_files($table);
    foreach ($targets as $type => [$table, $primaryKey]) {
        $pending = (int) query("SELECT COUNT(*) FROM $table WHERE photo_data IS NOT NULL")->fetchColumn();
        if ($argc === 1) {
            echo "$type: $pending legacy photos pending\n";
            continue;
        }

        $moved = 0;
        $lastId = 0;
        while ($batch = rows("SELECT $primaryKey AS photo_id,executive_id FROM $table
            WHERE $primaryKey>? AND photo_data IS NOT NULL ORDER BY $primaryKey LIMIT 100", [$lastId])) {
            foreach ($batch as $item) {
                $lastId = (int) $item["photo_id"];
                $executiveId = (int) $item["executive_id"];
                try {
                    $moved += (int) executive_photo_transaction(function (array &$created) use ($table, $primaryKey, $lastId, $executiveId, $type): bool {
                        if (!row("SELECT id FROM executives WHERE id=? FOR UPDATE", [$executiveId])) return false;
                        $record = row("SELECT * FROM $table WHERE $primaryKey=? FOR UPDATE", [$lastId]);
                        if (!$record || $record["photo_data"] === null) return false;

                        $bytes = $record["photo_data"];
                        $info = @getimagesizefromstring($bytes);
                        if (!$info || $info[2] !== IMAGETYPE_JPEG || strlen($bytes) > 102400) {
                            throw new ValidationException("Invalid legacy JPEG");
                        }
                        $key = $record["photo_file"] ?? executive_photo_write($bytes, $type, $created);
                        if (executive_photo_bytes(["photo_file" => $key], $type) !== $bytes) {
                            throw new ValidationException("File differs from legacy JPEG");
                        }
                        query("UPDATE $table SET photo_file=?,photo_data=NULL WHERE $primaryKey=?", [$key, $lastId]);
                        return true;
                    });
                } catch (Throwable $error) {
                    throw new RuntimeException("$type #$lastId: " . $error->getMessage(), 0, $error);
                }
            }
        }
        echo "$type: $moved photos moved\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}

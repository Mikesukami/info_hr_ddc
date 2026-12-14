<?php
declare(strict_types=1);
defined("APP_ENTRY") || exit();

function executive_photo_files_ready(string $table): bool
{
    return (bool) row("SELECT column_name FROM information_schema.columns
        WHERE table_schema=DATABASE() AND table_name=? AND column_name='photo_file'", [$table]);
}

function executive_photo_require_files(string $table): void
{
    if (!executive_photo_files_ready($table)) {
        throw new ValidationException("กรุณานำเข้า database/upgrade_executive_photo_files.sql ก่อนบันทึกรูปลงโฟลเดอร์");
    }
}

function executive_photo_path(string $key, string $type): string
{
    if (!in_array($type, ["profiles", "reports"], true) ||
        !preg_match('~\A' . $type . '/[a-f0-9]{32}\.jpg\z~', $key)) {
        throw new ValidationException("ชื่อไฟล์รูปผู้บริหารไม่ถูกต้อง");
    }
    return __DIR__ . "/../storage/uploads/executives/" . $key;
}

function executive_photo_bytes(array $record, string $type): string
{
    $key = $record["photo_file"] ?? null;
    $bytes = $key === null ? ($record["photo_data"] ?? null)
        : @file_get_contents(executive_photo_path($key, $type), false, null, 0, 102401);
    if (!is_string($bytes) || $bytes === "" || strlen($bytes) > 102400) {
        throw new ValidationException("ไม่พบรูปผู้บริหารหรือข้อมูลรูปไม่สมบูรณ์");
    }
    return $bytes;
}

/** Caller holds a transaction until the file has been read. */
function executive_photo_read_profile(int $id): ?string
{
    $photo = row("SELECT * FROM executive_photos WHERE executive_id=? LOCK IN SHARE MODE", [$id]);
    return $photo ? executive_photo_bytes($photo, "profiles") : null;
}

/** Each write gets its own filename so rollback never overwrites a committed image. */
function executive_photo_write(string $bytes, string $type, array &$created): string
{
    $key = $type . "/" . bin2hex(random_bytes(16)) . ".jpg";
    $path = executive_photo_path($key, $type);
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new ValidationException("สร้างโฟลเดอร์รูปไม่สำเร็จ กรุณาตรวจสิทธิ์เขียน storage/uploads");
    }
    $file = @fopen($path, "xb");
    if (!$file) throw new ValidationException("เปิดไฟล์เพื่อบันทึกรูปไม่สำเร็จ กรุณาตรวจสิทธิ์เขียนโฟลเดอร์รูป");
    $created[] = $key;
    try {
        $written = @fwrite($file, $bytes);
        $flushed = @fflush($file);
    } finally {
        $closed = @fclose($file);
    }
    if ($written !== strlen($bytes) || !$flushed || !$closed) {
        throw new ValidationException("บันทึกไฟล์รูปไม่ครบ กรุณาตรวจพื้นที่และสิทธิ์เขียนโฟลเดอร์รูป");
    }
    return $key;
}

function executive_photo_remove_file(?string $key): void
{
    if ($key === null) return;
    try {
        $path = executive_photo_path($key, explode("/", $key, 2)[0]);
        if (is_file($path) && !@unlink($path)) error_log("Could not remove executive photo: " . $key);
    } catch (ValidationException) {
        error_log("Ignored invalid executive photo key during cleanup");
    }
}

function executive_photo_transaction(callable $callback): mixed
{
    $created = [];
    $removed = [];
    try {
        $result = transaction(function () use ($callback, &$created, &$removed) {
            return $callback($created, $removed);
        });
    } catch (Throwable $error) {
        foreach ($created as $key) executive_photo_remove_file($key);
        throw $error;
    }
    foreach ($removed as $key) executive_photo_remove_file($key);
    return $result;
}

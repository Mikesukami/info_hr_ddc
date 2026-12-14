<?php
// รูปและการเชื่อมแฟ้มผู้บริหาร
declare(strict_types=1);
defined("APP_ENTRY") || exit();
require_once __DIR__ . "/executive_photo_storage.php";

function executive_phase4_ready(): bool
{
    return (int) query(
        "SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema=DATABASE()
         AND table_name IN ('executive_photos','executive_leave_links')",
    )->fetchColumn() === 2 && executive_notes_ready();
}

function executive_notes_ready(): bool
{
    return (int) query(
        "SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema=DATABASE() AND column_name='note'
         AND table_name IN ('executive_education_history','executive_career_history')",
    )->fetchColumn() === 2;
}

function executive_phase4_require_schema(): void
{
    if (!executive_phase4_ready()) {
        throw new ValidationException("กรุณานำเข้า database/upgrade_executives_phase4.sql ก่อนใช้งานส่วนนี้");
    }
}

/** อ่านข้อมูลต้นทางล่าสุด ไม่คัดลอกประวัติจากทะเบียนมาซ้ำ; รายงานระยะต่อไปใช้ตัวกรองเดียวกัน */
function executive_linked_cases(int $id, bool $reportOnly = false): array
{
    return rows(
        "SELECT s.*, k.id AS link_id,k.include_in_report FROM (" . case_select() . ") s
         JOIN executive_leave_links k ON k.case_id=s.id
         WHERE k.executive_id=?" . ($reportOnly ? " AND k.include_in_report=1" : "") .
        " ORDER BY s.first_date DESC,s.id DESC",
        [$id],
    );
}

function executive_history_note(): array
{
    $note = text_input("note", 2000, false);
    if (executive_notes_ready()) return ["note" => $note];
    if ($note !== "") executive_phase4_require_schema();
    return [];
}

/** ตรวจไฟล์จริงและขนาดก่อนบันทึก เพื่อให้ JPEG ที่เบราว์เซอร์เตรียมไว้ไม่ถูกบีบอัดซ้ำ */
function executive_prepare_photo(string $file, bool $prepared = false): array
{
    $size = filesize($file);
    if (!$size || $size > 5 * 1024 * 1024) {
        throw new ValidationException("เลือกรูป JPG, PNG หรือ WebP ขนาดไม่เกิน 5 MB");
    }
    $info = @getimagesize($file);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) ||
        $mime !== image_type_to_mime_type($info[2]) || $info[0] > 8000 || $info[1] > 8000 ||
        $info[0] * $info[1] > 16000000) {
        throw new ValidationException("รูปต้องเป็น JPG, PNG หรือ WebP จริง ไม่เกิน 8,000 พิกเซลต่อด้าน และ 16 ล้านพิกเซลรวม");
    }
    if ($prepared || !extension_loaded("gd")) {
        if ($info[2] !== IMAGETYPE_JPEG || $info[0] > 480 || $info[1] > 600 || $size > 102400) {
            throw new ValidationException("กรุณาอัปโหลดผ่านหน้าเว็บด้วยเบราว์เซอร์ที่รองรับการย่อรูป หรือเลือก JPG ไม่เกิน 480 × 600 พิกเซล และ 100 KB");
        }
        $bytes = @file_get_contents($file);
        if ($bytes === false || strlen($bytes) !== $size || !str_ends_with($bytes, "\xFF\xD9")) {
            throw new ValidationException("ไฟล์ JPG ไม่สมบูรณ์ กรุณาเลือกรูปใหม่");
        }
        return ["photo_data" => $bytes, "byte_size" => $size, "width" => $info[0], "height" => $info[1]];
    }
    $image = null;
    $output = null;
    try {
        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => function_exists("imagecreatefromwebp") ? @imagecreatefromwebp($file) : false,
        };
        if (!$image) throw new ValidationException("อ่านรูปไม่สำเร็จ กรุณาบันทึกเป็น JPG หรือ PNG แล้วลองใหม่");
        if ($info[2] === IMAGETYPE_JPEG && function_exists("exif_read_data")) {
            $orientation = (int) (@exif_read_data($file)["Orientation"] ?? 1);
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($image, in_array($orientation, [2, 5, 7], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
            }
            $angle = match ($orientation) { 3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0 };
            if ($angle) {
                $rotated = imagerotate($image, $angle, 0);
                if (!$rotated) throw new ValidationException("ปรับแนวรูปไม่สำเร็จ");
                imagedestroy($image);
                $image = $rotated;
            }
        }
        $scale = min(1, 480 / imagesx($image), 600 / imagesy($image));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));
        $output = imagecreatetruecolor($width, $height);
        imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));
        imagecopyresampled($output, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        $bytes = "";
        foreach ([84, 76, 68, 60, 50] as $quality) {
            ob_start();
            try {
                if (!imagejpeg($output, null, $quality)) throw new ValidationException("บีบอัดรูปไม่สำเร็จ");
                $bytes = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            if (strlen($bytes) <= 100 * 1024) break;
        }
        if ($bytes === "" || strlen($bytes) > 100 * 1024) {
            throw new ValidationException("บีบอัดรูปให้เล็กกว่า 100 KB ไม่สำเร็จ กรุณาเลือกรูปที่รายละเอียดน้อยลง");
        }
        return ["photo_data" => $bytes, "byte_size" => strlen($bytes), "width" => $width, "height" => $height];
    } finally {
        if ($image) imagedestroy($image);
        if ($output) imagedestroy($output);
    }
}

function executive_photo_save_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_phase4_require_schema();
    executive_photo_require_files("executive_photos");
    $id = positive_id($_POST["executive_id"] ?? null);
    $upload = $_FILES["photo"] ?? [];
    if (($upload["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        !is_string($upload["tmp_name"] ?? null) || !is_uploaded_file($upload["tmp_name"])) {
        throw new ValidationException("กรุณาเลือกรูปขนาดไม่เกิน 5 MB และอัปโหลดอีกครั้ง");
    }
    $photo = executive_prepare_photo($upload["tmp_name"], ($_POST["photo_prepared"] ?? null) === "1");
    executive_photo_transaction(function (array &$created, array &$removed) use ($id, $photo): void {
        executive_lock($id);
        $previous = row("SELECT photo_file FROM executive_photos WHERE executive_id=?", [$id]);
        $key = executive_photo_write($photo["photo_data"], "profiles", $created);
        query(
            "INSERT INTO executive_photos(executive_id,photo_file,byte_size,width,height,updated_by)
             VALUES(?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE photo_file=VALUES(photo_file),photo_data=NULL,byte_size=VALUES(byte_size),
             width=VALUES(width),height=VALUES(height),updated_by=VALUES(updated_by),updated_at=NOW()",
            [$id, $key, $photo["byte_size"], $photo["width"], $photo["height"], actor()],
        );
        $removed[] = $previous["photo_file"] ?? null;
        executive_touch($id);
        audit("executive_photo_saved", "executive", $id, "บันทึกรูปผู้บริหาร", null, [
            "bytes" => $photo["byte_size"], "width" => $photo["width"], "height" => $photo["height"],
        ]);
    });
    flash("บันทึกรูปผู้บริหารแล้ว");
    redirect("executive_detail", ["id" => $id]);
}

function executive_photo_delete_action(): void
{
    allowed(["superAdmin"]);
    executive_phase4_require_schema();
    if (($_POST["delete_confirmed"] ?? "") !== "1") throw new ValidationException("กรุณายืนยันการลบรูปก่อน");
    $id = positive_id($_POST["executive_id"] ?? null);
    executive_photo_transaction(function (array &$created, array &$removed) use ($id): void {
        executive_lock($id);
        $photo = row("SELECT * FROM executive_photos WHERE executive_id=?", [$id]);
        if (!$photo) throw new ValidationException("ไม่มีรูปให้ลบ");
        query("DELETE FROM executive_photos WHERE executive_id=?", [$id]);
        $removed[] = $photo["photo_file"] ?? null;
        executive_touch($id);
        audit("executive_photo_deleted", "executive", $id, "ลบรูปผู้บริหาร");
    });
    flash("ลบรูปผู้บริหารแล้ว");
    redirect("executive_detail", ["id" => $id]);
}

function executive_photo_response(): never
{
    allowed(["officer", "admin", "superAdmin"]);
    executive_phase4_require_schema();
    $id = positive_id($_GET["id"] ?? null);
    $bytes = transaction(fn() => executive_photo_read_profile($id));
    if ($bytes === null) {
        http_response_code(404);
        throw new ValidationException("ไม่พบรูปผู้บริหาร");
    }
    header("Content-Type: image/jpeg");
    header("Content-Length: " . strlen($bytes));
    header('Content-Disposition: inline; filename="executive.jpg"');
    header("Cache-Control: no-store, private");
    header("X-Content-Type-Options: nosniff");
    echo $bytes;
    exit;
}

function executive_link_add_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_phase4_require_schema();
    $id = positive_id($_POST["executive_id"] ?? null);
    $caseId = positive_id($_POST["case_id"] ?? null);
    $caseRevision = positive_id($_POST["case_revision"] ?? null);
    if (($_POST["identity_confirmed"] ?? "") !== "1") throw new ValidationException("ยืนยันว่าแฟ้มนี้เป็นของผู้บริหารท่านนี้ก่อนเชื่อมข้อมูล");
    try {
        transaction(function () use ($id, $caseId, $caseRevision): void {
            executive_lock($id);
            $case = row("SELECT id,revision FROM leave_cases WHERE id=? FOR UPDATE", [$caseId]);
            if (!$case || (int) $case["revision"] !== $caseRevision) {
                throw new ValidationException("แฟ้มลาเปลี่ยนแปลงหรือถูกลบ กรุณาค้นหาและตรวจข้อมูลล่าสุด");
            }
            if (row("SELECT id FROM executive_leave_links WHERE case_id=?", [$caseId])) {
                throw new ValidationException("แฟ้มนี้เชื่อมกับผู้บริหารแล้ว กรุณาตรวจข้อมูลก่อนเชื่อมใหม่");
            }
            insert_data("executive_leave_links", [
                "executive_id" => $id, "case_id" => $caseId, "include_in_report" => 1,
                "created_by" => actor(), "updated_by" => actor(),
            ]);
            executive_touch($id);
            audit("executive_leave_linked", "executive", $id, "เชื่อมแฟ้มลา #" . $caseId, null, ["case_id" => $caseId]);
        });
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) === 1062) throw new ValidationException("แฟ้มนี้ถูกเชื่อมแล้ว กรุณาเปิดข้อมูลล่าสุด");
        throw $e;
    }
    flash("เชื่อมแฟ้มแล้ว โดยข้อมูลต้นฉบับยังอยู่ในทะเบียนลา");
    redirect("executive_detail", ["id" => $id]);
}

function executive_link_update_action(bool $remove = false): void
{
    allowed($remove ? ["superAdmin"] : ["admin", "superAdmin"]);
    executive_phase4_require_schema();
    $id = positive_id($_POST["executive_id"] ?? null);
    $linkId = positive_id($_POST["link_id"] ?? null);
    if ($remove && ($_POST["delete_confirmed"] ?? "") !== "1") throw new ValidationException("กรุณายืนยันการยกเลิกเชื่อมก่อน");
    $include = $remove ? "0" : text_input("include_in_report", 1);
    if (!in_array($include, ["0", "1"], true)) throw new ValidationException("การเลือกรายงานไม่ถูกต้อง");
    transaction(function () use ($id, $linkId, $remove, $include): void {
        executive_lock($id);
        $link = row("SELECT * FROM executive_leave_links WHERE id=? AND executive_id=? FOR UPDATE", [$linkId, $id]);
        if (!$link) throw new ValidationException("ไม่พบการเชื่อมแฟ้มของผู้บริหารท่านนี้");
        if ($remove) query("DELETE FROM executive_leave_links WHERE id=? AND executive_id=?", [$linkId, $id]);
        else update_data("executive_leave_links", $linkId, ["include_in_report" => (int) $include, "updated_by" => actor()]);
        executive_touch($id);
        audit($remove ? "executive_leave_unlinked" : "executive_leave_report_selected", "executive", $id,
            $remove ? "ยกเลิกเชื่อมแฟ้ม (ไม่ลบต้นฉบับ)" : "เปลี่ยนรายการสำหรับรายงาน", null,
            ["case_id" => (int) $link["case_id"], "include_in_report" => $remove ? null : (int) $include]);
    });
    flash($remove ? "ยกเลิกเชื่อมแล้ว แฟ้มต้นฉบับยังอยู่" : "บันทึกการเลือกรายงานแล้ว");
    redirect("executive_detail", ["id" => $id]);
}

<?php
// โมดูลผู้บริหาร: อ่านข้อมูล -> ตรวจ input -> บันทึกใน transaction พร้อม audit
declare(strict_types=1);
defined("APP_ENTRY") || exit();
require_once __DIR__ . "/executive_media.php";

const EXECUTIVE_TEXT_FIELDS = [
    "position_number" => ["เลขที่ตำแหน่ง", 50],
    "position_type" => ["ประเภทตำแหน่ง", 200],
    "job_title" => ["ตำแหน่งในสายงาน", 200],
    "position_level" => ["ระดับตำแหน่ง", 200],
    "previous_position_type" => ["ประเภทตำแหน่งก่อนหน้า", 200],
    "previous_position_level" => ["ระดับตำแหน่งก่อนหน้า", 200],
];
const EXECUTIVE_DATE_FIELDS = [
    "birth_date" => "วันเดือนปีเกิด",
    "service_start_date" => "วันที่เข้ารับราชการ",
    "department_start_date" => "วันที่เข้าส่วนราชการ",
    "position_start_date" => "วันที่เข้าสู่ตำแหน่ง",
    "level_start_date" => "วันที่เข้าสู่ระดับ",
    "retirement_date" => "วันเกษียณอายุราชการ",
    "previous_level_start_date" => "วันที่เข้าสู่ระดับตำแหน่งก่อนหน้า",
];
const EXECUTIVE_CAREER_FIELDS = [
    "movement_type" => ["ประเภทการเคลื่อนไหว", 200],
    "job_title" => ["ตำแหน่ง", 200],
    "position_level" => ["ระดับ", 200],
    "position_number" => ["เลขที่ตำแหน่ง", 50],
    "org_label" => ["สำนัก/กอง", 200],
    "department_label" => ["กรม", 200],
];

/** ไม่แตะตารางใหม่จากหน้าเดิม ทำให้ระบบลาใช้ได้ระหว่างรอ Import SQL */
function executives_ready(): bool
{
    return (int) query(
        "SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema=DATABASE()
         AND table_name IN ('executives','executive_career_history')",
    )->fetchColumn() === 2;
}

function executive_require_schema(): void
{
    if (!executives_ready()) {
        throw new ValidationException("โมดูลผู้บริหารยังไม่ได้อัปเดตฐานข้อมูล กรุณานำเข้า SQL ระยะ 2 ก่อน");
    }
}

function executive_select(): string
{
    return "SELECT x.*, o.label AS org_name, a.label AS org_ass_name,
        c.name AS creator_name, u.name AS editor_name
        FROM executives x
        LEFT JOIN reference_values o ON o.id=x.org_id
        LEFT JOIN reference_values a ON a.id=x.org_ass_id
        LEFT JOIN users c ON c.id=x.created_by
        LEFT JOIN users u ON u.id=x.updated_by";
}

function executive_get(int $id): array
{
    $record = row(executive_select() . " WHERE x.id=?", [$id]);
    if (!$record) {
        http_response_code(404);
        throw new ValidationException("ไม่พบข้อมูลผู้บริหารที่ระบุ");
    }
    return $record;
}

function executive_history(int $id): array
{
    return rows(
        "SELECT * FROM executive_career_history WHERE executive_id=?
         ORDER BY movement_date IS NULL, movement_date, id",
        [$id],
    );
}

/** ล็อกบุคคลก่อนแก้ไขทั้งข้อมูลพื้นฐานและรายการประวัติ */
function executive_lock(int $id): array
{
    $record = row("SELECT * FROM executives WHERE id=? FOR UPDATE", [$id]);
    if (!$record) {
        throw new ValidationException("ไม่พบข้อมูลผู้บริหาร อาจถูกลบไปแล้ว");
    }
    if (positive_id($_POST["revision"] ?? null) !== (int) $record["revision"]) {
        throw new ValidationException("มีผู้แก้ไขข้อมูลนี้แล้ว กรุณาเปิดข้อมูลล่าสุดก่อนทำรายการใหม่");
    }
    return $record;
}

function executive_touch(int $id): void
{
    query(
        "UPDATE executives SET revision=revision+1, updated_by=?, updated_at=NOW() WHERE id=?",
        [actor(), $id],
    );
}

function executive_optional_date(string $key): ?string
{
    return text_input($key, 10, false) === "" ? null : date_input($key);
}

function executive_input(array $existing): array
{
    $data = ["full_name" => text_input("full_name")];
    $nationalId = text_input("national_id", 13, false);
    if ($nationalId !== "" && !preg_match('/^[0-9]{13}$/D', $nationalId)) {
        throw new ValidationException("เลขบัตรต้องเป็นตัวเลข 13 หลัก หรือเว้นว่างหากยังไม่มีข้อมูล");
    }
    $data["national_id"] = $nationalId === "" ? null : $nationalId;
    foreach (EXECUTIVE_TEXT_FIELDS as $key => [$label, $max]) {
        $data[$key] = text_input($key, $max, false);
    }
    foreach (EXECUTIVE_DATE_FIELDS as $key => $label) {
        $data[$key] = executive_optional_date($key);
    }
    foreach (["org_id", "org_ass_id"] as $key) {
        $data[$key] = text_input($key, 18, false) === ""
            ? null
            : reference_input($key, "org", $existing);
    }
    // คงคอลัมน์เดิมเพื่อ compatibility เท่านั้น การศึกษาหลายรายการอยู่ในตารางแยก
    $data["education_text"] = $existing["education_text"] ?? "";
    $active = text_input("active", 1);
    if (!in_array($active, ["0", "1"], true)) {
        throw new ValidationException("สถานะข้อมูลไม่ถูกต้อง");
    }
    $data["active"] = (int) $active;
    $birth = $data["birth_date"];
    if ($birth && $birth > date("Y-m-d")) {
        throw new ValidationException("วันเกิดต้องไม่อยู่ในอนาคต");
    }
    foreach (["service_start_date", "department_start_date", "retirement_date"] as $key) {
        if ($birth && $data[$key] && $data[$key] < $birth) {
            throw new ValidationException(EXECUTIVE_DATE_FIELDS[$key] . "ต้องไม่ก่อนวันเกิด");
        }
    }
    return $data;
}

/** Audit ไม่ทำสำเนาเลขบัตรหรือข้อความการศึกษาทั้งชุดโดยไม่จำเป็น */
function executive_audit_change(string $action, int $id, array $before, array $after): void
{
    $changed = [];
    foreach ($after as $key => $value) {
        if (($before[$key] ?? null) !== $value) {
            $changed[] = $key;
        }
    }
    audit($action, "executive", $id, "บันทึกข้อมูลผู้บริหาร #" . $id, null, [
        "changed_fields" => $changed,
    ]);
}

function executive_save_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_require_schema();
    $id = empty($_POST["id"]) ? null : positive_id($_POST["id"]);
    try {
        $id = transaction(function () use ($id): int {
            $before = $id ? executive_lock($id) : [];
            $data = executive_input($before);
            if ($id) {
                update_data("executives", $id, $data + ["updated_by" => actor()]);
                executive_touch($id);
            } else {
                $id = insert_data("executives", $data + [
                    "created_by" => actor(), "updated_by" => actor(),
                ]);
            }
            executive_audit_change($before ? "executive_updated" : "executive_created", $id, $before, $data);
            return $id;
        });
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) === 1062) {
            throw new ValidationException("เลขบัตรนี้มีในข้อมูลผู้บริหารแล้ว กรุณาเปิดแก้ไขรายการเดิม");
        }
        throw $e;
    }
    flash("บันทึกข้อมูลผู้บริหารแล้ว");
    redirect("executive_detail", ["id" => $id]);
}

function executive_career_save_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_require_schema();
    $id = positive_id($_POST["executive_id"] ?? null);
    $entryId = empty($_POST["entry_id"]) ? null : positive_id($_POST["entry_id"]);
    transaction(function () use ($id, $entryId): void {
        executive_lock($id);
        $before = $entryId ? row(
            "SELECT * FROM executive_career_history WHERE id=? AND executive_id=? FOR UPDATE",
            [$entryId, $id],
        ) : [];
        if ($entryId && !$before) {
            throw new ValidationException("รายการประวัติไม่ได้อยู่ในข้อมูลผู้บริหารท่านนี้");
        }
        $data = ["movement_date" => executive_optional_date("movement_date")];
        foreach (EXECUTIVE_CAREER_FIELDS as $key => [$label, $max]) {
            $data[$key] = text_input($key, $max, false);
        }
        $data += executive_history_note();
        if (!array_filter($data, fn($value) => $value !== null && $value !== "")) {
            throw new ValidationException("กรอกประวัติอย่างน้อยหนึ่งช่อง ไม่บันทึกแถวว่างทั้งหมด");
        }
        if ($entryId) {
            update_data("executive_career_history", $entryId, $data + ["updated_by" => actor()]);
        } else {
            $entryId = insert_data("executive_career_history", $data + [
                "executive_id" => $id, "created_by" => actor(), "updated_by" => actor(),
            ]);
        }
        executive_touch($id);
        audit("executive_career_saved", "executive", $id, "บันทึกประวัติดำรงตำแหน่ง #" . $entryId, $before ?: null, $data);
    });
    flash("บันทึกประวัติดำรงตำแหน่งแล้ว");
    redirect("executive_detail", ["id" => $id]);
}

function executive_delete_action(bool $careerOnly = false): void
{
    allowed(["superAdmin"]);
    executive_require_schema();
    if (($_POST["delete_confirmed"] ?? "") !== "1") {
        throw new ValidationException("กรุณายืนยันการลบก่อนดำเนินการ");
    }
    $id = positive_id($_POST["executive_id"] ?? null);
    $entryId = $careerOnly ? positive_id($_POST["entry_id"] ?? null) : null;
    executive_photo_transaction(function (array &$created, array &$removed) use ($id, $entryId, $careerOnly): void {
        $before = executive_lock($id);
        if ($careerOnly) {
            $entry = row("SELECT * FROM executive_career_history WHERE id=? AND executive_id=? FOR UPDATE", [$entryId, $id]);
            if (!$entry) {
                throw new ValidationException("ไม่พบประวัติในข้อมูลผู้บริหารท่านนี้");
            }
            query("DELETE FROM executive_career_history WHERE id=? AND executive_id=?", [$entryId, $id]);
            executive_touch($id);
            audit("executive_career_deleted", "executive", $id, "ลบประวัติดำรงตำแหน่ง #" . $entryId, $entry);
        } else {
            if (function_exists("executive_positions_ready") && executive_positions_ready() &&
                row("SELECT id FROM executive_positions WHERE holder_id=? OR acting_id=? LIMIT 1", [$id, $id])) {
                throw new ValidationException("ผู้บริหารยังถูกเลือกในกรอบตำแหน่ง ให้เอาออกจากผู้ดำรงตำแหน่ง/รักษาการทุกกรอบก่อนลบบุคคล หรือเลือกเก็บเป็นประวัติแทน");
            }
            // ลบเฉพาะการเชื่อม ไม่ลบแฟ้มลาต้นฉบับ
            $versionCount = 0;
            if (function_exists("executive_personal_reports_ready") && executive_personal_reports_ready()) {
                $versionCount = (int) query("SELECT COUNT(*) FROM executive_report_versions WHERE executive_id=?", [$id])->fetchColumn();
                if (executive_photo_files_ready("executive_report_versions")) {
                    foreach (rows("SELECT photo_file FROM executive_report_versions WHERE executive_id=? AND photo_file IS NOT NULL", [$id]) as $version) {
                        $removed[] = $version["photo_file"];
                    }
                }
                query("DELETE FROM executive_report_versions WHERE executive_id=?", [$id]);
            }
            if (executive_phase4_ready()) {
                if (executive_photo_files_ready("executive_photos")) {
                    $photo = row("SELECT photo_file FROM executive_photos WHERE executive_id=?", [$id]);
                    $removed[] = $photo["photo_file"] ?? null;
                }
                query("DELETE FROM executive_leave_links WHERE executive_id=?", [$id]);
                query("DELETE FROM executive_photos WHERE executive_id=?", [$id]);
            }
            $historyCount = (int) query("SELECT COUNT(*) FROM executive_career_history WHERE executive_id=?", [$id])->fetchColumn();
            $educationCount = 0;
            if (executive_education_ready()) {
                $educationCount = (int) query("SELECT COUNT(*) FROM executive_education_history WHERE executive_id=?", [$id])->fetchColumn();
                query("DELETE FROM executive_education_history WHERE executive_id=?", [$id]);
            }
            query("DELETE FROM executive_career_history WHERE executive_id=?", [$id]);
            query("DELETE FROM executives WHERE id=?", [$id]);
            audit("executive_deleted", "executive", $id, "ลบข้อมูลผู้บริหาร #" . $id, [
                "full_name" => $before["full_name"], "career_rows" => $historyCount, "education_rows" => $educationCount, "report_versions" => $versionCount,
            ]);
        }
    });
    flash($careerOnly ? "ลบประวัติดำรงตำแหน่งแล้ว" : "ลบข้อมูลผู้บริหารแล้ว");
    redirect($careerOnly ? "executive_detail" : "executives", $careerOnly ? ["id" => $id] : []);
}

/** ระยะเวลาเป็นค่าคำนวณ ไม่เก็บใน DB; วันเริ่มในอนาคตหรือไม่ทราบแสดงขีด */
function executive_duration(?string $from, string $asOf): string
{
    if (!$from || $from > $asOf) {
        return "—";
    }
    $diff = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($asOf));
    return $diff->y . " ปี " . $diff->m . " เดือน " . $diff->d . " วัน";
}

function executive_education_ready(): bool
{
    return (bool) row("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='executive_education_history'");
}

function executive_education_require_schema(): void
{
    if (!executive_education_ready()) throw new ValidationException("กรุณานำเข้า database/upgrade_executives_phase3.sql ก่อนจัดการประวัติการศึกษา");
}

function executive_education_save_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_education_require_schema();
    $id = positive_id($_POST["executive_id"] ?? null);
    $entryId = empty($_POST["entry_id"]) ? null : positive_id($_POST["entry_id"]);
    $description = text_input("description", 6000);
    $data = ["description" => $description] + executive_history_note();
    transaction(function () use ($id, $entryId, $data): void {
        executive_lock($id);
        if ($entryId && !row("SELECT id FROM executive_education_history WHERE id=? AND executive_id=? FOR UPDATE", [$entryId, $id])) {
            throw new ValidationException("ประวัติการศึกษาไม่ได้อยู่ในข้อมูลผู้บริหารท่านนี้");
        }
        if ($entryId) update_data("executive_education_history", $entryId, $data + ["updated_by" => actor()]);
        else $entryId = insert_data("executive_education_history", $data + ["executive_id" => $id, "created_by" => actor(), "updated_by" => actor()]);
        executive_touch($id);
        audit("executive_education_saved", "executive", $id, "บันทึกประวัติการศึกษา #" . $entryId, null, ["education_id" => $entryId]);
    });
    flash("บันทึกประวัติการศึกษาแล้ว");
    redirect("executive_detail", ["id" => $id]);
}

function executive_education_delete_action(): void
{
    allowed(["superAdmin"]);
    executive_education_require_schema();
    if (($_POST["delete_confirmed"] ?? "") !== "1") throw new ValidationException("กรุณายืนยันการลบก่อน");
    $id = positive_id($_POST["executive_id"] ?? null);
    $entryId = positive_id($_POST["entry_id"] ?? null);
    transaction(function () use ($id, $entryId): void {
        executive_lock($id);
        if (!row("SELECT id FROM executive_education_history WHERE id=? AND executive_id=? FOR UPDATE", [$entryId, $id])) throw new ValidationException("ไม่พบประวัติการศึกษาของท่านนี้");
        query("DELETE FROM executive_education_history WHERE id=? AND executive_id=?", [$entryId, $id]);
        executive_touch($id);
        audit("executive_education_deleted", "executive", $id, "ลบประวัติการศึกษา #" . $entryId);
    });
    flash("ลบประวัติการศึกษาแล้ว");
    redirect("executive_detail", ["id" => $id]);
}

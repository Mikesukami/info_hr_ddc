<?php
declare(strict_types=1);
defined("APP_ENTRY") || exit();

const EXECUTIVE_LAYOUTS = [
    "deputy" => "รองอธิบดี",
    "legal" => "ผู้อำนวยการหน่วยงานตามกฎกระทรวง",
    "internal" => "ผู้อำนวยการหน่วยงานภายใน",
    "expert" => "ผู้ทรงคุณวุฒิ",
];
const EXECUTIVE_POSITION_FIELDS = [
    "unit_label" => "หน่วยงาน",
    "management_title" => "ตำแหน่งในการบริหารงาน",
    "job_title" => "ตำแหน่งในสายงาน",
    "position_level" => "ระดับ",
    "position_number" => "เลขที่ตำแหน่ง",
    "specialization" => "ด้าน / สาขา",
    "affiliation" => "สังกัด",
    "holder_display_title" => "ตำแหน่งผู้ดำรงตำแหน่งที่แสดงในรายงาน",
    "acting_display_title" => "ตำแหน่งผู้รักษาการที่แสดงในรายงาน",
    "acting_label" => "ข้อความกำกับผู้รักษาการ / ผู้ได้รับมอบหมาย",
];

function executive_positions_ready(): bool
{
    return (int) query("SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema=DATABASE()
        AND table_name IN ('executive_position_groups','executive_positions')")->fetchColumn() === 2;
}

function executive_positions_require_schema(): void
{
    if (!executive_positions_ready()) throw new ValidationException("กรุณานำเข้า database/upgrade_executives_phase5.sql ก่อนจัดการกรอบตำแหน่ง");
}

function executive_position_select(): string
{
    return "SELECT p.*, g.name AS group_name,g.layout,
        h.full_name AS holder_name,a.full_name AS acting_name
        FROM executive_positions p
        JOIN executive_position_groups g ON g.id=p.group_id
        LEFT JOIN executives h ON h.id=p.holder_id
        LEFT JOIN executives a ON a.id=p.acting_id";
}

function executive_position_get(int $id): array
{
    $record = row(executive_position_select() . " WHERE p.id=?", [$id]);
    if (!$record) {
        http_response_code(404);
        throw new ValidationException("ไม่พบกรอบตำแหน่งที่ระบุ");
    }
    return $record;
}

function executive_position_number(string $field): int
{
    $value = text_input($field, 5, false);
    if ($value === "") return 0;
    if (!ctype_digit($value) || (int) $value > 65535) throw new ValidationException("ลำดับต้องเป็นตัวเลข 0–65535");
    return (int) $value;
}

function executive_position_active(): int
{
    $value = text_input("active", 1);
    if (!in_array($value, ["0", "1"], true)) throw new ValidationException("สถานะไม่ถูกต้อง");
    return (int) $value;
}

function executive_group_save_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_positions_require_schema();
    $id = empty($_POST["id"]) ? null : positive_id($_POST["id"]);
    $layout = text_input("layout", 20);
    if (!isset(EXECUTIVE_LAYOUTS[$layout])) throw new ValidationException("รูปแบบตารางไม่ถูกต้อง");
    $data = ["name" => text_input("name"), "layout" => $layout,
        "sort_order" => executive_position_number("sort_order"), "active" => executive_position_active()];
    transaction(function () use ($id, $data): void {
        if ($id) {
            $existing = row("SELECT * FROM executive_position_groups WHERE id=? FOR UPDATE", [$id]);
            if (!$existing || (int) $existing["revision"] !== positive_id($_POST["revision"] ?? null)) {
                throw new ValidationException("หมวดเปลี่ยนแปลงแล้ว กรุณาเปิดข้อมูลล่าสุด");
            }
            update_data("executive_position_groups", $id, $data + ["updated_by" => actor(), "revision" => (int) $existing["revision"] + 1]);
        } else $id = insert_data("executive_position_groups", $data + ["created_by" => actor(), "updated_by" => actor()]);
        audit("executive_position_group_saved", "executive_position_group", $id, "บันทึกหมวดตำแหน่ง", null, $data);
    });
    flash("บันทึกหมวดตำแหน่งแล้ว");
    redirect("executive_positions");
}

function executive_position_save_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_positions_require_schema();
    $id = empty($_POST["id"]) ? null : positive_id($_POST["id"]);
    transaction(function () use ($id): void {
        $existing = $id ? row("SELECT * FROM executive_positions WHERE id=? FOR UPDATE", [$id]) : [];
        if ($id && (!$existing || (int) $existing["revision"] !== positive_id($_POST["revision"] ?? null))) {
            throw new ValidationException("กรอบตำแหน่งเปลี่ยนแปลงแล้ว กรุณาเปิดข้อมูลล่าสุด");
        }
        $groupId = positive_id($_POST["group_id"] ?? null);
        $group = row("SELECT id,active FROM executive_position_groups WHERE id=? FOR UPDATE", [$groupId]);
        if (!$group || (!$group["active"] && (int) ($existing["group_id"] ?? 0) !== $groupId)) {
            throw new ValidationException("กรุณาเลือกหมวดที่เปิดใช้งาน");
        }
        $data = ["group_id" => $groupId];
        foreach (EXECUTIVE_POSITION_FIELDS as $key => $label) {
            $max = $key === "position_number" ? 50 : ($key === "acting_label" ? 100 : 200);
            $data[$key] = text_input($key, $max, $key === "management_title");
        }
        foreach (["holder_id", "acting_id"] as $key) {
            $value = text_input($key, 18, false);
            $person = $value === "" ? null : row("SELECT id,active FROM executives WHERE id=? FOR UPDATE", [positive_id($value)]);
            if ($value !== "" && (!$person || (!$person["active"] && (int) ($existing[$key] ?? 0) !== (int) $person["id"]))) {
                throw new ValidationException("กรุณาเลือกผู้บริหารที่ใช้งานอยู่ หรือคงบุคคลเดิมไว้");
            }
            $data[$key] = $person ? (int) $person["id"] : null;
        }
        if ($data["holder_id"] && $data["holder_id"] === $data["acting_id"]) throw new ValidationException("ผู้ดำรงตำแหน่งและผู้รักษาการต้องไม่เป็นคนเดียวกันในแถวเดียว");
        $data["vacancy_date"] = executive_optional_date("vacancy_date");
        if ($data["holder_id"] && $data["vacancy_date"]) throw new ValidationException("มีผู้ดำรงตำแหน่งแล้ว ให้เว้นวันที่ตำแหน่งว่าง");
        $data["note"] = text_input("note", 2000, false);
        $data["sort_order"] = executive_position_number("sort_order");
        $data["active"] = executive_position_active();
        if ($id) update_data("executive_positions", $id, $data + ["revision" => (int) $existing["revision"] + 1, "updated_by" => actor()]);
        else $id = insert_data("executive_positions", $data + ["created_by" => actor(), "updated_by" => actor()]);
        audit("executive_position_saved", "executive_position", $id, "บันทึกกรอบตำแหน่งบริหาร", null, $data);
    });
    flash("บันทึกกรอบตำแหน่งแล้ว");
    redirect("executive_positions");
}

function executive_position_delete_action(bool $group = false): void
{
    allowed(["superAdmin"]);
    executive_positions_require_schema();
    if (($_POST["delete_confirmed"] ?? "") !== "1") throw new ValidationException("กรุณายืนยันการลบก่อน");
    $id = positive_id($_POST["id"] ?? null);
    $table = $group ? "executive_position_groups" : "executive_positions";
    transaction(function () use ($id, $table, $group): void {
        $existing = row("SELECT * FROM $table WHERE id=? FOR UPDATE", [$id]);
        if (!$existing || (int) $existing["revision"] !== positive_id($_POST["revision"] ?? null)) throw new ValidationException("ข้อมูลเปลี่ยนแปลงแล้ว กรุณาเปิดข้อมูลล่าสุด");
        if ($group && row("SELECT id FROM executive_positions WHERE group_id=? LIMIT 1", [$id])) throw new ValidationException("หมวดนี้มีกรอบตำแหน่งอยู่ ให้ปิดใช้งานหรือย้ายกรอบออกก่อนลบ");
        query("DELETE FROM $table WHERE id=?", [$id]);
        audit($group ? "executive_position_group_deleted" : "executive_position_deleted", $group ? "executive_position_group" : "executive_position", $id, "ลบกรอบ/หมวดตำแหน่ง", $existing);
    });
    flash("ลบรายการแล้ว ข้อมูลบุคคลยังอยู่");
    redirect("executive_positions");
}

function executive_report_groups(array $ids = []): array
{
    $groups = rows("SELECT * FROM executive_position_groups WHERE active=1 ORDER BY sort_order,id");
    if ($ids) $groups = array_values(array_filter($groups, fn($g) => in_array((int) $g["id"], $ids, true)));
    $positions = rows(executive_position_select() . " WHERE p.active=1 AND g.active=1 ORDER BY g.sort_order,g.id,p.sort_order,p.id");
    foreach ($groups as &$group) $group["positions"] = array_values(array_filter($positions, fn($p) => (int) $p["group_id"] === (int) $group["id"]));
    unset($group);
    return $groups;
}

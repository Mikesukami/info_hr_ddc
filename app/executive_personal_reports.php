<?php
declare(strict_types=1);
defined("APP_ENTRY") || exit();
require_once __DIR__ . "/executive_personal_render.php";

function executive_personal_reports_ready(): bool
{
    return (bool) row("SELECT table_name FROM information_schema.tables
        WHERE table_schema=DATABASE() AND table_name='executive_report_versions'") &&
        (bool) row("SELECT column_name FROM information_schema.columns
        WHERE table_schema=DATABASE() AND table_name='executives' AND column_name='report_sequence'");
}

function executive_personal_reports_require_schema(): void
{
    executive_phase4_require_schema();
    if (!executive_personal_reports_ready()) throw new ValidationException("กรุณานำเข้า database/upgrade_executives_phase6.sql ก่อนใช้รายงานรายบุคคล");
}

function executive_personal_options(array $input, array $record): array
{
    $initial = ($input["selection"] ?? "") !== "1";
    $title = $input["title"] ?? "ประวัติผู้บริหารกรมควบคุมโรค";
    $position = $input["position_title"] ?? trim($record["job_title"] . " " . $record["position_level"]);
    foreach ([[$title, 200], [$position, 300]] as [$value, $max]) {
        if (!is_string($value) || !mb_check_encoding($value, "UTF-8") || mb_strlen($value) > $max || preg_match('/[\x00-\x1F]/', $value)) {
            throw new ValidationException("ชื่อรายงานหรือข้อความตำแหน่งไม่ถูกต้อง");
        }
    }
    if (trim($title) === "") throw new ValidationException("กรุณาระบุชื่อรายงาน");
    $date = $input["as_of"] ?? be_date(date("Y-m-d"));
    if (!is_string($date) || !preg_match('~^(\d{2})/(\d{2})/(\d{4})$~D', $date, $m) ||
        (int) $m[3] < 2400 || (int) $m[3] > 2800 || !checkdate((int) $m[2], (int) $m[1], (int) $m[3] - 543)) {
        throw new ValidationException("วันที่อ้างอิงต้องเป็น วว/ดด/พ.ศ. ที่ถูกต้อง");
    }
    $orientation = $input["orientation"] ?? "P";
    if (!in_array($orientation, ["P", "L"], true)) throw new ValidationException("แนวกระดาษไม่ถูกต้อง");
    return [
        "title" => trim($title), "position_title" => trim($position), "as_of" => $date,
        "as_of_iso" => sprintf("%04d-%02d-%02d", (int) $m[3] - 543, (int) $m[2], (int) $m[1]),
        "orientation" => $orientation,
        "include_photo" => $initial || ($input["include_photo"] ?? "") === "1",
        "include_details" => ($input["include_details"] ?? "") === "1",
        "initial" => $initial,
    ];
}

function executive_personal_pick(array $available, mixed $ids, bool $initial, ?callable $default = null): array
{
    if ($initial) return $default ? array_values(array_filter($available, $default)) : $available;
    if (!is_array($ids) || count($ids) > 500) throw new ValidationException("รายการประวัติที่เลือกไม่ถูกต้อง");
    $wanted = [];
    foreach ($ids as $value) {
        $id = positive_id($value);
        if (isset($wanted[$id])) throw new ValidationException("รายการประวัติซ้ำกัน");
        $wanted[$id] = true;
    }
    $selected = array_values(array_filter($available, fn($entry) => isset($wanted[(int) $entry["id"]])));
    if (count($selected) !== count($wanted)) throw new ValidationException("มีประวัติที่ไม่ใช่ของผู้บริหารท่านนี้ หรือถูกลบ/ยกเลิกเชื่อมแล้ว กรุณาตรวจตัวอย่างใหม่");
    return $selected;
}

function executive_personal_sources(int $id): array
{
    return [
        "education" => rows("SELECT id,description,note FROM executive_education_history WHERE executive_id=? ORDER BY id", [$id]),
        "career" => executive_history($id),
        "cases" => executive_linked_cases($id),
    ];
}

function executive_personal_photo(int $id, bool $include): ?array
{
    if (!$include) return null;
    $bytes = executive_photo_read_profile($id);
    if ($bytes === null) return null;
    $info = @getimagesizefromstring($bytes);
    if (!$info || $info[2] !== IMAGETYPE_JPEG ||
        $info[0] < 1 || $info[1] < 1 || $info[0] > 480 || $info[1] > 600) throw new ValidationException("รูปที่เก็บไว้ไม่ถูกต้อง กรุณาอัปโหลดรูปใหม่");
    return ["photo_data" => $bytes, "width" => $info[0], "height" => $info[1]];
}

/** เก็บเฉพาะช่องที่ใช้ในรายงาน ไม่ทำสำเนาเลขบัตรหรือข้อมูลผู้ติดต่อ */
function executive_personal_build(array $record, array $input, ?array $sources = null): array
{
    $id = (int) $record["id"];
    $options = executive_personal_options($input, $record);
    $sources ??= executive_personal_sources($id);
    $education = executive_personal_pick($sources["education"], $input["education"] ?? [], $options["initial"]);
    $career = executive_personal_pick($sources["career"], $input["career"] ?? [], $options["initial"]);
    $cases = executive_personal_pick($sources["cases"], $input["cases"] ?? [], $options["initial"], fn($case) => (bool) $case["include_in_report"]);
    if (count($education) + count($career) + count($cases) > 500) throw new ValidationException("เลือกประวัติรวมไม่เกิน 500 รายการต่อรายงาน");
    $person = array_intersect_key($record, array_fill_keys(array_merge([
        "id", "full_name", "org_name", "org_ass_name", "job_title", "position_type", "position_level", "position_number",
        "previous_position_type", "previous_position_level",
    ], array_keys(EXECUTIVE_DATE_FIELDS)), true));
    $photo = executive_personal_photo($id, $options["include_photo"]);
    $caseData = [];
    foreach ($cases as $case) {
        $periods = rows("SELECT ordinal,start_date,end_date FROM record_entries
            WHERE case_id=? AND kind='period' ORDER BY ordinal,id", [$case["id"]]);
        $caseData[] = array_intersect_key($case, array_fill_keys([
            "id", "type_name", "form_kind", "course", "course_batch", "degree", "branch", "faculty", "institution",
            "location", "fund", "country", "note", "status", "terminal_date",
        ], true)) + ["periods" => $periods];
    }
    $careerKeys = array_fill_keys(array_merge(["id", "movement_date", "note"], array_keys(EXECUTIVE_CAREER_FIELDS)), true);
    unset($options["initial"]);
    $payload = [
        "schema" => 1, "person" => $person, "options" => $options,
        "education" => $education,
        "career" => array_map(fn($entry) => array_intersect_key($entry, $careerKeys), $career),
        "cases" => $caseData,
        "photo" => $photo ? ["width" => $photo["width"], "height" => $photo["height"], "sha256" => hash("sha256", $photo["photo_data"])] : null,
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (strlen($json) > 512000) throw new ValidationException("ข้อมูลรายงานมากเกินไป กรุณาเลือกประวัติน้อยลง");
    return ["payload" => $payload, "json" => $json, "photo" => $photo, "hash" => hash("sha256", $json)];
}

function executive_personal_save_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_personal_reports_require_schema();
    $id = positive_id($_POST["executive_id"] ?? null);
    if (($_POST["selection"] ?? "") !== "1") throw new ValidationException("กรุณาตรวจตัวอย่างรายงานก่อนบันทึก");
    $versionId = executive_photo_transaction(function (array &$created) use ($id): int {
        $record = executive_lock($id);
        // ใช้ consistent read ใน transaction เดียวกัน; ไม่มีการแก้ข้อมูลต้นทางจากรายงาน
        $record = executive_get($id);
        $built = executive_personal_build($record, $_POST);
        if (!is_string($_POST["preview_hash"] ?? null) || !hash_equals($built["hash"], $_POST["preview_hash"])) {
            throw new ValidationException("ข้อมูลหรือรูปเปลี่ยนหลังเปิดตัวอย่าง กรุณาตรวจตัวอย่างล่าสุดก่อนบันทึกฉบับ");
        }
        $same = row("SELECT id FROM executive_report_versions WHERE executive_id=? AND content_hash=?", [$id, $built["hash"]]);
        if ($same) return (int) $same["id"];
        $image = [];
        if ($built["photo"]) {
            executive_photo_require_files("executive_report_versions");
            $image["photo_file"] = executive_photo_write($built["photo"]["photo_data"], "reports", $created);
        }
        $number = (int) $record["report_sequence"] + 1;
        query("UPDATE executives SET report_sequence=? WHERE id=?", [$number, $id]);
        $versionId = insert_data("executive_report_versions", [
            "executive_id" => $id, "version_no" => $number,
            "title" => $built["payload"]["options"]["title"], "as_of" => $built["payload"]["options"]["as_of_iso"],
            "source_revision" => (int) $record["revision"], "content_hash" => $built["hash"],
            "report_payload" => $built["json"], "created_by" => actor(),
        ] + $image);
        audit("executive_personal_report_saved", "executive", $id, "บันทึกรายงานรายบุคคล ฉบับ " . $number, null,
            ["version_id" => $versionId, "version_no" => $number, "content_hash" => $built["hash"]]);
        return $versionId;
    });
    flash("บันทึกฉบับรายงานแล้ว หากข้อมูลตรงกับฉบับเดิม ระบบจะเปิดฉบับเดิมให้");
    redirect("executive_report_version", ["id" => $id, "version_id" => $versionId]);
}

function executive_personal_form_values(array $payload): array
{
    $options = $payload["options"];
    return [
        "selection" => "1", "title" => $options["title"], "position_title" => $options["position_title"],
        "as_of" => $options["as_of"], "orientation" => $options["orientation"],
        "include_photo" => $options["include_photo"] ? "1" : "0", "include_details" => $options["include_details"] ? "1" : "0",
        "education" => array_map(fn($entry) => (string) $entry["id"], $payload["education"]),
        "career" => array_map(fn($entry) => (string) $entry["id"], $payload["career"]),
        "cases" => array_map(fn($entry) => (string) $entry["id"], $payload["cases"]),
    ];
}

function executive_personal_preview_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_personal_reports_require_schema();
    $id = positive_id($_POST["executive_id"] ?? null);
    if (($_POST["selection"] ?? "") !== "1") throw new ValidationException("การเลือกรายงานไม่ถูกต้อง");
    $built = transaction(fn() => executive_personal_build(executive_get($id), $_POST));
    $_SESSION["executive_personal_draft"] = ["owner" => actor(), "id" => $id, "expires" => time() + 1800,
        "input" => executive_personal_form_values($built["payload"])];
    redirect("executive_personal_report", ["id" => $id]);
}

function executive_personal_version(int $id, int $versionId): array
{
    return transaction(fn() => executive_personal_read_version($id, $versionId));
}

function executive_personal_read_version(int $id, int $versionId): array
{
    $version = row("SELECT v.*,u.name AS creator_name FROM executive_report_versions v
        LEFT JOIN users u ON u.id=v.created_by WHERE v.id=? AND v.executive_id=? LOCK IN SHARE MODE", [$versionId, $id]);
    if (!$version) {
        http_response_code(404);
        throw new ValidationException("ไม่พบฉบับรายงานของผู้บริหารท่านนี้");
    }
    $payload = json_decode($version["report_payload"], true, 64, JSON_THROW_ON_ERROR);
    if (($payload["schema"] ?? null) !== 1 || (int) ($payload["person"]["id"] ?? 0) !== $id ||
        !hash_equals($version["content_hash"], hash("sha256", $version["report_payload"]))) throw new ValidationException("ข้อมูลฉบับรายงานไม่สมบูรณ์");
    $photo = null;
    if ($payload["photo"]) {
        $bytes = executive_photo_bytes($version, "reports");
        if (!hash_equals($payload["photo"]["sha256"], hash("sha256", $bytes))) throw new ValidationException("รูปฉบับรายงานไม่สมบูรณ์");
        $photo = $payload["photo"] + ["photo_data" => $bytes];
    }
    return ["version" => $version, "payload" => $payload, "photo" => $photo];
}

function executive_personal_version_delete_action(): void
{
    allowed(["superAdmin"]);
    executive_personal_reports_require_schema();
    if (($_POST["delete_confirmed"] ?? "") !== "1") throw new ValidationException("กรุณายืนยันการลบฉบับรายงานก่อน");
    $id = positive_id($_POST["executive_id"] ?? null);
    $versionId = positive_id($_POST["version_id"] ?? null);
    executive_photo_transaction(function (array &$created, array &$removed) use ($id, $versionId): void {
        executive_lock($id);
        $version = row("SELECT * FROM executive_report_versions WHERE id=? AND executive_id=? FOR UPDATE", [$versionId, $id]);
        if (!$version) throw new ValidationException("ไม่พบฉบับรายงานของผู้บริหารท่านนี้");
        query("DELETE FROM executive_report_versions WHERE id=? AND executive_id=?", [$versionId, $id]);
        $removed[] = $version["photo_file"] ?? null;
        audit("executive_personal_report_deleted", "executive", $id, "ลบฉบับรายงาน " . $version["version_no"],
            array_intersect_key($version, array_flip(["id", "version_no", "content_hash"])));
    });
    flash("ลบเฉพาะฉบับรายงานแล้ว ข้อมูลบุคคลและประวัติต้นทางยังอยู่");
    redirect("executive_detail", ["id" => $id]);
}

function executive_personal_export(): never
{
    allowed(["admin", "superAdmin"]);
    executive_personal_reports_require_schema();
    $id = positive_id($_GET["id"] ?? null);
    $versionId = positive_id($_GET["version_id"] ?? null);
    $format = $_GET["format"] ?? "";
    if (!in_array($format, ["pdf", "docx"], true)) throw new ValidationException("เลือกส่งออก PDF หรือ Word");
    $built = executive_personal_version($id, $versionId);
    $version = $built["version"];
    $label = "ฉบับที่ " . $version["version_no"] . " · บันทึก " . be_time($version["created_at"]);
    $bytes = $format === "pdf" ? executive_personal_pdf($built["payload"], $built["photo"], $label) : executive_personal_docx($built["payload"], $built["photo"], $label);
    audit("executive_personal_report_exported", "executive", $id, "ส่งออกรายงานรายบุคคล " . $format, null,
        ["version_id" => $versionId, "version_no" => (int) $version["version_no"], "format" => $format]);
    header("Content-Type: " . ($format === "pdf" ? "application/pdf" : "application/vnd.openxmlformats-officedocument.wordprocessingml.document"));
    header('Content-Disposition: attachment; filename="executive-' . $id . '-v' . (int) $version["version_no"] . '.' . $format . '"');
    header("Cache-Control: no-store, private");
    header("Content-Length: " . strlen($bytes));
    echo $bytes;
    exit;
}

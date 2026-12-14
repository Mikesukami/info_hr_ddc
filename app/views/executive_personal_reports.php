<?php
defined("APP_ENTRY") || exit();

function executive_personal_schema_view(): bool
{
    if (!executives_schema_view()) return false;
    if (executive_personal_reports_ready() && executive_phase4_ready()) return true;
    heading("รายงานประวัติรายบุคคล", "ยังไม่ได้อัปเดตส่วนรายงานรายบุคคล");
    echo '<section class="panel"><p>' . (is_admin() ? 'นำเข้า SQL ระยะ 4–5 ให้เรียบร้อย แล้ว Import database/upgrade_executives_phase6.sql ครั้งเดียว' : 'กรุณาติดต่อผู้ดูแลระบบ') . '</p></section>';
    return false;
}

function executive_personal_hidden_values(array $values): string
{
    $html = "";
    foreach ($values as $key => $value) {
        if (is_array($value)) foreach ($value as $item) $html .= hidden($key . "[]", $item);
        else $html .= hidden($key, $value);
    }
    return $html;
}

function executive_personal_report_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executive_personal_schema_view()) return;
    $id = positive_id($_GET["id"] ?? null);
    $draft = $_SESSION["executive_personal_draft"] ?? [];
    if (($draft["owner"] ?? null) !== actor() || ($draft["id"] ?? null) !== $id || ($draft["expires"] ?? 0) < time() || ($_GET["reset"] ?? "") === "1") $draft = [];
    if (!$draft) unset($_SESSION["executive_personal_draft"]);
    [$record, $sources, $built] = transaction(function () use ($id, $draft): array {
        $record = executive_get($id);
        $sources = executive_personal_sources($id);
        try { $built = executive_personal_build($record, $draft["input"] ?? [], $sources); }
        catch (ValidationException $e) { unset($_SESSION["executive_personal_draft"]); throw $e; }
        return [$record, $sources, $built];
    });
    $payload = $built["payload"];
    $options = $payload["options"];
    $selected = executive_personal_form_values($payload);
    heading("จัดรายงานประวัติรายบุคคล", $record["full_name"], '<a class="button" href="' . h(url("executive_detail", ["id" => $id])) . '">กลับข้อมูลบุคคล</a>');
    echo '<section class="panel">' . form_start("executive_personal_preview") . hidden("executive_id", $id) . hidden("selection", "1") .
        '<div class="form-grid">' . input_field("ชื่อรายงาน", "title", $options["title"]) .
        input_field("ตำแหน่งที่แสดงในรายงาน (ปรับเองได้)", "position_title", $options["position_title"], "text", false, 300) .
        input_field("วันที่ใช้คำนวณอายุ (พ.ศ.)", "as_of", $options["as_of_iso"], "date") .
        select_field("กระดาษ", "orientation", ["P" => "A4 แนวตั้ง", "L" => "A4 แนวนอน"], $options["orientation"]) . '</div>' .
        '<div class="personal-report-checks"><label class="checkline"><input type="checkbox" name="include_photo" value="1"' . ($options["include_photo"] ? ' checked' : '') . '> แสดงรูป</label>' .
        '<label class="checkline"><input type="checkbox" name="include_details" value="1"' . ($options["include_details"] ? ' checked' : '') . '> เพิ่มรายละเอียดตำแหน่งและวันที่ต้นทาง</label></div>';
    foreach (["education" => "ประวัติการศึกษา", "career" => "ประวัติการดำรงตำแหน่ง", "cases" => "ลาศึกษา / ฝึกอบรมที่เชื่อมไว้"] as $key => $label) {
        echo '<details class="personal-report-selection" open><summary>' . h($label) . ' (' . count($sources[$key]) . ' รายการ)</summary>';
        if (!$sources[$key]) echo '<p class="field-hint">ยังไม่มีข้อมูลส่วนนี้</p>';
        foreach ($sources[$key] as $entry) {
            $text = match ($key) {
                "education" => $entry["description"],
                "career" => be_date($entry["movement_date"]) . ' · ' . $entry["movement_type"] . ' · ' . $entry["job_title"] . ' · ' . $entry["org_label"],
                "cases" => case_code($entry) . ' · ' . $entry["type_name"] . ' · ' . executive_case_summary($entry),
            };
            echo '<label class="checkline"><input type="checkbox" name="' . $key . '[]" value="' . h($entry["id"]) . '"' . (in_array((string) $entry["id"], $selected[$key], true) ? ' checked' : '') . '><span>' . h($text) . '</span></label>';
        }
        echo '</details>';
    }
    echo '<p class="field-hint">วันที่อ้างอิงใช้คำนวณอายุและระยะเวลา ไม่กรองประวัติย้อนหลัง เลือกได้เฉพาะแฟ้มที่เชื่อมกับบุคคลนี้ การเลือกในรายงานไม่เปลี่ยนข้อมูลต้นทาง</p>' .
        '<div class="form-actions"><button class="primary">แสดงตัวอย่างตามที่เลือก</button><a class="button" href="' . h(url("executive_personal_report", ["id" => $id, "reset" => 1])) . '">คืนการเลือกเริ่มต้น</a></div></form></section>';
    echo '<section class="panel"><div class="executive-section-head"><h2>ตัวอย่างฉบับที่ยังไม่บันทึก</h2>' . form_start("executive_personal_save") .
        executive_context_fields($record) . hidden("preview_hash", $built["hash"]) . executive_personal_hidden_values($selected) .
        '<button class="primary" type="submit">บันทึกฉบับเพื่อดาวน์โหลด PDF / Word</button></form></div><p class="field-hint">แก้ตัวเลือกด้านบนแล้วกดแสดงตัวอย่างก่อนบันทึกฉบับ การเปิดดูไม่สร้างสำเนาในฐานข้อมูล</p>' .
        '<div class="server-table-scroll"><div class="personal-report-paper">' . executive_personal_html($payload, $built["photo"], "ฉบับร่าง · ยังไม่บันทึก") . '</div></div></section>';
}

function executive_personal_versions_section(array $record): void
{
    if (!executive_personal_reports_ready()) return;
    $versions = rows("SELECT v.id,v.version_no,v.title,v.as_of,v.created_at,u.name AS creator_name
        FROM executive_report_versions v LEFT JOIN users u ON u.id=v.created_by
        WHERE v.executive_id=? ORDER BY v.version_no DESC LIMIT 5", [$record["id"]]);
    echo '<section class="panel"><div class="executive-section-head"><h2>ฉบับรายงานรายบุคคลที่บันทึกไว้</h2><div class="actions">';
    if (is_admin()) echo '<a class="button primary compact" href="' . h(url("executive_personal_report", ["id" => $record["id"]])) . '">จัดรายงานรายบุคคล</a>';
    echo '<a class="button compact" href="' . h(url("executive_report_versions", ["id" => $record["id"]])) . '">ดูทุกฉบับ</a></div></div>';
    if (!$versions) echo '<p class="field-hint">ยังไม่มีฉบับรายงานที่บันทึกไว้</p>';
    foreach ($versions as $version) echo '<p><a href="' . h(url("executive_report_version", ["id" => $record["id"], "version_id" => $version["id"]])) . '">ฉบับที่ ' . h($version["version_no"]) . ' · ' . h($version["title"]) . '</a> <small>บันทึก ' . h(be_time($version["created_at"])) . '</small></p>';
    echo '</section>';
}

function executive_personal_version_delete_form(array $record, int $versionId): string
{
    if (($GLOBALS["user"]["role"] ?? "") !== "superAdmin") return "";
    return str_replace('class="app-form"', 'class="app-form record-delete-form"', form_start("executive_personal_version_delete")) . executive_context_fields($record) . hidden("version_id", $versionId) . hidden("delete_confirmed", "0") . '<button class="button compact danger-quiet">ลบฉบับรายงาน</button></form>';
}

function executive_report_versions_view(): void
{
    if (!executive_personal_schema_view()) return;
    $record = executive_get(positive_id($_GET["id"] ?? null));
    heading("ฉบับรายงานที่บันทึกไว้", $record["full_name"], '<a class="button" href="' . h(url("executive_detail", ["id" => $record["id"]])) . '">กลับข้อมูลบุคคล</a>');
    $data = page_data("executive_report_versions v LEFT JOIN users u ON u.id=v.created_by", " WHERE v.executive_id=?", [$record["id"]],
        "v.id,v.version_no,v.title,v.as_of,v.created_at,u.name AS creator_name", "v.version_no DESC");
    echo '<section class="panel"><div class="server-table-scroll"><table class="server-table executive-version-table"><thead><tr><th>ฉบับ / ชื่อรายงาน</th><th>วันที่อ้างอิง</th><th>บันทึกโดย</th><th>จัดการ</th></tr></thead><tbody>';
    foreach ($data["items"] as $version) {
        echo '<tr><td>ฉบับที่ ' . h($version["version_no"]) . ' · ' . h($version["title"]) . '</td><td>' . h(be_date($version["as_of"])) . '</td><td>' . h($version["creator_name"]) . '<span class="subline">' . h(be_time($version["created_at"])) . '</span></td><td><div class="actions"><a class="button compact" href="' . h(url("executive_report_version", ["id" => $record["id"], "version_id" => $version["id"]])) . '">เปิดฉบับ</a>' . executive_personal_version_delete_form($record, (int) $version["id"]) . '</div></td></tr>';
    }
    if (!$data["items"]) echo '<tr><td colspan="4">ยังไม่มีฉบับรายงานที่บันทึกไว้</td></tr>';
    echo '</tbody></table></div>';
    paginate($data);
    echo '</section>';
}

function executive_report_version_view(): void
{
    if (!executive_personal_schema_view()) return;
    $id = positive_id($_GET["id"] ?? null);
    $built = executive_personal_version($id, positive_id($_GET["version_id"] ?? null));
    $version = $built["version"];
    $actions = '<a class="button" href="' . h(url("executive_report_versions", ["id" => $id])) . '">ทุกฉบับ</a>';
    if (is_admin()) {
        foreach (["pdf" => "PDF", "docx" => "Word"] as $format => $label) $actions .= '<a class="button primary" href="' . h(url("executive_personal_export", ["id" => $id, "version_id" => $version["id"], "format" => $format])) . '">ดาวน์โหลด ' . $label . '</a>';
        $actions .= '<a class="button" href="' . h(url("executive_personal_report", ["id" => $id])) . '">จัดฉบับจากข้อมูลปัจจุบัน</a>';
    }
    heading("รายงานรายบุคคล ฉบับที่ " . $version["version_no"], $built["payload"]["person"]["full_name"], $actions);
    echo '<section class="panel"><p class="field-hint">บันทึก ' . h(be_time($version["created_at"])) . ' โดย ' . h($version["creator_name"]) . ' · เนื้อหาและรูปคงตามเวลาที่บันทึกฉบับนี้ การแก้ข้อมูลต้นทางไม่เปลี่ยนฉบับเดิม</p>' .
        '<div class="server-table-scroll"><div class="personal-report-paper">' . executive_personal_html($built["payload"], $built["photo"], "ฉบับที่ " . $version["version_no"] . " · บันทึก " . be_time($version["created_at"])) . '</div></div></section>';
}

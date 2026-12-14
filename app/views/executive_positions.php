<?php
defined("APP_ENTRY") || exit();

function executive_position_schema_view(): bool
{
    if (executive_positions_ready()) return true;
    heading("กรอบตำแหน่งและรายงานผู้บริหาร", "ส่วนนี้ยังไม่ได้อัปเดตฐานข้อมูล");
    echo '<section class="panel"><p>' . (is_admin() ? 'สำรองฐานข้อมูล แล้ว Import database/upgrade_executives_phase5.sql ครั้งเดียวหลังระยะ 4' : 'กรุณาติดต่อผู้ดูแลระบบเพื่อเปิดส่วนนี้') . '</p></section>';
    return false;
}

function executive_position_navigation(): string
{
    return '<a class="button" href="' . h(url("executives")) . '">ข้อมูลบุคคล</a><a class="button" href="' . h(url("executive_positions")) . '">กรอบตำแหน่ง</a>' .
        (is_admin() ? '<a class="button" href="' . h(url("executive_position_report")) . '">รายงานผู้บริหาร</a>' : '');
}

function executive_position_delete_form(array $record, bool $group = false): string
{
    if (($GLOBALS["user"]["role"] ?? "") !== "superAdmin") return "";
    return str_replace('class="app-form"', 'class="app-form record-delete-form"', form_start($group ? "executive_group_delete" : "executive_position_delete")) .
        hidden("id", $record["id"]) . hidden("revision", $record["revision"]) . hidden("delete_confirmed", "0") .
        '<button class="button compact danger-quiet" data-delete-label="' . h($group ? $record["name"] : $record["management_title"]) . '">' . ($group ? 'ลบหมวด' : 'ลบกรอบ') . '</button></form>';
}

function executive_positions_view(): void
{
    if (!executive_position_schema_view()) return;
    $actions = executive_position_navigation();
    if (is_admin()) $actions .= '<a class="button primary" href="' . h(url("executive_position_form")) . '">เพิ่มกรอบตำแหน่ง</a><a class="button" href="' . h(url("executive_group_form")) . '">เพิ่มหมวด</a>';
    heading("กรอบตำแหน่งบริหาร", "แยกกรอบตำแหน่งจากบุคคล รองรับตำแหน่งว่างและผู้รักษาการ", $actions);
    $groups = rows("SELECT * FROM executive_position_groups ORDER BY sort_order,id");
    $positions = rows(executive_position_select() . " ORDER BY g.sort_order,g.id,p.sort_order,p.id");
    if (!$groups) echo '<section class="panel"><p>ยังไม่มีหมวดตำแหน่ง ให้ผู้ดูแลเพิ่มหมวดก่อน เช่น รองอธิบดี หรือผู้ทรงคุณวุฒิ โดยไม่สร้างบุคคลตัวอย่างอัตโนมัติ</p></section>';
    foreach ($groups as $group) {
        $items = array_values(array_filter($positions, fn($p) => (int) $p["group_id"] === (int) $group["id"]));
        echo '<section class="panel"><div class="executive-section-head"><div><h2>' . h($group["name"]) . '</h2><small>' . h(EXECUTIVE_LAYOUTS[$group["layout"]]) . ' · ' . count($items) . ' กรอบ' . ($group["active"] ? '' : ' · ปิดใช้งาน') . '</small></div>';
        if (is_admin()) echo '<div class="actions"><a class="button compact" href="' . h(url("executive_group_form", ["id" => $group["id"]])) . '">แก้ไขหมวด</a>' . executive_position_delete_form($group, true) . '</div>';
        echo '</div><div class="server-table-scroll"><table class="server-table executive-position-table"><thead><tr><th>หน่วยงาน / ตำแหน่ง</th><th>สายงาน / ระดับ / เลขที่</th><th>ผู้ดำรงตำแหน่ง</th><th>ผู้รักษาการ</th>';
        if (is_admin()) echo '<th>จัดการ</th>';
        echo '</tr></thead><tbody>';
        foreach ($items as $p) {
            echo '<tr><td>' . h($p["management_title"]) . '<span class="subline">' . h($p["unit_label"]) . ($p["active"] ? '' : ' · ปิดใช้งาน') . '</span></td><td>' . h($p["job_title"] ?: "—") . '<span class="subline">' . h($p["position_level"] . ' · ' . $p["position_number"]) . '</span></td><td>';
            if ($p["holder_id"]) echo '<a href="' . h(url("executive_detail", ["id" => $p["holder_id"]])) . '">' . h($p["holder_name"]) . '</a>';
            else echo '<span class="badge neutral">ว่าง</span>' . ($p["vacancy_date"] ? '<span class="subline">ตั้งแต่ ' . h(be_date($p["vacancy_date"])) . '</span>' : '');
            echo '</td><td>' . h($p["acting_name"] ?: "—") . '</td>';
            if (is_admin()) echo '<td><div class="actions"><a class="button compact" href="' . h(url("executive_position_form", ["id" => $p["id"]])) . '">แก้ไข</a>' . executive_position_delete_form($p) . '</div></td>';
            echo '</tr>';
        }
        if (!$items) echo '<tr><td colspan="' . (is_admin() ? 5 : 4) . '">ยังไม่มีกรอบตำแหน่งในหมวดนี้</td></tr>';
        echo '</tbody></table></div></section>';
    }
}

function executive_group_form_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executive_position_schema_view()) return;
    $id = empty($_GET["id"]) ? null : positive_id($_GET["id"]);
    $record = $id ? row("SELECT * FROM executive_position_groups WHERE id=?", [$id]) : [];
    if ($id && !$record) throw new ValidationException("ไม่พบหมวดตำแหน่ง");
    heading($id ? "แก้ไขหมวดตำแหน่ง" : "เพิ่มหมวดตำแหน่ง", "ตั้งชื่อหมวดและเลือกรูปแบบตารางตามรายงานต้นแบบ");
    echo '<section class="panel form-page">' . form_start("executive_group_save");
    if ($id) echo hidden("id", $id) . hidden("revision", $record["revision"]);
    echo '<div class="form-grid">' . input_field("ชื่อหมวด", "name", $record["name"] ?? "") .
        select_field("รูปแบบตาราง", "layout", EXECUTIVE_LAYOUTS, $record["layout"] ?? "deputy") .
        input_field("ลำดับแสดง (0–65535)", "sort_order", $record["sort_order"] ?? 0, "number", false, 5) .
        select_field("สถานะ", "active", [1 => "เปิดใช้งาน", 0 => "ปิดใช้งาน"], $record["active"] ?? 1) . '</div>' .
        '<p class="field-hint">หมวดที่ปิดใช้งานยังเก็บข้อมูลไว้ แต่ไม่นำไปออกรายงาน</p>' . form_end("บันทึกหมวด", "executive_positions") . '</section>';
}

function executive_position_form_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executive_position_schema_view()) return;
    $record = empty($_GET["id"]) ? [] : executive_position_get(positive_id($_GET["id"]));
    $groups = rows("SELECT id,name,active FROM executive_position_groups WHERE active=1 OR id=? ORDER BY sort_order,id", [$record["group_id"] ?? 0]);
    heading($record ? "แก้ไขกรอบตำแหน่ง" : "เพิ่มกรอบตำแหน่ง", "ข้อความตำแหน่งในรายงานปรับเองได้ โดยไม่เปลี่ยนข้อมูลบุคคลต้นทาง");
    if (!$groups) {
        echo '<section class="panel"><p>เพิ่มหมวดก่อนบันทึกกรอบตำแหน่ง</p><a class="button primary" href="' . h(url("executive_group_form")) . '">เพิ่มหมวด</a></section>';
        return;
    }
    echo '<section class="panel form-page">' . form_start("executive_position_save");
    if ($record) echo hidden("id", $record["id"]) . hidden("revision", $record["revision"]);
    $choices = [];
    foreach ($groups as $g) $choices[$g["id"]] = $g["name"] . ($g["active"] ? "" : " (ปิดใช้งาน)");
    echo '<fieldset class="form-section"><legend>ข้อมูลกรอบตำแหน่ง</legend><div class="form-grid">' . select_field("หมวดตำแหน่ง", "group_id", $choices, $record["group_id"] ?? "");
    foreach (EXECUTIVE_POSITION_FIELDS as $key => $label) {
        if (str_ends_with($key, "display_title") || $key === "acting_label") continue;
        echo input_field($label, $key, $record[$key] ?? "", "text", $key === "management_title", $key === "position_number" ? 50 : 200);
    }
    echo '</div></fieldset><fieldset class="form-section"><legend>ผู้ดำรงตำแหน่งและรักษาการ</legend><div class="form-grid">';
    $persons = rows("SELECT id,full_name,active FROM executives WHERE active=1 OR id IN (?,?) ORDER BY full_name,id", [$record["holder_id"] ?? 0, $record["acting_id"] ?? 0]);
    foreach (["holder_id" => "ผู้ดำรงตำแหน่ง", "acting_id" => "ผู้รักษาการ / ผู้ได้รับมอบหมาย"] as $key => $label) {
        $options = ["" => "ยังไม่ระบุ / ว่าง"];
        foreach ($persons as $person) $options[$person["id"]] = $person["full_name"] . ($person["active"] ? "" : " (เก็บเป็นประวัติ)");
        echo str_replace([' required', ' <span class="required">*</span>'], "", select_field($label, $key, $options, $record[$key] ?? "", true));
    }
    foreach (["holder_display_title", "acting_display_title"] as $key) echo input_field(EXECUTIVE_POSITION_FIELDS[$key], $key, $record[$key] ?? "", "text", false);
    echo input_field(EXECUTIVE_POSITION_FIELDS["acting_label"], "acting_label", $record["acting_label"] ?? "รักษาการ", "text", false, 100);
    echo input_field("วันที่เริ่มว่าง (ถ้ามี)", "vacancy_date", $record["vacancy_date"] ?? "", "date", false) . '</div><p class="field-hint">เว้นผู้ดำรงตำแหน่งเพื่อระบุว่าว่าง เลือกผู้รักษาการแยกได้ ข้อความกำกับกรอกตามคำสั่งจริง เช่น รักษาการ หรือผู้ได้รับมอบหมาย หรือเว้นว่าง ตำแหน่งในรายงานปรับเองได้</p></fieldset>' .
        '<div class="form-grid">' . input_field("ลำดับในหมวด (0–65535)", "sort_order", $record["sort_order"] ?? 0, "number", false, 5) .
        select_field("สถานะ", "active", [1 => "เปิดใช้งาน", 0 => "ปิดใช้งาน"], $record["active"] ?? 1) . textarea_field("หมายเหตุในรายงาน (ไม่บังคับ)", "note", $record["note"] ?? "") . '</div>' .
        form_end("บันทึกกรอบตำแหน่ง", "executive_positions") . '</section>';
}

function executive_position_report_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executive_position_schema_view()) return;
    $options = executive_report_options();
    $groups = transaction(fn() => executive_report_groups($options["group_id"] ? [$options["group_id"]] : []));
    heading("รายงานผู้บริหารและผู้ทรงคุณวุฒิ", "เลือกหมวด ตรวจตัวอย่าง แล้วดาวน์โหลด PDF หรือ Word", executive_position_navigation());
    $all = rows("SELECT id,name FROM executive_position_groups WHERE active=1 ORDER BY sort_order,id");
    echo '<section class="panel"><form method="get" class="executive-report-filters">' . hidden("page", "executive_position_report") .
        '<label class="full">ชื่อรายงาน<input name="title" required maxlength="200" value="' . h($options["title"]) . '"></label>' .
        '<label>หมวด<select name="group_id"><option value="">ทุกหมวดที่เปิดใช้งาน</option>';
    foreach ($all as $g) echo '<option value="' . h($g["id"]) . '"' . selected($g["id"], $options["group_id"]) . '>' . h($g["name"]) . '</option>';
    echo '</select></label><label>วันที่อ้างอิง (พ.ศ.)<input name="as_of" data-be-date maxlength="10" required value="' . h($options["as_of"]) . '"></label>' .
        '<label>กระดาษ<select name="orientation"><option value="P"' . selected("P", $options["orientation"]) . '>A4 แนวตั้ง</option><option value="L"' . selected("L", $options["orientation"]) . '>A4 แนวนอน</option></select></label><button class="primary">แสดงตัวอย่าง</button></form>' .
        '<p class="field-hint">ใช้ข้อมูลปัจจุบัน วันที่อ้างอิงไม่ใช่การเรียกข้อมูลย้อนหลัง หมวดและกรอบที่ปิดใช้งานไม่นำมารายงาน</p>';
    if ($groups) {
        $params = array_filter($options, fn($v) => $v !== null);
        echo '<div class="actions"><a class="button primary" href="' . h(url("executive_position_export", $params + ["format" => "pdf"])) . '">ดาวน์โหลด PDF</a><a class="button" href="' . h(url("executive_position_export", $params + ["format" => "docx"])) . '">ดาวน์โหลด Word</a></div>';
    }
    echo '</section><section class="panel executive-report-preview">';
    if (!$groups) echo '<p>ยังไม่มีหมวดที่เปิดใช้งาน ให้เพิ่มหมวดและกรอบตำแหน่งก่อนออกรายงาน</p>';
    else echo '<div class="server-table-scroll"><div class="executive-report-paper">' . executive_report_html($groups, $options) . '</div></div>';
    echo '</section>';
}

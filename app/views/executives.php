<?php
defined("APP_ENTRY") || exit();

function executives_schema_view(): bool
{
    if (executives_ready()) {
        return true;
    }
    heading("ข้อมูลผู้บริหาร", "โมดูลใหม่ยังไม่ได้อัปเดตฐานข้อมูล");
    echo '<section class="panel"><p>ทะเบียนลาเดิมยังใช้งานได้ตามปกติ</p>';
    if (is_admin()) {
        echo '<p>เลือกฐานข้อมูลเดิมใน phpMyAdmin แล้ว Import <strong>database/upgrade_executives_core.sql</strong> ครั้งเดียว จากนั้นเปิดหน้านี้ใหม่</p>';
    } else {
        echo '<p>กรุณาติดต่อผู้ดูแลระบบเพื่อเปิดใช้งานโมดูลนี้</p>';
    }
    echo '</section>';
    return false;
}

function executives_view(): void
{
    if (!executives_schema_view()) return;
    $q = mb_substr(is_string($_GET["q"] ?? null) ? trim($_GET["q"]) : "", 0, 200);
    $active = is_string($_GET["active"] ?? null) ? $_GET["active"] : "1";
    $where = [];
    $params = [];
    if ($q !== "") {
        $term = "%" . str_replace(["!", "%", "_"], ["!!", "!%", "!_"], $q) . "%";
        $where[] = "(s.full_name LIKE ? ESCAPE '!' OR s.job_title LIKE ? ESCAPE '!' OR s.org_name LIKE ? ESCAPE '!')";
        $params = [$term, $term, $term];
    }
    if (in_array($active, ["0", "1"], true)) {
        $where[] = "s.active=?";
        $params[] = (int) $active;
    }
    $hasPhoto = executive_phase4_ready()
        ? "EXISTS (SELECT 1 FROM executive_photos p WHERE p.executive_id=s.id)"
        : "0";
    $data = page_data(
        "(" . executive_select() . ") s",
        $where ? " WHERE " . implode(" AND ", $where) : "",
        $params,
        "s.id,s.full_name,s.job_title,s.position_level,s.org_name,s.active,s.revision,$hasPhoto AS has_photo",
        "s.full_name,s.id",
    );
    $actions = '<a class="button" href="' . h(url("executive_positions")) . '">กรอบตำแหน่งบริหาร</a>';
    if (is_admin()) $actions .= '<a class="button" href="' . h(url("executive_position_report")) . '">รายงานผู้บริหาร</a><a class="button" href="' . h(url("executive_import")) . '">นำเข้า Excel</a><a class="button primary" href="' . h(url("executive_form")) . '">' . icon("plus") . 'เพิ่มผู้บริหาร</a>';
    heading("ข้อมูลผู้บริหาร", "ข้อมูลบุคคล การศึกษา และประวัติดำรงตำแหน่ง", $actions);
    echo '<section class="panel"><form method="get" class="executive-filter">' . hidden("page", "executives") .
        '<label>ค้นหาชื่อ ตำแหน่ง หรือสำนัก/กอง<input type="search" name="q" maxlength="200" value="' . h($q) . '"></label>' .
        '<label>สถานะ<select name="active">';
    foreach (["" => "ทั้งหมด", "1" => "ใช้งาน", "0" => "เก็บเป็นประวัติ"] as $key => $label) {
        echo '<option value="' . h($key) . '"' . selected($key, $active) . '>' . h($label) . '</option>';
    }
    echo '</select></label><div class="actions"><button class="primary">ค้นหา</button><a class="button" href="' .
        h(url("executives")) . '">ล้าง</a></div></form><div class="server-table-scroll"><table class="server-table executive-table">' .
        '<thead><tr><th>ชื่อ–นามสกุล</th><th>ตำแหน่ง / ระดับ</th><th>สำนัก/กอง</th><th>สถานะ</th><th>จัดการ</th></tr></thead><tbody>';
    foreach ($data["items"] as $record) {
        $avatar = $record["has_photo"]
            ? '<img src="' . h(url("executive_photo", ["id" => $record["id"], "v" => $record["revision"]])) .
                '" width="40" height="50" loading="lazy" decoding="async" alt="">'
            : icon("users");
        echo '<tr><td><div class="executive-list-person"><span class="executive-list-avatar" aria-hidden="true">' . $avatar .
            '</span><span>' . h($record["full_name"]) . '</span></div></td><td>' . h($record["job_title"] ?: "—") .
            '<span class="subline">' . h($record["position_level"]) . '</span></td><td>' . h($record["org_name"] ?: "—") .
            '</td><td><span class="badge ' . ($record["active"] ? 'success' : 'neutral') . '">' .
            ($record["active"] ? 'ใช้งาน' : 'เก็บเป็นประวัติ') . '</span></td><td><a class="button compact" href="' .
            h(url("executive_detail", ["id" => $record["id"]])) . '">ดูข้อมูล</a></td></tr>';
    }
    if (!$data["items"]) echo '<tr><td colspan="5">ยังไม่มีข้อมูลที่ตรงกับเงื่อนไข</td></tr>';
    echo '</tbody></table></div>';
    paginate($data);
    echo '</section>';
}

/** วันอ้างอิงเพื่อดูค่าคำนวณ ไม่ทำให้ค่าที่คำนวณค้างอยู่ในฐานข้อมูล */
function executive_as_of(): string
{
    $value = $_GET["as_of"] ?? "";
    if ($value === "") return date("Y-m-d");
    if (!is_string($value) || !preg_match('~^(\d{2})/(\d{2})/(\d{4})$~', $value, $m) ||
        (int) $m[3] < 2400 || (int) $m[3] > 2800 || !checkdate((int) $m[2], (int) $m[1], (int) $m[3] - 543)) {
        throw new ValidationException("วันที่อ้างอิงต้องเป็น วว/ดด/พ.ศ. ที่ถูกต้อง");
    }
    return sprintf("%04d-%02d-%02d", (int) $m[3] - 543, (int) $m[2], (int) $m[1]);
}

function executive_delete_form(array $record, ?int $entryId = null): string
{
    if (($GLOBALS["user"]["role"] ?? "") !== "superAdmin") return "";
    $form = form_start($entryId ? "executive_career_delete" : "executive_delete");
    $form = str_replace('class="app-form"', 'class="app-form record-delete-form"', $form);
    return $form . hidden("executive_id", $record["id"]) . hidden("revision", $record["revision"]) .
        hidden("delete_confirmed", "0") . ($entryId ? hidden("entry_id", $entryId) : "") .
        '<button class="button compact danger-quiet" type="submit" data-delete-label="' . h($record["full_name"]) . '">' .
        ($entryId ? 'ลบประวัตินี้' : 'ลบข้อมูลผู้บริหาร') . '</button></form>';
}

function executive_detail_view(): void
{
    if (!executives_schema_view()) return;
    $record = executive_get(positive_id($_GET["id"] ?? null));
    $asOf = executive_as_of();
    $actions = '<a class="button" href="' . h(url("executives")) . '">กลับรายการ</a>';
    if (is_admin()) {
        $actions .= '<a class="button primary" href="' . h(url("executive_form", ["id" => $record["id"]])) . '">แก้ไขข้อมูล</a>';
        $actions .= '<a class="button" href="' . h(url("executive_personal_report", ["id" => $record["id"]])) . '">รายงานรายบุคคล</a>';
    }
    heading($record["full_name"], "ข้อมูลผู้บริหาร · " . ($record["active"] ? "ใช้งาน" : "เก็บเป็นประวัติ"), $actions);
    executive_photo_section($record);
    echo '<section class="panel"><form method="get" class="executive-asof">' . hidden("page", "executive_detail") .
        hidden("id", $record["id"]) . '<label>คำนวณอายุและระยะเวลา ณ วันที่ (พ.ศ.)<input name="as_of" data-be-date maxlength="10" value="' .
        h(be_date($asOf)) . '" pattern="[0-9]{2}/[0-9]{2}/[0-9]{4}"></label><button class="primary">แสดงผล</button></form>' .
        '<div class="executive-facts">';
    foreach (["อายุ" => "birth_date", "อายุราชการ" => "service_start_date", "ระยะเวลาดำรงตำแหน่ง" => "position_start_date", "ระยะเวลาอยู่ในระดับ" => "level_start_date"] as $label => $key) {
        echo '<div><small>' . h($label) . '</small><strong>' . h(executive_duration($record[$key], $asOf)) . '</strong></div>';
    }
    echo '</div><p class="field-hint">ใช้ข้อมูลปัจจุบันคำนวณตามวันที่อ้างอิง ไม่ใช่รายงานข้อมูลบุคคลย้อนหลัง</p><dl class="detail-grid">';
    $national = $record["national_id"];
    $fields = [
        "เลขบัตรประชาชน" => $national ? (is_admin() ? $national : substr($national, 0, 1) . str_repeat("*", 10) . substr($national, -2)) : "—",
        "สำนัก/กอง (ตามกฎหมาย)" => $record["org_name"],
        "สำนัก/กอง (ตามปฏิบัติ)" => $record["org_ass_name"],
    ];
    foreach (EXECUTIVE_TEXT_FIELDS as $key => [$label]) $fields[$label] = $record[$key];
    foreach (EXECUTIVE_DATE_FIELDS as $key => $label) $fields[$label] = be_date($record[$key]);
    foreach ($fields as $label => $value) {
        echo '<div><dt>' . h($label) . '</dt><dd>' . h($value === null || $value === "" ? "—" : $value) . '</dd></div>';
    }
    echo '</dl></section>';
    executive_education_section($record);
    $actions = is_admin() ? '<a class="button primary" href="' . h(url("executive_career_form", ["id" => $record["id"]])) . '">เพิ่มประวัติดำรงตำแหน่ง</a>' : "";
    echo '<section class="panel"><div class="executive-section-head"><h2>ประวัติการดำรงตำแหน่ง</h2>' . $actions . '</div>' .
        '<div class="server-table-scroll"><table class="server-table executive-history"><thead><tr><th>วันเดือนปี</th>';
    foreach (EXECUTIVE_CAREER_FIELDS as [$label]) echo '<th>' . h($label) . '</th>';
    echo '<th>หมายเหตุ</th>';
    if (is_admin()) echo '<th>จัดการ</th>';
    echo '</tr></thead><tbody>';
    $history = executive_history((int) $record["id"]);
    foreach ($history as $entry) {
        echo '<tr><td>' . h(be_date($entry["movement_date"]) ?: "—") . '</td>';
        foreach (EXECUTIVE_CAREER_FIELDS as $key => [$label]) echo '<td>' . h($entry[$key] !== "" ? $entry[$key] : "—") . '</td>';
        echo '<td>' . h($entry["note"] ?? "") . '</td>';
        if (is_admin()) {
            echo '<td><a class="button compact" href="' . h(url("executive_career_form", ["id" => $record["id"], "entry_id" => $entry["id"]])) .
                '">แก้ไข</a>' . executive_delete_form($record, (int) $entry["id"]) . '</td>';
        }
        echo '</tr>';
    }
    if (!$history) echo '<tr><td colspan="' . (is_admin() ? 9 : 8) . '">ยังไม่มีประวัติดำรงตำแหน่ง</td></tr>';
    echo '</tbody></table></div><p class="field-hint">เรียงวันที่เก่าไปใหม่ รายการไม่ทราบวันที่อยู่ท้ายตาราง</p></section>';
    executive_links_section($record);
    executive_personal_versions_section($record);
    echo '<div class="executive-section-head"><small>สร้าง ' . h(be_time($record["created_at"])) . ' โดย ' . h($record["creator_name"]) .
        ' · แก้ไขล่าสุด ' . h(be_time($record["updated_at"])) . ' โดย ' . h($record["editor_name"]) . '</small>' . executive_delete_form($record) . '</div>';
}

function executive_org_field(string $label, string $key, mixed $value): string
{
    $choices = ["" => "ยังไม่ระบุ"];
    foreach (references("org", $value ? (int) $value : null) as $item) {
        $choices[$item["id"]] = $item["label"] . ($item["active"] ? "" : " (ปิดใช้งาน — ค่าเดิม)");
    }
    return str_replace([' required', ' <span class="required">*</span>'], "", select_field($label, $key, $choices, $value, true));
}

function executive_form_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executives_schema_view()) return;
    $record = empty($_GET["id"]) ? [] : executive_get(positive_id($_GET["id"]));
    heading($record ? "แก้ไขข้อมูลผู้บริหาร" : "เพิ่มข้อมูลผู้บริหาร", "กรอกชื่อพร้อมคำนำหน้า ส่วนที่ยังไม่ทราบเว้นว่างได้");
    echo '<section class="panel form-page">' . form_start("executive_save");
    if ($record) echo hidden("id", $record["id"]) . hidden("revision", $record["revision"]);
    echo '<fieldset class="form-section"><legend>ข้อมูลบุคคลและสถานะ</legend><div class="form-grid">' .
        input_field("ชื่อ–นามสกุลพร้อมคำนำหน้า", "full_name", $record["full_name"] ?? "") .
        input_field("เลขบัตรประชาชน (หากมี)", "national_id", $record["national_id"] ?? "", "text", false, 13) .
        executive_org_field("สำนัก/กอง (ตามกฎหมาย)", "org_id", $record["org_id"] ?? "") .
        executive_org_field("สำนัก/กอง (ตามปฏิบัติ)", "org_ass_id", $record["org_ass_id"] ?? "") .
        select_field("สถานะ", "active", ["1" => "ใช้งาน", "0" => "เก็บเป็นประวัติ"], $record["active"] ?? 1) .
        '</div><p class="field-hint">เก็บเป็นประวัติใช้สำหรับบุคคลที่ไม่อยู่ในรายชื่อปัจจุบัน โดยไม่ลบประวัติเดิม</p></fieldset>' .
        '<fieldset class="form-section"><legend>ตำแหน่งปัจจุบันและข้อมูลก่อนหน้า</legend><div class="form-grid">';
    foreach (EXECUTIVE_TEXT_FIELDS as $key => [$label, $max]) echo input_field($label, $key, $record[$key] ?? "", "text", false, $max);
    echo '</div></fieldset><fieldset class="form-section"><legend>วันที่ต้นทาง (พ.ศ.)</legend><div class="form-grid">';
    foreach (EXECUTIVE_DATE_FIELDS as $key => $label) echo input_field($label, $key, $record[$key] ?? "", "date", false);
    echo '</div><p class="field-hint">วันเกษียณกรอกตามข้อมูลที่ยืนยันแล้ว ระบบไม่เดาวันเกษียณจากวันเกิด</p></fieldset>' .
        '<p class="field-hint">บันทึกข้อมูลบุคคลก่อน แล้วเพิ่มประวัติการศึกษาแยกทีละรายการในหน้ารายบุคคลได้ ไม่จำกัดเพียงหนึ่งประวัติ</p>' .
        form_end("บันทึกข้อมูล", $record ? "executive_detail" : "executives", $record ? ["id" => $record["id"]] : []) . '</section>';
}

function executive_education_section(array $record): void
{
    echo '<section class="panel"><div class="executive-section-head"><h2>ประวัติการศึกษา</h2>';
    $ready = executive_education_ready();
    if (is_admin() && $ready) {
        echo '<a class="button primary compact" href="' . h(url("executive_education_form", ["id" => $record["id"]])) . '">เพิ่มประวัติการศึกษา</a>';
    }
    echo '</div>';
    if (!$ready) {
        echo '<div class="preserve-lines">' . h($record["education_text"] ?: "ยังไม่มีข้อมูล") . '</div>';
        if (is_admin()) echo '<p class="field-hint">นำเข้า database/upgrade_executives_phase3.sql ครั้งเดียว เพื่อเพิ่มประวัติการศึกษาได้หลายรายการ ข้อความเดิมจะย้ายเป็นหนึ่งรายการ</p>';
    } else {
        $entries = rows("SELECT * FROM executive_education_history WHERE executive_id=? ORDER BY id", [$record["id"]]);
        if (!$entries) echo '<p class="field-hint">ยังไม่มีประวัติการศึกษา เพิ่มได้ทีละรายการ เช่น ปริญญาตรีหนึ่งรายการ ปริญญาโทอีกหนึ่งรายการ</p>';
        foreach ($entries as $index => $entry) {
            echo '<article class="executive-education-entry"><span class="executive-entry-number">' . ($index + 1) . '</span><div class="executive-education-copy"><div class="preserve-lines">' . h($entry["description"]) . '</div>';
            if (!empty($entry["note"])) echo '<p class="executive-note preserve-lines"><strong>หมายเหตุ:</strong> ' . h($entry["note"]) . '</p>';
            echo '</div>';
            if (is_admin()) {
                echo '<div class="actions"><a class="button compact" href="' . h(url("executive_education_form", ["id" => $record["id"], "entry_id" => $entry["id"]])) . '">แก้ไข</a>';
                if (($GLOBALS["user"]["role"] ?? "") === "superAdmin") {
                    echo str_replace('class="app-form"', 'class="app-form record-delete-form"', form_start("executive_education_delete")) . hidden("executive_id", $record["id"]) .
                        hidden("revision", $record["revision"]) . hidden("entry_id", $entry["id"]) . hidden("delete_confirmed", "0") .
                        '<button class="button compact danger-quiet" data-delete-label="' . h($record["full_name"]) . '">ลบประวัตินี้</button></form>';
                }
                echo '</div>';
            }
            echo '</article>';
        }
    }
    echo '</section>';
}

function executive_education_form_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executives_schema_view()) return;
    executive_education_require_schema();
    $record = executive_get(positive_id($_GET["id"] ?? null));
    $entryId = empty($_GET["entry_id"]) ? null : positive_id($_GET["entry_id"]);
    $entry = $entryId ? row("SELECT * FROM executive_education_history WHERE id=? AND executive_id=?", [$entryId, $record["id"]]) : [];
    if ($entryId && !$entry) {
        http_response_code(404);
        throw new ValidationException("ไม่พบประวัติการศึกษาของผู้บริหารท่านนี้");
    }
    heading($entryId ? "แก้ไขประวัติการศึกษา" : "เพิ่มประวัติการศึกษา", $record["full_name"]);
    echo '<section class="panel form-page">' . form_start("executive_education_save") .
        hidden("executive_id", $record["id"]) . hidden("revision", $record["revision"]);
    if ($entryId) echo hidden("entry_id", $entryId);
    echo '<label class="executive-education-label">รายละเอียดประวัติการศึกษา <span class="required">*</span><textarea name="description" required maxlength="6000" rows="5">' .
        h(old("description", $entry["description"] ?? "")) . '</textarea></label>' .
        '<p class="field-hint">หนึ่งรายการต่อหนึ่งประวัติ เขียนรวมวุฒิ สาขา สถาบัน หรือปีที่จบได้ตามต้องการ ไม่เกิน 6,000 ตัวอักษร แล้วเพิ่มรายการถัดไปได้</p>' .
        textarea_field("หมายเหตุ (ไม่บังคับ)", "note", $entry["note"] ?? "", false) .
        form_end("บันทึกประวัติการศึกษา", "executive_detail", ["id" => $record["id"]]) . '</section>';
}

function executive_career_form_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executives_schema_view()) return;
    $record = executive_get(positive_id($_GET["id"] ?? null));
    $entryId = empty($_GET["entry_id"]) ? null : positive_id($_GET["entry_id"]);
    $entry = $entryId ? row("SELECT * FROM executive_career_history WHERE id=? AND executive_id=?", [$entryId, $record["id"]]) : [];
    if ($entryId && !$entry) {
        http_response_code(404);
        throw new ValidationException("ไม่พบประวัติของผู้บริหารท่านนี้");
    }
    heading($entryId ? "แก้ไขประวัติดำรงตำแหน่ง" : "เพิ่มประวัติดำรงตำแหน่ง", $record["full_name"] . " · ไม่บังคับกรอกทุกช่อง");
    echo '<section class="panel form-page">' . form_start("executive_career_save") .
        hidden("executive_id", $record["id"]) . hidden("revision", $record["revision"]);
    if ($entryId) echo hidden("entry_id", $entryId);
    echo '<div class="form-grid">' . input_field("วันเดือนปี", "movement_date", $entry["movement_date"] ?? "", "date", false);
    foreach (EXECUTIVE_CAREER_FIELDS as $key => [$label, $max]) echo input_field($label, $key, $entry[$key] ?? "", "text", false, $max);
    echo '</div>' . textarea_field("หมายเหตุ (ไม่บังคับ)", "note", $entry["note"] ?? "", false) .
        '<p class="field-hint">ระบุอย่างน้อยหนึ่งช่อง ชื่อหน่วยงานและกรมในอดีตกรอกได้ตามเอกสาร ไม่จำเป็นต้องเป็นหน่วยงานในกรมปัจจุบัน</p>' .
        form_end("บันทึกประวัติ", "executive_detail", ["id" => $record["id"]]) . '</section>';
}

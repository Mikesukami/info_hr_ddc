<?php
defined("APP_ENTRY") || exit();

function executive_phase4_hint(): void
{
    if (is_admin()) echo '<p class="field-hint">เปิดใช้รูปและเชื่อมทะเบียนลาโดย Import database/upgrade_executives_phase4.sql ครั้งเดียว</p>';
}

function executive_context_fields(array $record): string
{
    return hidden("executive_id", $record["id"]) . hidden("revision", $record["revision"]);
}

function executive_media_delete_form(array $record, string $action, string $label, ?int $linkId = null): string
{
    if (($GLOBALS["user"]["role"] ?? "") !== "superAdmin") return "";
    return str_replace('class="app-form"', 'class="app-form record-delete-form"', form_start($action)) .
        executive_context_fields($record) . hidden("delete_confirmed", "0") .
        ($linkId ? hidden("link_id", $linkId) : "") .
        '<button class="button compact danger-quiet" data-delete-label="' . h($record["full_name"]) . '">' . h($label) . '</button></form>';
}

function executive_photo_section(array $record): void
{
    if (!executive_phase4_ready()) {
        executive_phase4_hint();
        return;
    }
    $photo = row("SELECT byte_size,width,height FROM executive_photos WHERE executive_id=?", [$record["id"]]);
    echo '<section class="panel executive-photo-panel"><div class="executive-photo-preview">';
    if ($photo) {
        echo '<img src="' . h(url("executive_photo", ["id" => $record["id"], "v" => $record["revision"]])) .
            '" alt="รูปผู้บริหาร ' . h($record["full_name"]) . '" width="120" height="150">';
    } else echo '<div class="executive-photo-placeholder" aria-label="ยังไม่มีรูป">' . icon("users") . '</div>';
    echo '</div><div class="executive-photo-controls"><h2>รูปผู้บริหาร</h2>';
    if ($photo) echo '<p class="field-hint">' . h($photo["width"]) . ' × ' . h($photo["height"]) . ' px · ' . number_format($photo["byte_size"] / 1024, 1) . ' KB</p>';
    else echo '<p class="field-hint">ยังไม่มีรูปผู้บริหาร</p>';
    if (is_admin()) {
        if (!executive_photo_files_ready("executive_photos")) {
            echo '<p class="field-hint">นำเข้า database/upgrade_executive_photo_files.sql เพื่อบันทึกรูปลงโฟลเดอร์</p>';
        } else {
            echo str_replace('<form ', '<form enctype="multipart/form-data" ', form_start("executive_photo_save")) .
                executive_context_fields($record) . hidden("photo_prepared", "0") .
                file_upload_field("รูปภาพผู้บริหาร", "photo", "image/jpeg,image/png,image/webp", "JPG, PNG หรือ WebP · ไม่เกิน 5 MB", "data-prepare-executive-photo") .
                '<button class="button compact" type="button" data-photo-crop-toggle aria-haspopup="dialog" aria-controls="executivePhotoCrop" hidden>ครอปรูป</button>' .
                '<button class="primary compact" type="submit">' . ($photo ? 'เปลี่ยนรูป' : 'บันทึกรูป') . '</button>' .
                '<dialog class="executive-photo-crop" id="executivePhotoCrop" aria-labelledby="executivePhotoCropTitle" aria-describedby="executivePhotoCropHelp">' .
                '<div class="dialog-header"><h2 id="executivePhotoCropTitle">ครอปรูปผู้บริหาร</h2></div>' .
                '<div class="dialog-body"><p class="field-hint" id="executivePhotoCropHelp">ลากกรอบเพื่อย้าย ดึงมุมเพื่อปรับขนาด หรือลากบนพื้นที่อื่นของรูปเพื่อสร้างกรอบใหม่</p>' .
                '<canvas width="720" height="420" tabindex="0" aria-label="กรอบครอปรูป 4 ต่อ 5 ใช้ปุ่มลูกศรเพื่อย้ายกรอบ"></canvas></div>' .
                '<div class="dialog-footer"><button class="button" type="button" data-crop-full>ใช้รูปเต็ม</button>' .
                '<button class="button" type="button" data-crop-cancel>ยกเลิก</button>' .
                '<button class="primary" type="button" data-crop-confirm>ใช้ส่วนที่เลือก</button></div></dialog>' .
                '<p class="field-hint" data-executive-photo-status aria-live="polite" hidden></p></form>';
        }
        echo '<p class="field-hint">ระบบย่อรูปเป็น JPG ขนาดไม่เกิน 480 × 600 พิกเซล และ 100 KB</p>';
        if ($photo) echo executive_media_delete_form($record, "executive_photo_delete", "ลบรูป");
    }
    echo '</div></section>';
}

function executive_case_summary(array $case): string
{
    return $case["form_kind"] === "course"
        ? course_display($case)
        : implode(" · ", array_filter([$case["degree"], $case["branch"], $case["institution"]]));
}

function executive_links_section(array $record): void
{
    if (!executive_phase4_ready()) return;
    echo '<section class="panel"><div class="executive-section-head"><h2>ประวัติลาศึกษา / ฝึกอบรมที่เชื่อมไว้</h2>';
    if (is_admin()) echo '<a class="button primary compact" href="' . h(url("executive_links", ["id" => $record["id"]])) . '">เชื่อมแฟ้มจากทะเบียนลา</a>';
    echo '</div><p class="field-hint">เลือกไว้สำหรับรายงานได้เป็นรายแฟ้ม การออกรายงาน PDF/Word จะเพิ่มในระยะถัดไป</p>' .
        '<div class="server-table-scroll"><table class="server-table executive-linked-table"><thead><tr><th>แฟ้ม / ประเภท</th><th>บุคคล / หลักสูตร</th><th>ช่วงเวลา</th><th>สำหรับรายงาน</th>';
    if (is_admin()) echo '<th>จัดการ</th>';
    echo '</tr></thead><tbody>';
    $links = executive_linked_cases((int) $record["id"]);
    foreach ($links as $case) {
        echo '<tr><td><a href="' . h(url("detail", ["id" => $case["id"]])) . '">' . h(case_code($case)) . '</a><span class="subline">' . h($case["type_name"]) . '</span></td>' .
            '<td>' . h($case["person_name"]) . '<span class="subline">' . h(executive_case_summary($case)) . '</span></td>' .
            '<td>' . h(be_date($case["first_date"])) . ' – ' . h(be_date($case["last_date"])) . '</td><td>' .
            '<span class="badge ' . ($case["include_in_report"] ? 'success' : 'neutral') . '">' . ($case["include_in_report"] ? 'เลือกไว้' : 'ไม่เลือก') . '</span></td>';
        if (is_admin()) {
            echo '<td><div class="actions">' . form_start("executive_link_report") . executive_context_fields($record) .
                hidden("link_id", $case["link_id"]) . hidden("include_in_report", $case["include_in_report"] ? "0" : "1") .
                '<button class="button compact">' . ($case["include_in_report"] ? 'ไม่ใช้ในรายงาน' : 'เลือกสำหรับรายงาน') . '</button></form>' .
                executive_media_delete_form($record, "executive_link_remove", "ยกเลิกเชื่อม", (int) $case["link_id"]) . '</div></td>';
        }
        echo '</tr>';
    }
    if (!$links) echo '<tr><td colspan="' . (is_admin() ? 5 : 4) . '">ยังไม่มีแฟ้มที่เชื่อมไว้</td></tr>';
    echo '</tbody></table></div></section>';
}

function executive_links_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executives_schema_view()) return;
    executive_phase4_require_schema();
    $record = executive_get(positive_id($_GET["id"] ?? null));
    $q = mb_substr(is_string($_GET["q"] ?? null) ? trim($_GET["q"]) : $record["full_name"], 0, 200);
    $where = " WHERE t.form_kind IN ('study','course')";
    $params = [];
    if ($q !== "") {
        $term = "%" . str_replace(["!", "%", "_"], ["!!", "!%", "!_"], $q) . "%";
        $where .= " AND (c.person_name LIKE ? ESCAPE '!' OR c.course LIKE ? ESCAPE '!' OR c.institution LIKE ? ESCAPE '!')";
        $params = [$term, $term, $term];
    }
    $cases = rows(
        "SELECT c.id,c.person_name,c.revision,c.course,c.course_batch,c.degree,c.branch,c.institution,
         t.name AS type_name,t.form_kind,k.executive_id,x.full_name AS linked_name
         FROM leave_cases c JOIN activity_types t ON t.id=c.type_id
         LEFT JOIN executive_leave_links k ON k.case_id=c.id
         LEFT JOIN executives x ON x.id=k.executive_id" . $where . " ORDER BY c.id DESC LIMIT 51",
        $params,
    );
    heading("เชื่อมประวัติจากทะเบียนลา", $record["full_name"], '<a class="button" href="' . h(url("executive_detail", ["id" => $record["id"]])) . '">กลับรายบุคคล</a>');
    echo '<section class="panel"><form method="get" class="executive-link-search">' . hidden("page", "executive_links") . hidden("id", $record["id"]) .
        '<label>ค้นหาชื่อบุคคล หลักสูตร หรือสถาบัน<input name="q" maxlength="200" value="' . h($q) . '"></label><button class="primary">ค้นหา</button></form>' .
        '<p class="field-hint">ตรวจชื่อ หน่วยงาน และช่วงเวลาในแฟ้มต้นฉบับก่อนเชื่อม ชื่อคล้ายกันไม่ได้ยืนยันว่าเป็นคนเดียวกัน หนึ่งแฟ้มเชื่อมได้กับผู้บริหารหนึ่งท่าน</p>';
    if (count($cases) > 50) echo '<p class="field-hint">แสดง 50 แฟ้มล่าสุดที่พบ กรุณาระบุคำค้นให้แคบลง</p>';
    echo '<div class="server-table-scroll"><table class="server-table executive-link-candidates"><thead><tr><th>แฟ้ม</th><th>บุคคล / เรื่อง</th><th>การเชื่อม</th></tr></thead><tbody>';
    foreach (array_slice($cases, 0, 50) as $case) {
        echo '<tr><td><a href="' . h(url("detail", ["id" => $case["id"]])) . '">' . h(case_code($case)) . '</a><span class="subline">' . h($case["type_name"]) . '</span></td><td>' .
            h($case["person_name"]) . '<span class="subline">' . h(executive_case_summary($case)) . '</span></td><td>';
        if ($case["executive_id"]) echo 'เชื่อมแล้ว: ' . h($case["linked_name"]);
        else {
            echo form_start("executive_link_add") . executive_context_fields($record) . hidden("case_id", $case["id"]) . hidden("case_revision", $case["revision"]) .
                '<label class="checkline"><input type="checkbox" name="identity_confirmed" value="1" required> ตรวจแล้วว่าเป็นบุคคลเดียวกัน</label>' .
                '<button class="button compact" data-link-label="' . h($case["person_name"] . ' → ' . $record["full_name"] . ' (' . case_code($case) . ')') . '">เชื่อมแฟ้มนี้</button></form>';
        }
        echo '</td></tr>';
    }
    if (!$cases) echo '<tr><td colspan="3">ไม่พบแฟ้ม ลองค้นชื่อบางส่วนโดยไม่ใส่คำนำหน้า</td></tr>';
    echo '</tbody></table></div></section>';
}

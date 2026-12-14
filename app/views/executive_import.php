<?php
defined("APP_ENTRY") || exit();

function executive_import_view(): void
{
    allowed(["admin", "superAdmin"]);
    if (!executives_schema_view()) return;
    heading("นำเข้าข้อมูลผู้บริหาร", "เลือกไฟล์ → จับคู่ข้อมูล → ตรวจรายการ → ยืนยันบันทึก",
        '<a class="button" href="' . h(url("executive_import_template")) . '">ดาวน์โหลด Template Excel</a> ' .
        '<a class="button" href="' . h(url("executives")) . '">กลับรายการ</a>');
    $state = executive_import_state();
    if (!$state) {
        echo '<section class="panel"><h2>เลือกไฟล์จากระบบบุคลากร</h2><p>รองรับ .xlsx ไม่เกิน 2 MB และ 1,000 รายการต่อครั้ง ต้องมีเลขบัตรครบ 13 หลักเพื่อจับคู่บุคคล</p>';
        echo str_replace('<form ', '<form enctype="multipart/form-data" ', form_start("executive_import_upload")) .
            file_upload_field("ไฟล์ Excel", "workbook", ".xlsx", "XLSX · ไม่เกิน 2 MB") .
            '<p class="field-hint">จับคู่เลขบัตรเพื่ออัปเดตข้อมูลคนเดิมและเพิ่มคนใหม่ ตรวจสอบก่อนยืนยันบันทึก ไม่นำเข้าอายุ ระยะเวลา เงินเดือน หรือข้อมูลผู้ติดต่อฉุกเฉิน</p>' .
            form_end("ถัดไป: จับคู่ข้อมูล", "executives") . '</section>';
        return;
    }
    if ($state["stage"] === "mapping") executive_import_mapping_view($state);
    else executive_import_preview_view($state);
    echo form_start("executive_import_cancel") . '<button class="button" type="submit">ยกเลิกชุดนี้ / เลือกไฟล์ใหม่</button></form>';
}

function executive_import_mapping_view(array $state): void
{
    $sheet = filter_var($_GET["sheet"] ?? 0, FILTER_VALIDATE_INT);
    $headerRow = filter_var($_GET["header_row"] ?? 1, FILTER_VALIDATE_INT);
    if ($sheet === false || !isset($state["sheets"][$sheet])) $sheet = 0;
    if ($headerRow === false || $headerRow < 1 || $headerRow > 20) $headerRow = 1;
    $reader = new ExecutiveXlsxReader(executive_import_directory() . "/" . $state["file_id"] . ".xlsx");
    $dataRows = $reader->rows($sheet);
    $headers = array_map(fn($cell) => $cell["value"], $dataRows[$headerRow] ?? []);
    $mapping = executive_import_default_mapping($headers);
    echo '<section class="panel"><h2>1. เลือกชีตและแถวหัวตาราง</h2><form method="get" class="executive-filter">' .
        hidden("page", "executive_import") . '<label>ชีต<select name="sheet">';
    foreach ($state["sheets"] as $index => $name) echo '<option value="' . $index . '"' . selected($index, $sheet) . '>' . h($name) . '</option>';
    echo '</select></label><label>แถวหัวตาราง<input name="header_row" type="number" min="1" max="20" value="' . $headerRow . '"></label>' .
        '<button>แสดงคอลัมน์</button></form></section>';
    echo '<section class="panel"><h2>2. ตรวจการจับคู่คอลัมน์</h2>' . form_start("executive_import_preview") .
        hidden("batch_token", $state["token"]) . hidden("sheet", $sheet) . hidden("header_row", $headerRow) . '<div class="form-grid">';
    foreach (executive_import_fields() as $field => $label) {
        $required = in_array($field, ["national_id", "full_name"], true);
        echo '<label>' . h($label) . ($required ? ' <span class="required">*</span>' : '') .
            '<select name="mapping[' . h($field) . ']"' . ($required ? ' required' : '') . '><option value="">' . ($required ? 'เลือกคอลัมน์' : 'ไม่นำเข้า') . '</option>';
        foreach ($headers as $column => $header) {
            if (!executive_import_column_allowed($header)) continue;
            echo '<option value="' . $column . '"' . selected($column, $mapping[$field] ?? "") . '>' . h($header) . '</option>';
        }
        echo '</select></label>';
    }
    echo '</div><p class="field-hint">ระบบจับคู่จากชื่อหัวคอลัมน์ให้ก่อน ช่องที่ไม่เลือกและค่าว่างจะไม่ล้างข้อมูลเดิม ไม่แก้ประวัติการศึกษา ประวัติดำรงตำแหน่ง หรือสถานะบุคคล</p>';
    $ignored = array_filter($headers, fn($header) => !executive_import_column_allowed($header));
    if ($ignored) echo '<details class="executive-import-note"><summary>คอลัมน์ที่ไม่นำเข้า (' . count($ignored) . ')</summary><p>' . h(implode(" · ", $ignored)) . '</p></details>';

    // ตรวจเฉพาะชื่อหน่วยงาน ไม่ส่งข้อมูลส่วนบุคคลทุกคอลัมน์กลับไปที่เบราว์เซอร์
    $orgColumns = [];
    foreach ($headers as $column => $header) {
        if (in_array(executive_import_normalize($header), array_map("executive_import_normalize", ["สำนัก/กอง", "สำนัก/กอง (ปฏิบัติงาน)", "สำนัก/กอง (ตามปฏิบัติ)"]), true)) $orgColumns[] = $column;
    }
    $sourceOrgs = [];
    foreach ($dataRows as $number => $cells) {
        if ($number <= $headerRow) continue;
        foreach ($orgColumns as $column) {
            $name = $cells[$column]["value"] ?? "";
            if ($name !== "" && $name !== "-") $sourceOrgs[hash("sha256", $name)] = $name;
        }
    }
    if ($sourceOrgs) {
        echo '<h2>3. จับคู่สำนัก/กอง</h2><p class="field-hint">เลือกหน่วยงานในระบบให้ตรงกับไฟล์ ไม่สร้างข้อมูลอ้างอิงใหม่อัตโนมัติ เลือก “ไม่นำเข้า” ได้เมื่อยังยืนยันไม่ได้</p><div class="form-grid">';
        $choices = references("org");
        foreach ($sourceOrgs as $hash => $name) {
            $match = array_values(array_filter($choices, fn($org) => executive_import_normalize($org["label"]) === executive_import_normalize($name)));
            $default = count($match) === 1 ? $match[0]["id"] : "";
            echo '<label>' . h(mb_substr($name, 0, 200)) . '<select name="org_map[' . $hash . ']" required><option value="">เลือกหน่วยงาน</option><option value="skip">ไม่นำเข้าหน่วยงานนี้</option>';
            foreach ($choices as $org) echo '<option value="' . h($org["id"]) . '"' . selected($org["id"], $default) . '>' . h($org["label"]) . '</option>';
            echo '</select></label>';
        }
        echo '</div>';
    }
    echo '<label class="executive-import-policy">เมื่อพบเลขบัตรที่มีอยู่แล้ว<select name="mode"><option value="update_nonempty" selected>อัปเดตคนเดิมเฉพาะข้อมูลที่ไม่ว่าง และเพิ่มคนใหม่</option><option value="new_only">เพิ่มคนใหม่เท่านั้น — ข้ามคนเดิม</option></select></label>' .
        form_end("ถัดไป: ตรวจรายการก่อนบันทึก", "executives") . '</section>';
}

function executive_import_display_value(string $field, mixed $value): string
{
    if ($value === null || $value === "") return "—";
    if (isset(EXECUTIVE_DATE_FIELDS[$field])) return be_date((string) $value);
    if (in_array($field, ["org_id", "org_ass_id"], true)) {
        return (string) (row("SELECT label FROM reference_values WHERE id=?", [$value])["label"] ?? "—");
    }
    return (string) $value;
}

function executive_import_preview_view(array $state): void
{
    $labels = ["new" => "เพิ่มใหม่", "update" => "อัปเดต", "skip" => "ข้ามคนเดิม", "unchanged" => "ข้อมูลเหมือนเดิม", "error" => "ต้องแก้ไข"];
    $counts = array_count_values(array_column($state["rows"], "status"));
    echo '<section class="panel"><h2>ตรวจรายการก่อนบันทึก</h2><div class="executive-import-counts">';
    foreach ($labels as $status => $label) echo '<span class="badge ' . ($status === "error" ? 'neutral' : 'success') . '">' . h($label) . ' ' . ($counts[$status] ?? 0) . '</span>';
    echo '</div><p class="field-hint">ยังไม่บันทึกข้อมูล ระบบเลือกคนใหม่และรายการอัปเดตที่ผ่านการตรวจไว้ให้ สามารถยกเลิกการเลือกเป็นรายคนได้ แถวที่ผิดให้แก้ในไฟล์ต้นทางแล้วนำเข้าใหม่</p>' .
        form_start("executive_import_commit") . hidden("batch_token", $state["token"]) .
        '<div class="server-table-scroll"><table class="server-table executive-import-table"><thead><tr><th>เลือก</th><th>แถว</th><th>บุคคล</th><th>ผลตรวจ</th><th>รายละเอียด</th></tr></thead><tbody>';
    $fields = executive_import_fields();
    foreach ($state["rows"] as $index => $item) {
        echo '<tr><td>';
        if (in_array($item["status"], ["new", "update"], true)) {
            echo '<input type="checkbox" name="pick[]" value="' . $index . '" aria-label="เลือกแถว ' . $item["row"] . '" checked>';
        } else echo '—';
        echo '</td><td>' . $item["row"] . '</td><td>' . h($item["name"] ?? "—") . '<span class="subline">' . h($item["masked_id"] ?? "") . '</span></td><td>' . h($labels[$item["status"]]) . '</td><td>';
        foreach ($item["errors"] as $error) echo '<p>' . h($error) . '</p>';
        if ($item["changes"]) {
            echo '<details><summary>ข้อมูลที่' . ($item["status"] === "skip" ? 'พบต่างจากเดิม' : 'จะบันทึก') . ' ' . count($item["changes"]) . ' ช่อง</summary><dl class="executive-import-changes">';
            foreach ($item["changes"] as $field => $change) {
                echo '<dt>' . h($fields[$field]) . '</dt><dd>' . h(executive_import_display_value($field, $change["before"])) . ' → ' . h(executive_import_display_value($field, $change["after"])) . '</dd>';
            }
            echo '</dl></details>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    if (($counts["new"] ?? 0) + ($counts["update"] ?? 0) > 0) echo '<div class="form-actions"><button class="primary" type="submit">ยืนยันบันทึกรายการที่เลือก</button></div>';
    echo '</form></section>';
}

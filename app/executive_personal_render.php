<?php
declare(strict_types=1);
defined("APP_ENTRY") || exit();

function executive_personal_facts(array $payload): array
{
    $person = $payload["person"];
    $asOf = $payload["options"]["as_of_iso"];
    $facts = [
        "วันเดือนปีเกิด" => be_date($person["birth_date"]),
        "อายุ" => executive_duration($person["birth_date"], $asOf),
        "วันที่เข้ารับราชการ" => be_date($person["service_start_date"]),
        "อายุราชการ" => executive_duration($person["service_start_date"], $asOf),
        "วันเกษียณอายุราชการ" => be_date($person["retirement_date"]),
        "เลขที่ตำแหน่ง" => $person["position_number"],
        "สำนัก/กอง (ตามกฎหมาย)" => $person["org_name"],
        "สำนัก/กอง (ตามปฏิบัติ)" => $person["org_ass_name"],
    ];
    if ($payload["options"]["include_details"]) {
        foreach (EXECUTIVE_TEXT_FIELDS as $key => [$label]) $facts[$label] = $person[$key] ?? "";
        foreach (EXECUTIVE_DATE_FIELDS as $key => $label) {
            if (!in_array($key, ["birth_date", "service_start_date", "retirement_date"], true)) $facts[$label] = be_date($person[$key] ?? null);
        }
        $facts["ระยะเวลาดำรงตำแหน่ง"] = executive_duration($person["position_start_date"] ?? null, $asOf);
        $facts["ระยะเวลาอยู่ในระดับ"] = executive_duration($person["level_start_date"] ?? null, $asOf);
    }
    return array_map(fn($value) => $value === null || $value === "" ? "—" : $value, $facts);
}

function executive_personal_career_table(array $payload): array
{
    $notes = (bool) array_filter($payload["career"], fn($entry) => !empty($entry["note"]));
    $headers = ["วันเดือนปี", "ประเภทการเคลื่อนไหว", "ตำแหน่ง", "ระดับ", "เลขที่ตำแหน่ง", "สำนัก/กอง", "กรม"];
    if ($notes) $headers[] = "หมายเหตุ";
    $rows = [];
    foreach ($payload["career"] as $entry) {
        $cells = [be_date($entry["movement_date"])];
        foreach (EXECUTIVE_CAREER_FIELDS as $key => [$label]) $cells[] = $entry[$key] ?: "—";
        if ($notes) $cells[] = $entry["note"] ?: "—";
        $rows[] = $cells;
    }
    return ["headers" => $headers, "rows" => $rows, "widths" => $notes ? [13, 12, 16, 9, 10, 19, 10, 11] : [13, 13, 18, 10, 11, 22, 13]];
}

function executive_personal_case_table(array $payload, string $kind): array
{
    $rows = [];
    foreach ($payload["cases"] as $case) {
        if ($case["form_kind"] !== $kind) continue;
        $periods = [];
        foreach ($case["periods"] as $period) {
            $periods[] = "ช่วงที่ " . $period["ordinal"] . " " . be_date($period["start_date"]) . " – " . be_date($period["end_date"]);
        }
        $subject = $kind === "course"
            ? trim(($case["course"] ?? "") . (!empty($case["course_batch"]) ? " รุ่น " . $case["course_batch"] : ""))
            : implode(" · ", array_filter([$case["degree"], $case["branch"], $case["faculty"], $case["institution"]]));
        $extra = array_filter([$case["location"] ?? "", $case["country"] ?? "", !empty($case["fund"]) ? "ทุน: " . $case["fund"] : ""]);
        $status = STATUS_LABELS[$case["status"]] ?? "";
        if (!empty($case["terminal_date"])) $status .= " " . be_date($case["terminal_date"]);
        $rows[] = [implode("\n", $periods) ?: "—", $subject . ($extra ? "\n" . implode(" · ", $extra) : "") . "\n" . case_code($case) . " · " . $status, $case["note"] ?: "—"];
    }
    return ["headers" => ["ช่วงเวลา", $kind === "course" ? "หลักสูตร / รุ่น / สถานที่ / สถานะ" : "วุฒิ / สถาบัน / สถานะ", "หมายเหตุ"], "rows" => $rows, "widths" => [28, 52, 20]];
}

function executive_personal_html_table(array $table): string
{
    $html = '<table class="personal-history"><colgroup>';
    foreach ($table["widths"] as $width) $html .= '<col width="' . $width . '%">';
    $html .= '</colgroup><thead><tr>';
    foreach ($table["headers"] as $header) $html .= '<th>' . h($header) . '</th>';
    $html .= '</tr></thead><tbody>';
    foreach ($table["rows"] as $row) {
        $html .= '<tr>';
        foreach ($row as $cell) $html .= '<td>' . nl2br(h($cell), false) . '</td>';
        $html .= '</tr>';
    }
    return $html . '</tbody></table>';
}

function executive_personal_html(array $payload, ?array $photo, string $versionLabel = "", bool $pdfImage = false): string
{
    $html = '<p class="personal-eyebrow">' . h($payload["options"]["title"]) . '</p><p class="personal-date">คำนวณ ณ ' . h($payload["options"]["as_of"]) . '</p>' .
        '<table class="personal-header"><tr><td><h1>' . h($payload["person"]["full_name"]) . '</h1>';
    if ($payload["options"]["position_title"] !== "") $html .= '<p class="personal-position">' . h($payload["options"]["position_title"]) . '</p>';
    $html .= '<table class="personal-facts">';
    foreach (array_chunk(executive_personal_facts($payload), 2, true) as $chunk) {
        $html .= '<tr>';
        foreach ($chunk as $label => $value) $html .= '<td><em>' . h($label) . '</em><br>' . h($value) . '</td>';
        if (count($chunk) === 1) $html .= '<td></td>';
        $html .= '</tr>';
    }
    $html .= '</table></td>';
    if ($photo) {
        $src = $pdfImage ? "var:portrait" : "data:image/jpeg;base64," . base64_encode($photo["photo_data"]);
        $scale = min(32 / $photo["width"], 42 / $photo["height"]);
        $size = $pdfImage
            ? ' style="width:' . round($photo["width"] * $scale, 2) . 'mm;height:' . round($photo["height"] * $scale, 2) . 'mm"'
            : ' width="' . (int) round($photo["width"] * $scale * 96 / 25.4) . '" height="' . (int) round($photo["height"] * $scale * 96 / 25.4) . '"';
        $html .= '<td class="personal-photo"><img alt="รูปผู้บริหาร" src="' . h($src) . '"' . $size . '></td>';
    }
    $html .= '</tr></table><h2>ประวัติการศึกษา</h2>';
    if (!$payload["education"]) $html .= '<p class="personal-empty">ไม่ได้เลือกประวัติการศึกษา</p>';
    foreach ($payload["education"] as $i => $entry) {
        $html .= '<div class="personal-education">' . ($i + 1) . '. ' . nl2br(h($entry["description"]), false);
        if (!empty($entry["note"])) $html .= '<p class="personal-note">หมายเหตุ: ' . nl2br(h($entry["note"]), false) . '</p>';
        $html .= '</div>';
    }
    $html .= '<h2>ประวัติการดำรงตำแหน่ง</h2>';
    $table = executive_personal_career_table($payload);
    $html .= $table["rows"] ? executive_personal_html_table($table) : '<p class="personal-empty">ไม่ได้เลือกประวัติการดำรงตำแหน่ง</p>';
    foreach (["study" => "ประวัติลาศึกษา", "course" => "ประวัติฝึกอบรม"] as $kind => $label) {
        $table = executive_personal_case_table($payload, $kind);
        if ($table["rows"]) $html .= '<h2>' . h($label) . '</h2>' . executive_personal_html_table($table);
    }
    return $html . '<p class="personal-source">' . h($versionLabel) . '<br>อายุและระยะเวลาคำนวณตามวันที่อ้างอิง ประวัติแสดงตามรายการที่เลือกในฉบับนี้</p>';
}

function executive_personal_pdf(array $payload, ?array $photo, string $label = ""): string
{
    $pdf = executive_pdf_document($payload["options"]);
    if ($photo) $pdf->imageVars["portrait"] = $photo["photo_data"];
    $pdf->WriteHTML('body{font-size:12pt}h1{font-size:20pt;text-align:center;margin:0 0 2mm}h2{font-size:14pt;background:#d5e4f4;padding:1.5mm;margin:4mm 0 2mm;page-break-after:avoid}table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{border:0.2mm solid #616b7b;padding:1.6mm;vertical-align:middle}th{background:#d5e4f4;text-align:center}thead{display:table-header-group}.personal-header{page-break-inside:avoid}.personal-header>tbody>tr>td{border:0;padding:0}.personal-photo{width:36mm;text-align:center;vertical-align:top}.personal-facts td{width:50%;font-size:11pt}.personal-facts em{font-style:normal;font-size:10pt;color:#444}.personal-position{text-align:center;font-size:15pt;margin:0 0 3mm}.personal-eyebrow{font-size:11pt;margin:0}.personal-date{text-align:right;font-size:10pt;margin:0 0 2mm}.personal-history{font-size:11pt}.personal-history tr{page-break-inside:avoid}.personal-note{font-size:10pt;color:#555;margin:1mm 0}.personal-education{margin:1mm 2mm;page-break-inside:avoid}.personal-source{font-size:10pt;color:#555;margin-top:4mm}.personal-empty{color:#555}', \Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->WriteHTML(executive_personal_html($payload, $photo, $label, true), \Mpdf\HTMLParserMode::HTML_BODY);
    return $pdf->OutputBinaryData();
}

function executive_personal_docx_table(array $table, int $contentWidth): string
{
    $widths = array_map(fn($n) => (int) floor($contentWidth * $n / 100), $table["widths"]);
    $widths[count($widths) - 1] += $contentWidth - array_sum($widths);
    $xml = '<w:tbl><w:tblPr><w:tblW w:w="' . $contentWidth . '" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblBorders>';
    foreach (["top", "left", "bottom", "right", "insideH", "insideV"] as $edge) $xml .= '<w:' . $edge . ' w:val="single" w:sz="4" w:color="616B7B"/>';
    $xml .= '</w:tblBorders><w:tblCellMar><w:top w:w="70" w:type="dxa"/><w:left w:w="70" w:type="dxa"/><w:bottom w:w="70" w:type="dxa"/><w:right w:w="70" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
    foreach ($widths as $width) $xml .= '<w:gridCol w:w="' . $width . '"/>';
    $xml .= '</w:tblGrid>' . str_replace('E9F0DA', 'D5E4F4', executive_docx_table_row($table["headers"], $widths, true, "SmallText", "SmallHeader"));
    foreach ($table["rows"] as $row) {
        $rowXml = executive_docx_table_row($row, $widths, false, "SmallText");
        // Keep four-digit Buddhist-year dates readable within the narrow career column.
        if (preg_match('~^\d{2}/\d{2}/\d{4}$~D', $row[0])) {
            $rowXml = preg_replace('/w:val="SmallText"/', 'w:val="SmallDate"', $rowXml, 1);
        }
        $xml .= $rowXml;
    }
    return $xml . '</w:tbl>' . executive_docx_paragraph("");
}

function executive_personal_docx_photo(array $photo): string
{
    $scale = min(1152000 / $photo["width"], 1512000 / $photo["height"]);
    $cx = (int) round($photo["width"] * $scale);
    $cy = (int) round($photo["height"] * $scale);
    return '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:drawing><wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:docPr id="1" name="Portrait" descr="รูปผู้บริหาร"/><a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="1" name="portrait.jpg"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="portrait"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
}

function executive_personal_docx(array $payload, ?array $photo, string $label = ""): string
{
    $width = ($payload["options"]["orientation"] === "L" ? 16838 : 11906) - 1588;
    $mainWidth = $photo ? $width - 2200 : $width;
    $body = executive_docx_paragraph($payload["options"]["title"], "Source") .
        executive_docx_paragraph("คำนวณ ณ " . $payload["options"]["as_of"], "Source");
    $header = executive_docx_paragraph($payload["person"]["full_name"], "ProfileName") .
        executive_docx_paragraph($payload["options"]["position_title"], "ProfilePosition");
    foreach (array_chunk(executive_personal_facts($payload), 2, true) as $chunk) {
        $parts = [];
        foreach ($chunk as $key => $value) $parts[] = $key . ": " . $value;
        $header .= executive_docx_paragraph(implode("     ", $parts), "SmallText");
    }
    $body .= '<w:tbl><w:tblPr><w:tblW w:w="' . $width . '" w:type="dxa"/><w:tblLayout w:type="fixed"/></w:tblPr><w:tblGrid><w:gridCol w:w="' . $mainWidth . '"/>' . ($photo ? '<w:gridCol w:w="2200"/>' : '') . '</w:tblGrid><w:tr><w:trPr><w:cantSplit/></w:trPr><w:tc><w:tcPr><w:tcW w:w="' . $mainWidth . '" w:type="dxa"/></w:tcPr>' . $header . '</w:tc>';
    if ($photo) $body .= '<w:tc><w:tcPr><w:tcW w:w="2200" w:type="dxa"/><w:vAlign w:val="top"/></w:tcPr>' . executive_personal_docx_photo($photo) . '</w:tc>';
    $body .= '</w:tr></w:tbl>' . executive_docx_paragraph("") . executive_docx_paragraph("ประวัติการศึกษา", "ProfileSection");
    if (!$payload["education"]) $body .= executive_docx_paragraph("ไม่ได้เลือกประวัติการศึกษา", "SmallText");
    foreach ($payload["education"] as $i => $entry) {
        $body .= executive_docx_paragraph(($i + 1) . ". " . $entry["description"], "SmallText");
        if (!empty($entry["note"])) $body .= executive_docx_paragraph("หมายเหตุ: " . $entry["note"], "Source");
    }
    $body .= executive_docx_paragraph("ประวัติการดำรงตำแหน่ง", "ProfileSection");
    $table = executive_personal_career_table($payload);
    $body .= $table["rows"] ? executive_personal_docx_table($table, $width) : executive_docx_paragraph("ไม่ได้เลือกประวัติการดำรงตำแหน่ง", "SmallText");
    foreach (["study" => "ประวัติลาศึกษา", "course" => "ประวัติฝึกอบรม"] as $kind => $heading) {
        $table = executive_personal_case_table($payload, $kind);
        if ($table["rows"]) $body .= executive_docx_paragraph($heading, "ProfileSection") . executive_personal_docx_table($table, $width);
    }
    $body .= executive_docx_paragraph($label . "\nอายุและระยะเวลาคำนวณตามวันที่อ้างอิง ประวัติแสดงตามรายการที่เลือกในฉบับนี้", "Source");
    return executive_docx_package($body, $payload["options"], $photo);
}

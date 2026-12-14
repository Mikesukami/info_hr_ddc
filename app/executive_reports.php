<?php
declare(strict_types=1);
defined("APP_ENTRY") || exit();

function executive_report_columns(string $layout): array
{
    return match ($layout) {
        "deputy" => ["ตำแหน่งในการบริหารงาน", "ตำแหน่งในสายงาน", "ระดับ", "เลขที่ตำแหน่ง", "ผู้ดำรงตำแหน่ง"],
        "legal" => ["หน่วยงาน", "ตำแหน่งในการบริหารงาน", "ตำแหน่งในสายงาน", "ระดับ", "เลขที่ตำแหน่ง", "ผู้ดำรงตำแหน่ง"],
        "internal" => ["หน่วยงานภายใน", "ชื่อ–นามสกุล", "ตำแหน่ง"],
        "expert" => ["ตำแหน่งในสายงาน", "ระดับ", "ด้าน / สาขา", "เลขที่ตำแหน่ง", "สังกัด", "ผู้ดำรงตำแหน่ง"],
    };
}

function executive_report_cells(array $p, string $layout): array
{
    $name = $p["holder_name"] ?: "ว่าง" . ($p["vacancy_date"] ? " ตั้งแต่ " . be_date($p["vacancy_date"]) : "");
    $actingLabel = trim($p["acting_label"] ?? "รักษาการ");
    if ($p["acting_name"]) $name .= "\n" . $p["acting_name"] . ($actingLabel !== "" ? " (" . $actingLabel . ")" : "");
    if ($p["note"] !== "") $name .= "\n" . $p["note"];
    $displayTitle = $p["holder_id"] ? $p["holder_display_title"] : "";
    if ($p["acting_id"]) $displayTitle .= ($displayTitle !== "" ? "\n" : "") . $p["acting_display_title"];
    $cells = match ($layout) {
        "deputy" => [$p["management_title"], $p["job_title"], $p["position_level"], $p["position_number"], $name],
        "legal" => [$p["unit_label"], $p["management_title"], $p["job_title"], $p["position_level"], $p["position_number"], $name],
        "internal" => [$p["unit_label"] ?: $p["management_title"], $name, $displayTitle ?: (($p["holder_id"] || $p["acting_id"]) ? $p["job_title"] : "")],
        "expert" => [$p["job_title"], $p["position_level"], $p["specialization"], $p["position_number"], $p["affiliation"], $name],
    };
    // ข้อความตำแหน่ง custom ของผู้ดำรง/รักษาการต้องไม่หายจากตารางที่ไม่มีคอลัมน์เฉพาะ
    if ($layout !== "internal" && $displayTitle !== "") $cells[count($cells) - 1] .= "\n" . $displayTitle;
    return array_map(fn($value) => $value === "" ? "—" : $value, $cells);
}

function executive_report_widths(string $layout): array
{
    return match ($layout) {
        "deputy" => [21, 19, 14, 12, 34],
        "legal" => [20, 16, 18, 12, 10, 24],
        "internal" => [34, 34, 32],
        "expert" => [15, 12, 24, 10, 12, 27],
    };
}

function executive_report_options(): array
{
    $title = $_GET["title"] ?? "รายชื่อผู้บริหารและผู้ทรงคุณวุฒิกรมควบคุมโรค";
    $date = $_GET["as_of"] ?? be_date(date("Y-m-d"));
    $orientation = $_GET["orientation"] ?? "P";
    $group = $_GET["group_id"] ?? "";
    if (!is_string($title) || !mb_check_encoding($title, "UTF-8") || trim($title) === "" || mb_strlen($title) > 200 || preg_match('/[\x00-\x1F]/', $title)) throw new ValidationException("ชื่อรายงานไม่ถูกต้อง");
    if (!is_string($date) || !preg_match('~^(\d{2})/(\d{2})/(\d{4})$~D', $date, $m) ||
        (int) $m[3] < 2400 || (int) $m[3] > 2800 || !checkdate((int) $m[2], (int) $m[1], (int) $m[3] - 543)) throw new ValidationException("วันที่รายงานต้องเป็น วว/ดด/พ.ศ. ที่ถูกต้อง");
    if (!in_array($orientation, ["P", "L"], true)) throw new ValidationException("แนวกระดาษไม่ถูกต้อง");
    $groupId = $group === "" ? null : positive_id($group);
    if ($groupId && !row("SELECT id FROM executive_position_groups WHERE id=? AND active=1", [$groupId])) throw new ValidationException("ไม่พบหมวดที่เปิดใช้งาน");
    return ["title" => trim($title), "as_of" => $date, "orientation" => $orientation, "group_id" => $groupId];
}

function executive_report_html(array $groups, array $options): string
{
    $html = '<h1>' . h($options["title"]) . '</h1><p class="report-date">วันที่อ้างอิง ' . h($options["as_of"]) . '</p>';
    foreach ($groups as $group) {
        $html .= '<h2>' . h($group["name"]) . ' (' . count($group["positions"]) . ' ตำแหน่ง)</h2><table><colgroup>';
        foreach (executive_report_widths($group["layout"]) as $width) $html .= '<col style="width:' . $width . '%">';
        $html .= '</colgroup><thead>';
        if ($group["layout"] === "internal") $html .= '<tr><th rowspan="2">หน่วยงานภายใน</th><th colspan="2">ผู้ได้รับมอบหมายให้ปฏิบัติหน้าที่ผู้อำนวยการ</th></tr><tr><th>ชื่อ–นามสกุล</th><th>ตำแหน่ง</th></tr>';
        else {
            $html .= '<tr>';
            foreach (executive_report_columns($group["layout"]) as $column) $html .= '<th>' . h($column) . '</th>';
            $html .= '</tr>';
        }
        $html .= '</thead><tbody>';
        foreach ($group["positions"] as $position) {
            $html .= '<tr>';
            foreach (executive_report_cells($position, $group["layout"]) as $cell) $html .= '<td>' . nl2br(h($cell), false) . '</td>';
            $html .= '</tr>';
        }
        if (!$group["positions"]) $html .= '<tr><td colspan="' . count(executive_report_columns($group["layout"])) . '">ยังไม่มีกรอบตำแหน่งที่เปิดใช้งาน</td></tr>';
        $html .= '</tbody></table>';
    }
    return $html . '<p class="report-source">ข้อมูลตำแหน่งปัจจุบันจากระบบ · วันที่อ้างอิงไม่ใช่การเรียกข้อมูลย้อนหลัง</p>';
}

function executive_pdf_document(array $options): \Mpdf\Mpdf
{
    if (!is_file(__DIR__ . "/vendor/autoload.php")) throw new ValidationException("ไม่พบไลบรารีรายงาน กรุณาคัดลอก app/vendor มาพร้อมไฟล์ระบบ");
    if (!extension_loaded("gd")) throw new ValidationException("กรุณาเปิด PHP GD ก่อนสร้าง PDF");
    require_once __DIR__ . "/vendor/autoload.php";
    $temp = __DIR__ . "/../storage/pdf-cache";
    if (!is_dir($temp) && !mkdir($temp, 0700, true)) throw new ValidationException("สร้างพื้นที่ชั่วคราวรายงานไม่ได้");
    $pdf = new \Mpdf\Mpdf([
        "mode" => "utf-8", "format" => "A4", "orientation" => $options["orientation"],
        "tempDir" => $temp, "fontDir" => [__DIR__ . "/report-fonts"],
        "fontdata" => ["ddcreport" => ["R" => "DDCReport-Regular.ttf", "B" => "DDCReport-Bold.ttf", "useOTL" => 0xFF]],
        "default_font" => "ddcreport", "default_font_size" => 13,
        "margin_left" => 14, "margin_right" => 14, "margin_top" => 15, "margin_bottom" => 16,
        "autoScriptToLang" => false, "autoLangToFont" => false,
        "useDictionaryLBR" => true,
    ]);
    $pdf->SetTitle($options["title"]);
    $pdf->SetAuthor("กรมควบคุมโรค");
    $pdf->SetHTMLFooter('<div style="text-align:right;font-size:10pt">หน้า {PAGENO} / {nbpg}</div>');
    return $pdf;
}

function executive_pdf_bytes(array $groups, array $options): string
{
    $pdf = executive_pdf_document($options);
    $pdf->WriteHTML('h1{font-size:18pt;text-align:center;margin-bottom:4mm}h2{font-size:15pt;margin-top:8mm;margin-bottom:3mm;page-break-after:avoid}p.report-date{text-align:center;margin-top:0}table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{border:0.2mm solid #b9c9df;padding:2.2mm;vertical-align:middle;overflow-wrap:break-word}th{background:#e9f0da;font-weight:bold;text-align:center}thead{display:table-header-group}tr{page-break-inside:avoid}.report-source{font-size:10pt;color:#555;margin-top:6mm}', \Mpdf\HTMLParserMode::HEADER_CSS);
    $pdf->WriteHTML(executive_report_html($groups, $options), \Mpdf\HTMLParserMode::HTML_BODY);
    return $pdf->OutputBinaryData();
}

function executive_docx_xml(string $value): string
{
    $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', "", $value);
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function executive_docx_paragraph(string $text, string $style = "Normal", bool $bold = false): string
{
    $runs = [];
    foreach (explode("\n", str_replace("\r", "", $text)) as $line) {
        $runs[] = '<w:r><w:rPr>' . ($bold ? '<w:b/><w:bCs/>' : '') . '</w:rPr><w:t xml:space="preserve">' . executive_docx_xml($line) . '</w:t></w:r>';
    }
    return '<w:p><w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>' . implode('<w:r><w:br/></w:r>', $runs) . '</w:p>';
}

function executive_docx_table_row(array $cells, array $widths, bool $header = false, string $bodyStyle = "TableText", string $headerStyle = "TableHeader"): string
{
    $xml = '<w:tr><w:trPr>' . ($header ? '<w:tblHeader/>' : '') . '<w:cantSplit/></w:trPr>';
    foreach ($cells as $i => $cell) {
        $xml .= '<w:tc><w:tcPr><w:tcW w:w="' . $widths[$i] . '" w:type="dxa"/><w:vAlign w:val="center"/>' .
            ($header ? '<w:shd w:fill="E9F0DA"/>' : '') . '</w:tcPr>' .
            executive_docx_paragraph($cell, $header ? $headerStyle : $bodyStyle, $header) . '</w:tc>';
    }
    return $xml . '</w:tr>';
}

function executive_docx_bytes(array $groups, array $options): string
{
    if (!class_exists("ZipArchive")) throw new ValidationException("กรุณาเปิด PHP ZIP ก่อนส่งออก Word");
    $landscape = $options["orientation"] === "L";
    $pageWidth = $landscape ? 16838 : 11906;
    $contentWidth = $pageWidth - 1588;
    $body = executive_docx_paragraph($options["title"], "Title") . executive_docx_paragraph("วันที่อ้างอิง " . $options["as_of"], "Subtitle");
    foreach ($groups as $group) {
        $body .= executive_docx_paragraph($group["name"] . " (" . count($group["positions"]) . " ตำแหน่ง)", "Heading1");
        $widths = array_map(fn($n) => (int) floor($contentWidth * $n / 100), executive_report_widths($group["layout"]));
        $widths[count($widths) - 1] += $contentWidth - array_sum($widths);
        $body .= '<w:tbl><w:tblPr><w:tblW w:w="' . $contentWidth . '" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblBorders>';
        foreach (["top", "left", "bottom", "right", "insideH", "insideV"] as $edge) $body .= '<w:' . $edge . ' w:val="single" w:sz="4" w:color="B9C9DF"/>';
        $body .= '</w:tblBorders><w:tblCellMar><w:top w:w="95" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="95" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
        foreach ($widths as $width) $body .= '<w:gridCol w:w="' . $width . '"/>';
        $body .= '</w:tblGrid>';
        if ($group["layout"] === "internal") {
            $body .= '<w:tr><w:trPr><w:tblHeader/><w:cantSplit/></w:trPr><w:tc><w:tcPr><w:tcW w:w="' . $widths[0] . '" w:type="dxa"/><w:vMerge w:val="restart"/><w:shd w:fill="E9F0DA"/><w:vAlign w:val="center"/></w:tcPr>' . executive_docx_paragraph("หน่วยงานภายใน", "TableHeader", true) . '</w:tc><w:tc><w:tcPr><w:tcW w:w="' . ($widths[1] + $widths[2]) . '" w:type="dxa"/><w:gridSpan w:val="2"/><w:shd w:fill="E9F0DA"/></w:tcPr>' . executive_docx_paragraph("ผู้ได้รับมอบหมายให้ปฏิบัติหน้าที่ผู้อำนวยการ", "TableHeader", true) . '</w:tc></w:tr>';
            $second = executive_docx_table_row(["", "ชื่อ–นามสกุล", "ตำแหน่ง"], $widths, true);
            $second = preg_replace('~(<w:tcPr>)~', '$1<w:vMerge/>', $second, 1);
            $body .= $second;
        } else $body .= executive_docx_table_row(executive_report_columns($group["layout"]), $widths, true);
        foreach ($group["positions"] as $p) $body .= executive_docx_table_row(executive_report_cells($p, $group["layout"]), $widths);
        if (!$group["positions"]) $body .= executive_docx_table_row(array_fill(0, count($widths), "—"), $widths);
        $body .= '</w:tbl>' . executive_docx_paragraph("");
    }
    $body .= executive_docx_paragraph("ข้อมูลตำแหน่งปัจจุบันจากระบบ วันที่อ้างอิงไม่ใช่การเรียกข้อมูลย้อนหลัง", "Source");
    return executive_docx_package($body, $options);
}

function executive_docx_package(string $body, array $options, ?array $photo = null): string
{
    if (!class_exists("ZipArchive")) throw new ValidationException("กรุณาเปิด PHP ZIP ก่อนส่งออก Word");
    $landscape = $options["orientation"] === "L";
    $pageWidth = $landscape ? 16838 : 11906;
    $body .= '<w:sectPr><w:footerReference w:type="default" r:id="footer"/><w:pgSz w:w="' . $pageWidth . '" w:h="' . ($landscape ? 11906 : 16838) . '"' . ($landscape ? ' w:orient="landscape"' : '') . '/><w:pgMar w:top="850" w:right="794" w:bottom="850" w:left="794" w:header="300" w:footer="400"/></w:sectPr>';
    $styles = '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Sarabun" w:hAnsi="Sarabun" w:cs="Sarabun" w:eastAsia="Sarabun"/><w:sz w:val="26"/><w:szCs w:val="26"/><w:lang w:val="th-TH" w:eastAsia="th-TH" w:bidi="th-TH"/><w:color w:val="000000"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="280" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>';
    foreach (["Normal" => [26, "left", 0], "Title" => [36, "center", 150], "Subtitle" => [26, "center", 160], "Heading1" => [30, "left", 140], "TableHeader" => [26, "center", 0], "TableText" => [26, "left", 0], "Source" => [20, "left", 100], "ProfileName" => [36, "center", 100], "ProfilePosition" => [30, "center", 120], "ProfileSection" => [28, "left", 80], "SmallHeader" => [23, "center", 0], "SmallText" => [23, "left", 0], "SmallDate" => [20, "left", 0]] as $id => [$size, $align, $after]) {
        $styles .= '<w:style w:type="paragraph" w:styleId="' . $id . '"><w:name w:val="' . $id . '"/><w:pPr><w:jc w:val="' . $align . '"/><w:spacing w:after="' . $after . '"/>' . (in_array($id, ["Heading1", "Title", "TableHeader", "SmallHeader", "ProfileName", "ProfilePosition", "ProfileSection"], true) ? '<w:keepNext/>' : '') . ($id === "ProfileSection" ? '<w:shd w:fill="D5E4F4"/>' : '') . '</w:pPr><w:rPr><w:sz w:val="' . $size . '"/><w:szCs w:val="' . $size . '"/><w:color w:val="000000"/>' . (in_array($id, ["Heading1", "Title", "ProfileName", "ProfileSection"], true) ? '<w:b/><w:bCs/>' : '') . '</w:rPr></w:style>';
    }
    $styles .= '</w:styles>';
    $directory = __DIR__ . "/../storage/report-tmp";
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) throw new ValidationException("สร้างพื้นที่ชั่วคราวรายงานไม่ได้");
    if (!is_writable($directory)) throw new ValidationException("กรุณาให้บริการเว็บเขียนโฟลเดอร์ storage/report-tmp ได้");
    $temp = tempnam($directory, "executive-word-");
    if ($temp === false) throw new ValidationException("สร้างไฟล์ Word ชั่วคราวไม่ได้");
    chmod($temp, 0600);
    try {
        $zip = new ZipArchive();
        if ($zip->open($temp, ZipArchive::OVERWRITE) !== true) throw new ValidationException("สร้าง Word ไม่สำเร็จ");
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>' . ($photo ? '<Default Extension="jpg" ContentType="image/jpeg"/>' : '') . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="doc" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="styles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="footer" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>' . ($photo ? '<Relationship Id="portrait" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/portrait.jpg"/>' : '') . '</Relationships>');
        if ($photo) $zip->addFromString('word/media/portrait.jpg', $photo["photo_data"]);
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><w:body>' . $body . '</w:body></w:document>');
        $zip->addFromString('word/styles.xml', $styles);
        $zip->addFromString('word/footer1.xml', '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p><w:pPr><w:jc w:val="right"/></w:pPr><w:r><w:t>หน้า </w:t></w:r><w:fldSimple w:instr="PAGE"/></w:p></w:ftr>');
        if (!$zip->close()) throw new ValidationException("ปิดไฟล์ Word ไม่สำเร็จ");
        $bytes = file_get_contents($temp);
        if ($bytes === false) throw new ValidationException("อ่านไฟล์ Word ไม่สำเร็จ");
        return $bytes;
    } finally {
        if (is_file($temp)) unlink($temp);
    }
}

function executive_report_export(): never
{
    allowed(["admin", "superAdmin"]);
    executive_positions_require_schema();
    $options = executive_report_options();
    $format = $_GET["format"] ?? "";
    if (!in_array($format, ["pdf", "docx"], true)) throw new ValidationException("เลือกส่งออก PDF หรือ Word");
    $groups = transaction(fn() => executive_report_groups($options["group_id"] ? [$options["group_id"]] : []));
    if (!$groups) throw new ValidationException("ยังไม่มีหมวดตำแหน่งที่เปิดใช้งาน");
    if (count($groups) > 50 || array_sum(array_map(fn($g) => count($g["positions"]), $groups)) > 500) throw new ValidationException("เลือกส่งออกทีละหมวด เมื่อรายงานมีมากกว่า 50 หมวดหรือ 500 ตำแหน่ง");
    $bytes = $format === "pdf" ? executive_pdf_bytes($groups, $options) : executive_docx_bytes($groups, $options);
    audit("executive_report_exported", "executive_report", null, "ส่งออกรายงานกรอบตำแหน่ง " . $format, null,
        ["group_ids" => array_column($groups, "id"), "rows" => array_sum(array_map(fn($g) => count($g["positions"]), $groups)), "format" => $format]);
    header("Content-Type: " . ($format === "pdf" ? "application/pdf" : "application/vnd.openxmlformats-officedocument.wordprocessingml.document"));
    header('Content-Disposition: attachment; filename="executive-positions-' . date("Ymd") . '.' . $format . '"');
    header("Cache-Control: no-store, private");
    header("Content-Length: " . strlen($bytes));
    echo $bytes;
    exit;
}

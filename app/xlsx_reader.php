<?php
// ตัวอ่าน XLSX สำหรับการนำเข้าแบบจำกัดขอบเขต ไม่รันสูตรหรือเปิด external resource
declare(strict_types=1);
defined("APP_ENTRY") || exit();
require_once __DIR__ . "/xlsx_zip.php";

final class ExecutiveXlsxReader
{
    private ExecutiveXlsxZip $zip;
    private array $strings = [];
    private array $formats = [];
    public array $sheets = [];
    public bool $date1904 = false;

    public function __construct(string $file)
    {
        $this->zip = new ExecutiveXlsxZip($file);
        foreach ($this->zip->names() as $name) {
            if (preg_match('~(vbaProject|externalLinks/|embeddings/|activeX/)~i', $name)) {
                throw new ValidationException("ไม่รับไฟล์ที่มี macro, external link หรือ embedded object");
            }
            if (str_ends_with($name, ".rels")) {
                $rels = $this->xml($name);
                foreach ($rels->getElementsByTagName("Relationship") as $rel) {
                    if (strtolower($rel->getAttribute("TargetMode")) === "external") {
                        throw new ValidationException("ไม่รับ Excel ที่เชื่อมข้อมูลภายนอก");
                    }
                }
            }
        }
        $workbook = $this->xml("xl/workbook.xml");
        $props = $workbook->getElementsByTagName("workbookPr")->item(0);
        $this->date1904 = $props && in_array($props->getAttribute("date1904"), ["1", "true"], true);
        $targets = [];
        foreach ($this->xml("xl/_rels/workbook.xml.rels")->getElementsByTagName("Relationship") as $rel) {
            $targets[$rel->getAttribute("Id")] = $rel->getAttribute("Target");
        }
        foreach ($workbook->getElementsByTagName("sheet") as $sheet) {
            $id = $sheet->getAttributeNS("http://schemas.openxmlformats.org/officeDocument/2006/relationships", "id");
            $target = $targets[$id] ?? "";
            $target = str_starts_with($target, "/") ? ltrim($target, "/") : "xl/" . $target;
            if (!preg_match('~^xl/worksheets/[^/]+\.xml$~D', $target)) continue;
            $this->sheets[] = ["name" => mb_substr($sheet->getAttribute("name"), 0, 80), "path" => $target];
        }
        if (!$this->sheets || count($this->sheets) > 20) {
            throw new ValidationException("ไม่พบชีต หรือมีชีตมากเกิน 20 ชีต");
        }
        if ($this->zip->has("xl/sharedStrings.xml")) {
            foreach ($this->xml("xl/sharedStrings.xml")->getElementsByTagName("si") as $item) {
                $value = "";
                foreach ($item->getElementsByTagName("t") as $text) $value .= $text->textContent;
                if (mb_strlen($value) > 10000 || count($this->strings) >= 40000) {
                    throw new ValidationException("ข้อความในไฟล์เกินขอบเขตที่รองรับ");
                }
                $this->strings[] = $value;
            }
        }
        if ($this->zip->has("xl/styles.xml")) {
            $styles = $this->xml("xl/styles.xml");
            $codes = [];
            foreach ($styles->getElementsByTagName("numFmt") as $format) {
                $codes[$format->getAttribute("numFmtId")] = $format->getAttribute("formatCode");
            }
            $xfs = $styles->getElementsByTagName("cellXfs")->item(0);
            if ($xfs) foreach ($xfs->getElementsByTagName("xf") as $xf) {
                $this->formats[] = $codes[$xf->getAttribute("numFmtId")] ?? "";
            }
        }
    }

    private function xml(string $name): DOMDocument
    {
        $data = $this->zip->read($name);
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $data)) {
            throw new ValidationException("ส่วนประกอบ XML ของ Excel ไม่ถูกต้อง");
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument();
            if (!$doc->loadXML($data, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new ValidationException("อ่าน XML ใน Excel ไม่สำเร็จ");
            }
            return $doc;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** ส่งเฉพาะค่า ไม่อ่าน cached result ของสูตร */
    public function rows(int $sheetIndex): array
    {
        if (!isset($this->sheets[$sheetIndex])) throw new ValidationException("ชีตไม่ถูกต้อง");
        $result = [];
        $cells = 0;
        foreach ($this->xml($this->sheets[$sheetIndex]["path"])->getElementsByTagName("row") as $row) {
            $number = (int) $row->getAttribute("r");
            if ($number < 1 || $number > 1020 || count($result) >= 1020 || isset($result[$number])) {
                throw new ValidationException("รองรับไม่เกิน 1,000 แถวข้อมูลและหัวตารางไม่เกิน 20 แถว");
            }
            $data = [];
            foreach ($row->getElementsByTagName("c") as $cell) {
                if (++$cells > 80000 || !preg_match('/^([A-Z]{1,2})[1-9][0-9]*$/D', $cell->getAttribute("r"), $m)) {
                    throw new ValidationException("จำนวนเซลล์หรือรูปแบบเซลล์ไม่ถูกต้อง");
                }
                $column = 0;
                foreach (str_split($m[1]) as $letter) $column = $column * 26 + ord($letter) - 64;
                if ($column > 80 || isset($data[$column])) throw new ValidationException("รองรับไม่เกิน 80 คอลัมน์ต่อชีต");
                $type = $cell->getAttribute("t");
                $value = $cell->getElementsByTagName("v")->item(0)?->textContent ?? "";
                if ($type === "s") {
                    if (!ctype_digit($value) || !array_key_exists((int) $value, $this->strings)) {
                        throw new ValidationException("ดัชนีข้อความใน Excel ไม่ถูกต้อง");
                    }
                    $value = $this->strings[(int) $value];
                } elseif ($type === "inlineStr") {
                    $value = "";
                    foreach ($cell->getElementsByTagName("t") as $text) $value .= $text->textContent;
                }
                $formula = $cell->getElementsByTagName("f")->length > 0;
                $format = $this->formats[(int) $cell->getAttribute("s")] ?? "";
                // คงเลขศูนย์นำหน้าที่ Excel กำหนดเป็นรูปแบบ 000... ไว้
                if (preg_match('/^0{1,50}$/D', $format) && ctype_digit($value)) {
                    $value = str_pad($value, strlen($format), "0", STR_PAD_LEFT);
                }
                if (mb_strlen($value) > 10000) throw new ValidationException("ข้อความในเซลล์ยาวเกินกำหนด");
                $data[$column] = ["value" => $formula ? "" : trim($value), "numeric" => $type === "" || $type === "n", "formula" => $formula, "error" => $type === "e"];
            }
            $result[$number] = $data;
        }
        ksort($result);
        return $result;
    }
}

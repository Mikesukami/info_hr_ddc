<?php
// Flow: upload ส่วนตัว -> จับคู่คอลัมน์/หน่วยงาน -> preview -> ยืนยัน transaction
declare(strict_types=1);
defined("APP_ENTRY") || exit();
require_once __DIR__ . "/xlsx_reader.php";

function executive_import_fields(): array
{
    $fields = ["national_id" => "เลขประจำตัวประชาชน", "full_name" => "ชื่อ-นามสกุล"];
    foreach (EXECUTIVE_TEXT_FIELDS as $key => [$label]) $fields[$key] = $label;
    foreach (EXECUTIVE_DATE_FIELDS as $key => $label) $fields[$key] = $label;
    return $fields + ["org_id" => "สำนัก/กอง", "org_ass_id" => "สำนัก/กอง (ปฏิบัติงาน)"];
}

function executive_import_normalize(string $value): string
{
    return preg_replace('/[\s\x{00A0}]+/u', "", trim($value));
}

/** ไม่อนุญาตนำคอลัมน์คำนวณ/ข้อมูลที่ไม่ได้ตกลงมาเก็บในช่องอื่น */
function executive_import_column_allowed(string $header): bool
{
    $aliases = ["ชื่อ–นามสกุล", "ชื่อ—นามสกุล", "เลขบัตรประชาชน", "วันเกิด", "วันที่ครบเกษียณอายุราชการ", "สำนัก/กอง (ตามปฏิบัติ)"];
    $allowed = array_map("executive_import_normalize", array_merge(array_values(executive_import_fields()), $aliases));
    return in_array(executive_import_normalize($header), $allowed, true);
}

function executive_import_default_mapping(array $headers): array
{
    $mapping = [];
    foreach (executive_import_fields() as $field => $label) {
        foreach ($headers as $column => $header) {
            $aliases = [$label];
            if ($field === "full_name") $aliases += [1 => "ชื่อ–นามสกุล", 2 => "ชื่อ—นามสกุล"];
            if ($field === "national_id") $aliases[] = "เลขบัตรประชาชน";
            if ($field === "birth_date") $aliases[] = "วันเกิด";
            if ($field === "retirement_date") $aliases[] = "วันที่ครบเกษียณอายุราชการ";
            if (in_array(executive_import_normalize($header), array_map("executive_import_normalize", $aliases), true)) {
                $mapping[$field] = $column;
                break;
            }
        }
    }
    return $mapping;
}

function executive_import_directory(): string
{
    $directory = __DIR__ . "/../storage/executive-imports";
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
        throw new ValidationException("สร้างพื้นที่ชั่วคราวสำหรับนำเข้าไม่ได้");
    }
    // ลบเฉพาะไฟล์ชื่อสุ่มที่สร้างโดยโมดูลนี้ ไม่เดินลบโฟลเดอร์อื่น
    foreach (glob($directory . "/*.xlsx") ?: [] as $file) {
        if (preg_match('/^[a-f0-9]{32}\.xlsx$/D', basename($file)) && !is_link($file) && filemtime($file) < time() - 1800) {
            unlink($file);
        }
    }
    return $directory;
}

function executive_import_discard(): void
{
    $state = $_SESSION["executive_import"] ?? [];
    if (preg_match('/^[a-f0-9]{32}$/D', (string) ($state["file_id"] ?? ""))) {
        $file = executive_import_directory() . "/" . $state["file_id"] . ".xlsx";
        if (is_file($file)) unlink($file);
    }
    unset($_SESSION["executive_import"]);
}

function executive_import_state(bool $checkToken = false): array
{
    $state = $_SESSION["executive_import"] ?? [];
    if (!$state || ($state["owner"] ?? null) !== actor() || ($state["expires"] ?? 0) < time()) {
        executive_import_discard();
        return [];
    }
    if ($checkToken && (!is_string($_POST["batch_token"] ?? null) || !hash_equals($state["token"], $_POST["batch_token"]))) {
        throw new ValidationException("ชุดนำเข้าไม่ตรงหรือหมดอายุ กรุณาเริ่มใหม่");
    }
    return $state;
}

function executive_import_upload_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_require_schema();
    $file = $_FILES["workbook"] ?? [];
    if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file["tmp_name"] ?? null) ||
        !is_uploaded_file($file["tmp_name"]) || !is_string($file["name"] ?? null) ||
        strtolower(pathinfo($file["name"], PATHINFO_EXTENSION)) !== "xlsx" || $file["size"] > 2 * 1024 * 1024) {
        throw new ValidationException("เลือกไฟล์ .xlsx ขนาดไม่เกิน 2 MB ที่อัปโหลดสำเร็จ");
    }
    // ตรวจเป็น XLSX จริงก่อนเก็บ ไม่เชื่อ MIME หรือชื่อไฟล์เพียงอย่างเดียว
    $reader = new ExecutiveXlsxReader($file["tmp_name"]);
    $sheets = array_column($reader->sheets, "name");
    unset($reader);
    executive_import_discard();
    $id = bin2hex(random_bytes(16));
    $target = executive_import_directory() . "/" . $id . ".xlsx";
    if (!move_uploaded_file($file["tmp_name"], $target)) throw new ValidationException("จัดเก็บไฟล์ชั่วคราวไม่สำเร็จ");
    chmod($target, 0600);
    $_SESSION["executive_import"] = [
        "owner" => actor(), "expires" => time() + 1800,
        "token" => bin2hex(random_bytes(32)), "file_id" => $id,
        "sha256" => hash_file("sha256", $target), "sheets" => $sheets, "stage" => "mapping",
    ];
    redirect("executive_import");
}

function executive_import_template_response(): never
{
    allowed(["admin", "superAdmin"]);
    $path = __DIR__ . "/templates/executive_import_template.xlsx";
    if (!is_file($path)) throw new ValidationException("ไม่พบไฟล์ Template สำหรับนำเข้า");
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    header('Content-Disposition: attachment; filename="executive_import_template.xlsx"');
    header("Content-Length: " . filesize($path));
    header("Cache-Control: no-store, private");
    readfile($path);
    exit;
}

/** เก็บรายการจำนวนมากเป็น JSON ช่องเดียวเพื่อให้ใช้ค่าจำกัด input เดิมของ PHP ได้ */
function executive_import_selection(string $field): array
{
    $payload = $_POST[$field . "_payload"] ?? null;
    if ($payload !== null) {
        if (!is_string($payload) || strlen($payload) > 262144) throw new ValidationException("ข้อมูลที่เลือกไม่ถูกต้อง");
        $value = json_decode($payload, true, 8);
    } else {
        $value = $_POST[$field] ?? [];
    }
    if (!is_array($value)) throw new ValidationException("ข้อมูลที่เลือกไม่ถูกต้อง");
    return $value;
}

/** คืนค่าวันที่ ค.ศ. ไม่เดาวันที่ปีสองหลัก และไม่ยอมรับ 29/02/1900 ของ Excel */
function executive_import_date(array $cell, bool $date1904): ?string
{
    $value = $cell["value"];
    if ($value === "" || $value === "-") return null;
    if ($cell["numeric"] && is_numeric($value)) {
        $serial = (float) $value;
        if ($serial < 0 || $serial > 150000 || (!$date1904 && (int) floor($serial) === 60)) {
            throw new ValidationException("เลขวันที่ Excel ไม่ถูกต้อง");
        }
        $days = (int) floor($serial);
        $base = $date1904 ? "1904-01-01" : "1899-12-31";
        if (!$date1904 && $days > 60) $days--;
        $iso = (new DateTimeImmutable($base))->modify("+" . $days . " days")->format("Y-m-d");
    } else {
        if (preg_match('~^(\d{2})/(\d{2})/(\d{4})$~D', $value, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('~^(\d{4})-(\d{2})-(\d{2})$~D', $value, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            throw new ValidationException("วันที่ต้องเป็น วว/ดด/ปี 4 หลัก, ISO หรือวันที่ Excel");
        }
        if ($year >= 2400 && $year <= 2800) $year -= 543;
        if (!checkdate($month, $day, $year)) throw new ValidationException("วันที่ไม่มีอยู่จริง");
        $iso = sprintf("%04d-%02d-%02d", $year, $month, $day);
    }
    if ($iso < "1857-01-01" || $iso > "2257-12-31") throw new ValidationException("ปีวันที่อยู่นอกขอบเขตระบบ");
    return $iso;
}

function executive_import_national_id(array $cell): string
{
    $value = preg_replace('/[\s-]+/u', "", $cell["value"]);
    if ($cell["numeric"] && preg_match('/^[0-9]+(?:\.[0-9]+)?[eE][+]?\d+$/D', $value)) {
        $number = (float) $value;
        if ($number >= 0 && $number <= 9999999999999 && floor($number) === $number) $value = sprintf("%.0f", $number);
    }
    if (!preg_match('/^[0-9]{13}$/D', $value)) {
        throw new ValidationException("ต้องมีเลขบัตรครบ 13 หลัก ห้ามใช้เลขที่ปิดบัง/เว้นว่าง ระบบไม่เติมเลขให้เอง");
    }
    return $value;
}

/** ใช้ validation ชุดเดียวกับการกรอกมือ โดยไม่เก็บ education/career จาก Excel */
function executive_import_validate(array $data, array $existing): array
{
    $post = $_POST;
    try {
        $_POST = array_merge($existing, $data);
        $_POST["active"] = (string) ($existing["active"] ?? 1);
        $_POST["education_text"] = $existing["education_text"] ?? "";
        foreach (EXECUTIVE_DATE_FIELDS as $key => $label) $_POST[$key] = empty($_POST[$key]) ? "" : be_date($_POST[$key]);
        foreach (["org_id", "org_ass_id"] as $key) $_POST[$key] = empty($_POST[$key]) ? "" : (string) $_POST[$key];
        return executive_input($existing);
    } finally {
        $_POST = $post;
    }
}

function executive_import_preview_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_require_schema();
    $state = executive_import_state(true);
    if (($state["stage"] ?? "") !== "mapping") throw new ValidationException("กรุณาเริ่มนำเข้าใหม่");
    $sheet = filter_var($_POST["sheet"] ?? null, FILTER_VALIDATE_INT);
    $headerRow = filter_var($_POST["header_row"] ?? null, FILTER_VALIDATE_INT);
    if ($sheet === false || $sheet === null || !isset($state["sheets"][$sheet]) || $headerRow < 1 || $headerRow > 20) {
        throw new ValidationException("ชีตหรือแถวหัวตารางไม่ถูกต้อง");
    }
    $reader = new ExecutiveXlsxReader(executive_import_directory() . "/" . $state["file_id"] . ".xlsx");
    $rows = $reader->rows($sheet);
    $headers = array_map(fn($cell) => $cell["value"], $rows[$headerRow] ?? []);
    $mapping = $_POST["mapping"] ?? [];
    if (!is_array($mapping)) throw new ValidationException("การจับคู่คอลัมน์ไม่ถูกต้อง");
    $mapping = array_intersect_key($mapping, executive_import_fields());
    $used = [];
    foreach ($mapping as $key => $column) {
        if ($column === "") { unset($mapping[$key]); continue; }
        if (!is_scalar($column) || !ctype_digit((string) $column) || !isset($headers[(int) $column]) ||
            !executive_import_column_allowed($headers[(int) $column]) || isset($used[(int) $column])) {
            throw new ValidationException("คอลัมน์ต้องไม่ซ้ำ และต้องเป็นข้อมูลที่อนุญาตให้นำเข้า");
        }
        $mapping[$key] = (int) $column;
        $used[(int) $column] = true;
    }
    if (!isset($mapping["national_id"], $mapping["full_name"])) throw new ValidationException("ต้องเลือกคอลัมน์เลขบัตรและชื่อ–นามสกุลเพื่อป้องกันบุคคลซ้ำ");
    $mode = $_POST["mode"] ?? "update_nonempty";
    if (!in_array($mode, ["new_only", "update_nonempty"], true)) throw new ValidationException("นโยบายนำเข้าไม่ถูกต้อง");
    $orgMap = executive_import_selection("org_map");
    $preview = [];
    $seen = [];
    foreach ($rows as $number => $cells) {
        if ($number <= $headerRow) continue;
        $mappedCells = array_intersect_key($cells, array_fill_keys(array_values($mapping), true));
        if (!array_filter($mappedCells, fn($c) => $c["value"] !== "" || $c["formula"])) continue;
        $item = ["row" => $number, "data" => [], "id" => null, "revision" => null, "status" => "error", "errors" => [], "changes" => []];
        try {
            $data = [];
            foreach ($mapping as $key => $column) {
                $cell = $cells[$column] ?? ["value" => "", "numeric" => false, "formula" => false, "error" => false];
                if ($cell["formula"] || $cell["error"]) throw new ValidationException("คอลัมน์ที่เลือกมีสูตรหรือค่า Excel error กรุณาแปลงเป็นค่าก่อน");
                if ($key === "national_id") $value = executive_import_national_id($cell);
                elseif (isset(EXECUTIVE_DATE_FIELDS[$key])) $value = executive_import_date($cell, $reader->date1904);
                elseif (in_array($key, ["org_id", "org_ass_id"], true)) {
                    $sourceName = $cell["value"];
                    $hash = hash("sha256", $sourceName);
                    $value = $sourceName === "" || $sourceName === "-" ? null : ($orgMap[$hash] ?? "");
                    if ($value === "") throw new ValidationException("ยังไม่จับคู่หน่วยงาน: " . mb_substr($sourceName, 0, 120));
                    $value = $value === "skip" || $value === null ? null : positive_id($value);
                } else $value = $cell["value"];
                // ค่าว่าง/ขีดในข้อมูลไม่บังคับไม่ล้างค่าเดิม
                if ($key === "national_id" || $key === "full_name" || ($value !== null && $value !== "" && $value !== "-")) $data[$key] = $value;
            }
            $nationalId = $data["national_id"];
            if (isset($seen[$nationalId])) throw new ValidationException("เลขบัตรซ้ำในไฟล์เดียวกันกับแถว " . $seen[$nationalId]);
            $seen[$nationalId] = $number;
            $existing = row("SELECT * FROM executives WHERE national_id=?", [$nationalId]) ?: [];
            $candidate = executive_import_validate($data, $existing);
            $item["data"] = $data;
            $item["name"] = $candidate["full_name"];
            $item["masked_id"] = substr($nationalId, 0, 1) . str_repeat("*", 10) . substr($nationalId, -2);
            $item["id"] = isset($existing["id"]) ? (int) $existing["id"] : null;
            $item["revision"] = isset($existing["revision"]) ? (int) $existing["revision"] : null;
            foreach ($data as $key => $value) {
                if ($key !== "national_id" && (string) ($existing[$key] ?? "") !== (string) $value) {
                    $item["changes"][$key] = ["before" => $existing[$key] ?? null, "after" => $value];
                }
            }
            $item["status"] = !$existing ? "new" : ($mode === "new_only" ? "skip" : ($item["changes"] ? "update" : "unchanged"));
        } catch (ValidationException $e) {
            $item["data"] = [];
            $item["errors"][] = $e->getMessage();
        }
        $preview[] = $item;
        if (count($preview) > 1000) throw new ValidationException("รองรับไม่เกิน 1,000 แถวต่อชุด");
    }
    if (!$preview) throw new ValidationException("ไม่มีแถวข้อมูลในคอลัมน์ที่เลือก");
    unset($reader);
    // หลัง preview เก็บเฉพาะข้อมูลที่เลือก และลบไฟล์ต้นฉบับออกทันที
    unlink(executive_import_directory() . "/" . $state["file_id"] . ".xlsx");
    unset($state["file_id"]);
    $state["stage"] = "preview";
    $state["rows"] = $preview;
    $_SESSION["executive_import"] = $state;
    redirect("executive_import");
}

function executive_import_commit_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_require_schema();
    $state = executive_import_state(true);
    if (($state["stage"] ?? "") !== "preview") throw new ValidationException("กรุณาตรวจตัวอย่างข้อมูลก่อนบันทึก");
    $picks = executive_import_selection("pick");
    if (!$picks || count($picks) > 1000) throw new ValidationException("เลือกรายการที่ผ่านการตรวจอย่างน้อยหนึ่งแถว");
    $selected = [];
    foreach ($picks as $index) {
        if (!is_scalar($index) || !ctype_digit((string) $index) || !isset($state["rows"][(int) $index]) || isset($selected[(int) $index])) {
            throw new ValidationException("รายการที่เลือกไม่ถูกต้อง");
        }
        $item = $state["rows"][(int) $index];
        if (!in_array($item["status"], ["new", "update"], true)) throw new ValidationException("นำเข้าได้เฉพาะแถวใหม่หรือแถวอัปเดตที่ผ่านการตรวจ");
        $selected[(int) $index] = $item;
    }
    uasort($selected, fn($a, $b) => strcmp($a["data"]["national_id"], $b["data"]["national_id"]));
    try {
        $counts = transaction(function () use ($selected, $state): array {
            $counts = ["new" => 0, "update" => 0];
            foreach ($selected as $item) {
                $existing = row("SELECT * FROM executives WHERE national_id=? FOR UPDATE", [$item["data"]["national_id"]]) ?: [];
                if (($item["id"] === null && $existing) || ($item["id"] !== null &&
                    (!$existing || (int) $existing["id"] !== $item["id"] || (int) $existing["revision"] !== $item["revision"]))) {
                    throw new ValidationException("ข้อมูลเปลี่ยนหลังตรวจตัวอย่างที่แถว " . $item["row"] . " กรุณาเริ่มนำเข้าใหม่");
                }
                $data = executive_import_validate($item["data"], $existing);
                if ($existing) {
                    $id = (int) $existing["id"];
                    update_data("executives", $id, $data + ["updated_by" => actor()]);
                    executive_touch($id);
                    $counts["update"]++;
                } else {
                    $id = insert_data("executives", $data + ["created_by" => actor(), "updated_by" => actor()]);
                    $counts["new"]++;
                }
                executive_audit_change("executive_imported", $id, $existing, $data);
            }
            audit("executive_import_completed", "executive_import", null, "ยืนยันนำเข้า Excel ผู้บริหาร", null, [
                "new" => $counts["new"], "updated" => $counts["update"], "source_sha256" => $state["sha256"],
            ]);
            return $counts;
        });
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) === 1062) throw new ValidationException("พบข้อมูลซ้ำจากคำขออื่น กรุณาเริ่มตรวจตัวอย่างใหม่");
        throw $e;
    }
    executive_import_discard();
    flash("นำเข้าแล้ว: เพิ่ม " . $counts["new"] . " รายการ / อัปเดต " . $counts["update"] . " รายการ");
    redirect("executives");
}

function executive_import_cancel_action(): void
{
    allowed(["admin", "superAdmin"]);
    executive_import_discard();
    redirect("executive_import");
}

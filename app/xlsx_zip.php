<?php
// อ่าน ZIP ขนาดเล็กของ XLSX ด้วย zlib ที่มีอยู่ใน PHP ไม่แตกไฟล์ลงดิสก์
declare(strict_types=1);
defined("APP_ENTRY") || exit();

final class ExecutiveXlsxZip
{
    private const ENTRY_LIMIT = 4 * 1024 * 1024;
    private string $archive;
    private array $entries = [];
    private int $directoryOffset;

    public function __construct(string $file)
    {
        $bytes = @file_get_contents($file, false, null, 0, 2 * 1024 * 1024 + 1);
        if ($bytes === false || strlen($bytes) > 2 * 1024 * 1024 || !str_starts_with($bytes, "PK\x03\x04")) {
            throw new ValidationException("ไฟล์นี้ไม่ใช่ XLSX ที่อ่านได้ หรือเกิน 2 MB");
        }
        $this->archive = $bytes;
        $end = strrpos($bytes, "PK\x05\x06");
        if ($end === false || $end + 22 > strlen($bytes)) $this->invalid();
        $footer = unpack("vdisk/vdirectoryDisk/vdiskCount/vcount/Vsize/Voffset/vcomment", $bytes, $end + 4);
        if ($footer["disk"] !== 0 || $footer["directoryDisk"] !== 0 || $footer["diskCount"] !== $footer["count"] ||
            $footer["count"] < 1 || $footer["count"] > 200 || $end + 22 + $footer["comment"] !== strlen($bytes) ||
            $footer["offset"] + $footer["size"] !== $end) $this->invalid();

        $cursor = $this->directoryOffset = $footer["offset"];
        $total = 0;
        for ($i = 0; $i < $footer["count"]; $i++) {
            if ($cursor + 46 > $end || substr($bytes, $cursor, 4) !== "PK\x01\x02") $this->invalid();
            $entry = unpack("vmade/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength/vcommentLength/vdisk/vinternal/Vexternal/Voffset", $bytes, $cursor + 4);
            $next = $cursor + 46 + $entry["nameLength"] + $entry["extraLength"] + $entry["commentLength"];
            if ($next > $end || !$entry["nameLength"] || $entry["disk"] !== 0 ||
                ($entry["flags"] & 0x2061) || !in_array($entry["method"], [0, 8], true)) $this->invalid();
            $name = substr($bytes, $cursor + 46, $entry["nameLength"]);
            if (isset($this->entries[$name]) || preg_match('~(^/|\\\\|(^|/)\.\.?(/|$)|:|[\x00-\x1f])~', $name)) $this->invalid();
            $total += $entry["size"];
            if ($entry["size"] > self::ENTRY_LIMIT || $total > 12 * 1024 * 1024) {
                throw new ValidationException("ข้อมูลภายใน Excel ใหญ่เกินกำหนด กรุณาแยกไฟล์");
            }
            $this->entries[$name] = $entry;
            $cursor = $next;
        }
        if ($cursor !== $end) $this->invalid();
    }

    private function invalid(): never
    {
        throw new ValidationException("โครงสร้าง ZIP ของไฟล์ Excel ไม่ถูกต้องหรือไม่รองรับ");
    }

    public function names(): array
    {
        return array_keys($this->entries);
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    public function read(string $name): string
    {
        $entry = $this->entries[$name] ?? null;
        if (!$entry) $this->invalid();
        $offset = $entry["offset"];
        if ($offset + 30 > $this->directoryOffset || substr($this->archive, $offset, 4) !== "PK\x03\x04") $this->invalid();
        $local = unpack("vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength", $this->archive, $offset + 4);
        $start = $offset + 30 + $local["nameLength"] + $local["extraLength"];
        if ($start + $entry["compressed"] > $this->directoryOffset || $local["flags"] !== $entry["flags"] ||
            $local["method"] !== $entry["method"] || substr($this->archive, $offset + 30, $local["nameLength"]) !== $name) $this->invalid();
        if (!($local["flags"] & 8) && ($local["crc"] !== $entry["crc"] || $local["compressed"] !== $entry["compressed"] || $local["size"] !== $entry["size"])) $this->invalid();
        $compressed = substr($this->archive, $start, $entry["compressed"]);
        $data = $entry["method"] === 0 ? $compressed : @gzinflate($compressed, $entry["size"] + 1);
        if ($data === false || strlen($data) !== $entry["size"] || hash("crc32b", $data) !== sprintf("%08x", $entry["crc"])) $this->invalid();
        return $data;
    }
}

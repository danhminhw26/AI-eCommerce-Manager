<?php

namespace App\Support;

class Csv
{
    /** Chống CSV/Formula injection: ô văn bản bắt đầu bằng = + - @ sẽ bị Excel hiểu là công thức. */
    public static function cell(mixed $v): mixed
    {
        if (is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $v;
        }
        return $v;
    }

    public static function write($handle, array $row): void
    {
        fputcsv($handle, array_map([self::class, 'cell'], $row), ',', '"', '\\');
    }

    /** BOM UTF-8 để Excel đọc đúng tiếng Việt. */
    public static function bom($handle): void
    {
        fwrite($handle, "\xEF\xBB\xBF");
    }
}

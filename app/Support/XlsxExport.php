<?php

namespace App\Support;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Ghi file .xlsx (OpenSpout, ghi theo luồng nên dùng ít bộ nhớ).
 * LƯU Ý BẢO MẬT: Cell::fromValue() của OpenSpout tự coi chuỗi bắt đầu bằng "=" là CÔNG THỨC (đã kiểm chứng khi chạy thật).
 * Vì vậy mọi chuỗi ở đây được tạo trực tiếp bằng StringCell để luôn là văn bản, tránh chèn công thức từ tên sản phẩm/khách hàng.
 */
class XlsxExport
{
    /**
     * @param string          $path      đường dẫn tệp hoặc 'php://output'
     * @param array<int,mixed> $header
     * @param iterable<array<int,mixed>> $rows  mỗi ô: int|float|string|null
     */
    public static function write(string $path, string $sheetName, array $header, iterable $rows): void
    {
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName(self::sheetName($sheetName));
        $writer->addRow(Row::fromValues($header, (new Style())->setFontBold()));

        $money = (new Style())->setFormat('#,##0');
        foreach ($rows as $r) {
            $writer->addRow(new Row(array_map(
                fn ($v) => is_int($v) || is_float($v) ? Cell::fromValue($v, $money) : new StringCell($v === null ? '' : (string) $v, null),
                array_values($r),
            )));
        }
        $writer->close();
    }

    /** Tên sheet tối đa 31 ký tự và không chứa [ ] : * ? / \ */
    public static function sheetName(string $name): string
    {
        $clean = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $name));
        return mb_substr($clean !== '' ? $clean : 'Sheet1', 0, 31);
    }
}

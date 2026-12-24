<?php

namespace App\Support;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * 讀寫 Excel 清單，用法與原本的 rap2hpoutre/fast-excel 相同。
 *
 * 改成自己包一層 PhpSpreadsheet，是因為 fast-excel 底層的 openspout 讀取惡意 xlsx 時
 * 會耗盡記憶體 (GHSA-84qc-g7hh-cwgg，2026-12 公布)，而這裡讀的正是使用者上傳的檔案。
 */
class FastExcel
{
    /** @var iterable|null */
    protected $data;

    public function __construct($data = null)
    {
        $this->data = $data;
    }

    /**
     * 讀取第一個工作表。第一列是欄位名稱，之後每列轉成 [欄位名稱 => 值]，空白列略過。
     *
     * @param  \SplFileInfo|string $file 上傳的檔案或路徑
     * @return Collection
     */
    public function import($file)
    {
        $path = $file instanceof \SplFileInfo ? $file->getRealPath() : (string) $file;

        $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLSX, IOFactory::READER_XLS, IOFactory::READER_ODS, IOFactory::READER_CSV]);
        $reader->setReadEmptyCells(false);
        if ($reader instanceof Csv) {
            // csv 內容一律當文字，113e05 這類代碼才不會變成數字
            $reader->setValueBinder(new StringValueBinder());
        }
        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getSheet(0);

        // 只讀有內容的儲存格：遠處誤打的一格不會讓程式把中間上百萬列都讀進來
        $cells = [];
        foreach ($sheet->getCellCollection()->getCoordinates() as $coordinate) {
            [$column, $rowNumber] = Coordinate::indexesFromString($coordinate);
            $cells[$rowNumber][$column - 1] = $this->cellValue($sheet->getCell($coordinate));
        }
        ksort($cells);

        $headers = null;
        $rows = [];
        foreach ($cells as $cellRow) {
            // 標題列決定欄數，之後各列只看這個範圍
            $width = $headers === null ? max(array_keys($cellRow)) + 1 : count($headers);
            $values = [];
            for ($index = 0; $index < $width; $index++) {
                $values[] = $cellRow[$index] ?? '';
            }

            if (!array_filter($values, function ($value) {
                return $value !== '' && $value !== null;
            })) {
                continue;
            }

            if ($headers === null) {
                // 欄位名稱只取到最後一個有字的欄位
                while ($values && end($values) === '') {
                    array_pop($values);
                }
                $headers = array_map(function ($value) {
                    return $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : (string) $value;
                }, $values);
                continue;
            }

            $rows[] = array_combine($headers, $values);
        }
        $spreadsheet->disconnectWorksheets();

        return collect($rows);
    }

    /**
     * 下載成 xlsx。第一列是欄位名稱 (取自第一筆資料的 key)，內容一律存成文字。
     *
     * @param  string $filename 檔名，可含中文
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function download($filename)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        // 工作表名稱與字級沿用舊版輸出
        $sheet->setTitle('Sheet1');
        $spreadsheet->getDefaultStyle()->getFont()->setSize(12);

        $rows = collect($this->data)->map(function ($row) {
            return collect($row)->all();
        })->values();

        if ($rows->isNotEmpty()) {
            $this->writeRow($sheet, 1, array_keys($rows->first()));
            foreach ($rows as $index => $row) {
                $this->writeRow($sheet, $index + 2, array_values($row));
            }
        }

        // 檔名不可含路徑分隔字元
        $filename = str_replace(['/', '\\'], '_', $filename);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    protected function writeRow($sheet, $rowNumber, array $values)
    {
        foreach ($values as $index => $value) {
            if ($value !== null && $value !== '') {
                $sheet->setCellValueExplicit([$index + 1, $rowNumber], (string) $value, DataType::TYPE_STRING);
            }
        }
    }

    /** 日期格式的儲存格回傳 DateTime，整數回傳 int，空白回傳空字串 */
    protected function cellValue($cell)
    {
        $value = $cell->getValue();

        if ($value === null) {
            return '';
        }
        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
            $value = $cell->getOldCalculatedValue() ?? $cell->getCalculatedValue();
        }
        if ($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
            return $value->getPlainText();
        }
        if ((is_int($value) || is_float($value)) && Date::isDateTime($cell)) {
            return Date::excelToDateTimeObject($value);
        }
        if (is_float($value) && $value == (int) $value) {
            return (int) $value;
        }

        return $value;
    }
}

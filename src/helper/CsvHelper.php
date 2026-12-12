<?php
/**
 * Created by PhpStorm
 * User: eapbachman
 * Date: 01/02/2020
 */

namespace twentyfourhoursmedia\poll\helper;

class CsvHelper
{
    public static function getColumns(array $data)
    {
        return array_keys($data[0] ?? []);
    }

    public const CSV_DEFAULT_OPTS = [
        'write_bom' => true,
        'with_header_row' => true,
    ];

    public static function createCsv($fh, array $columns, array $data, $opts = self::CSV_DEFAULT_OPTS)
    {
        $opts = array_merge(self::CSV_DEFAULT_OPTS, $opts);
        if ($opts['write_bom']) {
            fwrite($fh, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));
        }
        if ($opts['with_header_row']) {
            fputcsv($fh, $columns, ';', '"', '');
        }
        foreach ($data as $row) {
            $csvRow = [];
            foreach ($columns as $key) {
                $value = $row[$key] ?? null;
                // Spreadsheet applications interpret these prefixes even in quoted CSV cells.
                if (is_string($value) && preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/', $value)) {
                    $value = "'" . $value;
                }
                $csvRow[] = $value;
            }
            fputcsv($fh, $csvRow, ';', '"', '');
        }
    }
}

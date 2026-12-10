<?php

namespace App\Support\Timesheets;

use DOMElement;
use DOMXPath;

/**
 * Where a template keeps its signature block. Templates do not agree on the
 * row, so the block is found by its date line - the first row below the day
 * table whose first signer column starts with "DATE" - and the names are the
 * row above it.
 */
final class SignatureBlock
{
    public function __construct(
        public readonly int $nameRow,
        public readonly int $dateRow,
    ) {}

    /**
     * @param  array<int, string>  $strings  the workbook's shared strings
     */
    public static function locate(DOMXPath $xpath, array $strings): self
    {
        $column = TimesheetLayout::SIGNATURE_COLUMNS['name'];
        $cells = $xpath->query('//x:sheetData/x:row/x:c[starts-with(@r, "'.$column.'")]');

        foreach ($cells === false ? [] : $cells as $cell) {
            if (! $cell instanceof DOMElement || preg_match('/^'.$column.'(\d+)$/', $cell->getAttribute('r'), $matches) !== 1) {
                continue;
            }

            $row = (int) $matches[1];

            if ($row <= TimesheetLayout::LAST_DATA_ROW + 1) {
                continue;
            }

            if (stripos(TemplateColumns::textOf($cell, $strings), TimesheetLayout::SIGNATURE_DATE_LABEL) === 0) {
                return new self($row - 1, $row);
            }
        }

        return new self(TimesheetLayout::SIGNATURE_NAME_ROW, TimesheetLayout::SIGNATURE_DATE_ROW);
    }

    public function nameCell(string $field): string
    {
        return TimesheetLayout::SIGNATURE_COLUMNS[$field].$this->nameRow;
    }

    /**
     * @return list<string>
     */
    public function dateCells(): array
    {
        return array_map(
            fn (string $column): string => $column.$this->dateRow,
            array_values(TimesheetLayout::SIGNATURE_COLUMNS),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads (FR-5.4).
 *
 * Column names are machine-stable English in every locale: an export is data
 * interchange, and a file whose headers rename themselves with the reader's
 * language cannot be appended to last month's.
 */
final class CsvDownload
{
    /**
     * Excel on Windows reads a UTF-8 file as the system code page unless it
     * starts with a byte-order mark — which turns every French accent in the
     * corpus into mojibake. Other readers skip it.
     */
    private const BOM = "\u{FEFF}";

    /**
     * @param  list<string>  $header
     * @param  iterable<int, array<int, string|int|float|null>>  $rows
     */
    public static function make(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($header, $rows): void {
                $handle = fopen('php://output', 'wb');

                if ($handle === false) {
                    throw new RuntimeException('Could not open the output stream for the CSV export.');
                }

                fwrite($handle, self::BOM);
                self::write($handle, $header);

                foreach ($rows as $row) {
                    self::write($handle, $row);
                }

                fclose($handle);
            },
            $filename,
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /**
     * @param  resource  $handle
     * @param  array<int, string|int|float|null>  $row
     */
    private static function write($handle, array $row): void
    {
        $cells = [];

        foreach ($row as $cell) {
            $cells[] = is_string($cell) ? self::defuse($cell) : $cell;
        }

        // escape: '' turns off PHP's non-standard backslash escaping, which
        // RFC 4180 has no concept of and which corrupts a Windows path in a
        // ticket subject. CRLF for the same reason: it is what the format says.
        fputcsv($handle, $cells, escape: '', eol: "\r\n");
    }

    /**
     * Neutralise a cell a spreadsheet would run as a formula.
     *
     * Ticket text arrives from a public form (FR-1.2), so a subject reading
     * `=HYPERLINK("http://…","Invoice")` is a payload aimed at whoever opens the
     * export, not at this app. The leading apostrophe is visible in the cell —
     * which is the trade: a slightly odd-looking title beats a title that runs.
     */
    private static function defuse(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}

<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

/**
 * Writes the findings as CSV, or as JSON when the path ends in `.json`.
 */
final class ReportFile
{
    /**
     * Why the file cannot be written, or null when it can.
     */
    public static function problem(string $path, bool $force): ?string
    {
        if (file_exists($path) && ! $force) {
            return 'exists';
        }

        if (! is_dir(dirname($path)) || ! is_writable(dirname($path))) {
            return 'directory';
        }

        return null;
    }

    public static function write(string $path, AdoptionReport $report): bool
    {
        $rows = $report->rows();

        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'json') {
            $contents = json_encode([
                'summary' => ['videos' => $report->bucketCounts(), 'errors' => $report->errorCount()],
                'findings' => $rows,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return is_string($contents) && file_put_contents($path, $contents.PHP_EOL) !== false;
        }

        $handle = fopen($path, 'wb');

        if ($handle === false) {
            return false;
        }

        $header = ['section', 'severity', 'video_id', 'status', 'content_type', 'content_id', 'locale', 'title', 'audience', 'url', 'detail'];
        fputcsv($handle, $header, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(self::safeCell(...), array_values($row)), ',', '"', '');
        }

        return fclose($handle);
    }

    /**
     * Stops a spreadsheet reading a cell as a formula: the OWASP set (= + - @ TAB CR), the fullwidth forms
     * of the four characters, and the same after the leading whitespace is trimmed. Text that is not valid
     * UTF-8 cannot be checked reliably (the `/u` patterns fail on it), so it is always prefixed.
     */
    private static function safeCell(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            return "'".$value;
        }

        $trimmed = ltrim($value, " \t\r\n\0\x0B");

        return preg_match('/^[=+\-@\t\r＝＋－＠]/u', $value) === 1 || preg_match('/^[=+\-@＝＋－＠]/u', $trimmed) === 1
            ? "'".$value
            : $value;
    }
}

<?php

declare(strict_types=1);

namespace App\Reports;

/**
 * The same numbers, as a file a clinic can keep or send.
 *
 * CSV carries every value exactly as the API reports it, UTF-8 with a byte-order mark so
 * a spreadsheet opens Arabic correctly. The PDF writer is deliberately tiny and has no
 * dependency: it draws the report as lines of Helvetica text with a page per screenful.
 * Helvetica is a Latin font, so a PDF cannot show Arabic script; the CSV is the format to
 * use when the values themselves must be read.
 */
final class ReportExporter
{
    private const LINES_PER_PAGE = 46;

    /**
     * @param  array<string, mixed>  $report
     */
    public function csv(string $reportName, array $report): string
    {
        $lines = [];
        $lines[] = ['report', $reportName];

        foreach (['from', 'to'] as $key) {
            $value = $report['range'][$key] ?? null;
            $lines[] = [$key, $value === null ? '' : (string) $value];
        }

        foreach (['branch_id', 'doctor_profile_id'] as $key) {
            $value = $report['filters'][$key] ?? null;
            $lines[] = [$key, $value === null ? '' : (string) $value];
        }

        $lines[] = [];

        foreach ($this->sections($report) as $section => $rows) {
            $lines[] = [$section];
            $headers = array_keys($rows[0] ?? []);
            $lines[] = $headers;

            foreach ($rows as $row) {
                $lines[] = array_map(
                    static fn (mixed $value): string => is_array($value) ? (string) json_encode($value) : (string) ($value ?? ''),
                    array_values($row),
                );
            }

            $lines[] = [];
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");

        foreach ($lines as $line) {
            fputcsv($handle, $line, ',', '"', '\\');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function pdf(string $reportName, array $report): string
    {
        $lines = [$reportName, ''];

        foreach (['from', 'to'] as $key) {
            $value = $report['range'][$key] ?? null;
            $lines[] = ucfirst($key).': '.($value === null ? '' : (string) $value);
        }

        $lines[] = '';

        foreach ($this->sections($report) as $section => $rows) {
            $lines[] = strtoupper($section);
            $headers = array_keys($rows[0] ?? []);

            if ($headers !== []) {
                $lines[] = implode(' | ', $headers);
            }

            foreach ($rows as $row) {
                $cells = [];

                foreach (array_values($row) as $value) {
                    $cells[] = is_array($value) ? (string) json_encode($value) : (string) ($value ?? '');
                }

                $lines[] = implode(' | ', $cells);
            }

            $lines[] = '';
        }

        return $this->writePdf($lines);
    }

    /**
     * The report's row sets, whatever shape the report has.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function sections(array $report): array
    {
        $sections = [];

        foreach ($report as $key => $value) {
            if (! is_array($value) || $value === []) {
                continue;
            }

            $first = reset($value);

            // A list of rows: one row per line, the row's own keys as the header.
            if (is_array($first)) {
                /** @var array<int, array<string, mixed>> $rows */
                $rows = array_values(array_filter($value, 'is_array'));

                if ($rows !== []) {
                    $sections[$key] = $rows;
                }

                continue;
            }

            // A map of scalar values, such as a count per day: key and value.
            /** @var array<string, mixed> $map */
            $map = $value;
            $rows = [];

            foreach ($map as $mapKey => $mapValue) {
                if (is_array($mapValue)) {
                    continue;
                }

                $rows[] = ['key' => (string) $mapKey, 'value' => $mapValue];
            }

            if ($rows !== []) {
                $sections[$key] = $rows;
            }
        }

        return $sections;
    }

    /**
     * A minimal PDF 1.4 file: one page per screenful of lines, Helvetica, no images.
     *
     * @param  array<int, string>  $lines
     */
    private function writePdf(array $lines): string
    {
        $pages = array_chunk($lines, self::LINES_PER_PAGE);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $kids = [];
        $next = 4;

        foreach ($pages as $page) {
            $content = 'BT'.PHP_EOL.'/F1 10 Tf'.PHP_EOL.'12 TL'.PHP_EOL.'40 800 Td'.PHP_EOL;

            foreach ($page as $line) {
                $content .= '('.$this->escape($line).') Tj'.PHP_EOL.'T*'.PHP_EOL;
            }

            $content .= 'ET';
            $contentId = $next;
            $pageId = $next + 1;
            $next += 2;

            $objects[$contentId] = '<< /Length '.strlen($content).' >>'.PHP_EOL.'stream'.PHP_EOL.$content.PHP_EOL.'endstream';
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
                .'/Resources << /Font << /F1 3 0 R >> >> /Contents '.$contentId.' 0 R >>';
            $kids[] = $pageId.' 0 R';
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';

        ksort($objects);

        $pdf = '%PDF-1.4'.PHP_EOL;
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id.' 0 obj'.PHP_EOL.$body.PHP_EOL.'endobj'.PHP_EOL;
        }

        $xrefAt = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= 'xref'.PHP_EOL.'0 '.$count.PHP_EOL.'0000000000 65535 f '.PHP_EOL;

        for ($id = 1; $id < $count; $id++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$id] ?? 0).PHP_EOL;
        }

        $pdf .= 'trailer'.PHP_EOL.'<< /Size '.$count.' /Root 1 0 R >>'.PHP_EOL.'startxref'.PHP_EOL.$xrefAt.PHP_EOL.'%%EOF';

        return $pdf;
    }

    /**
     * Helvetica is a Latin font: anything outside printable ASCII is replaced rather
     * than written as broken bytes.
     */
    private function escape(string $line): string
    {
        $line = preg_replace('/[^\x20-\x7E]/', '?', $line) ?? '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
    }
}

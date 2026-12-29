<?php

namespace App\Support\Reports;

use App\Support\PdfDocument;
use App\Support\RowsSheet;
use Illuminate\Container\Attributes\Config;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A report as a file to download.
 */
final readonly class ReportFile
{
    public function __construct(#[Config('app.business_timezone')] private string $timezone) {}

    /**
     * @param  string  $name  Without the extension.
     * @param  'pdf'|'xlsx'  $format
     */
    public function download(ReportResult $result, string $name, string $format): StreamedResponse
    {
        $content = $format === 'pdf' ? $this->pdf($result) : $this->xlsx($result);

        return response()->streamDownload(
            function () use ($content): void {
                echo $content;
            },
            "{$name}.{$format}",
            ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    private function xlsx(ReportResult $result): string
    {
        return Excel::raw(new RowsSheet([[$result->title], ...$this->heading($result), [null], $this->labels($result), ...$this->rows($result)]), ExcelFormat::XLSX);
    }

    private function pdf(ReportResult $result): string
    {
        return PdfDocument::render(
            '<h2>'.e($result->title).'</h2>'
            .PdfDocument::table($this->heading($result))
            .PdfDocument::table($this->rows($result), $this->labels($result)),
        );
    }

    /**
     * @return list<list<string>>
     */
    private function heading(ReportResult $result): array
    {
        return [
            ['الفترة', $result->period],
            ...($result->isFinal === null ? [] : [['الحالة', $result->isFinal ? 'نهائي' : 'مبدئي']]),
            ['وقت التقرير', $result->generatedAt->setTimezone($this->timezone)->format('Y-m-d H:i')],
        ];
    }

    /**
     * @return list<string>
     */
    private function labels(ReportResult $result): array
    {
        return array_map(fn (ReportColumn $column): string => $column->label, $result->columns);
    }

    /**
     * The rows, then the totals.
     *
     * @return list<list<mixed>>
     */
    private function rows(ReportResult $result): array
    {
        $keys = array_map(fn (ReportColumn $column): string => $column->key, $result->columns);

        return array_map(
            fn (array $row): array => array_map(fn (string $key): mixed => $row[$key] ?? null, $keys),
            [...$result->rows, [$keys[0] => 'المجموع', ...$result->totals]],
        );
    }
}

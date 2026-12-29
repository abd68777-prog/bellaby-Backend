<?php

namespace App\Support\Recalls;

use App\Models\Batch;
use App\Support\BusinessCalendar;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\File;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The recall trace as a file.
 */
final readonly class RecallReport
{
    public function __construct(
        private RecallTrace $trace,
        private BusinessCalendar $calendar,
        #[Config('app.business_timezone')] private string $timezone,
    ) {}

    /**
     * `recall-<batch_no>-<YYYYMMDD>.<ext>`, with the date in Damascus.
     */
    public function filename(Batch $batch, string $extension): string
    {
        // A file name may hold neither slash.
        $batchNo = str_replace(['/', '\\'], '-', $batch->batch_no);

        return "recall-{$batchNo}-".str_replace('-', '', $this->calendar->today()).".{$extension}";
    }

    public function xlsx(Batch $batch): string
    {
        return Excel::raw(new RecallSheet([...$this->heading($batch), [], ...$this->holders($batch), [], ...$this->customers($batch), [], ...$this->visits($batch), [], ...$this->returns($batch)]), ExcelFormat::XLSX);
    }

    public function pdf(Batch $batch): string
    {
        // The default is inside `vendor`, which the server may not write to.
        File::ensureDirectoryExists($directory = storage_path('framework/mpdf'));

        $pdf = new Mpdf(['mode' => 'utf-8', 'tempDir' => $directory, 'autoScriptToLang' => true, 'autoLangToFont' => true]);
        $pdf->SetDirectionality('rtl');
        $pdf->WriteHTML($this->html($batch));

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    private function html(Batch $batch): string
    {
        $row = fn (string $cell, array $values): string => '<tr>'.implode('', array_map(
            fn (string|int $value): string => "<{$cell}>".e((string) $value)."</{$cell}>",
            $values,
        )).'</tr>';

        $table = function (array $rows) use ($row): string {
            $columns = array_shift($rows);

            return '<table><thead>'.$row('th', $columns).'</thead><tbody>'.implode('', array_map(fn (array $values): string => $row('td', $values), $rows)).'</tbody></table>';
        };

        return '<style>table { width: 100%; border-collapse: collapse; margin-bottom: 16px } td, th { border: 1px solid #999; padding: 4px; text-align: right }</style>'
            .'<h2>تقرير تتبع السحب</h2>'
            .'<table>'.implode('', array_map(fn (array $values): string => $row('td', $values), $this->heading($batch))).'</table>'
            .$table($this->holders($batch))
            .'<h3>التسليم للعملاء</h3>'
            .$table($this->customers($batch))
            .'<h3>التوزيع في الزيارات</h3>'
            .$table($this->visits($batch))
            .'<h3>المرتجع من العملاء</h3>'
            .$table($this->returns($batch));
    }

    /**
     * @return list<list<string>>
     */
    private function heading(Batch $batch): array
    {
        return [
            ['الصنف', $batch->item->name],
            ['رقم الدفعة', $batch->batch_no],
            ['تاريخ الانتهاء', $batch->expiry_date],
            ['الحالة', $batch->status->label()],
            ['وقت الإيقاف', $batch->suspended_at?->setTimezone($this->timezone)->format('Y-m-d H:i') ?? '—'],
            ['وقت التقرير', now($this->timezone)->format('Y-m-d H:i')],
        ];
    }

    /**
     * @return list<list<string|int>> The column names, then a row per place.
     */
    private function holders(Batch $batch): array
    {
        return [
            ['الموقع', 'النوع', 'الموجود', 'في الطريق'],
            ...array_map(fn (array $holder): array => [
                $holder['location']->displayName(),
                $holder['location']->type->label(),
                $holder['on_hand'],
                $holder['in_transit'],
            ], $this->trace->holders($batch)),
        ];
    }

    /**
     * @return list<list<string|int>> The column names, then a row per delivery.
     */
    private function customers(Batch $batch): array
    {
        return [
            ['العميل', 'الهاتف', 'الوكيل', 'الكمية', 'وقت التسليم'],
            ...array_map(fn (array $line): array => [
                $line['customer_name'],
                $line['phone'],
                $line['agent']->name,
                $line['quantity'],
                $line['delivered_at']->setTimezone($this->timezone)->format('Y-m-d H:i'),
            ], $this->trace->customerDeliveries($batch)),
        ];
    }

    /**
     * @return list<list<string|int>> The column names, then a row per visit.
     */
    private function visits(Batch $batch): array
    {
        return [
            ['المندوب', 'جهة الزيارة', 'الكمية', 'وقت التوزيع', 'بعد الإيقاف'],
            ...array_map(fn (array $line): array => [
                $line['rep']->name,
                $line['visit_point_name'],
                $line['quantity'],
                $line['at']->setTimezone($this->timezone)->format('Y-m-d H:i'),
                $line['after_suspension'] ? 'نعم' : 'لا',
            ], $this->trace->visitDistributions($batch)),
        ];
    }

    /**
     * @return list<list<string|int>> The column names, then a row per return.
     */
    private function returns(Batch $batch): array
    {
        return [
            ['العميل', 'الوكيل', 'الكمية', 'القرار', 'وقت الإرجاع'],
            ...array_map(fn (array $line): array => [
                $line['customer_name'],
                $line['agent']->name,
                $line['quantity'],
                $line['status']->label(),
                $line['at']->setTimezone($this->timezone)->format('Y-m-d H:i'),
            ], $this->trace->customerReturns($batch)),
        ];
    }
}

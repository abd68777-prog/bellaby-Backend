<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * An Arabic page as a PDF file.
 */
final readonly class PdfDocument
{
    private const string STYLE = '<style>table { width: 100%; border-collapse: collapse; margin-bottom: 16px } td, th { border: 1px solid #999; padding: 4px; text-align: right }</style>';

    /**
     * @param  string  $html  With its values already escaped.
     */
    public static function render(string $html): string
    {
        // The default is inside `vendor`, which the server may not write to.
        File::ensureDirectoryExists($directory = storage_path('framework/mpdf'));

        $pdf = new Mpdf(['mode' => 'utf-8', 'tempDir' => $directory, 'autoScriptToLang' => true, 'autoLangToFont' => true]);
        $pdf->SetDirectionality('rtl');
        $pdf->WriteHTML(self::STYLE.$html);

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  ?list<string>  $columns  Null for a table without a head.
     */
    public static function table(array $rows, ?array $columns = null): string
    {
        return '<table>'
            .($columns === null ? '' : '<thead>'.self::row('th', $columns).'</thead>')
            .'<tbody>'.implode('', array_map(fn (array $values): string => self::row('td', $values), $rows)).'</tbody></table>';
    }

    /**
     * @param  list<mixed>  $values
     */
    private static function row(string $cell, array $values): string
    {
        return '<tr>'.implode('', array_map(fn (mixed $value): string => "<{$cell}>".e((string) $value)."</{$cell}>", $values)).'</tr>';
    }
}

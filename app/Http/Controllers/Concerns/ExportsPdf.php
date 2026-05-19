<?php

namespace App\Http\Controllers\Concerns;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

trait ExportsPdf
{
    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    protected function streamPdfDownload(
        string $title,
        string $filePrefix,
        array $headers,
        iterable $rows,
        string $orientation = 'landscape'
    ): Response {
        $filename = sprintf('%s_%s.pdf', $filePrefix, now()->format('Ymd_His'));

        $rowsArray = [];
        foreach ($rows as $row) {
            $rowsArray[] = $row;
        }

        $pdf = Pdf::loadView('exports.pdf-table', [
            'title' => $title,
            'headers' => $headers,
            'rows' => $rowsArray,
            'exportDate' => now()->translatedFormat('d F Y, H:i'),
        ]);

        $pdf->setPaper('a4', $orientation);

        return $pdf->download($filename);
    }
}

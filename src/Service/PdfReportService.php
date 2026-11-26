<?php

namespace App\Service;

use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

class PdfReportService
{
    public function __construct(private readonly Environment $twig)
    {
    }

    /** @param array<string, mixed> $context */
    public function renderMonthlyReport(array $context): string
    {
        $html = $this->twig->render('finance/report_pdf.html.twig', $context);
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}

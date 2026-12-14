<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use setasign\Fpdi\Fpdi;
use Throwable;

class WorkerDocumentPdfService
{
    /**
     * @param iterable<array{label: string, path: ?string}> $documents
     */
    public function build(iterable $documents, string $emptyMessage): string
    {
        $temporaryPaths = [];
        $readablePaths = [];
        $skipped = [];

        try {
            foreach ($documents as $document) {
                $label = $document['label'];
                $path = $document['path'];

                if (blank($path)) {
                    $skipped[] = $label;

                    continue;
                }

                try {
                    if (! Storage::disk('s3')->exists($path)) {
                        $skipped[] = $label;

                        continue;
                    }

                    $contents = Storage::disk('s3')->get($path);
                    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    $localPath = $this->temporaryFile($contents, $temporaryPaths);

                    if ($extension === 'pdf') {
                        $probe = new Fpdi;
                        $pageCount = $probe->setSourceFile($localPath);

                        for ($page = 1; $page <= $pageCount; $page++) {
                            $template = $probe->importPage($page);
                            $probe->getTemplateSize($template);
                        }

                        $readablePaths[] = $localPath;
                    } elseif (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                        $readablePaths[] = $this->imagePdf($localPath, $extension, $temporaryPaths);
                    } else {
                        throw new RuntimeException('El formato del archivo no está soportado.');
                    }
                } catch (Throwable $exception) {
                    Log::warning('No se pudo incluir un documento de trabajador en el PDF.', [
                        'document' => $label,
                        'path' => $path,
                        'exception' => $exception,
                    ]);
                    $skipped[] = $label;
                }
            }

            if ($readablePaths === [] && $skipped === []) {
                $readablePaths[] = $this->temporaryFile($this->messagePdf($emptyMessage), $temporaryPaths);
            }

            if ($skipped !== []) {
                $readablePaths[] = $this->temporaryFile($this->skippedPdf($skipped), $temporaryPaths);
            }

            $merged = new Fpdi;

            foreach ($readablePaths as $path) {
                $pageCount = $merged->setSourceFile($path);

                for ($page = 1; $page <= $pageCount; $page++) {
                    $template = $merged->importPage($page);
                    $size = $merged->getTemplateSize($template);
                    $merged->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $merged->useTemplate($template);
                }
            }

            return $merged->Output('S');
        } finally {
            foreach ($temporaryPaths as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    private function imagePdf(string $imagePath, string $extension, array &$temporaryPaths): string
    {
        $imageSize = getimagesize($imagePath);
        if ($imageSize === false || $imageSize[0] < 1 || $imageSize[1] < 1) {
            throw new RuntimeException('La imagen no se puede leer.');
        }

        $landscape = $imageSize[0] > $imageSize[1];
        $pageWidth = $landscape ? 297 : 210;
        $pageHeight = $landscape ? 210 : 297;
        $availableWidth = $pageWidth - 20;
        $availableHeight = $pageHeight - 20;
        $scale = min($availableWidth / $imageSize[0], $availableHeight / $imageSize[1]);
        $width = $imageSize[0] * $scale;
        $height = $imageSize[1] * $scale;
        $pdf = new \FPDF($landscape ? 'L' : 'P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->Image(
            $imagePath,
            ($pageWidth - $width) / 2,
            ($pageHeight - $height) / 2,
            $width,
            $height,
            strtoupper($extension),
        );

        return $this->temporaryFile($pdf->Output('S'), $temporaryPaths);
    }

    private function messagePdf(string $message): string
    {
        $pdf = new \FPDF('P', 'mm', 'A4');
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->MultiCell(0, 10, $this->latinText($message));

        return $pdf->Output('S');
    }

    private function skippedPdf(array $labels): string
    {
        $pdf = new \FPDF('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 10, $this->latinText('Documentos omitidos'), 0, 1);
        $pdf->Ln(3);
        $pdf->SetFont('Arial', '', 10);

        foreach ($labels as $label) {
            $pdf->MultiCell(0, 6, $this->latinText('- '.$label));
        }

        return $pdf->Output('S');
    }

    private function temporaryFile(string $contents, array &$temporaryPaths): string
    {
        $path = tempnam(sys_get_temp_dir(), 'worker_pdf_');
        if ($path === false || file_put_contents($path, $contents) !== strlen($contents)) {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }

            throw new RuntimeException('No se pudo preparar un archivo temporal para el PDF.');
        }

        $temporaryPaths[] = $path;

        return $path;
    }

    private function latinText(string $text): string
    {
        $converted = iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);
        if ($converted === false) {
            throw new RuntimeException('No se pudo convertir el texto del PDF.');
        }

        return $converted;
    }
}

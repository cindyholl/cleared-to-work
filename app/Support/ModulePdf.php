<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

class ModulePdf
{
    public static function directory(): string
    {
        return resource_path('pdf/module-congrats');
    }

    /**
     * @param  array<string, string>  $values
     */
    public static function contactSheet(int $pack, array $values): string
    {
        $template = self::directory().'/module-'.$pack.'-contact-sheet-template.html';
        $html = self::fill(self::read($template), $values);

        return self::render($html, expectOnePage: true);
    }

    public static function signedPolicy(
        string $companyName,
        string $title,
        string $bodyHtml,
        string $signedName,
        string $signedDate,
        string $signaturePng,
    ): string {
        $html = view('pdf.signed-policy', [
            'companyName' => $companyName,
            'title' => $title,
            'bodyHtml' => $bodyHtml,
            'signedName' => $signedName,
            'signedDate' => $signedDate,
            'signatureSrc' => 'data:image/png;base64,'.base64_encode($signaturePng),
        ])->render();

        return self::render($html, expectOnePage: false);
    }

    /**
     * @param  array<string, string>  $values
     */
    public static function fill(string $html, array $values): string
    {
        foreach ($values as $key => $value) {
            $html = str_replace('[['.$key.']]', e($value), $html);
        }

        if (preg_match('/\[\[[a-z_]+\]\]/', $html) === 1) {
            throw new RuntimeException('A contact sheet still has an empty field.');
        }

        return $html;
    }

    public static function pageCount(string $pdf): int
    {
        if (preg_match_all('/\/Type\s*\/Page[^s]/', $pdf, $matches) === false) {
            return 0;
        }

        return count($matches[0]);
    }

    private static function render(string $html, bool $expectOnePage): string
    {
        $options = new Options;
        $options->setChroot(self::directory());
        $options->setIsRemoteEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setDefaultFont('Inter Tight');

        $dompdf = new Dompdf($options);
        $dompdf->setBasePath(self::directory());
        $dompdf->loadHtml($html);
        $dompdf->setPaper('letter');
        $dompdf->render();

        if ($expectOnePage && $dompdf->getCanvas()->get_page_count() !== 1) {
            throw new RuntimeException('The contact sheet must stay on one page.');
        }

        $output = $dompdf->output();

        if (! is_string($output) || $output === '') {
            throw new RuntimeException('The PDF could not be made.');
        }

        return $output;
    }

    private static function read(string $path): string
    {
        $html = file_get_contents($path);

        if (! is_string($html) || $html === '') {
            throw new RuntimeException('The contact sheet template is missing.');
        }

        return $html;
    }
}

<?php

namespace App\Support;

use App\Models\PathCertificate;

class PathCertificateHtml
{
    public static function document(PathCertificate $certificate, string $companyName, string $pathTitle): string
    {
        $signedAt = $certificate->signed_at
            ->timezone((string) config('app.timezone'))
            ->format('j M Y H:i');

        $lessons = '';
        foreach ($certificate->lessons as $lesson) {
            $title = e((string) ($lesson['title'] ?? 'Lesson'));
            $recorded = e((string) ($lesson['recorded_by'] ?? ''));
            $completed = e((string) ($lesson['completed_at'] ?? ''));
            $detail = trim($recorded.($recorded !== '' && $completed !== '' ? '. ' : '').$completed);
            $lessons .= '<li><strong>'.$title.'</strong>'.($detail !== '' ? '<br>'.$detail : '').'</li>';
        }

        $terms = $certificate->terms_html;
        $name = e($certificate->signed_name);
        $company = e($companyName);
        $path = e($pathTitle);

        return <<<HTML
<!DOCTYPE html>
<html lang="en-CA">
<head>
    <meta charset="utf-8">
    <title>Certificate of completion</title>
    <style>
        body { font-family: Georgia, serif; margin: 2.5rem; color: #1a1a1a; line-height: 1.5; }
        h1 { font-size: 1.6rem; margin-bottom: 0.25rem; }
        h2 { font-size: 1.15rem; margin-top: 1.75rem; }
        .meta { color: #444; }
        ul { padding-left: 1.25rem; }
        .terms { margin-top: 0.75rem; }
        .sign { margin-top: 2rem; }
    </style>
</head>
<body>
    <h1>Certificate of completion</h1>
    <p class="meta">{$company}</p>
    <p><strong>Learning path:</strong> {$path}</p>
    <h2>Lessons</h2>
    <ul>{$lessons}</ul>
    <h2>Terms and conditions</h2>
    <div class="terms">{$terms}</div>
    <div class="sign">
        <p><strong>Signed by:</strong> {$name}</p>
        <p><strong>Date and time:</strong> {$signedAt}</p>
    </div>
</body>
</html>
HTML;
    }
}

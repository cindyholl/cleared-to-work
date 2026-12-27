<?php

namespace Tests\Unit;

use App\Support\HtmlSanitizer;
use Tests\TestCase;

class TextLessonHtmlTest extends TestCase
{
    public function test_text_lesson_html_keeps_layout_and_drops_scripts(): void
    {
        $clean = HtmlSanitizer::clean(
            '<section class="call-card" style="padding: 12px"><h3>Supervisor</h3><p>Name: [[contact_name]]</p><script>alert(1)</script></section>',
            true,
        );

        $this->assertNotNull($clean);
        $this->assertStringContainsString('<section class="call-card"', $clean);
        $this->assertStringContainsString('style="padding: 12px"', $clean);
        $this->assertStringContainsString('[[contact_name]]', $clean);
        $this->assertStringNotContainsString('<script>', $clean);
        $this->assertStringNotContainsString('alert(1)', $clean);
    }

    public function test_plain_lesson_html_still_drops_layout_tags(): void
    {
        $clean = HtmlSanitizer::clean('<div>Keep the words</div><p>Safe line</p>');

        $this->assertSame('Keep the words<p>Safe line</p>', $clean);
    }

    public function test_full_lesson_document_keeps_design_and_call_links(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en-CA">
<head>
<title>Who Do You Call? Numbers to Save | Cleared To Work</title>
<style>
.ctw{background:#fff}
.ctw .tel{background:#1e1b4b;color:#fff}
@media(min-width:44rem){.ctw .calls li{display:grid}}
</style>
</head>
<body>
<div class="ctw">
<h1>Who do you call? Numbers to save</h1>
<main><a class="tel" href="tel:911">Call 911</a></main>
<script>alert(1)</script>
</div>
</body>
</html>
HTML;

        $clean = HtmlSanitizer::clean($html, true);

        $this->assertNotNull($clean);
        $this->assertStringContainsString('<style>', $clean);
        $this->assertStringContainsString('.ctw{background:#fff}', $clean);
        $this->assertStringContainsString('@media(min-width:44rem)', $clean);
        $this->assertStringContainsString('<main>', $clean);
        $this->assertStringContainsString('href="tel:911"', $clean);
        $this->assertStringNotContainsString('<script>', $clean);
        $this->assertStringContainsString('<title>Who Do You Call? Numbers to Save</title>', $clean);
        $this->assertStringNotContainsString('Cleared To Work', $clean);
        $this->assertStringContainsString('<style>', (string) HtmlSanitizer::clean($clean, true));
        $this->assertSame('Who Do You Call? Numbers to Save', HtmlSanitizer::documentTitle($clean));
        $this->assertSame('Who Do You Call? Numbers to Save', HtmlSanitizer::documentTitle($html));
        $this->assertStringStartsWith('<!DOCTYPE html>', (string) HtmlSanitizer::previewDocument($clean));
    }
}

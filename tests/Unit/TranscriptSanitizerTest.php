<?php

namespace Tests\Unit;

use App\Support\TranscriptSanitizer;
use Tests\TestCase;

class TranscriptSanitizerTest extends TestCase
{
    public function test_plain_text_is_kept_as_plain_text(): void
    {
        $this->assertSame(
            'Employers and workers share responsibility.',
            TranscriptSanitizer::saved('Employers and workers share responsibility.'),
        );
        $this->assertNull(TranscriptSanitizer::html('Employers and workers share responsibility.'));
    }

    public function test_script_markup_keeps_scenes_and_sound_lines_and_drops_page_code(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en-CA">
<head>
<style>.scene{background:red}</style>
<script>alert('no')</script>
</head>
<body>
<main>
<h1>Welcome: text version</h1>
<p class="about">This is everything in the welcome audio.</p>
<h2>Before you start</h2>
<p class="sound">[Opening chime]</p>
<p><strong>Narrator:</strong> Quick thing first.</p>
<div class="scene" onclick="alert('no')">
<p class="sound">[A projector hums.]</p>
<p><strong>Trainer:</strong> Slide two.</p>
</div>
<p><strong>Narrator:</strong> <span class="sound">[Chuckles]</span> Yeah.</p>
</main>
</body>
</html>
HTML;

        $clean = TranscriptSanitizer::saved($html);

        $this->assertNotNull($clean);
        $this->assertStringContainsString('<h2>Welcome: text version</h2>', $clean);
        $this->assertStringContainsString('<div class="scene">', $clean);
        $this->assertStringContainsString('<p class="sound">[Opening chime]</p>', $clean);
        $this->assertStringContainsString('<span class="sound">[Chuckles]</span>', $clean);
        $this->assertStringContainsString('<p class="about">', $clean);
        $this->assertStringContainsString('<strong>Narrator:</strong>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('<style', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('<h1', $clean);
        $this->assertSame($clean, TranscriptSanitizer::html($clean));
    }

    public function test_empty_markup_is_treated_as_missing_text(): void
    {
        $this->assertNull(TranscriptSanitizer::saved('<p></p>'));
        $this->assertFalse(TranscriptSanitizer::hasText('<p><br></p>'));
        $this->assertTrue(TranscriptSanitizer::hasText('<p>Ready</p>'));
    }
}

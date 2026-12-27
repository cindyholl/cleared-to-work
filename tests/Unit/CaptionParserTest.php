<?php

namespace Tests\Unit;

use App\Support\CaptionParser;
use Tests\TestCase;

class CaptionParserTest extends TestCase
{
    public function test_webvtt_and_srt_files_become_timed_captions(): void
    {
        $vtt = CaptionParser::parse((string) file_get_contents(base_path('tests/Fixtures/welcome-captions.vtt')));

        $this->assertSame([
            [
                'start_ms' => 0,
                'end_ms' => 2000,
                'speaker' => null,
                'content' => '[Opening chime]',
            ],
            [
                'start_ms' => 2000,
                'end_ms' => 5500,
                'speaker' => 'NARRATOR',
                'content' => 'Quick thing first.',
            ],
        ], $vtt);

        $srt = CaptionParser::parse("1\n00:00:01,000 --> 00:00:03,250\nTrainer: Slide two.\n");

        $this->assertSame([
            [
                'start_ms' => 1000,
                'end_ms' => 3250,
                'speaker' => 'TRAINER',
                'content' => 'Slide two.',
            ],
        ], $srt);
    }

    public function test_a_sound_cue_keeps_its_brackets_and_has_no_speaker(): void
    {
        $captions = CaptionParser::parse("WEBVTT\n\n00:00:00.000 --> 00:00:02.000\n[Ray snoring]\n\n00:00:02.000 --> 00:00:04.000\nRAY: Don't lick the saw?\n");

        $this->assertSame([
            [
                'start_ms' => 0,
                'end_ms' => 2000,
                'speaker' => null,
                'content' => '[Ray snoring]',
            ],
            [
                'start_ms' => 2000,
                'end_ms' => 4000,
                'speaker' => 'RAY',
                'content' => "Don't lick the saw?",
            ],
        ], $captions);
    }
}

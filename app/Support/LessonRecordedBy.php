<?php

namespace App\Support;

use App\Models\LessonProgress;

class LessonRecordedBy
{
    public static function label(?string $recordedBy): ?string
    {
        return match ($recordedBy) {
            LessonProgress::RECORDED_BY_EMPLOYEE => 'Confirmed by the employee',
            LessonProgress::RECORDED_BY_SCORM => 'Reported by the course',
            LessonProgress::RECORDED_BY_AUDIO => 'Reported by the course',
            LessonProgress::RECORDED_BY_QUIZ => 'Reported by the course',
            LessonProgress::RECORDED_BY_POLICY => 'Signed by the employee',
            LessonProgress::RECORDED_BY_PLATFORM => 'Marked done by the platform owner',
            default => null,
        };
    }

    public static function lessonTypeLabel(string $type): string
    {
        return match ($type) {
            'text' => 'Text',
            'video' => 'Video',
            'scorm' => 'SCORM',
            'audio' => 'Audio',
            'quiz' => 'Quiz',
            'policy' => 'Policy',
            default => 'Link',
        };
    }
}

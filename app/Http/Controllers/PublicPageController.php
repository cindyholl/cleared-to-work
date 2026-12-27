<?php

namespace App\Http\Controllers;

use App\Support\PublicPageSeo;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicPageController extends Controller
{
    public function ontarioEmployers(): Response
    {
        abort(404);
    }

    public function privacy(): Response
    {
        return response()->view('privacy');
    }

    public function terms(): Response
    {
        return response()->view('terms');
    }

    public function trainingOutline(string $course): InertiaResponse
    {
        abort_unless((bool) config('site.show_included_training'), 404);

        $courses = array_values(config('training.courses'));
        $index = null;

        foreach ($courses as $courseIndex => $item) {
            if (is_array($item) && ($item['slug'] ?? null) === $course) {
                $index = $courseIndex;
                break;
            }
        }

        abort_unless(is_int($index), 404);

        $match = $courses[$index] ?? null;
        $next = $courses[$index + 1] ?? null;

        abort_unless(is_array($match), 404);

        $public = $this->publicCourse($match);

        return Inertia::render('training/outline', [
            'course' => $public,
            'pageDescription' => PublicPageSeo::courseDescription($public),
            'nextCourse' => is_array($next)
                ? [
                    'slug' => $next['slug'],
                    'title' => $next['title'],
                ]
                : null,
        ])->withViewData(PublicPageSeo::course($public));
    }

    public function trainingSample(string $course, string $sample): BinaryFileResponse
    {
        abort_unless((bool) config('site.show_included_training'), 404);

        $match = null;

        foreach (config('training.courses') as $item) {
            if (is_array($item) && ($item['slug'] ?? null) === $course) {
                $match = $item;
                break;
            }
        }

        abort_unless(is_array($match), 404);

        $found = null;

        foreach ($match['samples'] ?? [] as $item) {
            if (is_array($item) && ($item['id'] ?? null) === $sample) {
                $found = $item;
                break;
            }
        }

        abort_unless(is_array($found) && is_string($found['file'] ?? null), 404);

        $path = public_path($found['file']);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'audio/mpeg',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array<string, mixed>  $course
     * @return array<string, mixed>
     */
    private function publicCourse(array $course): array
    {
        $sampleUrls = [];

        $configuredSamples = $course['samples'] ?? [];

        if (! is_array($configuredSamples)) {
            $configuredSamples = [];
        }

        foreach ($configuredSamples as $sample) {
            if (! is_array($sample) || ! is_string($sample['id'] ?? null) || ! is_string($course['slug'] ?? null)) {
                continue;
            }

            $url = route('training.sample', [$course['slug'], $sample['id']]);
            $file = $sample['file'] ?? null;

            if (is_string($file)) {
                $path = public_path($file);

                if (is_file($path)) {
                    $url .= '?v='.filemtime($path);
                }
            }

            $sampleUrls[$sample['id']] = $url;
        }

        $outline = [];
        $configuredOutline = $course['outline'] ?? [];

        if (! is_array($configuredOutline)) {
            $configuredOutline = [];
        }

        foreach ($configuredOutline as $part) {
            if (! is_array($part)) {
                continue;
            }

            $lessons = [];
            $partLessons = $part['lessons'] ?? [];

            if (! is_array($partLessons)) {
                $partLessons = [];
            }

            foreach ($partLessons as $lesson) {
                if (! is_array($lesson)) {
                    continue;
                }

                $sampleId = $lesson['sample'] ?? null;
                $lessons[] = [
                    'title' => $lesson['title'] ?? '',
                    'kind' => $lesson['kind'] ?? '',
                    'length' => is_string($lesson['length'] ?? null) ? $lesson['length'] : null,
                    'sample_url' => is_string($sampleId) ? ($sampleUrls[$sampleId] ?? null) : null,
                ];
            }

            $outline[] = [
                'title' => $part['title'] ?? '',
                'story' => is_string($part['story'] ?? null) ? $part['story'] : null,
                'point' => is_string($part['point'] ?? null) ? $part['point'] : null,
                'lessons' => $lessons,
            ];
        }

        if ($outline !== []) {
            $course['outline'] = $outline;
        }

        $experience = [];
        $configuredExperience = $course['experience'] ?? [];

        if (! is_array($configuredExperience)) {
            $configuredExperience = [];
        }

        foreach ($configuredExperience as $line) {
            if (is_string($line) && $line !== '') {
                $experience[] = $line;
            }
        }

        $course['experience'] = $experience;
        $course['objectives'] = $this->publicLines($course['objectives'] ?? []);
        $course['objectivesIntro'] = is_string($course['objectivesIntro'] ?? null)
            ? $course['objectivesIntro']
            : null;
        $course['objectivesClose'] = is_string($course['objectivesClose'] ?? null)
            ? $course['objectivesClose']
            : null;
        $course['outlineLead'] = is_string($course['outlineLead'] ?? null)
            ? $course['outlineLead']
            : null;
        $course['headsUp'] = is_string($course['headsUp'] ?? null)
            ? $course['headsUp']
            : null;
        $course['closingLine'] = is_string($course['closingLine'] ?? null)
            ? $course['closingLine']
            : null;
        $course['comingSoon'] = (bool) ($course['comingSoon'] ?? false);
        $course['facts'] = $this->publicFacts($course['facts'] ?? []);
        unset($course['samples'], $course['file']);

        return $course;
    }

    /**
     * @return list<array{strong: string, span: string}>
     */
    private function publicFacts(mixed $facts): array
    {
        if (! is_array($facts)) {
            return [];
        }

        $public = [];

        foreach ($facts as $fact) {
            if (! is_array($fact) || ! is_string($fact['strong'] ?? null) || ! is_string($fact['span'] ?? null)) {
                continue;
            }

            if ($fact['strong'] === '' || $fact['span'] === '') {
                continue;
            }

            $public[] = [
                'strong' => $fact['strong'],
                'span' => $fact['span'],
            ];
        }

        return $public;
    }

    /**
     * @return list<string>
     */
    private function publicLines(mixed $lines): array
    {
        if (! is_array($lines)) {
            return [];
        }

        $public = [];

        foreach ($lines as $line) {
            if (is_string($line) && $line !== '') {
                $public[] = $line;
            }
        }

        return $public;
    }

    public function sitemap(): Response
    {
        $pages = [
            PublicPageSeo::canonical(route('home')),
            PublicPageSeo::canonical(route('signup.create')),
            PublicPageSeo::canonical(route('privacy')),
            PublicPageSeo::canonical(route('terms')),
        ];

        if (config('site.show_included_training')) {
            foreach (config('training.courses') as $course) {
                $pages[] = PublicPageSeo::canonical(route('training.outline', $course['slug']));
            }
        }

        return response()
            ->view('sitemap', ['pages' => $pages])
            ->header('Content-Type', 'application/xml');
    }
}

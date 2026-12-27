<?php

namespace App\Support;

class PublicPageSeo
{
    /**
     * @return array<string, mixed>
     */
    public static function home(): array
    {
        $description = 'Audio safety training and WHMIS basics for Ontario construction and trade teams. Workers can listen on a phone, then answer short questions. The company keeps the record.';

        return [
            'pageTitle' => 'Safety training and WHMIS for Ontario teams - ClearedToWork',
            'pageDescription' => $description,
            'pageCanonical' => self::canonical(route('home')),
            'pageJsonLd' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Organization',
                        'name' => 'ClearedToWork',
                        'url' => self::canonical(route('home')),
                        'logo' => self::canonical(url('/images/logo-mark.svg')),
                        'email' => 'hello@clearedtowork.ca',
                        'address' => [
                            '@type' => 'PostalAddress',
                            'addressLocality' => 'Elmira',
                            'addressRegion' => 'ON',
                            'addressCountry' => 'CA',
                        ],
                    ],
                    [
                        '@type' => 'WebSite',
                        'name' => 'ClearedToWork',
                        'url' => self::canonical(route('home')),
                        'description' => $description,
                    ],
                    [
                        '@type' => 'VideoObject',
                        'name' => 'Ray doesn’t think he needs safety training',
                        'description' => 'A one minute ClearedToWork video about safety training that sounds like real work.',
                        'thumbnailUrl' => self::canonical(url('/images/home-video-cover.jpg')),
                        'contentUrl' => self::canonical(url('/videos/home-video-60s.mp4')),
                        'uploadDate' => '2026-12-26',
                    ],
                    [
                        '@type' => 'FAQPage',
                        'mainEntity' => array_map(
                            fn (array $faq): array => [
                                '@type' => 'Question',
                                'name' => $faq['question'],
                                'acceptedAnswer' => [
                                    '@type' => 'Answer',
                                    'text' => $faq['answer'],
                                ],
                            ],
                            self::faqs(),
                        ),
                    ],
                ],
            ],
            'pageFallback' => 'seo.home',
            'pageFallbackData' => [
                'courses' => self::starterCourses(),
                'faqs' => self::faqs(),
                'trainingOpen' => (bool) config('site.show_included_training'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $course
     * @return array<string, mixed>
     */
    public static function course(array $course): array
    {
        $title = is_string($course['title'] ?? null) ? $course['title'] : 'Training';
        $description = self::courseDescription($course);
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'Course',
            'name' => $title,
            'description' => $description,
            'url' => self::canonical(route('training.outline', $course['slug'])),
            'inLanguage' => 'en-CA',
            'provider' => [
                '@type' => 'Organization',
                'name' => 'ClearedToWork',
                'url' => self::canonical(route('home')),
            ],
        ];
        $timeRequired = self::timeRequired($course['time'] ?? null);

        if ($timeRequired !== null) {
            $jsonLd['timeRequired'] = $timeRequired;
        }

        return [
            'pageTitle' => $title.' - ClearedToWork',
            'pageDescription' => $description,
            'pageCanonical' => self::canonical(route('training.outline', $course['slug'])),
            'pageJsonLd' => $jsonLd,
            'pageFallback' => 'seo.course',
            'pageFallbackData' => [
                'course' => $course,
                'description' => $description,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $course
     */
    public static function courseDescription(array $course): string
    {
        $title = is_string($course['title'] ?? null) ? $course['title'] : 'Training';
        $text = is_string($course['text'] ?? null) ? rtrim($course['text'], '.') : '';
        $time = is_string($course['time'] ?? null) ? rtrim($course['time'], '.') : '';
        $slug = is_string($course['slug'] ?? null) ? $course['slug'] : '';

        if ($slug === 'whmis-basics') {
            return 'WHMIS basics for Ontario workplaces. Audio stories on labels, hazard symbols and safety data sheets, about 1.5 hours. Workers can listen on a phone. Employers still train each person on the products at their own workplace.';
        }

        $parts = array_filter([
            $title !== '' ? $title.'.' : null,
            $text !== '' ? rtrim($text, '.').'.' : null,
            $time !== '' ? $time.'.' : null,
            'Audio stories workers can listen to on a phone, with a record for the company.',
        ]);

        return implode(' ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    public static function signup(): array
    {
        $description = 'Start a 7 day free trial of ClearedToWork. Online safety training and WHMIS basics for Ontario teams, with a record of who finished.';

        return [
            'pageTitle' => 'Start your free trial - ClearedToWork',
            'pageDescription' => $description,
            'pageCanonical' => self::canonical(route('signup.create')),
            'pageFallback' => 'seo.signup',
            'pageFallbackData' => [],
        ];
    }

    public static function shouldIndex(mixed $request): bool
    {
        if (! is_object($request) || ! method_exists($request, 'is') || ! method_exists($request, 'method')) {
            return false;
        }

        if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        if ($request->is('/') || $request->is('signup') || $request->is('privacy') || $request->is('terms') || $request->is('sitemap.xml')) {
            return true;
        }

        return $request->is('training/*') && ! $request->is('training/*/samples/*');
    }

    public static function canonical(string $url): string
    {
        $parts = parse_url($url);
        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        if (app()->isProduction()) {
            return 'https://clearedtowork.ca'.($path === '' ? '/' : $path).$query;
        }

        return $url;
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    public static function faqs(): array
    {
        return [
            [
                'question' => "What if we don't have any training yet?",
                'answer' => 'Start with the Ontario Starter Path. It covers worker health and safety awareness, WHMIS basics, workplace violence and harassment, accessibility and human rights, and PPE basics. Use it as is, or add your own lessons at any time.',
            ],
            [
                'question' => 'Is the included training all we need?',
                'answer' => 'No. It covers the general part. You still need to train people on your own workplace, equipment, products and policies, and you can record that in your portal. Some training, such as working at heights, must come from an approved provider. Your team can upload those certificates too.',
            ],
            [
                'question' => 'Can we use our own lessons?',
                'answer' => 'Yes. Add SCORM packages, YouTube or Vimeo videos, written lessons, or links to training on other sites. They all sit in the same learning path.',
            ],
            [
                'question' => 'What about training on another site?',
                'answer' => 'Add the link to the learning path. The employee opens that site, marks the lesson complete, and can upload their certificate. The date stays with their training record.',
            ],
            [
                'question' => 'Does it work on a phone?',
                'answer' => 'Yes. Employees can listen to the audio stories, finish training and sign on a phone, tablet or computer. They can read the lessons instead.',
            ],
            [
                'question' => 'Will it have our logo?',
                'answer' => 'Yes. After login, your portal uses your own logo, colours and web address.',
            ],
            [
                'question' => 'Can a seat move to someone else?',
                'answer' => 'No. Each seat belongs to one person, and you pay for that person once. Their training record stays theirs.',
            ],
            [
                'question' => 'Can we start with a free trial?',
                'answer' => 'Yes. New companies start with a 7 day free trial. You can invite people and assign your own paths, and invites don’t need a paid seat during the trial. SCORM upload is available after you upgrade, and each employee then needs a paid seat.',
            ],
        ];
    }

    /**
     * @return list<array{slug: string, title: string, text: string, time: string}>
     */
    private static function starterCourses(): array
    {
        $courses = [];

        foreach (config('training.courses') as $course) {
            if (! is_array($course) || ($course['inPath'] ?? false) !== true) {
                continue;
            }

            $courses[] = [
                'slug' => (string) $course['slug'],
                'title' => (string) $course['title'],
                'text' => (string) $course['text'],
                'time' => rtrim((string) $course['time'], '.'),
            ];
        }

        return $courses;
    }

    private static function timeRequired(mixed $time): ?string
    {
        if (! is_string($time)) {
            return null;
        }

        return match (rtrim($time, '.')) {
            'About 1.5 hours' => 'PT1H30M',
            'About 1 hour' => 'PT1H',
            default => null,
        };
    }
}

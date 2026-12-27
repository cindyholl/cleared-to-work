import { Head, Link, usePage } from '@inertiajs/react';
import { Clock, Menu, Pause, Play } from 'lucide-react';
import { useRef, useState } from 'react';
import { HomeLogo } from '@/components/home/logo';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { dashboard, login } from '@/routes';
import { create as signup } from '@/routes/signup';

const navItems = [
    { href: '/#training', label: 'Training' },
    { href: '/#how', label: 'How it works' },
    { href: '/#features', label: 'Features' },
    { href: '/#about', label: 'About' },
    { href: '/#pricing', label: 'Pricing' },
    { href: '/#contact', label: 'Contact' },
];

type CourseLesson = {
    title: string;
    kind: string;
    length: string | null;
    sample_url: string | null;
};

type CoursePart = {
    title: string;
    story: string | null;
    point: string | null;
    lessons: CourseLesson[];
};

type CourseFact = {
    strong: string;
    span: string;
};

type Course = {
    slug: string;
    title: string;
    text: string;
    time: string;
    inPath: boolean;
    number: number | null;
    outline?: CoursePart[];
    closing?: string;
    closingLine?: string | null;
    experience?: string[];
    objectives?: string[];
    objectivesIntro?: string | null;
    objectivesClose?: string | null;
    outlineLead?: string | null;
    headsUp?: string | null;
    comingSoon?: boolean;
    facts?: CourseFact[];
};

type NextCourse = {
    slug: string;
    title: string;
};

export default function TrainingOutline({
    course,
    nextCourse,
    pageDescription,
}: {
    course: Course;
    nextCourse: NextCourse | null;
    pageDescription: string;
}) {
    const { auth } = usePage().props;
    const [menuOpen, setMenuOpen] = useState(false);
    const accountHref = auth.user ? dashboard() : login();
    const accountLabel = auth.user ? 'Dashboard' : 'Log in';
    const outline = course.outline ?? [];
    const experience = course.experience ?? [];
    const objectives = course.objectives ?? [];
    const storyCount = outline.reduce(
        (count, part) =>
            count + part.lessons.filter((lesson) => lesson.sample_url).length,
        0,
    );
    const facts =
        course.facts && course.facts.length > 0
            ? course.facts
            : [
                  {
                      strong: course.time.replace(/\.$/, ''),
                      span: 'for the whole course',
                  },
                  {
                      strong: `${outline.length} parts`,
                      span: 'stories, reading, and quizzes',
                  },
                  {
                      strong: `${storyCount} audio stories`,
                      span: 'each with a 20 second sample',
                  },
              ];
    const audioRef = useRef<HTMLAudioElement>(null);
    const [playingUrl, setPlayingUrl] = useState<string | null>(null);

    async function toggleSample(url: string) {
        const audio = audioRef.current;

        if (!audio) {
            return;
        }

        if (playingUrl === url && !audio.paused) {
            audio.pause();
            setPlayingUrl(null);
            return;
        }

        if (audio.src !== url) {
            audio.src = url;
        }

        try {
            await audio.play();
            setPlayingUrl(url);
        } catch {
            setPlayingUrl(null);
        }
    }
    return (
        <>
            <Head title={course.title}>
                <meta
                    head-key="description"
                    name="description"
                    content={pageDescription}
                />
                <meta
                    head-key="og:title"
                    property="og:title"
                    content={`${course.title} - ClearedToWork`}
                />
                <meta
                    head-key="og:description"
                    property="og:description"
                    content={pageDescription}
                />
            </Head>
            <div className="home-page course-page">
                <header className="course-nav">
                    <Link href="/" className="course-logo">
                        <HomeLogo onDark />
                    </Link>
                    <nav aria-label="Main">
                        {navItems.map((item) => (
                            <Link key={item.href} href={item.href}>
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                    <div className="home-nav-actions">
                        <Button
                            asChild
                            variant="outline-light"
                            size="home"
                            className="home-nav-login"
                        >
                            <Link href={accountHref}>{accountLabel}</Link>
                        </Button>
                        <Button
                            asChild
                            variant="brand"
                            size="home"
                            className="home-nav-trial"
                        >
                            <Link href={signup()}>Start free trial</Link>
                        </Button>
                    </div>
                    <Sheet open={menuOpen} onOpenChange={setMenuOpen}>
                        <SheetTrigger asChild>
                            <button
                                type="button"
                                className="home-menu-button"
                                aria-label="Open menu"
                            >
                                <Menu className="size-5" />
                            </button>
                        </SheetTrigger>
                        <SheetContent side="right">
                            <SheetHeader>
                                <SheetTitle>Menu</SheetTitle>
                            </SheetHeader>
                            <nav
                                aria-label="Phone"
                                className="flex flex-col gap-2 px-4"
                            >
                                {navItems.map((item) => (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className="flex min-h-11 items-center text-lg font-medium"
                                        onClick={() => setMenuOpen(false)}
                                    >
                                        {item.label}
                                    </Link>
                                ))}
                                <Link
                                    href={accountHref}
                                    className="flex min-h-11 items-center text-lg font-medium"
                                    onClick={() => setMenuOpen(false)}
                                >
                                    {accountLabel}
                                </Link>
                                <Link
                                    href={signup()}
                                    className="flex min-h-11 items-center text-lg font-medium"
                                    onClick={() => setMenuOpen(false)}
                                >
                                    Start free trial
                                </Link>
                            </nav>
                        </SheetContent>
                    </Sheet>
                </header>

                <main className="course-main">
                    <CourseSteps nextCourse={nextCourse} tone="top" />
                    <section className="course-hero" aria-labelledby="course-title">
                        <div className="course-meta">
                            <span className="course-labels">
                                <span className="home-kicker">
                                    {course.inPath
                                        ? 'Included training'
                                        : 'Also included'}
                                </span>
                                {course.comingSoon ? (
                                    <span className="course-soon-tag">Coming soon</span>
                                ) : null}
                            </span>
                            <span className="course-time">
                                <Clock aria-hidden="true" />
                                {course.time}
                            </span>
                        </div>
                        <h1 id="course-title">
                            {course.number ? (
                                <span className="course-number">{course.number}</span>
                            ) : null}
                            <span>{course.title}</span>
                        </h1>
                        <p className="course-lead">{course.text}</p>
                        {experience.map((line) => (
                            <p key={line}>{line}</p>
                        ))}
                        {outline.length > 0 ? (
                            <ul className="course-facts">
                                {facts.map((fact) => (
                                    <li key={fact.strong}>
                                        <strong>{fact.strong}</strong>
                                        <span>{fact.span}</span>
                                    </li>
                                ))}
                            </ul>
                        ) : null}
                        {objectives.length > 0 ? (
                            <div className="course-objectives">
                                <h2>Course objectives</h2>
                                {course.objectivesIntro ? (
                                    <p>{course.objectivesIntro}</p>
                                ) : null}
                                <ol>
                                    {objectives.map((objective) => (
                                        <li key={objective}>{objective}</li>
                                    ))}
                                </ol>
                            </div>
                        ) : null}
                        <p className="home-training-note">
                            {course.objectivesClose ??
                                'Employers can still add their own workplace details to this training.'}
                        </p>
                    </section>

                    {course.headsUp ? (
                        <p className="course-heads-up">{course.headsUp}</p>
                    ) : null}

                    <section className="course-outline" aria-labelledby="outline-heading">
                        <h2 id="outline-heading">Course outline</h2>
                        {outline.length > 0 ? (
                            <>
                                <p className="course-outline-lead">
                                    {course.outlineLead ??
                                        'Four parts, with audio stories, reading, and short quizzes. Play the 20 second sample beside each story.'}
                                </p>
                                <audio
                                    ref={audioRef}
                                    preload="none"
                                    onEnded={() => setPlayingUrl(null)}
                                />
                                <ol className="course-parts">
                                    {outline.map((part) => (
                                        <li key={part.title}>
                                            <h3>{part.title}</h3>
                                            {part.story ? (
                                                <p className="course-part-story">{part.story}</p>
                                            ) : null}
                                            {part.point ? (
                                                <p className="course-part-point">{part.point}</p>
                                            ) : null}
                                            <ul>
                                                {part.lessons.map((lesson) => {
                                                    const sampleUrl = lesson.sample_url;
                                                    const playing =
                                                        sampleUrl !== null &&
                                                        playingUrl === sampleUrl;

                                                    return (
                                                        <li key={lesson.title}>
                                                            <span className="course-lesson-copy">
                                                                <span>{lesson.title}</span>
                                                                <span>{lesson.kind}</span>
                                                                {lesson.length ? (
                                                                    <span>{lesson.length}</span>
                                                                ) : null}
                                                            </span>
                                                            {sampleUrl ? (
                                                                <button
                                                                    type="button"
                                                                    className="course-play"
                                                                    aria-pressed={playing}
                                                                    aria-label={
                                                                        playing
                                                                            ? `Pause the 20 second sample from ${lesson.title}`
                                                                            : `Play a 20 second sample from ${lesson.title}`
                                                                    }
                                                                    onClick={() => toggleSample(sampleUrl)}
                                                                >
                                                                    {playing ? (
                                                                        <Pause aria-hidden="true" />
                                                                    ) : (
                                                                        <Play aria-hidden="true" />
                                                                    )}
                                                                    <span>{playing ? 'Pause' : '20 seconds'}</span>
                                                                </button>
                                                            ) : null}
                                                        </li>
                                                    );
                                                })}
                                            </ul>
                                        </li>
                                    ))}
                                </ol>
                                {course.closingLine || course.closing ? (
                                    <p className="course-closing">
                                        {course.closingLine ??
                                            `Then a closing page: ${course.closing}.`}
                                    </p>
                                ) : null}
                            </>
                        ) : (
                            <>
                                <p className="course-soon">Coming soon</p>
                                <p>
                                    The full outline for this course is coming soon.
                                </p>
                            </>
                        )}
                    </section>

                    <CourseSteps nextCourse={nextCourse} tone="bottom" />
                </main>

                <Link href={signup()} className="home-training-banner">
                    Start with a 7 day free trial.
                </Link>

                <footer className="home-footer">
                    <div className="home-footer-row">
                        <Link href="/">
                            <HomeLogo />
                        </Link>
                        <nav aria-label="Footer">
                            <Link href="/#training">Training</Link>
                            <Link href="/#how">How it works</Link>
                            <Link href="/#features">Features</Link>
                            <Link href="/#about">About</Link>
                            <Link href="/#pricing">Pricing</Link>
                            <Link href="/#contact">Contact</Link>
                            <a href="/privacy">Privacy</a>
                            <a href="/terms">Terms of use</a>
                        </nav>
                    </div>
                </footer>
            </div>
        </>
    );
}

function CourseSteps({
    nextCourse,
    tone,
}: {
    nextCourse: NextCourse | null;
    tone: 'top' | 'bottom';
}) {
    const variant = tone === 'top' ? 'home-navy' : 'home-light';

    return (
        <div className={tone === 'top' ? 'course-back' : 'course-actions'}>
            <Button asChild variant={variant} size="home">
                <Link href="/#training">
                    <svg
                        viewBox="0 0 24 24"
                        aria-hidden="true"
                        className="size-[22px] fill-none stroke-current stroke-[2.2]"
                    >
                        <path d="M19 12H5M11 6l-6 6 6 6" />
                    </svg>
                    Back to training
                </Link>
            </Button>
            {nextCourse ? (
                <Button asChild variant={variant} size="home">
                    <Link href={`/training/${nextCourse.slug}`}>
                        Next training
                        <svg
                            viewBox="0 0 24 24"
                            aria-hidden="true"
                            className="size-[22px] fill-none stroke-current stroke-[2.2]"
                        >
                            <path d="M5 12h14M13 6l6 6-6 6" />
                        </svg>
                    </Link>
                </Button>
            ) : null}
        </div>
    );
}

import { Head, Link, router, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';
import { EnquiryDialog } from '@/components/home/enquiry-dialog';
import { HomeLogo } from '@/components/home/logo';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useHomeMotion } from '@/hooks/use-home-motion';
import { dashboard, login } from '@/routes';
import { create as signup } from '@/routes/signup';

const homeNav = [
    { href: '#training', label: 'Training' },
    { href: '#how', label: 'How it works' },
    { href: '#features', label: 'Features' },
    { href: '#about', label: 'About' },
    { href: '#pricing', label: 'Pricing' },
    { href: '#contact', label: 'Contact' },
];

const faqs = [
    {
        question: "What if we don't have any training yet?",
        answer: 'Start with the Ontario Starter Path. It covers worker health and safety awareness, WHMIS basics, workplace violence and harassment, accessibility and human rights, and PPE basics. Use it as is, or add your own lessons at any time.',
    },
    {
        question: 'Is the included training all we need?',
        answer: 'No. It covers the general part. You still need to train people on your own workplace, equipment, products and policies, and you can record that in your portal. Some training, such as working at heights, must come from an approved provider. Your team can upload those certificates too.',
    },
    {
        question: 'Can we use our own lessons?',
        answer: 'Yes. Add SCORM packages, YouTube or Vimeo videos, written lessons, or links to training on other sites. They all sit in the same learning path.',
    },
    {
        question: 'What about training on another site?',
        answer: 'Add the link to the learning path. The employee opens that site, marks the lesson complete, and can upload their certificate. The date stays with their training record.',
    },
    {
        question: 'Does it work on a phone?',
        answer: 'Yes. Employees can listen to the audio stories, finish training and sign on a phone, tablet or computer. They can read the lessons instead.',
    },
    {
        question: 'Will it have our logo?',
        answer: 'Yes. After login, your portal uses your own logo, colours and web address.',
    },
    {
        question: 'Can a seat move to someone else?',
        answer: 'No. Each seat belongs to one person, and you pay for that person once. Their training record stays theirs.',
    },
    {
        question: 'Can we start with a free trial?',
        answer: 'Yes. New companies start with a 7 day free trial. You can invite people and assign your own paths, and invites don’t need a paid seat during the trial. SCORM upload is available after you upgrade, and each employee then needs a paid seat.',
    },
];

type StarterCourse = {
    slug: string;
    title: string;
    text: string;
    time: string;
};

const starterPath: StarterCourse[] = [
    {
        slug: 'worker-health-and-safety-awareness',
        title: 'Worker health and safety awareness',
        text: 'Rights, responsibilities and common hazards at work. Seven true stories.',
        time: 'About 1 hour',
    },
    {
        slug: 'whmis-basics',
        title: 'WHMIS basics',
        text: 'Labels, hazard symbols and safety data sheets. Six true stories.',
        time: 'About 1.5 hours',
    },
    {
        slug: 'workplace-violence-and-harassment',
        title: 'Workplace violence and harassment',
        text: 'What it looks like, and how to report it. Six true stories.',
        time: 'About 1 hour',
    },
    {
        slug: 'accessibility-and-human-rights',
        title: 'Accessibility and human rights',
        text: 'Serving and working with people with disabilities.',
        time: 'About 1 hour',
    },
    {
        slug: 'ppe-basics',
        title: 'Protective equipment (PPE) basics',
        text: 'Choosing and using protective equipment at work.',
        time: 'About 1 hour',
    },
];

function outlineHref(slug: string): string {
    return `/training/${slug}`;
}

export default function Welcome() {
    const { auth, flash } = usePage().props;
    const [menuOpen, setMenuOpen] = useState(false);
    const [enquiryOpen, setEnquiryOpen] = useState(false);
    const [enquirySource, setEnquirySource] = useState('Get started');
    const [enquiryEmail, setEnquiryEmail] = useState('');
    const [enquiryThanks, setEnquiryThanks] = useState(false);
    const enquirySent = Boolean(
        flash && typeof flash === 'object' && 'enquirySent' in flash
            ? flash.enquirySent
            : false,
    );
    useHomeMotion();

    useEffect(() => {
        if (enquirySent) {
            setEnquiryThanks(true);
            setEnquiryOpen(true);
        }
    }, [enquirySent]);

    const accountHref = auth.user ? dashboard() : login();
    const accountLabel = auth.user ? 'Dashboard' : 'Log in';

    const openEnquiry = (source: string, email = '') => {
        setEnquiryThanks(false);
        setEnquirySource(source);
        setEnquiryEmail(email);
        setEnquiryOpen(true);
    };

    const handleEnquiryOpenChange = (open: boolean) => {
        setEnquiryOpen(open);
        if (!open) {
            setEnquiryThanks(false);
        }
    };

    const openSignupFromContact = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const email = String(data.get('email') ?? '');
        router.visit(
            signup.url({
                query: email ? { email } : undefined,
            }),
        );
    };

    return (
        <>
            <Head title="Safety training and WHMIS for Ontario teams">
                <meta
                    head-key="description"
                    name="description"
                    content="Audio safety training and WHMIS basics for Ontario construction and trade teams. Workers can listen on a phone, then answer short questions. The company keeps the record."
                />
                <meta
                    head-key="og:title"
                    property="og:title"
                    content="Safety training and WHMIS for Ontario teams - ClearedToWork"
                />
                <meta
                    head-key="og:description"
                    property="og:description"
                    content="Audio safety training and WHMIS basics for Ontario construction and trade teams. Workers can listen on a phone, then answer short questions. The company keeps the record."
                />
                <meta
                    head-key="og:image"
                    property="og:image"
                    content="https://clearedtowork.ca/images/link-preview-1200x630.jpg"
                />
            </Head>
            <div className="home-page" id="top">
                <section className="home-hero">
                    <header className="home-nav">
                        <HomeLogo onDark />
                        <nav aria-label="Main">
                            {homeNav.map((item) => (
                                <a key={item.href} href={item.href}>
                                    {item.label}
                                </a>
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
                                    {homeNav.map((item) => (
                                        <a
                                            key={item.href}
                                            href={item.href}
                                            className="flex min-h-11 items-center text-lg font-medium"
                                            onClick={() => setMenuOpen(false)}
                                        >
                                            {item.label}
                                        </a>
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

                    <div className="home-hero-copy">
                        <h1 aria-label="Cleared to work">
                            <span className="home-line">
                                <span>Cleared</span>
                            </span>
                            <span className="home-line">
                                <span className="is-second">to work.</span>
                            </span>
                        </h1>
                        <p className="home-hero-lead">
                            Safety training worth staying awake for.
                        </p>
                        <p>
                            Online WHMIS and safety training for Ontario
                            construction and trade teams. Your crew can listen
                            on a phone, and you keep the record.
                        </p>
                        <div className="home-hero-actions">
                            <Button asChild variant="brand" size="hero">
                                <Link href={signup()}>
                                    Start free trial
                                    <svg
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                        className="size-[22px] fill-none stroke-current stroke-[2.2]"
                                    >
                                        <path d="M4 12h15M13 6l6 6-6 6" />
                                    </svg>
                                </Link>
                            </Button>
                            <Button asChild variant="outline-light" size="hero">
                                <a href="#video">Watch the video</a>
                            </Button>
                        </div>
                    </div>

                    <svg
                        className="home-hero-art"
                        viewBox="0 0 971 853"
                        role="img"
                        aria-label="Smiling worker in a cap and high-visibility vest"
                    >
                        <defs>
                            <linearGradient
                                id="home-shape"
                                x1="0"
                                y1="0"
                                x2="1"
                                y2="1"
                            >
                                <stop offset="0" stopColor="#58AEF3" />
                                <stop offset="1" stopColor="#6C52D8" />
                            </linearGradient>
                            <linearGradient
                                id="home-panel"
                                x1="0"
                                y1="0"
                                x2="1"
                                y2="1"
                            >
                                <stop offset="0" stopColor="#5548C8" />
                                <stop offset="1" stopColor="#2A2568" />
                            </linearGradient>
                        </defs>
                        <path
                            className="home-hero-panel"
                            d="M-108 857 L190 262 Q232 180 324 180 H560 V857Z"
                            fill="url(#home-panel)"
                        />
                        <image
                            className="home-hero-photo"
                            href="/images/worker-stand-in.webp"
                            x="0"
                            y="0"
                            width="974"
                            height="857"
                            preserveAspectRatio="none"
                        />
                        <path
                            className="home-hero-shape"
                            d="M596 870 L710 652 Q733 608 783 608 H990 V870Z"
                            fill="url(#home-shape)"
                        />
                    </svg>
                </section>

                <section className="home-section home-video" id="video">
                    <div className="home-video-copy">
                        <h2 data-reveal>
                            Ray doesn’t think he needs safety training.
                        </h2>
                        <p>
                            Watch what happens when training sounds like real
                            work. It takes one minute.
                        </p>
                        <div className="home-hero-actions">
                            <Button asChild variant="brand" size="home">
                                <Link href={signup()}>Start free trial</Link>
                            </Button>
                            <Button asChild variant="home-light" size="home">
                                <a href={outlineHref('worker-health-and-safety-awareness')}>
                                    Hear a sample
                                </a>
                            </Button>
                        </div>
                    </div>
                    <HomeVideo />
                </section>

                <section className="home-section home-training" id="training">
                    <div className="home-training-head">
                        <span className="home-kicker">Included training</span>
                        <h2 data-reveal>True stories, not slides</h2>
                        <p>
                            No onboarding program yet? Every company portal
                            comes with the Ontario Starter Path, five online
                            courses for new hires, including WHMIS basics.
                            Your crew hears what happened, decides what they’d
                            do, and answers a few short questions. They can
                            read it instead if they prefer.
                        </p>
                    </div>
                    <ol className="home-training-path" data-stagger>
                        {starterPath.map((course, index) => (
                            <li key={course.title}>
                                <b>{index + 1}</b>
                                <h3>{course.title}</h3>
                                <p>{course.text}</p>
                                <span className="home-training-time">
                                    {course.time}
                                </span>
                                <a
                                    className="home-training-outline"
                                    href={outlineHref(course.slug)}
                                >
                                    View outline
                                </a>
                            </li>
                        ))}
                    </ol>
                    <div className="home-training-also" data-reveal>
                        <div className="home-training-supervisor">
                            <div>
                                <h3>Supervisor health and safety awareness</h3>
                                <p>For people who direct the work of others.</p>
                            </div>
                            <span>Coming soon</span>
                        </div>
                    </div>
                    <p className="home-training-note">
                        These courses teach the general part. You add what’s
                        specific to your own workplace, equipment, products and
                        policies.
                    </p>
                </section>

                <section className="home-section" id="how">
                    <div className="home-training-head">
                        <h2 data-reveal>From first day to cleared to work</h2>
                    </div>
                    <ol className="home-how-steps" data-stagger>
                        <li>
                            <b>1</b>
                            <h3>Set up your portal.</h3>
                            <p>
                                Add your logo, your colours and any lessons you
                                already have.
                            </p>
                        </li>
                        <li>
                            <b>2</b>
                            <h3>Your crew trains.</h3>
                            <p>
                                They listen, answer and sign on a phone, tablet
                                or computer.
                            </p>
                        </li>
                        <li>
                            <b>3</b>
                            <h3>You have the record.</h3>
                            <p>
                                See who’s finished, with certificates and dates
                                on file when somebody asks.
                            </p>
                        </li>
                    </ol>
                    <div className="home-how-action">
                        <Button asChild variant="brand" size="home">
                            <Link href={signup()}>Start free trial</Link>
                        </Button>
                    </div>
                </section>

                <section className="home-section home-features" id="features">
                    <div className="home-features-head">
                        <h2 data-reveal>
                            Everything a new hire needs, in one place
                        </h2>
                    </div>
                    <div className="home-features-grid">
                        <div className="home-feature-list" data-stagger>
                            <div className="home-feature is-on">
                                <span className="home-feature-icon">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M4 19V11M10 19V5M16 19v-6M21 19H3" />
                                    </svg>
                                </span>
                                <div>
                                    <h3>See where everyone stands.</h3>
                                    <p>
                                        Who’s finished, who’s overdue and who
                                        hasn’t started, all on one screen.
                                    </p>
                                </div>
                            </div>
                            <div className="home-feature">
                                <span className="home-feature-icon">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z" />
                                        <path d="M4 7.5l8 4.5 8-4.5M12 12v9" />
                                    </svg>
                                </span>
                                <div>
                                    <h3>Add your own lessons.</h3>
                                    <p>
                                        Mix in videos, written lessons, SCORM
                                        packages and links to other training
                                        sites.
                                    </p>
                                </div>
                            </div>
                            <div className="home-feature">
                                <span className="home-feature-icon">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M6 3h9l4 4v14H6z" />
                                        <path d="M9 14l2.2 2.2L15.5 11.5" />
                                    </svg>
                                </span>
                                <div>
                                    <h3>Keep a signed record.</h3>
                                    <p>
                                        Each person signs an agreement at the
                                        end. Certificates and dates stay with
                                        their record.
                                    </p>
                                </div>
                            </div>
                            <div className="home-feature">
                                <span className="home-feature-icon">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M4 7h16v10H4z" />
                                        <path d="M8 17v3M16 17v3M7 20h10" />
                                    </svg>
                                </span>
                                <div>
                                    <h3>Make it yours.</h3>
                                    <p>
                                        Your logo, your colours and your own web
                                        address.
                                    </p>
                                </div>
                            </div>
                        </div>
                        <figure className="home-dashboard-shot" data-reveal>
                            <img
                                src="/images/dashboard-records.png"
                                alt="Training records for Northline Fabrication, showing who has finished and who has not started"
                                width={1800}
                                height={1125}
                            />
                        </figure>
                    </div>
                </section>

                <section className="home-section home-about-us" id="about">
                    <div className="home-about-us-top">
                        <img
                            className="home-about-us-photo"
                            src="/images/about-portrait.webp"
                            alt="Cindy, founder of ClearedToWork"
                            width={1000}
                            height={1500}
                            data-reveal
                        />
                        <div className="home-about-us-copy">
                            <span className="home-kicker">Meet Cindy</span>
                            <h2 data-reveal>
                                Safety training should sound like the job
                            </h2>
                            <p>
                                Hi, I’m Cindy. I build e-learning, and I think
                                too much safety training gets clicked through
                                and forgotten.
                            </p>
                            <p>
                                Smaller construction and trade companies have to
                                train their people too, often with nobody whose
                                full-time job is training. I built ClearedToWork
                                for them.
                            </p>
                            <p>
                                Your crew gets real stories they can listen to
                                on their phones. You get one place for your
                                training, with a record of what each person
                                finished.
                            </p>
                            <p className="home-about-signoff">
                                <b>Cindy</b>, founder of ClearedToWork
                            </p>
                            <Button
                                type="button"
                                variant="brand"
                                size="home"
                                onClick={() => openEnquiry('Ask Cindy')}
                            >
                                Ask Cindy a question
                            </Button>
                        </div>
                    </div>
                </section>

                <section className="home-section" id="pricing">
                    <div className="home-price-top">
                        <h2 data-reveal>
                            One yearly fee, plus one fee per employee
                        </h2>
                        <p className="home-price-note">
                            Start with a 7 day free trial. You pay for each
                            person once, no matter how many lessons they’re
                            assigned.
                        </p>
                    </div>
                    <div className="home-price-grid" data-stagger>
                        <div className="home-price-card is-dark">
                            <h3>Company portal</h3>
                            <p>For each company</p>
                            <div className="home-price">
                                $795
                                <small> CAD per year</small>
                            </div>
                            <Button asChild variant="home-white" size="home">
                                <Link href={signup()}>Start free trial</Link>
                            </Button>
                            <ul>
                                <PriceItem>Ontario Starter Path included</PriceItem>
                                <PriceItem>Your logo and colours</PriceItem>
                                <PriceItem>Your own web address</PriceItem>
                                <PriceItem>Your own learning paths</PriceItem>
                                <PriceItem>Admin dashboard</PriceItem>
                            </ul>
                        </div>
                        <div className="home-price-card">
                            <h3>Employee seat</h3>
                            <p>For each new person</p>
                            <div className="home-price">
                                $25
                                <small> CAD one time</small>
                            </div>
                            <Button asChild variant="home-light" size="home">
                                <Link href={signup()}>Add employees</Link>
                            </Button>
                            <ul>
                                <PriceItem>All assigned lessons</PriceItem>
                                <PriceItem>Signed agreement</PriceItem>
                                <PriceItem>Certificate uploads</PriceItem>
                                <PriceItem>Training record on file</PriceItem>
                            </ul>
                        </div>
                    </div>
                </section>

                <section className="home-faq">
                    <div className="home-faq-top">
                        <div>
                            <h2 data-reveal>Got questions? We have answers</h2>
                        </div>
                        <div className="home-faq-note">
                            <p>Don’t see your question here?</p>
                            <Button
                                type="button"
                                variant="home-navy"
                                size="home"
                                onClick={() => openEnquiry('Ask us')}
                            >
                                Ask us
                            </Button>
                        </div>
                    </div>
                    <Accordion
                        type="single"
                        collapsible
                        className="home-faq-grid is-even"
                    >
                        {faqs.map((item, index) => (
                            <FaqItem
                                key={item.question}
                                item={item}
                                value={`faq-${index}`}
                            />
                        ))}
                    </Accordion>
                </section>

                <section className="home-contact" id="contact">
                    <div>
                        <h2 data-reveal>Get your crew cleared to work</h2>
                        <p>
                            Safety training worth staying awake for, and a
                            record of who’s done it.
                        </p>
                        <form
                            className="home-contact-form"
                            onSubmit={openSignupFromContact}
                        >
                            <input
                                type="email"
                                name="email"
                                aria-label="Your work email"
                                placeholder="Your work email"
                            />
                            <Button
                                type="submit"
                                variant="home-white"
                                size="home"
                            >
                                Start free trial
                            </Button>
                        </form>
                        <p className="mt-4 text-sm">
                            Questions first?{' '}
                            <button
                                type="button"
                                className="underline"
                                onClick={() => openEnquiry('Contact')}
                            >
                                Ask us a question
                            </button>
                        </p>
                    </div>
                </section>

                <footer className="home-footer">
                    <div className="home-footer-row">
                        <HomeLogo />
                        <nav aria-label="Footer">
                            {homeNav.map((item) => (
                                <a key={item.href} href={item.href}>
                                    {item.label}
                                </a>
                            ))}
                            <a href="/privacy">Privacy</a>
                            <a href="/terms">Terms of use</a>
                        </nav>
                    </div>
                    <p className="home-footer-note">
                        <a href="mailto:hello@clearedtowork.ca">
                            hello@clearedtowork.ca
                        </a>
                    </p>
                    <p className="home-footer-note">
                        ClearedToWork is an independent company. It isn’t affiliated with or approved by the Government of Ontario or the WSIB.
                    </p>
                </footer>
                <EnquiryDialog
                    open={enquiryOpen}
                    source={enquirySource}
                    email={enquiryEmail}
                    sent={enquiryThanks}
                    onOpenChange={handleEnquiryOpenChange}
                />
            </div>
        </>
    );
}

function HomeVideo() {
    const videoRef = useRef<HTMLVideoElement>(null);
    const [started, setStarted] = useState(false);

    const play = () => {
        const video = videoRef.current;
        if (!video) {
            return;
        }

        setStarted(true);
        void video.play();
    };

    return (
        <div className="home-video-frame">
            <video
                ref={videoRef}
                poster="/images/home-video-cover.jpg"
                preload="none"
                playsInline
                controls={started}
                onPlay={() => setStarted(true)}
            >
                <source src="/videos/home-video-60s.mp4" type="video/mp4" />
            </video>
            {started ? null : (
                <button
                    type="button"
                    className="home-video-play"
                    onClick={play}
                >
                    Play the video
                </button>
            )}
        </div>
    );
}

function FaqItem({
    item,
    value,
    wide = false,
}: {
    item: { question: string; answer: string };
    value: string;
    wide?: boolean;
}) {
    return (
        <AccordionItem
            value={value}
            className={wide ? 'home-faq-item is-wide' : 'home-faq-item'}
            data-reveal
        >
            <AccordionTrigger>{item.question}</AccordionTrigger>
            <AccordionContent>
                <p>{item.answer}</p>
            </AccordionContent>
        </AccordionItem>
    );
}

function PriceItem({ children }: { children: string }) {
    return (
        <li>
            <svg className="home-check" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M5 12.5l4.5 4.5L19 7" />
            </svg>
            {children}
        </li>
    );
}

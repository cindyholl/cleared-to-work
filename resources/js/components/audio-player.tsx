import { router } from '@inertiajs/react';
import { BookOpen, CassetteTape, Headphones, Pause, Play, RotateCcw } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import TranscriptContent, { transcriptHasText } from '@/components/transcript-content';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Caption = {
    start_ms: number;
    end_ms: number;
    speaker: string | null;
    content: string;
};

type SectionProgress = {
    position_ms: number;
    furthest_ms: number;
    transcript_confirmed: boolean;
    phone_needed_viewed: boolean;
    completed: boolean;
};

export type AudioSectionPayload = {
    id: number;
    title: string;
    duration_ms: number | null;
    transcript: string | null;
    transcript_html: string | null;
    phone_needed: boolean;
    captions_name: string | null;
    captions: Caption[];
    audio_url: string | null;
    cover_url: string | null;
    progress: SectionProgress | null;
};

export type TrialPreview = {
    limit_ms: number;
    can_upgrade: boolean;
    upgrade_url: string | null;
};

export type AudioPayload = {
    content_version: number;
    can_track: boolean;
    path_id: number | null;
    progress_url: string;
    transcript_url: string;
    viewed_url: string;
    sections: AudioSectionPayload[];
    trial_preview?: TrialPreview | null;
};

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function postJson(url: string, body: Record<string, unknown>) {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new Error('Could not save progress.');
    }

    return response.json();
}

function formatTime(ms: number): string {
    const total = Math.max(0, Math.floor(ms / 1000));
    const minutes = Math.floor(total / 60);
    const seconds = total % 60;

    return `${minutes}:${seconds.toString().padStart(2, '0')}`;
}

function hasTranscript(section: AudioSectionPayload): boolean {
    return transcriptHasText(section.transcript);
}

function elapsedBefore(sections: AudioSectionPayload[], index: number): number {
    return sections
        .slice(0, index)
        .reduce((total, section) => total + (section.duration_ms ?? 0), 0);
}

function previewReached(
    audio: AudioPayload,
    sections: AudioSectionPayload[],
    index: number,
    positionMs: number,
): boolean {
    const limit = audio.trial_preview?.limit_ms;

    if (!limit) {
        return false;
    }

    return elapsedBefore(sections, index) + positionMs >= limit;
}

function previewSectionOpen(
    audio: AudioPayload,
    sections: AudioSectionPayload[],
    index: number,
): boolean {
    const limit = audio.trial_preview?.limit_ms;

    if (!limit) {
        return true;
    }

    return elapsedBefore(sections, index) < limit;
}

function nextFontScale(current: number): number {
    if (current > 1.2) {
        return 1;
    }

    return current > 1 ? 1.3 : 1.15;
}

function captionSound(content: string): string {
    return content.replace(/\s+/g, ' ').trim();
}

function isTapeRewindCaption(content: string): boolean {
    return /^\[\s*tape\s+rewind(?:ing)?\s*\]$/i.test(captionSound(content));
}

function isPhoneBuzzCaption(content: string): boolean {
    return /^\[\s*two\s+soft\s+phone\s+buzzes\s*\]$/i.test(captionSound(content));
}

function chimeCaptionLabel(content: string): string | null {
    const sound = captionSound(content);

    if (/^\[\s*soft\s+chime\s*\]$/i.test(sound)) {
        return 'Soft chime';
    }

    if (/^\[\s*(?:opening\s+|closing\s+)?chime\s*\]$/i.test(sound)) {
        return 'Chime';
    }

    return null;
}

function tapeClickSounds(content: string): string | null {
    const match = captionSound(content).match(/^\[\s*tape\s+clicks\s+on\.?\s*(.*?)\s*\]$/i);

    if (!match) {
        return null;
    }

    return match[1] ?? '';
}

function storyClickRest(content: string): string | null {
    const match = captionSound(content).match(/^\[\s*click\.\s*(.*?)\s*\]$/i);

    if (!match) {
        return null;
    }

    return match[1] ?? '';
}

function ChimeCaption({ label }: { label: string }) {
    return (
        <span className="caption-chime" role="img" aria-label={label}>
            <svg viewBox="0 0 48 48" className="caption-chime-icon" aria-hidden="true">
                <path d="M24 8c-5.2 0-9 3.8-9 9.2v5.1c0 2.2-.8 4.2-2.3 5.8l-1.2 1.3c-.8.8-.2 2.1.9 2.1h23.2c1.1 0 1.7-1.3.9-2.1l-1.2-1.3c-1.5-1.6-2.3-3.6-2.3-5.8v-5.1C33 11.8 29.2 8 24 8z" />
                <path d="M20.2 35.2c.7 2 2.1 3.3 3.8 3.3s3.1-1.3 3.8-3.3" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" />
                <path className="caption-chime-wave caption-chime-wave-left" d="M12 16c-2.2 1.8-3.4 4.2-3.4 7s1.2 5.2 3.4 7" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" />
                <path className="caption-chime-wave caption-chime-wave-right" d="M36 16c2.2 1.8 3.4 4.2 3.4 7s-1.2 5.2-3.4 7" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" />
            </svg>
        </span>
    );
}

function TapeRewindCaption() {
    return (
        <span className="caption-rewind" role="img" aria-label="Tape rewinding">
            <span className="caption-rewind-track" aria-hidden="true">
                <svg viewBox="0 0 24 24" className="caption-rewind-arrow">
                    <path d="M15 5v14L4 12z" />
                </svg>
                <svg viewBox="0 0 24 24" className="caption-rewind-arrow">
                    <path d="M15 5v14L4 12z" />
                </svg>
                <svg viewBox="0 0 24 24" className="caption-rewind-arrow">
                    <path d="M15 5v14L4 12z" />
                </svg>
            </span>
        </span>
    );
}

function TapeClickCaption() {
    return (
        <span className="caption-tape" role="img" aria-label="Tape clicks on">
            <CassetteTape aria-hidden="true" />
        </span>
    );
}

function PhoneBuzzCaption() {
    return (
        <span className="caption-phone" role="img" aria-label="Two soft phone buzzes">
            <svg viewBox="0 0 48 48" className="caption-phone-icon" aria-hidden="true">
                <rect x="15.5" y="6" width="17" height="36" rx="3.4" fill="none" stroke="currentColor" strokeWidth="2.6" />
                <path d="M21 10.4h6" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" />
                <circle cx="24" cy="37.2" r="1.4" fill="currentColor" />
                <path className="caption-phone-wave caption-phone-wave-left" d="M11.4 15.2c-2.4 2.1-3.7 5-3.7 8.8s1.3 6.7 3.7 8.8" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" />
                <path className="caption-phone-wave caption-phone-wave-left" d="M7.2 12.4c-3.1 2.8-4.8 6.6-4.8 11.6s1.7 8.8 4.8 11.6" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" />
                <path className="caption-phone-wave caption-phone-wave-right" d="M36.6 15.2c2.4 2.1 3.7 5 3.7 8.8s-1.3 6.7-3.7 8.8" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" />
                <path className="caption-phone-wave caption-phone-wave-right" d="M40.8 12.4c3.1 2.8 4.8 6.6 4.8 11.6s-1.7 8.8-4.8 11.6" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" />
            </svg>
        </span>
    );
}

function StoryClickCaption() {
    return (
        <span className="caption-click" role="img" aria-label="Recording stopped">
            <svg viewBox="0 0 48 48" aria-hidden="true">
                <rect x="5" y="11" width="38" height="26" rx="5" fill="none" stroke="currentColor" strokeWidth="2.4" />
                <rect x="18.5" y="18" width="11" height="12" rx="1.4" fill="currentColor" />
            </svg>
        </span>
    );
}

function CaptionBody({ content, className }: { content: string; className: string }) {
    const tapeSounds = tapeClickSounds(content);

    if (tapeSounds !== null) {
        return (
            <span className="caption-tape-scene">
                <TapeClickCaption />
                {tapeSounds !== '' ? <p className={className}>[{tapeSounds}]</p> : null}
            </span>
        );
    }

    const clickRest = storyClickRest(content);

    if (clickRest !== null) {
        return (
            <span className="caption-tape-scene">
                <StoryClickCaption />
                {clickRest !== '' ? <p className={className}>[{clickRest}]</p> : null}
            </span>
        );
    }

    if (isTapeRewindCaption(content)) {
        return <TapeRewindCaption />;
    }

    if (isPhoneBuzzCaption(content)) {
        return <PhoneBuzzCaption />;
    }

    const chimeLabel = chimeCaptionLabel(content);

    if (chimeLabel) {
        return <ChimeCaption label={chimeLabel} />;
    }

    return <p className={className}>{content}</p>;
}

function lessonWayKey(lessonId: number): string {
    return `lesson-way:${lessonId}`;
}

function readLessonWay(lessonId: number | undefined): 'watch' | 'read' | null {
    if (!lessonId || typeof localStorage === 'undefined') {
        return null;
    }

    const saved = localStorage.getItem(lessonWayKey(lessonId));

    return saved === 'watch' || saved === 'read' ? saved : null;
}

function saveLessonWay(lessonId: number | undefined, way: 'watch' | 'read') {
    if (!lessonId || typeof localStorage === 'undefined') {
        return;
    }

    localStorage.setItem(lessonWayKey(lessonId), way);
}

function reviewMode(
    learner: boolean,
    lessonCompleted: boolean,
    lessonId: number | undefined,
    sections: AudioSectionPayload[],
): 'choose' | 'watch' | 'read' {
    if (!learner || !lessonCompleted) {
        return 'choose';
    }

    const saved = readLessonWay(lessonId);

    if (saved) {
        return saved;
    }

    if (sections.some((section) => section.progress?.transcript_confirmed)) {
        return 'read';
    }

    return 'watch';
}

export default function AudioPlayer({
    title,
    lessonId,
    audio,
    preview,
    learner = false,
    lessonCompleted = false,
    onStageChange,
    onLessonComplete,
}: {
    title: string;
    lessonId?: number;
    audio: AudioPayload;
    preview: boolean;
    learner?: boolean;
    lessonCompleted?: boolean;
    onStageChange?: (listening: boolean) => void;
    onLessonComplete?: () => void;
}) {
    const audioRef = useRef<HTMLAudioElement | null>(null);
    const onLessonCompleteRef = useRef(onLessonComplete);
    onLessonCompleteRef.current = onLessonComplete;
    const pendingRangesRef = useRef<Array<[number, number]>>([]);
    const rangeStartRef = useRef<number | null>(null);
    const resumeMsRef = useRef(0);
    const [mode, setMode] = useState<'choose' | 'listen' | 'watch' | 'read'>(() =>
        reviewMode(learner, lessonCompleted, lessonId, audio.sections),
    );
    const [readFrom, setReadFrom] = useState<'choose' | 'watch'>(() =>
        learner && lessonCompleted ? 'watch' : 'choose',
    );
    const [sectionIndex, setSectionIndex] = useState(0);
    const [playing, setPlaying] = useState(false);
    const [positionMs, setPositionMs] = useState(0);
    const [furthestMs, setFurthestMs] = useState(0);
    const [captionsOn, setCaptionsOn] = useState(true);
    const [parkedOpen, setParkedOpen] = useState(false);
    const [message, setMessage] = useState<string | null>(null);
    const [sections, setSections] = useState(audio.sections);
    const [offlineNote, setOfflineNote] = useState<string | null>(null);
    const [trialOpen, setTrialOpen] = useState(false);
    const sectionIds = audio.sections.map((item) => item.id).join(',');

    const section = sections[sectionIndex] ?? null;
    const progress = section?.progress;

    useEffect(() => {
        setSections(audio.sections);
        setSectionIndex((current) => Math.min(current, Math.max(audio.sections.length - 1, 0)));
    }, [sectionIds]);

    useEffect(() => {
        if (!learner) {
            return;
        }

        onStageChange?.(mode === 'listen' || mode === 'watch');

        return () => onStageChange?.(false);
    }, [learner, mode, onStageChange]);

    useEffect(() => {
        if (mode !== 'listen' && mode !== 'watch') {
            return;
        }

        resumeAudio();
    }, [mode, section?.id]);

    useEffect(() => {
        if (!section) {
            return;
        }

        const startMs = section.progress?.position_ms ?? 0;
        resumeMsRef.current = startMs;
        setPositionMs(startMs);
        setFurthestMs(section.progress?.furthest_ms ?? 0);
        pendingRangesRef.current = readStoredRanges(audio.path_id, section.id);
        rangeStartRef.current = null;
        void saveProgress(section.progress?.position_ms ?? 0);
    }, [section?.id]);

    const caption = useMemo(() => {
        if (!section || mode !== 'watch') {
            return null;
        }

        return (section.captions ?? []).find(
            (line) => positionMs >= line.start_ms && positionMs <= line.end_ms,
        ) ?? null;
    }, [mode, positionMs, section]);

    const parked = sections.filter((item) => {
        const row = item.progress;
        const heard =
            row?.transcript_confirmed ||
            (item.duration_ms !== null && (row?.furthest_ms ?? 0) >= item.duration_ms * 0.98);

        if (!heard) {
            return false;
        }

        return !row?.completed;
    });

    function rememberRange(currentMs: number) {
        if (rangeStartRef.current === null) {
            rangeStartRef.current = currentMs;
        }

        const start = rangeStartRef.current;

        if (currentMs <= start) {
            return;
        }

        const open = pendingRangesRef.current.at(-1);

        if (open && open[0] === start) {
            open[1] = currentMs;
        } else {
            pendingRangesRef.current.push([start, currentMs]);
        }

        if (currentMs - start >= 15000) {
            rangeStartRef.current = currentMs;
        }
    }

    async function saveProgress(nextPosition = positionMs) {
        if (!section || preview || !audio.can_track) {
            return;
        }

        const ranges = pendingRangesRef.current
            .filter((range) => range[1] > range[0])
            .map((range) => [range[0], range[1]] as [number, number]);
        const storageKey = storageKeyFor(audio.path_id, section.id);
        const payload = {
            section_id: section.id,
            path: audio.path_id,
            position_ms: Math.round(nextPosition),
            ranges,
        };

        localStorage.setItem(storageKey, JSON.stringify(payload));

        try {
            const saved = await postJson(audio.progress_url, payload);
            pendingRangesRef.current = [];
            rangeStartRef.current = Math.round(nextPosition);
            localStorage.removeItem(storageKey);
            setSections((current) =>
                current.map((item) =>
                    item.id === section.id
                        ? { ...item, progress: { ...(item.progress ?? emptyProgress()), ...saved.section } }
                        : item,
                ),
            );
            setFurthestMs(saved.section.furthest_ms);
            setMessage(null);
            if (saved.lesson_completed && !lessonCompleted) {
                onLessonCompleteRef.current?.();
                router.reload();
            }
        } catch {
            setMessage('Progress is saved on this phone and will sync when the signal returns.');
        }
    }

    useEffect(() => {
        if (mode === 'choose' || mode === 'read' || !section) {
            return;
        }

        const timer = window.setInterval(() => {
            const element = audioRef.current;

            if (!element || element.paused) {
                return;
            }

            const current = Math.round(element.currentTime * 1000);
            rememberRange(current);
            setPositionMs(current);
            void saveProgress(current);
        }, 4000);

        return () => window.clearInterval(timer);
    }, [mode, section?.id]);

    useEffect(() => {
        const flush = () => {
            void saveProgress();
        };

        window.addEventListener('online', flush);

        return () => window.removeEventListener('online', flush);
    }, [mode, section?.id]);

    useEffect(() => {
        if (!('mediaSession' in navigator) || !section) {
            return;
        }

        navigator.mediaSession.metadata = new MediaMetadata({
            title: section.title,
            artist: title,
            artwork: section.cover_url
                ? [{ src: section.cover_url, sizes: '512x512', type: 'image/jpeg' }]
                : [],
        });
        navigator.mediaSession.setActionHandler('play', () => {
            void audioRef.current?.play();
        });
        navigator.mediaSession.setActionHandler('pause', () => {
            audioRef.current?.pause();
        });
        navigator.mediaSession.setActionHandler('seekbackward', () => {
            rewind(15000);
        });
        navigator.mediaSession.setActionHandler('seekforward', () => undefined);
        navigator.mediaSession.setActionHandler('nexttrack', () => undefined);
        navigator.mediaSession.setActionHandler('previoustrack', () => {
            rewind(15000);
        });
    }, [section?.id, title]);

    function rewind(amountMs: number) {
        const element = audioRef.current;

        if (!element) {
            return;
        }

        const next = Math.max(0, element.currentTime * 1000 - amountMs);
        element.currentTime = next / 1000;
        resumeMsRef.current = next;
        setPositionMs(next);
    }

    function seekWithinHeard(nextMs: number) {
        const element = audioRef.current;
        const limit = preview ? nextMs : Math.min(nextMs, furthestMs);

        if (!element) {
            return;
        }

        element.currentTime = Math.max(0, limit) / 1000;
        resumeMsRef.current = Math.max(0, limit);
        setPositionMs(Math.max(0, limit));
    }

    function resumeAudio() {
        const element = audioRef.current;

        if (!element || resumeMsRef.current <= 0) {
            return;
        }

        const start = resumeMsRef.current / 1000;

        if (Math.abs(element.currentTime - start) > 0.35) {
            element.currentTime = start;
        }

        setPositionMs(resumeMsRef.current);
    }

    async function downloadSection() {
        if (!section?.audio_url) {
            return;
        }

        const cache = await caches.open('clearedtowork-audio');
        await cache.add(section.audio_url);

        if (section.cover_url) {
            await cache.add(section.cover_url);
        }

        setOfflineNote('This download stays on this phone until the browser clears it.');
    }

    function openRead(from: 'choose' | 'watch') {
        audioRef.current?.pause();
        setPlaying(false);
        setReadFrom(from);
        saveLessonWay(lessonId, 'read');
        setMode('read');
    }

    function applySectionProgress(sectionId: number, next: SectionProgress, lessonDone: boolean) {
        setSections((current) =>
            current.map((item) =>
                item.id === sectionId
                    ? { ...item, progress: { ...(item.progress ?? emptyProgress()), ...next } }
                    : item,
            ),
        );

        if (lessonDone && !lessonCompleted) {
            onLessonCompleteRef.current?.();
            router.reload();
        }
    }

    if (sections.length === 0) {
        return <p className="text-sm text-muted-foreground">This audio lesson has no sections yet.</p>;
    }

    if (!section) {
        return null;
    }

    if (mode === 'choose') {
        if (learner) {
            return (
                <div className="learner-body">
                    <h1 className="learner-title">{title}</h1>
                    <p className="learner-lead">Listen along, or read the lesson.</p>
                    <div className="learner-pick">
                        <button
                            type="button"
                            onClick={() => {
                                saveLessonWay(lessonId, 'watch');
                                setMode('watch');
                            }}
                        >
                            <Headphones className="learner-pick-icon" aria-hidden="true" />
                            <span className="learner-pick-copy">
                                <b>Listen along</b>
                                <span>Play the lesson on screen.</span>
                            </span>
                        </button>
                        <button type="button" onClick={() => openRead('choose')}>
                            <BookOpen className="learner-pick-icon" aria-hidden="true" />
                            <span className="learner-pick-copy">
                                <b>I would rather read it</b>
                                <span>Read each section in turn.</span>
                            </span>
                        </button>
                    </div>
                </div>
            );
        }

        return (
            <div className="grid max-w-xl gap-4 rounded-xl border p-5">
                <p className="text-sm">
                    Choose how to take this lesson. Listen without looking at the phone, watch when you can look at the screen, or read the transcript.
                </p>
                <Button className="min-h-12" onClick={() => setMode('listen')}>
                    Listen without looking
                </Button>
                <Button className="min-h-12" variant="outline" onClick={() => setMode('watch')}>
                    I can look at my phone
                </Button>
                <Button className="min-h-12" variant="outline" onClick={() => openRead('choose')}>
                    Read the transcript
                </Button>
            </div>
        );
    }

    if (mode === 'read') {
        return (
            <>
                <TranscriptReader
                    title={title}
                    audio={audio}
                    preview={preview}
                    learner={learner}
                    lessonCompleted={lessonCompleted}
                    sections={sections}
                    sectionIndex={sectionIndex}
                    readFrom={readFrom}
                    onSectionIndex={(index) => {
                        if (!previewSectionOpen(audio, sections, index)) {
                            setTrialOpen(true);
                            return;
                        }

                        setSectionIndex(index);
                    }}
                    onLeave={() => {
                        if (lessonCompleted || readFrom === 'watch') {
                            saveLessonWay(lessonId, 'watch');
                            setMode('watch');
                            return;
                        }

                        setMode('choose');
                    }}
                    onUpdated={applySectionProgress}
                    onTrialLimit={() => setTrialOpen(true)}
                />
                <TrialPreviewDialog audio={audio} open={trialOpen} onOpenChange={setTrialOpen} />
            </>
        );
    }

    const togglePlay = () => {
        const element = audioRef.current;

        if (!element) {
            return;
        }

        if (element.paused) {
            void element.play();
        } else {
            element.pause();
        }
    };

    const durationMs = section.duration_ms ?? 0;
    const remainingMs = Math.max(0, durationMs - positionMs);
    const playedPercent = durationMs > 0 ? (Math.min(positionMs, durationMs) / durationMs) * 100 : 0;
    const seekBar =
        durationMs > 0 ? (
            <div
                className={learner ? 'learner-audio-seek' : 'grid gap-2 text-sm'}
                style={learner ? { ['--played' as string]: `${playedPercent}%` } : undefined}
            >
                <input
                    type="range"
                    min={0}
                    max={durationMs}
                    step={250}
                    value={Math.min(positionMs, durationMs)}
                    aria-label="Lesson position"
                    aria-valuetext={`${formatTime(positionMs)} played, ${formatTime(remainingMs)} left`}
                    onChange={(event) => seekWithinHeard(Number(event.target.value))}
                />
                <div className={learner ? 'learner-audio-times' : 'flex justify-between text-muted-foreground'}>
                    <span>{formatTime(positionMs)}</span>
                    <span>{formatTime(remainingMs)} left</span>
                </div>
            </div>
        ) : null;

    if (learner) {
        return (
            <div className={mode === 'listen' ? 'learner-audio learner-audio-drive' : 'learner-audio'}>
                <div
                    className="learner-audio-cover"
                    style={section.cover_url ? { backgroundImage: `url(${section.cover_url})` } : undefined}
                >
                    {mode === 'watch' && caption ? (
                        <div className="learner-audio-caption-block">
                            {caption.speaker ? (
                                <p className="learner-audio-speaker">{caption.speaker}</p>
                            ) : null}
                            <CaptionBody content={caption.content} className="learner-audio-caption" />
                        </div>
                    ) : null}
                </div>
                <div className="learner-audio-copy">
                    {section.title !== title ? (
                        <p className="learner-audio-kicker">{title}</p>
                    ) : sections.length > 1 ? (
                        <p className="learner-audio-kicker">
                            Section {sectionIndex + 1} of {sections.length}
                        </p>
                    ) : null}
                    <h1 className="learner-audio-title">{section.title}</h1>
                    {sections.length > 1 && section.title !== title ? (
                        <p className="learner-audio-kicker">
                            Section {sectionIndex + 1} of {sections.length}
                        </p>
                    ) : null}
                    {mode === 'listen' ? (
                        <p>Anything you need to see waits until you are parked.</p>
                    ) : null}
                </div>
                {seekBar}
                <audio
                    ref={audioRef}
                    src={section.audio_url ?? undefined}
                    preload="auto"
                    onLoadedMetadata={resumeAudio}
                    onRateChange={() => {
                        if (audioRef.current && audioRef.current.playbackRate !== 1) {
                            audioRef.current.playbackRate = 1;
                        }
                    }}
                    onPlay={() => {
                        setPlaying(true);
                        if (audioRef.current) {
                            audioRef.current.playbackRate = 1;
                        }
                        rangeStartRef.current = Math.round((audioRef.current?.currentTime ?? 0) * 1000);
                    }}
                    onPause={() => {
                        setPlaying(false);
                        const current = Math.round((audioRef.current?.currentTime ?? 0) * 1000);
                        rememberRange(current);
                        void saveProgress(current);
                    }}
                    onTimeUpdate={() => {
                        const element = audioRef.current;

                        if (!element) {
                            return;
                        }

                        const current = Math.round(element.currentTime * 1000);

                        if (previewReached(audio, sections, sectionIndex, current)) {
                            const limit = audio.trial_preview?.limit_ms ?? current;
                            const allowed = Math.max(0, limit - elapsedBefore(sections, sectionIndex));
                            element.pause();
                            element.currentTime = allowed / 1000;
                            setPositionMs(allowed);
                            setTrialOpen(true);
                            return;
                        }

                        if (!preview && current > furthestMs + 1500) {
                            element.currentTime = furthestMs / 1000;
                            return;
                        }

                        rememberRange(current);
                        resumeMsRef.current = current;
                        setPositionMs(current);
                        setFurthestMs((value) => Math.max(value, current));
                    }}
                    onEnded={() => {
                        setPlaying(false);
                        const duration = Math.round((audioRef.current?.duration ?? 0) * 1000);
                        rememberRange(duration);
                        void saveProgress(duration);

                        if (
                            audio.trial_preview &&
                            (previewReached(audio, sections, sectionIndex, duration) ||
                                sectionIndex >= sections.length - 1 ||
                                !previewSectionOpen(audio, sections, sectionIndex + 1))
                        ) {
                            setTrialOpen(true);
                            return;
                        }

                        if (mode === 'listen' && sectionIndex < sections.length - 1) {
                            setSectionIndex((value) => value + 1);
                            window.setTimeout(() => {
                                void audioRef.current?.play().catch(() => {
                                    setMessage('Play the next section when you are ready. Finish the earlier section when parked.');
                                });
                            }, 250);
                        } else if (mode === 'listen') {
                            setParkedOpen(true);
                        }
                    }}
                />
                <TrialPreviewDialog audio={audio} open={trialOpen} onOpenChange={setTrialOpen} />
                {!lessonCompleted &&
                    section.phone_needed &&
                    !progress?.phone_needed_viewed &&
                    (parkedOpen || progress?.completed || (mode === 'watch' && section.duration_ms !== null && furthestMs >= section.duration_ms * 0.98)) && (
                    <div className="learner-audio-finish">
                        <ParkedSection
                            section={section}
                            audio={audio}
                            preview={preview}
                            learner
                            showTranscript={false}
                            onUpdated={(next) => {
                                setSections((current) =>
                                    current.map((item) => (item.id === section.id ? { ...item, progress: next } : item)),
                                );
                            }}
                            onLessonComplete={() => onLessonCompleteRef.current?.()}
                        />
                    </div>
                )}
                <div className={mode === 'watch' ? 'learner-audio-controls learner-audio-controls-follow' : 'learner-audio-controls'}>
                    <button type="button" onClick={() => rewind(15000)}>
                        <RotateCcw className="size-5" aria-hidden="true" />
                        Back 15 sec
                    </button>
                    <button type="button" className="learner-audio-play" onClick={togglePlay}>
                        {playing ? (
                            <Pause className="size-5" fill="currentColor" aria-hidden="true" />
                        ) : (
                            <Play className="size-5" fill="currentColor" aria-hidden="true" />
                        )}
                        {playing ? 'Pause' : 'Play'}
                    </button>
                </div>
                {mode === 'watch' && (
                    <button
                        type="button"
                        className="learner-audio-read"
                        onClick={() => {
                            saveLessonWay(lessonId, 'watch');
                            openRead('watch');
                        }}
                    >
                        <BookOpen className="size-5" aria-hidden="true" />
                        Read this section
                    </button>
                )}
                {message && <p className="px-5 pb-4 text-center">{message}</p>}
            </div>
        );
    }

    return (
        <div className="grid max-w-xl gap-4">
            <div className="relative overflow-hidden rounded-xl border bg-black text-white">
                {section.cover_url ? (
                    <img src={section.cover_url} alt="" className="aspect-video w-full object-cover" />
                ) : (
                    <div className="flex aspect-video items-center justify-center bg-neutral-900 px-6 text-center">
                        {section.title}
                    </div>
                )}
                {mode === 'watch' && captionsOn && caption ? (
                    <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center gap-2 px-6 text-center text-white [text-shadow:0_2px_18px_rgba(0,0,0,0.55)]">
                        {caption.speaker ? (
                            <p className="text-sm font-semibold tracking-[0.14em] text-white/80 uppercase">
                                {caption.speaker}
                            </p>
                        ) : null}
                        <CaptionBody
                            content={caption.content}
                            className="text-3xl leading-tight font-bold tracking-tight sm:text-4xl"
                        />
                    </div>
                ) : null}
            </div>

            <div>
                <p className="font-medium">{section.title}</p>
                <p className="text-sm text-muted-foreground">
                    Section {sectionIndex + 1} of {sections.length}
                </p>
            </div>

            <audio
                ref={audioRef}
                src={section.audio_url ?? undefined}
                preload="auto"
                onLoadedMetadata={resumeAudio}
                onRateChange={() => {
                    if (audioRef.current && audioRef.current.playbackRate !== 1) {
                        audioRef.current.playbackRate = 1;
                    }
                }}
                onPlay={() => {
                    setPlaying(true);
                    if (audioRef.current) {
                        audioRef.current.playbackRate = 1;
                    }
                    rangeStartRef.current = Math.round((audioRef.current?.currentTime ?? 0) * 1000);
                }}
                onPause={() => {
                    setPlaying(false);
                    const current = Math.round((audioRef.current?.currentTime ?? 0) * 1000);
                    rememberRange(current);
                    void saveProgress(current);
                }}
                onTimeUpdate={() => {
                    const element = audioRef.current;

                    if (!element) {
                        return;
                    }

                    const current = Math.round(element.currentTime * 1000);

                    if (previewReached(audio, sections, sectionIndex, current)) {
                        const limit = audio.trial_preview?.limit_ms ?? current;
                        const allowed = Math.max(0, limit - elapsedBefore(sections, sectionIndex));
                        element.pause();
                        element.currentTime = allowed / 1000;
                        setPositionMs(allowed);
                        setTrialOpen(true);
                        return;
                    }

                    if (!preview && current > furthestMs + 1500) {
                        element.currentTime = furthestMs / 1000;
                        return;
                    }

                    rememberRange(current);
                    resumeMsRef.current = current;
                    setPositionMs(current);
                    setFurthestMs((value) => Math.max(value, current));
                }}
                onEnded={() => {
                    setPlaying(false);
                    const duration = Math.round((audioRef.current?.duration ?? 0) * 1000);
                    rememberRange(duration);
                    void saveProgress(duration);

                        if (
                            audio.trial_preview &&
                            (previewReached(audio, sections, sectionIndex, duration) ||
                                sectionIndex >= sections.length - 1 ||
                                !previewSectionOpen(audio, sections, sectionIndex + 1))
                        ) {
                            setTrialOpen(true);
                            return;
                        }

                        if (mode === 'listen' && sectionIndex < sections.length - 1) {
                        setSectionIndex((value) => value + 1);
                        window.setTimeout(() => {
                            void audioRef.current?.play().catch(() => {
                                setMessage('Play the next section when you are ready. Finish the earlier section when parked.');
                            });
                        }, 250);
                    } else if (mode === 'listen') {
                        setParkedOpen(true);
                    }
                }}
            />

            <div className="flex flex-wrap gap-3">
                <Button
                    className={learner ? 'learner-btn' : 'min-h-12'}
                    onClick={() => {
                        const element = audioRef.current;

                        if (!element) {
                            return;
                        }

                        if (element.paused) {
                            void element.play();
                        } else {
                            element.pause();
                        }
                    }}
                >
                    {playing ? 'Pause' : 'Play'}
                </Button>
                <Button className={learner ? 'learner-btn learner-btn-outline' : 'min-h-12'} variant="outline" onClick={() => rewind(15000)}>
                    Back 15 seconds
                </Button>
            </div>

            {seekBar}

            {mode === 'watch' && (
                <div className="flex flex-wrap gap-3">
                    <Button variant="outline" className="min-h-11 w-fit" onClick={() => setCaptionsOn((value) => !value)}>
                        {captionsOn ? 'Turn captions off' : 'Turn captions on'}
                    </Button>
                    <Button variant="outline" className="min-h-11 w-fit" onClick={() => openRead('watch')}>
                        Read this section
                    </Button>
                </div>
            )}

            {mode === 'listen' && parked.length > 0 && (
                <div className="rounded-xl border p-4">
                    <p className="font-medium">Finish when parked</p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Anything you need to see waits here. The next audio section can still play.
                    </p>
                    <Button className="mt-3 min-h-11" variant="outline" onClick={() => setParkedOpen(true)}>
                        Open parked items
                    </Button>
                </div>
            )}

            {(mode === 'watch' || parkedOpen) && (
                <ParkedSection
                    section={section}
                    audio={audio}
                    preview={preview}
                    onUpdated={(next) => {
                        setSections((current) =>
                            current.map((item) => (item.id === section.id ? { ...item, progress: next } : item)),
                        );
                    }}
                />
            )}

            <div className="flex flex-wrap gap-3">
                <Button
                    variant="outline"
                    className="min-h-11"
                    disabled={sectionIndex === 0}
                    onClick={() => setSectionIndex((value) => Math.max(0, value - 1))}
                >
                    Previous section
                </Button>
                <Button
                    variant="outline"
                    className="min-h-11"
                    disabled={sectionIndex >= sections.length - 1}
                    onClick={() => {
                        if (!previewSectionOpen(audio, sections, sectionIndex + 1)) {
                            setTrialOpen(true);
                            return;
                        }

                        setSectionIndex((value) => Math.min(sections.length - 1, value + 1));
                    }}
                >
                    Next section
                </Button>
                {!audio.trial_preview && (
                    <Button variant="outline" className="min-h-11" onClick={() => void downloadSection()}>
                        Download this section
                    </Button>
                )}
            </div>
            <TrialPreviewDialog audio={audio} open={trialOpen} onOpenChange={setTrialOpen} />

            {message && <p className="text-sm">{message}</p>}
            {offlineNote && <p className="text-sm text-muted-foreground">{offlineNote}</p>}
            {progress?.completed && <p className="text-sm">This section is done.</p>}
        </div>
    );
}

function TranscriptReader({
    title,
    audio,
    preview,
    learner,
    lessonCompleted,
    sections,
    sectionIndex,
    readFrom,
    onSectionIndex,
    onLeave,
    onUpdated,
    onTrialLimit,
}: {
    title: string;
    audio: AudioPayload;
    preview: boolean;
    learner: boolean;
    lessonCompleted: boolean;
    sections: AudioSectionPayload[];
    sectionIndex: number;
    readFrom: 'choose' | 'watch';
    onSectionIndex: (index: number) => void;
    onLeave: () => void;
    onUpdated: (sectionId: number, progress: SectionProgress, lessonDone: boolean) => void;
    onTrialLimit: () => void;
}) {
    const boxRef = useRef<HTMLDivElement | null>(null);
    const [fontScale, setFontScale] = useState(1);
    const [reachedEnd, setReachedEnd] = useState(false);
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<string | null>(null);
    const section = sections[sectionIndex] ?? null;
    const progress = section?.progress;
    const transcriptReady = section ? hasTranscript(section) : false;
    const confirmed = Boolean(progress?.transcript_confirmed);
    const needsView = Boolean(section?.phone_needed && !progress?.phone_needed_viewed);
    const canMoveFreely = preview || !audio.can_track;
    const canGoNext =
        sectionIndex < sections.length - 1 && (canMoveFreely || confirmed);
    const readLimitReached = Boolean(
        audio.trial_preview &&
            elapsedBefore(sections, sectionIndex) + (section?.duration_ms ?? 0) >= audio.trial_preview.limit_ms,
    ) || Boolean(audio.trial_preview && sectionIndex >= sections.length - 1);
    const leaveLabel = lessonCompleted || readFrom === 'watch' ? 'Back to listening' : 'Choose another way';

    useEffect(() => {
        setReachedEnd(false);
        setNote(null);
        const box = boxRef.current;

        if (!box) {
            return;
        }

        box.scrollTop = 0;
        const frame = window.requestAnimationFrame(() => {
            if (box.scrollHeight <= box.clientHeight + 24) {
                setReachedEnd(true);
            }
        });

        return () => window.cancelAnimationFrame(frame);
    }, [section?.id, fontScale]);

    function markIfAtEnd(box: HTMLDivElement) {
        if (box.scrollTop + box.clientHeight >= box.scrollHeight - 24) {
            setReachedEnd(true);
        }
    }

    function keepReading() {
        const box = boxRef.current;

        if (!box) {
            return;
        }

        if (box.scrollTop + box.clientHeight >= box.scrollHeight - 24) {
            setReachedEnd(true);
            return;
        }

        box.scrollBy({ top: box.clientHeight * 0.8, behavior: 'smooth' });
    }

    function goToNextUnfinished(fromIndex: number, updated: AudioSectionPayload[]) {
        const nextIndex = updated.findIndex(
            (item, index) => index > fromIndex && !item.progress?.completed,
        );

        if (nextIndex >= 0) {
            onSectionIndex(nextIndex);
            return;
        }

        if (fromIndex < updated.length - 1) {
            onSectionIndex(fromIndex + 1);
        }
    }

    async function confirmRead() {
        if (!section || preview || !audio.can_track || !transcriptReady) {
            return;
        }

        setBusy(true);

        try {
            const saved = await postJson(audio.transcript_url, {
                section_id: section.id,
                path: audio.path_id,
            });
            const nextProgress = { ...(progress ?? emptyProgress()), ...saved.section };
            const updated = sections.map((item) =>
                item.id === section.id ? { ...item, progress: nextProgress } : item,
            );
            onUpdated(section.id, nextProgress, Boolean(saved.lesson_completed) && !lessonCompleted);

            if (!section.phone_needed || nextProgress.phone_needed_viewed || nextProgress.completed) {
                goToNextUnfinished(sectionIndex, updated);
            }
        } catch {
            setNote('The written text could not be confirmed. Try again.');
        } finally {
            setBusy(false);
        }
    }

    async function confirmViewed() {
        if (!section || preview || !audio.can_track || !section.phone_needed) {
            return;
        }

        setBusy(true);

        try {
            const saved = await postJson(audio.viewed_url, {
                section_id: section.id,
                path: audio.path_id,
            });
            const nextProgress = { ...(progress ?? emptyProgress()), ...saved.section };
            const updated = sections.map((item) =>
                item.id === section.id ? { ...item, progress: nextProgress } : item,
            );
            onUpdated(section.id, nextProgress, Boolean(saved.lesson_completed) && !lessonCompleted);

            if (nextProgress.completed || nextProgress.transcript_confirmed) {
                goToNextUnfinished(sectionIndex, updated);
            }
        } catch {
            setNote('This section could not be marked as viewed. Try again.');
        } finally {
            setBusy(false);
        }
    }

    if (!section) {
        return null;
    }

    const marks = (
        <div className={learner ? 'learner-progress learner-transcript-marks' : 'flex gap-1.5'} aria-hidden="true">
            {sections.map((item) => (
                <span
                    key={item.id}
                    className={
                        learner
                            ? item.progress?.completed || item.progress?.transcript_confirmed
                                ? 'on'
                                : undefined
                            : `h-1.5 flex-1 rounded-full ${
                                  item.progress?.completed || item.progress?.transcript_confirmed
                                      ? 'bg-primary'
                                      : 'bg-muted'
                              }`
                    }
                />
            ))}
        </div>
    );

    const readingBox = (
        <div
            ref={boxRef}
            className={learner ? 'learner-transcript-box' : 'max-h-[28rem] overflow-y-auto rounded-xl border bg-white p-5 leading-7'}
            style={learner ? { ['--learner-fs' as string]: fontScale } : undefined}
            onScroll={(event) => markIfAtEnd(event.currentTarget)}
            tabIndex={0}
        >
            {section.phone_needed && section.cover_url && (
                <img
                    src={section.cover_url}
                    alt={section.title}
                    className={learner ? 'learner-transcript-cover' : 'mb-4 w-full rounded-lg object-cover'}
                />
            )}
            {transcriptReady ? (
                <TranscriptContent text={section.transcript} html={section.transcript_html} />
            ) : (
                <p>The written text is not ready yet.</p>
            )}
            {section.phone_needed && (
                <div className="mt-5">
                    {learner ? (
                        <button
                            type="button"
                            className="learner-btn learner-btn-outline"
                            disabled={preview || !audio.can_track || progress?.phone_needed_viewed || busy}
                            onClick={() => void confirmViewed()}
                        >
                            {progress?.phone_needed_viewed ? 'Section viewed' : 'I have viewed this section'}
                        </button>
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            disabled={preview || !audio.can_track || progress?.phone_needed_viewed || busy}
                            onClick={() => void confirmViewed()}
                        >
                            {progress?.phone_needed_viewed ? 'Section viewed' : 'I have viewed this section'}
                        </Button>
                    )}
                </div>
            )}
        </div>
    );

    const primaryLabel = !reachedEnd
        ? 'Keep reading'
        : audio.trial_preview
          ? readLimitReached || sectionIndex >= sections.length - 1
            ? 'Trial preview'
            : 'Next section'
          : confirmed
            ? needsView
                ? 'View this section to continue'
                : canGoNext
                  ? 'Next section'
                  : 'Text confirmed'
            : 'I have read this';

    function onPrimary() {
        if (!reachedEnd) {
            keepReading();
            return;
        }

        if (audio.trial_preview) {
            if (readLimitReached || sectionIndex >= sections.length - 1) {
                onTrialLimit();
                return;
            }

            onSectionIndex(sectionIndex + 1);
            return;
        }

        if (!confirmed) {
            void confirmRead();
            return;
        }

        if (canGoNext && !needsView) {
            onSectionIndex(sectionIndex + 1);
        }
    }

    const primaryDisabled =
        busy ||
        (!audio.trial_preview && reachedEnd && !confirmed && (preview || !audio.can_track || !transcriptReady)) ||
        (!audio.trial_preview && reachedEnd && confirmed && needsView) ||
        (!audio.trial_preview && reachedEnd && confirmed && !canGoNext);

    if (learner) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <div className="learner-transcript-meta">
                    <p>
                        Section {sectionIndex + 1} of {sections.length}
                    </p>
                    <button type="button" onClick={() => setFontScale((value) => nextFontScale(value))}>
                        {fontScale > 1.2 ? 'Normal text' : 'Bigger text'}
                    </button>
                </div>
                {marks}
                <div className="learner-body learner-read learner-transcript">
                    <h1 className="learner-title">{title}</h1>
                    <h2>{section.title}</h2>
                    {readingBox}
                    {note && <p className="mt-3">{note}</p>}
                </div>
                <div className="learner-act">
                    {!(lessonCompleted && confirmed) && (
                        <button
                            type="button"
                            className="learner-btn"
                            disabled={primaryDisabled}
                            onClick={onPrimary}
                        >
                            {primaryLabel}
                        </button>
                    )}
                    {sections.length > 1 && (
                        <div className="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                className="learner-btn learner-btn-outline"
                                disabled={sectionIndex === 0}
                                onClick={() => onSectionIndex(sectionIndex - 1)}
                            >
                                Previous section
                            </button>
                            <button
                                type="button"
                                className="learner-btn learner-btn-outline"
                                disabled={!canGoNext && !readLimitReached}
                                onClick={() => {
                                    if (readLimitReached || !previewSectionOpen(audio, sections, sectionIndex + 1)) {
                                        onTrialLimit();
                                        return;
                                    }

                                    onSectionIndex(sectionIndex + 1);
                                }}
                            >
                                Next section
                            </button>
                        </div>
                    )}
                    <button type="button" className="learner-btn learner-btn-outline" onClick={onLeave}>
                        {leaveLabel}
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div className="grid max-w-xl gap-4">
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground">
                    Section {sectionIndex + 1} of {sections.length}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    onClick={() => setFontScale((value) => nextFontScale(value))}
                >
                    {fontScale > 1.2 ? 'Normal text' : 'Bigger text'}
                </Button>
            </div>
            {marks}
            <div>
                <h2 className="text-xl font-medium">{title}</h2>
                <p className="mt-1 font-medium">{section.title}</p>
            </div>
            <div style={{ fontSize: `${fontScale}rem` }}>{readingBox}</div>
            {note && <p className="text-sm">{note}</p>}
            <div className="flex flex-wrap gap-3">
                <Button type="button" className="min-h-12" disabled={primaryDisabled} onClick={onPrimary}>
                    {primaryLabel}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    disabled={sectionIndex === 0}
                    onClick={() => onSectionIndex(sectionIndex - 1)}
                >
                    Previous section
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    disabled={!canGoNext && !readLimitReached}
                    onClick={() => {
                        if (readLimitReached || !previewSectionOpen(audio, sections, sectionIndex + 1)) {
                            onTrialLimit();
                            return;
                        }

                        onSectionIndex(sectionIndex + 1);
                    }}
                >
                    Next section
                </Button>
                <Button type="button" variant="outline" className="min-h-11" onClick={onLeave}>
                    {leaveLabel}
                </Button>
            </div>
        </div>
    );
}

function storageKeyFor(pathId: number | null, sectionId: number): string {
    return `audio-progress:${pathId}:${sectionId}`;
}

function TrialPreviewDialog({
    audio,
    open,
    onOpenChange,
}: {
    audio: AudioPayload;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const preview = audio.trial_preview;

    if (!preview) {
        return null;
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Trial preview</DialogTitle>
                    <DialogDescription>
                        Only 2 minutes of audio and script are included in the trial.
                        {preview.can_upgrade
                            ? ' Upgrade to open the rest of this lesson.'
                            : ' The rest of this lesson opens after the company upgrades.'}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    {preview.can_upgrade && preview.upgrade_url ? (
                        <Button asChild className="min-h-11">
                            <a href={preview.upgrade_url}>Upgrade</a>
                        </Button>
                    ) : (
                        <Button type="button" className="min-h-11" onClick={() => onOpenChange(false)}>
                            Close
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function readStoredRanges(pathId: number | null, sectionId: number): Array<[number, number]> {
    const raw = localStorage.getItem(storageKeyFor(pathId, sectionId));

    if (!raw) {
        return [];
    }

    try {
        const parsed = JSON.parse(raw) as { ranges?: Array<[number, number]> };

        return Array.isArray(parsed.ranges) ? parsed.ranges : [];
    } catch {
        return [];
    }
}

function emptyProgress(): SectionProgress {
    return {
        position_ms: 0,
        furthest_ms: 0,
        transcript_confirmed: false,
        phone_needed_viewed: false,
        completed: false,
    };
}

function ParkedSection({
    section,
    audio,
    preview,
    learner = false,
    showTranscript = true,
    onUpdated,
    onLessonComplete,
}: {
    section: AudioSectionPayload;
    audio: AudioPayload;
    preview: boolean;
    learner?: boolean;
    showTranscript?: boolean;
    onUpdated: (progress: SectionProgress) => void;
    onLessonComplete?: () => void;
}) {
    async function send(url: string, body: Record<string, unknown>) {
        if (preview || !audio.can_track) {
            return;
        }

        if (url === audio.transcript_url && !hasTranscript(section)) {
            return;
        }

        const saved = await postJson(url, { ...body, section_id: section.id, path: audio.path_id });
        onUpdated({ ...emptyProgress(), ...saved.section });

        if (saved.lesson_completed) {
            onLessonComplete?.();
            router.reload();
        }

        return saved;
    }

    return (
        <div className={learner ? 'grid gap-3' : 'grid gap-4 rounded-xl border p-4'}>
            {showTranscript && hasTranscript(section) && (
                <div>
                    <p className="font-medium">Transcript</p>
                    <TranscriptContent
                        text={section.transcript}
                        html={section.transcript_html}
                        className={learner ? 'mt-2' : 'mt-2 text-sm'}
                    />
                    {learner ? (
                        <button
                            type="button"
                            className="learner-btn learner-btn-outline mt-3"
                            onClick={() => void send(audio.transcript_url, {})}
                        >
                            I have read the transcript
                        </button>
                    ) : (
                        <Button
                            className="mt-3 min-h-11"
                            variant="outline"
                            onClick={() => void send(audio.transcript_url, {})}
                        >
                            I have read the transcript
                        </Button>
                    )}
                </div>
            )}
            {section.phone_needed &&
                (learner ? (
                    <button
                        type="button"
                        className="learner-btn learner-btn-outline"
                        onClick={() => void send(audio.viewed_url, {})}
                    >
                        I have viewed this section
                    </button>
                ) : (
                    <Button className="min-h-11" variant="outline" onClick={() => void send(audio.viewed_url, {})}>
                        I have viewed this section
                    </Button>
                ))}
        </div>
    );
}

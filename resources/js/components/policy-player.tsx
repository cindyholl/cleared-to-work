import { Form, Link, router } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import SignaturePad from '@/components/signature-pad';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

export type PolicyPayload = {
    can_track: boolean;
    path_id: number | null;
    account_name: string | null;
    reached_end: boolean;
    signed: boolean;
    lesson_done?: boolean;
    signed_name: string | null;
    signed_at: string | null;
    signature_url: string | null;
    read_url: string;
    sign_url: string;
    can_manage: boolean;
};

export default function PolicyPlayer({
    body,
    html,
    policy,
    learner = false,
    backHref,
    backLabel,
    place,
    title,
    nextHref,
    footer,
}: {
    body: string | null;
    html: string | null;
    policy: PolicyPayload;
    learner?: boolean;
    backHref?: string;
    backLabel?: string;
    place?: string | null;
    footer?: ReactNode;
    title?: string;
    nextHref?: string | null;
}) {
    const boxRef = useRef<HTMLDivElement | null>(null);
    const learnerBodyRef = useRef<HTMLDivElement | null>(null);
    const finished = policy.signed || Boolean(policy.lesson_done);
    const [reachedEnd, setReachedEnd] = useState(policy.reached_end || finished);
    const [signature, setSignature] = useState<string | null>(null);
    const markedRef = useRef(policy.reached_end || finished);

    function markReached() {
        if (markedRef.current || !policy.can_track) {
            setReachedEnd(true);
            return;
        }

        markedRef.current = true;
        setReachedEnd(true);
        router.post(
            policy.path_id ? `${policy.read_url}?path=${policy.path_id}` : policy.read_url,
            {},
            { preserveScroll: true },
        );
    }

    useEffect(() => {
        const box = learner ? learnerBodyRef.current : boxRef.current;

        if (!box) {
            return;
        }

        if (box.scrollHeight <= box.clientHeight + 4) {
            markReached();
        }
    }, [body, html, learner]);

    const wording = (
        <div
            ref={boxRef}
            className={
                learner
                    ? 'terms-content text-lg'
                    : 'terms-content max-h-80 overflow-y-auto rounded-xl border p-5 text-sm'
            }
            onScroll={
                learner
                    ? undefined
                    : (event) => {
                          const box = event.currentTarget;

                          if (box.scrollTop + box.clientHeight >= box.scrollHeight - 8) {
                              markReached();
                          }
                      }
            }
        >
            {html ? (
                <div dangerouslySetInnerHTML={{ __html: html }} />
            ) : (
                <p className="whitespace-pre-wrap">{body ?? 'This policy has no wording yet.'}</p>
            )}
        </div>
    );

    const signBlock = policy.signed ? (
        <div className={learner ? 'mt-8 grid gap-2' : 'grid gap-2 rounded-xl border p-5 text-sm'}>
            <p className="font-medium">Signed by {policy.signed_name}</p>
            {policy.signed_at && <p>Signed {policy.signed_at}</p>}
            {policy.signature_url && (
                <img
                    src={policy.signature_url}
                    alt="Drawn signature"
                    className="h-24 w-auto rounded-md border bg-white"
                />
            )}
        </div>
    ) : policy.lesson_done ? (
        <p className={learner ? 'mt-8 text-lg' : 'text-sm'}>This lesson is done.</p>
    ) : (
        <Form
            action={
                policy.path_id
                    ? `${policy.sign_url}?path=${policy.path_id}`
                    : policy.sign_url
            }
            method="post"
            className={learner ? 'mt-8 grid gap-3' : 'grid gap-3 rounded-xl border p-5'}
        >
            {({ processing, errors }) => (
                <>
                    <div className={learner ? 'grid gap-1 text-lg' : 'grid gap-1 text-sm'}>
                        <p>Sign below to confirm you read this policy.</p>
                        {policy.account_name && (
                            <p>This signature is for {policy.account_name}.</p>
                        )}
                    </div>
                    <SignaturePad
                        disabled={!reachedEnd || !policy.can_track}
                        onChange={setSignature}
                    />
                    <input type="hidden" name="signature" value={signature ?? ''} />
                    <InputError message={errors.signature} />
                    <button
                        type="submit"
                        className={learner ? 'learner-btn' : undefined}
                        disabled={
                            processing ||
                            !reachedEnd ||
                            !policy.can_track ||
                            !signature
                        }
                    >
                        {processing && <Spinner />}
                        Sign this policy
                    </button>
                </>
            )}
        </Form>
    );

    if (learner) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <header className="learner-top">
                    <Link href={backHref ?? '#'}>
                        <ChevronLeft className="size-6" />
                        {backLabel ?? 'Back'}
                    </Link>
                    {place && <span>{place}</span>}
                </header>
                <div
                    ref={learnerBodyRef}
                    className="learner-body"
                    onScroll={(event) => {
                        const box = event.currentTarget;

                        if (box.scrollTop + box.clientHeight >= box.scrollHeight - 24) {
                            markReached();
                        }
                    }}
                >
                    <h1 className="learner-title">{title}</h1>
                    <div className="mt-5">{wording}</div>
                    {reachedEnd ? signBlock : (
                        <p className="learner-lead">Keep reading to the end, then sign.</p>
                    )}
                    {finished && (
                        <div className="mt-8 grid gap-3">
                            {footer}
                            {nextHref && (
                                <Link href={nextHref} className="learner-btn">
                                    Next lesson
                                </Link>
                            )}
                            <Link href={backHref ?? '#'} className="learner-btn learner-btn-outline">
                                Back to {backLabel ?? 'Back'}
                            </Link>
                        </div>
                    )}
                </div>
                {!reachedEnd && (
                    <div className="learner-act">
                        <button
                            type="button"
                            className="learner-btn"
                            onClick={() => {
                                const box = learnerBodyRef.current;

                                if (!(box instanceof HTMLElement)) {
                                    return;
                                }

                                if (box.scrollTop + box.clientHeight >= box.scrollHeight - 24) {
                                    markReached();
                                    return;
                                }

                                box.scrollBy({ top: box.clientHeight * 0.8, behavior: 'smooth' });
                            }}
                        >
                            Keep reading
                        </button>
                    </div>
                )}
            </div>
        );
    }

    return (
        <div className="grid max-w-2xl gap-4">
            <div
                ref={boxRef}
                className="terms-content max-h-80 overflow-y-auto rounded-xl border p-5 text-sm"
                onScroll={(event) => {
                    const box = event.currentTarget;

                    if (box.scrollTop + box.clientHeight >= box.scrollHeight - 8) {
                        markReached();
                    }
                }}
            >
                {html ? (
                    <div dangerouslySetInnerHTML={{ __html: html }} />
                ) : (
                    <p className="whitespace-pre-wrap">{body ?? 'This policy has no wording yet.'}</p>
                )}
            </div>
            {!reachedEnd && (
                <p className="text-sm text-muted-foreground">
                    Scroll to the end of the policy to sign.
                </p>
            )}
            {policy.signed ? (
                <div className="grid gap-2 rounded-xl border p-5 text-sm">
                    <p className="font-medium">Signed by {policy.signed_name}</p>
                    {policy.signed_at && <p>Signed {policy.signed_at}</p>}
                    {policy.signature_url && (
                        <img
                            src={policy.signature_url}
                            alt="Drawn signature"
                            className="h-24 w-auto rounded-md border bg-white"
                        />
                    )}
                </div>
            ) : policy.lesson_done ? (
                <p className="text-sm">This lesson is done.</p>
            ) : (
                <Form
                    action={
                        policy.path_id
                            ? `${policy.sign_url}?path=${policy.path_id}`
                            : policy.sign_url
                    }
                    method="post"
                    className="grid gap-3 rounded-xl border p-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1 text-sm">
                                <p>Sign below to confirm you read this policy.</p>
                                {policy.account_name && (
                                    <p>This signature is for {policy.account_name}.</p>
                                )}
                            </div>
                            <SignaturePad
                                disabled={!reachedEnd || !policy.can_track}
                                onChange={setSignature}
                            />
                            <input type="hidden" name="signature" value={signature ?? ''} />
                            <InputError message={errors.signature} />
                            <Button
                                type="submit"
                                className="min-h-11 w-fit"
                                disabled={
                                    processing ||
                                    !reachedEnd ||
                                    !policy.can_track ||
                                    !signature
                                }
                            >
                                {processing && <Spinner />}
                                Sign this policy
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </div>
    );
}

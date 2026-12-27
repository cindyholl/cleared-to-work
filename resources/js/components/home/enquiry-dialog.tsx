import { Form } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/enquiries';

type EnquiryDialogProps = {
    open: boolean;
    source: string;
    email: string;
    sent: boolean;
    onOpenChange: (open: boolean) => void;
};

export function EnquiryDialog({
    open,
    source,
    email,
    sent,
    onOpenChange,
}: EnquiryDialogProps) {
    const [showThanks, setShowThanks] = useState(false);

    useEffect(() => {
        if (sent) {
            setShowThanks(true);
        }
    }, [sent]);

    useEffect(() => {
        if (!open) {
            setShowThanks(false);
        }
    }, [open]);

    const closeDialog = () => {
        onOpenChange(false);
        setShowThanks(false);
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                onOpenChange(next);
                if (!next) {
                    setShowThanks(false);
                }
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {showThanks ? 'Thanks, we have your enquiry' : 'Ask about ClearedToWork'}
                    </DialogTitle>
                    <DialogDescription>
                        {showThanks
                            ? 'We will reply by email. This does not create an account.'
                            : 'Tell us a little about your company. We will reply by email. This does not create an account.'}
                    </DialogDescription>
                </DialogHeader>

                {showThanks ? (
                    <Button type="button" onClick={closeDialog}>
                        Close
                    </Button>
                ) : (
                    <Form
                        {...store.form()}
                        resetOnSuccess
                        options={{ preserveScroll: true }}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input type="hidden" name="source" value={source} />
                                <div className="hidden" aria-hidden="true">
                                    <Label htmlFor="website">Website</Label>
                                    <Input
                                        id="website"
                                        name="website"
                                        tabIndex={-1}
                                        autoComplete="off"
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="enquiry-name">Your name</Label>
                                    <Input
                                        id="enquiry-name"
                                        name="name"
                                        required
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="enquiry-company">Company name</Label>
                                    <Input
                                        id="enquiry-company"
                                        name="company"
                                        required
                                        autoComplete="organization"
                                    />
                                    <InputError message={errors.company} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="enquiry-email">Work email</Label>
                                    <Input
                                        id="enquiry-email"
                                        type="email"
                                        name="email"
                                        required
                                        key={email}
                                        defaultValue={email}
                                        autoComplete="email"
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="enquiry-message">
                                        Message <span className="font-normal text-muted-foreground">(optional)</span>
                                    </Label>
                                    <textarea
                                        id="enquiry-message"
                                        name="message"
                                        rows={4}
                                        className="border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 min-h-24 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] md:text-sm"
                                    />
                                    <InputError message={errors.message} />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Send enquiry
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

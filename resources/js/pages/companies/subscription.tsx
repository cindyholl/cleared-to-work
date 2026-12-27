import { Form, Head, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    index as companiesIndex,
    show as companyShow,
} from '@/routes/companies';
import {
    portal,
    seats,
    show as subscriptionShow,
    yearly,
} from '@/routes/companies/subscription';
import { reduce as reduceSeats } from '@/routes/companies/subscription/seats';
import {
    plan as updatePlan,
    seats as grantSeats,
} from '@/routes/companies/billing';

type PaymentRow = {
    id: number;
    kind: string;
    status: string;
    amount: string;
    quantity: number;
    reason: string | null;
    paid_at: string | null;
};

type BillingSummary = {
    plan: string;
    plan_label: string;
    billing_status: string;
    billing_status_label: string;
    renewal_date: string | null;
    trial_ends_at: string | null;
    yearly_fee: string;
    seat_fee: string;
    seats_paid: number;
    seats_used: number;
    seats_held: number;
    seats_free: number;
    seats_minimum: number;
    can_invite: boolean;
    stripe_ready: boolean;
};

type SubscriptionProps = {
    company: {
        name: string;
        subdomain: string;
    };
    billing: BillingSummary;
    canManagePlan: boolean;
    hasStripeCustomer: boolean;
    localCheckout: boolean;
    payments: PaymentRow[];
};

export default function CompanySubscription({
    company,
    billing,
    canManagePlan,
    hasStripeCustomer,
    localCheckout,
    payments,
}: SubscriptionProps) {
    const { flash } = usePage<{
        flash?: { billingNotice?: string | null };
    }>().props;

    return (
        <>
            <Head title={`Subscription for ${company.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Subscription"
                    description={`Yearly fee and employee seats for ${company.name}. Card details stay with Stripe.`}
                />

                {flash?.billingNotice && (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        {flash.billingNotice}
                    </p>
                )}

                {(billing.billing_status === 'trial' ||
                    billing.billing_status === 'trial_ended') && (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        {billing.billing_status === 'trial'
                            ? `Free trial ends ${billing.trial_ends_at ?? 'in 7 days'}. Upgrade at any time. SCORM upload is available after you upgrade.`
                            : 'The free trial has ended. Records stay available. Upgrade to invite people, assign new paths, and add SCORM lessons.'}
                    </p>
                )}

                {localCheckout && (
                    <p className="rounded-xl border px-4 py-3 text-sm">
                        Stripe keys are not set. Local payments are recorded
                        here without leaving the site.
                    </p>
                )}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Plan" value={billing.plan_label} />
                    <StatCard
                        label="Billing status"
                        value={billing.billing_status_label}
                    />
                    <StatCard label="Yearly fee" value={billing.yearly_fee} />
                    <StatCard label="Seat fee" value={billing.seat_fee} />
                    <StatCard
                        label="Renewal date"
                        value={billing.renewal_date ?? 'Not set'}
                    />
                    <StatCard
                        label="Seats paid"
                        value={String(billing.seats_paid)}
                    />
                    <StatCard
                        label="Seats used"
                        value={String(billing.seats_used)}
                    />
                    <StatCard
                        label="Seats free"
                        value={String(billing.seats_free)}
                    />
                </div>

                <p className="text-sm text-muted-foreground">
                    {billing.billing_status === 'trial'
                        ? 'During the free trial, employee invites do not need a paid seat. After you upgrade, each employee needs a paid seat.'
                        : `${billing.seats_held} pending employee invitation${billing.seats_held === 1 ? '' : 's'} ${billing.seats_held === 1 ? 'holds' : 'hold'} a seat. Company admins do not use a seat. A deactivated person keeps their paid seat.`}
                </p>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="rounded-xl border p-5">
                        <Heading
                            variant="small"
                            title="Yearly fee"
                            description="Pay the company portal fee. Stripe charges it again each year."
                        />
                        <Form
                            {...yearly.form(company.subdomain)}
                            className="mt-4"
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    className="min-h-11"
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    Pay yearly fee
                                </Button>
                            )}
                        </Form>
                    </section>

                    <section className="rounded-xl border p-5">
                        <Heading
                            variant="small"
                            title="Employee seats"
                            description="Each employee seat is paid once. Admins can be invited without a seat."
                        />
                        <Form
                            {...seats.form(company.subdomain)}
                            className="mt-4 grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="seat-quantity">
                                            Number of seats
                                        </Label>
                                        <Input
                                            id="seat-quantity"
                                            name="quantity"
                                            type="number"
                                            min={1}
                                            max={100}
                                            defaultValue={1}
                                            required
                                        />
                                        <InputError message={errors.quantity} />
                                    </div>
                                    <Button
                                        type="submit"
                                        className="min-h-11 w-fit"
                                        disabled={
                                            processing ||
                                            billing.billing_status !== 'current'
                                        }
                                    >
                                        {processing && <Spinner />}
                                        Buy seats
                                    </Button>
                                </>
                            )}
                        </Form>
                        {billing.seats_paid > billing.seats_minimum ? (
                            <Form
                                {...reduceSeats.form(company.subdomain)}
                                className="mt-6 grid gap-4 border-t pt-5"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="seat-total">
                                                Lower the number of seats
                                            </Label>
                                            <Input
                                                id="seat-total"
                                                name="seats"
                                                type="number"
                                                min={billing.seats_minimum}
                                                max={billing.seats_paid - 1}
                                                defaultValue={
                                                    billing.seats_paid - 1
                                                }
                                                required
                                            />
                                            <p className="text-sm text-muted-foreground">
                                                Unused seats can be removed. The
                                                lowest number is{' '}
                                                {billing.seats_minimum} because
                                                those seats are in use.
                                            </p>
                                            <InputError
                                                message={errors.seats}
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            className="min-h-11 w-fit"
                                            disabled={processing}
                                        >
                                            {processing && <Spinner />}
                                            Update seats
                                        </Button>
                                    </>
                                )}
                            </Form>
                        ) : (
                            <p className="mt-6 border-t pt-5 text-sm text-muted-foreground">
                                All seats are in use, so the number of seats
                                cannot go lower.
                            </p>
                        )}
                    </section>
                </div>

                {hasStripeCustomer && billing.stripe_ready && (
                    <Form {...portal.form(company.subdomain)}>
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="outline"
                                className="min-h-11"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Update payment method
                            </Button>
                        )}
                    </Form>
                )}

                {canManagePlan && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <section className="rounded-xl border p-5">
                            <Heading
                                variant="small"
                                title="Company plan"
                                description="Founding prices stay off the public site."
                            />
                            <Form
                                {...updatePlan.form(company.subdomain)}
                                className="mt-4 grid gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="company-plan">
                                                Plan
                                            </Label>
                                            <select
                                                id="company-plan"
                                                name="plan"
                                                defaultValue={billing.plan}
                                                className="h-11 w-full rounded-md border border-input bg-transparent px-3 text-sm"
                                            >
                                                <option value="standard">
                                                    Standard
                                                </option>
                                                <option value="founding">
                                                    Founding
                                                </option>
                                            </select>
                                            <InputError message={errors.plan} />
                                        </div>
                                        <Button
                                            type="submit"
                                            className="min-h-11 w-fit"
                                            disabled={processing}
                                        >
                                            {processing && <Spinner />}
                                            Save plan
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </section>

                        <section className="rounded-xl border p-5">
                            <Heading
                                variant="small"
                                title="Complimentary seats"
                                description="Add seats without a card payment. The reason is logged."
                            />
                            <Form
                                {...grantSeats.form(company.subdomain)}
                                className="mt-4 grid gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="grant-quantity">
                                                Number of seats
                                            </Label>
                                            <Input
                                                id="grant-quantity"
                                                name="quantity"
                                                type="number"
                                                min={1}
                                                max={100}
                                                defaultValue={1}
                                                required
                                            />
                                            <InputError
                                                message={errors.quantity}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="grant-reason">
                                                Reason
                                            </Label>
                                            <Input
                                                id="grant-reason"
                                                name="reason"
                                                required
                                            />
                                            <InputError
                                                message={errors.reason}
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            className="min-h-11 w-fit"
                                            disabled={processing}
                                        >
                                            {processing && <Spinner />}
                                            Add seats
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </section>
                    </div>
                )}

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b px-4 py-3">
                        <h2 className="text-base font-medium">
                            Payment history
                        </h2>
                    </div>
                    {payments.length === 0 ? (
                        <p className="px-4 py-5 text-sm text-muted-foreground">
                            No payment has been recorded yet.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    <th className="px-4 py-3 font-medium">
                                        Date
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Item
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Amount
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Status
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {payments.map((payment) => (
                                    <tr
                                        key={payment.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-3">
                                            {payment.paid_at ?? 'Pending'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {payment.kind}
                                            {payment.quantity > 1
                                                ? ` (${payment.quantity})`
                                                : ''}
                                            {payment.reason
                                                ? `. ${payment.reason}`
                                                : ''}
                                        </td>
                                        <td className="px-4 py-3">
                                            {payment.amount}
                                        </td>
                                        <td className="px-4 py-3">
                                            {payment.status}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            </div>
        </>
    );
}

function StatCard({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-xl border p-5">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-2 text-2xl font-semibold tracking-tight">
                {value}
            </p>
        </div>
    );
}

CompanySubscription.layout = (props: SubscriptionProps) => ({
    breadcrumbs: [
        {
            title: 'Companies',
            href: companiesIndex(),
        },
        {
            title: props.company.name,
            href: companyShow(props.company.subdomain),
        },
        {
            title: 'Subscription',
            href: subscriptionShow(props.company.subdomain),
        },
    ],
});

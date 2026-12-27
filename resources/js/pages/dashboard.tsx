import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { dashboard } from '@/routes';

type CountRow = {
    path?: string;
    source?: string;
    visits: number;
};

type DashboardProps = {
    totals: {
        all: number;
        today: number;
        week: number;
    };
    pages: CountRow[];
    devices: {
        phone: number;
        computer: number;
    };
    referrers: CountRow[];
};

export default function Dashboard({
    totals,
    pages,
    devices,
    referrers,
}: DashboardProps) {
    return (
        <>
            <Head title="Visits" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Visit dashboard"
                    description="Counts from the public site. Google Analytics is not used."
                />

                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard label="Visits today" value={totals.today} />
                    <StatCard label="Visits in the last 7 days" value={totals.week} />
                    <StatCard label="All visits" value={totals.all} />
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <CountTable
                        title="Pages"
                        empty="No page visits yet."
                        rows={pages.map((row) => ({
                            label: row.path ?? '/',
                            visits: row.visits,
                        }))}
                    />
                    <CountTable
                        title="Phone or computer"
                        empty="No device counts yet."
                        rows={[
                            { label: 'Phone', visits: devices.phone },
                            { label: 'Computer', visits: devices.computer },
                        ]}
                    />
                    <CountTable
                        title="Where people came from"
                        empty="No referrers yet."
                        rows={referrers.map((row) => ({
                            label: row.source ?? 'Direct or unknown',
                            visits: row.visits,
                        }))}
                    />
                </div>
            </div>
        </>
    );
}

function StatCard({ label, value }: { label: string; value: number }) {
    return (
        <div className="rounded-xl border border-sidebar-border/70 p-5">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-2 text-3xl font-semibold tracking-tight">{value}</p>
        </div>
    );
}

function CountTable({
    title,
    empty,
    rows,
}: {
    title: string;
    empty: string;
    rows: { label: string; visits: number }[];
}) {
    return (
        <section className="rounded-xl border border-sidebar-border/70 p-5">
            <h2 className="mb-4 text-base font-medium">{title}</h2>
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">{empty}</p>
            ) : (
                <table className="w-full text-sm">
                    <thead>
                        <tr className="border-b text-left text-muted-foreground">
                            <th className="pb-2 font-medium">Name</th>
                            <th className="pb-2 text-right font-medium">Visits</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.label} className="border-b last:border-0">
                                <td className="py-2">{row.label}</td>
                                <td className="py-2 text-right">{row.visits}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </section>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Visits',
            href: dashboard(),
        },
    ],
};

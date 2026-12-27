const stats = [
    { label: 'People', value: '24' },
    { label: 'Assigned paths', value: '24' },
    { label: 'Paths finished', value: '18' },
    { label: 'Overdue paths', value: '1' },
    { label: 'People with no path', value: '2' },
    { label: 'Waiting to join', value: '3' },
];

const statusRows = [
    { label: 'Done', value: '18', colour: '#1e1b4b' },
    { label: 'Ready to sign', value: '2', colour: '#7eb6e8' },
    { label: 'In progress', value: '3', colour: '#7c6be0' },
    { label: 'Not started', value: '1', colour: '#b9c7f5' },
];

const lessonBars = [0, 1, 0, 2, 0, 1, 0, 0, 1, 0, 2, 1, 0, 7];

export function SampleMonitor({ flat = false }: { flat?: boolean }) {
    return (
        <div
            className={flat ? 'home-monitor is-flat' : 'home-monitor'}
            aria-hidden="true"
        >
            <div className="home-monitor-bezel">
                <div className="home-monitor-screen">
                    <div className="home-monitor-side">
                        <b>Client name</b>
                        <span className="is-on">Dashboard</span>
                        <span>Learners</span>
                        <span className="is-sub">Training records</span>
                        <span>Learning paths</span>
                        <span>Lessons</span>
                        <span className="is-group">Admin/settings</span>
                        <span>Messages</span>
                        <span>Company details</span>
                    </div>
                    <div className="home-monitor-main">
                        <div className="home-monitor-head">
                            <div>
                                <b>Client name</b>
                                <small>client.clearedtowork.ca</small>
                            </div>
                        </div>
                        <div className="home-monitor-title">
                            <div>
                                <strong>Training dashboard</strong>
                                <small>
                                    Completion for this company, including who
                                    still has training to finish.
                                </small>
                            </div>
                            <em>Open training records</em>
                        </div>
                        <div className="home-monitor-stats">
                            {stats.map((stat) => (
                                <div
                                    key={stat.label}
                                    className="home-monitor-stat"
                                >
                                    <span>{stat.label}</span>
                                    <b>{stat.value}</b>
                                </div>
                            ))}
                        </div>
                        <div className="home-monitor-charts">
                            <div className="home-monitor-chart">
                                <b>Assigned path status</b>
                                <div className="home-monitor-donut-row">
                                    <svg
                                        viewBox="0 0 84 84"
                                        className="home-monitor-donut"
                                    >
                                        <circle
                                            cx="42"
                                            cy="42"
                                            r="28"
                                            fill="none"
                                            stroke="#eceaf3"
                                            strokeWidth="10"
                                        />
                                        <circle
                                            cx="42"
                                            cy="42"
                                            r="28"
                                            fill="none"
                                            stroke="#1e1b4b"
                                            strokeWidth="10"
                                            strokeDasharray="132 176"
                                            transform="rotate(-90 42 42)"
                                        />
                                        <circle
                                            cx="42"
                                            cy="42"
                                            r="28"
                                            fill="none"
                                            stroke="#7eb6e8"
                                            strokeWidth="10"
                                            strokeDasharray="15 176"
                                            strokeDashoffset="-132"
                                            transform="rotate(-90 42 42)"
                                        />
                                        <circle
                                            cx="42"
                                            cy="42"
                                            r="28"
                                            fill="none"
                                            stroke="#7c6be0"
                                            strokeWidth="10"
                                            strokeDasharray="22 176"
                                            strokeDashoffset="-147"
                                            transform="rotate(-90 42 42)"
                                        />
                                        <circle
                                            cx="42"
                                            cy="42"
                                            r="28"
                                            fill="none"
                                            stroke="#b9c7f5"
                                            strokeWidth="10"
                                            strokeDasharray="7 176"
                                            strokeDashoffset="-169"
                                            transform="rotate(-90 42 42)"
                                        />
                                        <text
                                            x="42"
                                            y="40"
                                            textAnchor="middle"
                                            className="home-monitor-donut-total"
                                        >
                                            24
                                        </text>
                                        <text
                                            x="42"
                                            y="52"
                                            textAnchor="middle"
                                            className="home-monitor-donut-label"
                                        >
                                            assigned
                                        </text>
                                    </svg>
                                    <ul>
                                        {statusRows.map((row) => (
                                            <li key={row.label}>
                                                <i
                                                    style={{
                                                        background: row.colour,
                                                    }}
                                                />
                                                <span>{row.label}</span>
                                                <b>{row.value}</b>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </div>
                            <div className="home-monitor-chart">
                                <b>Lessons finished</b>
                                <small>Last 14 days</small>
                                <div className="home-monitor-bars">
                                    {lessonBars.map((value, index) => (
                                        <i
                                            key={index}
                                            style={{
                                                height:
                                                    value === 0
                                                        ? '6%'
                                                        : `${(value / 7) * 100}%`,
                                            }}
                                            className={
                                                value > 0 ? 'is-on' : undefined
                                            }
                                        />
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div className="home-monitor-neck" />
        </div>
    );
}

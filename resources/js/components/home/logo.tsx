export function HomeLogo({ onDark = false }: { onDark?: boolean }) {
    return (
        <span className="home-logo">
            <img
                src={
                    onDark
                        ? '/images/logo-mark-on-dark.svg'
                        : '/images/logo-mark.svg'
                }
                alt=""
                width={32}
                height={32}
            />
            ClearedToWork
        </span>
    );
}

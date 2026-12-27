import { useEffect } from 'react';

export function useHomeMotion(): void {
    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        document.documentElement.classList.add('home-motion');

        const seen = new IntersectionObserver(
            (entries) => {
                for (const { isIntersecting, target } of entries) {
                    if (!isIntersecting) {
                        continue;
                    }

                    seen.unobserve(target);
                    target.classList.add('is-in');
                    window.setTimeout(() => {
                        target.classList.remove('is-waiting', 'is-in');
                        target.classList.add('is-done');
                    }, 1500);
                }
            },
            { threshold: 0.1 },
        );

        const hide = (element: Element, delay = 0) => {
            element.classList.add('is-waiting');
            (element as HTMLElement).style.setProperty('--delay', `${delay}s`);
            seen.observe(element);
        };

        document.querySelectorAll('[data-stagger]').forEach((group) => {
            [...group.children].forEach((card, index) =>
                hide(card, index * 0.12),
            );
        });

        document
            .querySelectorAll('[data-reveal]')
            .forEach((element) => hide(element));

        return () => {
            seen.disconnect();
            document.documentElement.classList.remove('home-motion');
        };
    }, []);
}

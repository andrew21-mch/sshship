/**
 * Home page entrance + scroll reveal using Motion (framer-motion for the web).
 */
import { animate, inView, stagger } from 'motion';

function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function revealHero() {
    const hero = document.querySelector('[data-motion-hero]');
    if (!hero || prefersReducedMotion()) {
        hero?.querySelectorAll('[data-motion-item]').forEach((el) => {
            el.style.opacity = '1';
            el.style.transform = 'none';
        });
        return;
    }

    const items = hero.querySelectorAll('[data-motion-item]');
    items.forEach((el) => {
        el.style.opacity = '0';
        el.style.transform = 'translateY(18px)';
    });

    animate(
        items,
        { opacity: 1, y: 0 },
        {
            delay: stagger(0.08, { startDelay: 0.12 }),
            duration: 0.55,
            ease: [0.22, 1, 0.36, 1],
        },
    );

    const orbs = hero.querySelectorAll('[data-motion-orb]');
    orbs.forEach((orb, i) => {
        animate(
            orb,
            { opacity: [0.35, 0.7, 0.35], scale: [1, 1.08, 1] },
            {
                duration: 10 + i * 2.5,
                repeat: Infinity,
                ease: 'ease-in-out',
                delay: i * 1.2,
            },
        );
    });
}

function revealOnScroll() {
    const sections = document.querySelectorAll('[data-motion-section]');
    if (!sections.length) return;

    if (prefersReducedMotion()) {
        sections.forEach((section) => {
            section.querySelectorAll('[data-motion-reveal]').forEach((el) => {
                el.style.opacity = '1';
                el.style.transform = 'none';
            });
        });
        return;
    }

    sections.forEach((section) => {
        const targets = section.querySelectorAll('[data-motion-reveal]');
        targets.forEach((el) => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(22px)';
        });

        inView(
            section,
            () => {
                animate(
                    targets,
                    { opacity: 1, y: 0 },
                    {
                        delay: stagger(0.06),
                        duration: 0.5,
                        ease: [0.22, 1, 0.36, 1],
                    },
                );
            },
            { amount: 0.2, once: true },
        );
    });
}

revealHero();
revealOnScroll();

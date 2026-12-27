import Lenis from 'https://cdn.jsdelivr.net/npm/lenis@1.1.18/+esm';
import gsap from 'https://cdn.jsdelivr.net/npm/gsap@3.12.5/+esm';
import { ScrollTrigger } from 'https://cdn.jsdelivr.net/npm/gsap@3.12.5/ScrollTrigger.js/+esm';
import { animate, inView, stagger } from 'https://cdn.jsdelivr.net/npm/motion@11.11.13/+esm';

gsap.registerPlugin(ScrollTrigger);

// 1. Inisialisasi Lenis smooth scroll
const lenis = new Lenis({
    duration: 1.15,
    easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
    smoothWheel: true,
});

lenis.on('scroll', ScrollTrigger.update);

function rafTicker(time) {
    lenis.raf(time * 1000);
}
gsap.ticker.add(rafTicker);
gsap.ticker.lagSmoothing(0);

// 1b. Smooth scroll saat klik link anchor (#alur-sewa, dll.)
document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
    anchor.addEventListener('click', (e) => {
        const href = anchor.getAttribute('href');
        if (!href || href === '#') return;

        const targetEl = document.querySelector(href);
        if (!targetEl) return;

        e.preventDefault();
        lenis.scrollTo(targetEl, {
            offset: -76,
            duration: 1.1,
            onComplete: () => {
                ScrollTrigger.refresh();
            },
        });
    });
});

// 1c. Smooth scroll saat klik link "Armada" / "Reset" (index.php)
document.querySelectorAll('a[href="index.php"], a[href="./index.php"]').forEach((link) => {
    link.addEventListener('click', (e) => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

        const currentPath = window.location.pathname;
        const isAlreadyIndex =
            currentPath.endsWith('/index.php') ||
            currentPath.endsWith('/') ||
            currentPath === '';
        const hasQueryFilter = window.location.search !== '';

        // Jika sudah di index.php TANPA query filter aktif, cukup smooth scroll ke atas
        if (isAlreadyIndex && !hasQueryFilter) {
            e.preventDefault();
            lenis.scrollTo(0, {
                duration: 1.05,
                onComplete: () => {
                    ScrollTrigger.refresh();
                },
            });
        } else if (window.scrollY > 120) {
            // Jika sedang ada filter aktif atau dari halaman lain, scroll ke atas dulu lalu buka index.php bersih
            e.preventDefault();
            const dest = link.getAttribute('href');
            lenis.scrollTo(0, {
                duration: 0.7,
                onComplete: () => {
                    window.location.href = dest;
                },
            });
        }
    });
});

// 2. Pecah judul menjadi per kata & animasikan dengan GSAP + ScrollTrigger
const splitTargets = document.querySelectorAll('[data-split-words]');

splitTargets.forEach((el) => {
    const rawText = el.textContent.trim();
    if (!rawText) return;

    const words = rawText.split(/\s+/);
    el.setAttribute('aria-label', rawText);
    el.innerHTML = words
        .map((word) => `<span class="word" aria-hidden="true">${word}</span>`)
        .join(' ');

    const wordSpans = el.querySelectorAll('.word');

    gsap.fromTo(
        wordSpans,
        {
            y: 26,
            opacity: 0,
        },
        {
            y: 0,
            opacity: 1,
            duration: 0.65,
            stagger: 0.06,
            ease: 'power3.out',
            scrollTrigger: {
                trigger: el,
                start: 'top 88%',
                once: true,
            },
        }
    );
});

// 3. Animasi masuk card & hover menggunakan Motion
const cards = document.querySelectorAll('.fleet-card');

if (cards.length > 0) {
    gsap.set(cards, { opacity: 0, y: 24 });

    inView(
        '.fleet-grid',
        () => {
            animate(
                '.fleet-card',
                { opacity: [0, 1], y: [24, 0] },
                {
                    duration: 0.55,
                    delay: stagger(0.08),
                    easing: [0.22, 1, 0.36, 1],
                }
            );
        },
        { amount: 0.12 }
    );

    inView(
        '#alur-sewa .fleet-grid',
        () => {
            animate(
                '#alur-sewa .fleet-card',
                { opacity: [0, 1], y: [24, 0] },
                {
                    duration: 0.55,
                    delay: stagger(0.08),
                    easing: [0.22, 1, 0.36, 1],
                }
            );
        },
        { amount: 0.12 }
    );

    cards.forEach((card) => {
        card.addEventListener('pointerenter', () => {
            animate(
                card,
                { y: -6, scale: 1.012 },
                { duration: 0.25, easing: 'ease-out' }
            );
        });

        card.addEventListener('pointerleave', () => {
            animate(
                card,
                { y: 0, scale: 1 },
                { duration: 0.28, easing: 'ease-out' }
            );
        });
    });
}
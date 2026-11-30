import { Controller } from '@hotwired/stimulus';

// Slider horizontal des pizzas : défilement auto (respecte prefers-reduced-motion),
// pause au survol, et boutons précédent/suivant. Les photos au-delà des premières
// cartes (img[data-src]) ne sont chargées qu'à l'approche : ~2 cartes d'avance,
// soit plus de 6 s avant d'apparaître au rythme du défilement automatique.
// (Le seuil du « loading=lazy » natif chargeait d'emblée les cartes 3 à 5.)
export default class extends Controller {
    static targets = ['scroller'];
    static values = { interval: { type: Number, default: 3200 }, step: { type: Number, default: 248 } };

    connect() {
        this.paused = false;
        const el = this.scrollerTarget;
        const deferred = el.querySelectorAll('img[data-src]');
        const load = (img) => {
            // <source> des écrans larges (≥ 1000 px) : son data-srcset devient srcset au même moment.
            const source = img.closest('picture')?.querySelector('source[data-srcset]');
            if (source) { source.srcset = source.dataset.srcset; delete source.dataset.srcset; }
            img.src = img.dataset.src;
            delete img.dataset.src;
        };
        if ('IntersectionObserver' in window) {
            this.observer = new IntersectionObserver((entries) => {
                for (const entry of entries) {
                    if (!entry.isIntersecting) continue;
                    load(entry.target);
                    this.observer.unobserve(entry.target);
                }
            }, { root: el, rootMargin: '0px 600px' });
            deferred.forEach((img) => this.observer.observe(img));
        } else {
            deferred.forEach(load);
        }
        el.addEventListener('pointerenter', this.pause);
        el.addEventListener('pointerleave', this.resume);
        el.addEventListener('touchstart', this.pause, { passive: true });
        el.addEventListener('touchend', this.resume, { passive: true });
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.timer = setInterval(() => this.tick(), this.intervalValue);
        }
    }

    disconnect() {
        clearInterval(this.timer);
        this.observer?.disconnect();
        const el = this.scrollerTarget;
        el.removeEventListener('pointerenter', this.pause);
        el.removeEventListener('pointerleave', this.resume);
        el.removeEventListener('touchstart', this.pause);
        el.removeEventListener('touchend', this.resume);
    }

    pause = () => { this.paused = true; };
    resume = () => { this.paused = false; };

    prev() { this.scrollerTarget.scrollBy({ left: -this.stepValue, behavior: 'smooth' }); }
    next() { this.scrollerTarget.scrollBy({ left: this.stepValue, behavior: 'smooth' }); }

    tick() {
        if (this.paused) return;
        const el = this.scrollerTarget;
        const max = el.scrollWidth - el.clientWidth;
        if (el.scrollLeft >= max - 4) el.scrollTo({ left: 0, behavior: 'smooth' });
        else el.scrollBy({ left: this.stepValue, behavior: 'smooth' });
    }
}

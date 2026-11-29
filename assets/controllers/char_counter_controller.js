import { Controller } from '@hotwired/stimulus';

// Compteur de caractères pour le message de contact (la longueur est garantie
// côté serveur par le Validator). Relié au champ par aria-describedby ; il ne
// s'annonce qu'à l'approche de la limite, pour ne pas bavarder à chaque frappe.
const NEAR_LIMIT = 50;

export default class extends Controller {
    static targets = ['input', 'out'];
    static values = { max: { type: Number, default: 600 } };

    connect() {
        this.update();
    }

    update() {
        const n = this.hasInputTarget ? this.inputTarget.value.length : 0;
        if (!this.hasOutTarget) return;
        this.outTarget.textContent = n + '/' + this.maxValue;
        if (this.maxValue - n <= NEAR_LIMIT) {
            this.outTarget.setAttribute('aria-live', 'polite');
        } else {
            this.outTarget.removeAttribute('aria-live');
        }
    }
}

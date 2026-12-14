import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['output'];
    static values = {
        startTime: String,
    };

    connect() {
        const startTime = new Date(this.startTimeValue);
        if (this.updateTimer(startTime)) {
            this.timerInterval = setInterval(() => this.updateTimer(startTime), 1000);
        }
    }

    disconnect() {
        clearInterval(this.timerInterval);
    }

    updateTimer(startTime) {
        const remaining = startTime.getTime() - Date.now();
        if (!Number.isFinite(remaining) || remaining <= 0) {
            this.outputTarget.textContent = Number.isFinite(remaining) ? 'L’événement a commencé.' : '';
            clearInterval(this.timerInterval);
            return false;
        }

        let diff = Math.ceil(remaining / 1000);
        const days = Math.floor(diff / 86400);
        diff -= days * 86400;
        const hours = Math.floor(diff / 3600);
        diff -= hours * 3600;
        const minutes = Math.floor(diff / 60);
        const seconds = diff % 60;

        this.outputTarget.textContent = `Dans ${days} jour(s) ${hours}h ${minutes}m ${seconds}s`;
        return true;
    }
}

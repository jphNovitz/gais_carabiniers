import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['submenu'];

    closeOnOutsideClick(event) {
        const dropdown = this.hasSubmenuTarget ? this.submenuTarget : this.element;
        if (!dropdown.contains(event.target)) {
            dropdown.open = false;
        }
    }

    close() {
        if (this.hasSubmenuTarget) {
            this.submenuTarget.open = false;
        }
        this.element.open = false;
    }

    closeFromKeyboard(event) {
        if (!this.element.open) {
            return;
        }

        event.stopPropagation();

        if (this.hasSubmenuTarget && this.submenuTarget.open && this.submenuTarget.contains(event.target)) {
            this.submenuTarget.querySelector('summary').focus();
            this.submenuTarget.open = false;
            return;
        }

        this.element.querySelector('summary').focus();
        this.close();
    }
}

import { Module } from '../core/Module';

const STORAGE_KEY = 'river-promo-popup-dismissed';
const OPEN_DELAY = 400;
const OPEN_CLASS = 'is-open';
const BODY_LOCK_CLASS = 'promo-popup-open';

function isDismissed(): boolean {
  try {
    return window.sessionStorage.getItem(STORAGE_KEY) === '1';
  } catch {
    return false;
  }
}

function rememberDismissed(): void {
  try {
    window.sessionStorage.setItem(STORAGE_KEY, '1');
  } catch {
    // Storage unavailable (private mode, blocked site data): popup just shows again next load.
  }
}

export default class PromoPopup extends Module {
  private openTimer: number | undefined;
  private isOpen = false;

  init(): void {
    const close = this.instance.querySelector<HTMLButtonElement>('[data-promo-popup-close]');
    const backdrop = this.instance.querySelector<HTMLElement>('[data-promo-popup-backdrop]');

    if (close) this.listen(close, 'click', () => this.close());
    if (backdrop) this.listen(backdrop, 'click', () => this.close());
    this.listen(document, 'keydown', (event) => {
      if (this.isOpen && (event as KeyboardEvent).key === 'Escape') this.close();
    });

    if (isDismissed()) return;

    this.openTimer = window.setTimeout(() => {
      this.openTimer = undefined;
      this.open(close);
    }, OPEN_DELAY);
  }

  private open(close: HTMLButtonElement | null): void {
    if (this.destroyed || this.isOpen) return;
    this.isOpen = true;
    this.instance.hidden = false;
    document.body.classList.add(BODY_LOCK_CLASS);
    // Force a reflow so the opening transition runs after `hidden` is removed.
    void this.instance.offsetWidth;
    this.instance.classList.add(OPEN_CLASS);
    close?.focus({ preventScroll: true });
  }

  private close(): void {
    if (!this.isOpen) return;
    this.isOpen = false;
    rememberDismissed();
    this.instance.classList.remove(OPEN_CLASS);
    this.instance.hidden = true;
    document.body.classList.remove(BODY_LOCK_CLASS);
  }

  destroy(): void {
    if (this.openTimer !== undefined) {
      window.clearTimeout(this.openTimer);
      this.openTimer = undefined;
    }
    document.body.classList.remove(BODY_LOCK_CLASS);
    this.isOpen = false;
    super.destroy();
  }
}

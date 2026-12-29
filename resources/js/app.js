// Responsive disclosures: keyboard, pointer and link navigation share one state.
function setupDisclosure(toggleSelector, menuSelector, desktopQuery) {
    const toggle = document.querySelector(toggleSelector);
    const menu = document.querySelector(menuSelector);
    if (!toggle || !menu) return;
    const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';
    const setOpen = (open) => {
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
        menu.classList.toggle('hidden', !open);
    };
    toggle.addEventListener('click', () => setOpen(!isOpen()));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) {
            setOpen(false);
            toggle.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (isOpen() && !menu.contains(event.target) && !toggle.contains(event.target)) setOpen(false);
    });
    menu.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('a[href]')) setOpen(false);
    });
    window.matchMedia(desktopQuery).addEventListener('change', (event) => {
        if (event.matches) setOpen(false);
    });
}
setupDisclosure('[data-menu-toggle]', '[data-mobile-menu]', '(min-width: 768px)');
setupDisclosure('[data-dashboard-toggle]', '[data-dashboard-menu]', '(min-width: 1024px)');

const passwordToggle = document.querySelector('[data-password-toggle]');
if (passwordToggle) {
    const field = document.getElementById(passwordToggle.getAttribute('aria-controls'));
    if (field) {
        passwordToggle.addEventListener('click', () => {
            const show = field.type === 'password';
            field.type = show ? 'text' : 'password';
            passwordToggle.setAttribute('aria-pressed', String(show));
            passwordToggle.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
            passwordToggle.querySelector('[data-password-show]')?.classList.toggle('hidden', show);
            passwordToggle.querySelector('[data-password-hide]')?.classList.toggle('hidden', !show);
            field.focus();
        });
    }
}

// Phase 4: progressively enhanced server-rendered modal.
// Links and POST forms remain normal HTTP navigation; no JavaScript-only data mutation.
const pageDialog = document.querySelector('[data-kas-modal]');
if (pageDialog instanceof HTMLDialogElement) {
    const fallbackBackdrop = document.querySelector('[data-kas-modal-backdrop]');
    const closeLink = pageDialog.querySelector('[data-kas-modal-close]');
    if (typeof pageDialog.showModal === 'function') {
        pageDialog.removeAttribute('open');
        pageDialog.showModal();
        fallbackBackdrop?.classList.add('hidden');
    }
    document.body.style.overflow = 'hidden';
    // Keep the original server-side validation and return submitted form context.
    const invalid = pageDialog.querySelector('[aria-invalid="true"]');
    if (invalid instanceof HTMLElement) {
        invalid.closest('details')?.setAttribute('open', '');
        invalid.focus({ preventScroll: true });
        invalid.scrollIntoView({ block: 'center', behavior: 'instant' });
    }
    pageDialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        if (closeLink instanceof HTMLAnchorElement) window.location.assign(closeLink.href);
    });
}

// Phase 6: amount preview is display-only; the server always loads the bill amount.
const paymentBillSelect = document.querySelector('[data-payment-bill]');
const paymentAmount = document.querySelector('[data-payment-amount]');
if (paymentBillSelect instanceof HTMLSelectElement && paymentAmount instanceof HTMLInputElement) {
    const updateAmount = () => {
        paymentAmount.value = paymentBillSelect.selectedOptions[0]?.dataset.amount ?? '—';
    };
    paymentBillSelect.addEventListener('change', updateAmount);
    updateAmount();
}

// Phase 7: display selected receipt filename without reading its contents in the browser.
const receiptInput = document.querySelector('[data-receipt-input]');
const receiptName = document.querySelector('[data-receipt-name]');
if (receiptInput instanceof HTMLInputElement && receiptName) {
    receiptInput.addEventListener('change', () => {
        const file = receiptInput.files?.[0];
        receiptName.textContent = file ? file.name + ' • ' + Math.ceil(file.size / 1024).toLocaleString('id-ID') + ' KB' : '';
        // Informational only; the server remains authoritative for size and MIME validation.
        if (file && file.size > 2 * 1024 * 1024) {
            receiptName.textContent += ' — melebihi batas 2 MB.';
        }
    });
}

// V2 Phase 4: optional QRIS copy helper. The input remains manually selectable without JS.
const qrisCopy = document.querySelector('[data-qris-copy]');
const qrisInput = document.getElementById('qris-image-url');
const qrisCopyStatus = document.querySelector('[data-qris-copy-status]');
if (qrisCopy instanceof HTMLButtonElement && qrisInput instanceof HTMLInputElement) {
    qrisCopy.hidden = false;
    qrisCopy.addEventListener('click', async () => {
        try {
            if (!navigator.clipboard?.writeText) throw new Error('Clipboard not available');
            await navigator.clipboard.writeText(qrisInput.value);
            if (qrisCopyStatus) qrisCopyStatus.textContent = 'URL disalin. Tempel ke simulator.';
        } catch {
            qrisInput.focus();
            qrisInput.select();
            if (qrisCopyStatus) qrisCopyStatus.textContent = 'URL dipilih. Tekan Ctrl+C atau salin secara manual.';
        }
    });
}
// Prevent accidental double taps. The server still enforces idempotency and locks.
for (const form of document.querySelectorAll('[data-qris-form]')) {
    form.addEventListener('submit', () => {
        const button = form.querySelector('button[type="submit"]');
        if (button instanceof HTMLButtonElement) {
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.textContent = 'Memproses...';
        }
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) window.location.reload();
    });
}

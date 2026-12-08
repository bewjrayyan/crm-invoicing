const validationErrors = document.querySelector('#validation-errors');

const customerAddressForm = document.querySelector('[data-customer-address-form]');
customerAddressForm?.querySelectorAll('[data-customer-address-copy]').forEach((button) => {
    button.addEventListener('click', () => {
        const source = button.dataset.customerAddressCopy;
        const target = button.dataset.addressTarget;
        if (! ['profile', 'billing'].includes(source) || ! ['billing', 'shipping'].includes(target)) return;
        for (const field of ['street', 'city', 'state', 'zip', 'country']) {
            const from = source === 'profile'
                ? customerAddressForm.querySelector(`[data-profile-address="${field}"]`)
                : customerAddressForm.querySelector(`[name="billing_${field}"]`);
            const to = customerAddressForm.querySelector(`[name="${target}_${field}"]`);
            if (from && to) to.value = from.value;
        }
    });
});

document.querySelector('[data-invoice-print]')?.addEventListener('click', () => window.print());

const invoiceItems = document.querySelector('[data-invoice-items]');
const invoiceItemTemplate = document.querySelector('[data-invoice-item-template]');
const addInvoiceItem = document.querySelector('[data-add-invoice-item]');
const invoiceCustomer = document.querySelector('[data-invoice-customer]');
if (invoiceCustomer instanceof HTMLSelectElement) {
    invoiceCustomer.addEventListener('change', () => {
        const currency = document.querySelector('#invoice-currency');
        const selected = invoiceCustomer.selectedOptions[0]?.dataset.defaultCurrency;
        if (currency instanceof HTMLSelectElement && selected && [...currency.options].some((option) => option.value === selected)) {
            currency.value = selected;
        }
    });
}
if (invoiceItems instanceof HTMLElement && invoiceItemTemplate instanceof HTMLTemplateElement && addInvoiceItem instanceof HTMLButtonElement) {
    let nextItemIndex = Math.max(0, ...[...invoiceItems.querySelectorAll('[name^="items["]')]
        .map((input) => Number(input.name.match(/^items\[(\d+)\]/)?.[1] ?? -1))) + 1;
    addInvoiceItem.addEventListener('click', () => {
        if (invoiceItems.querySelectorAll('[data-invoice-item-row]').length >= 30) return;
        const fragment = invoiceItemTemplate.innerHTML.replaceAll('__INDEX__', String(nextItemIndex++));
        invoiceItems.insertAdjacentHTML('beforeend', fragment);
    });
    invoiceItems.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-invoice-item]');
        if (remove && invoiceItems.querySelectorAll('[data-invoice-item-row]').length > 1) {
            remove.closest('[data-invoice-item-row]')?.remove();
        }
    });
}

document.querySelectorAll('button[data-confirm]').forEach((button) => {
    button.addEventListener('click', (event) => {
        if (! window.confirm(button.dataset.confirm ?? 'Continue?')) event.preventDefault();
    });
});

const invoiceTabs = document.querySelector('[data-invoice-tabs]');
if (invoiceTabs instanceof HTMLElement) {
    const links = [...invoiceTabs.querySelectorAll('a[href^="#invoice-"]')];
    const panels = [...document.querySelectorAll('[data-invoice-panel]')];
    const activateInvoiceTab = (hash) => {
        const selected = links.find((link) => link.hash === hash) ?? links[0];
        if (!selected) return;
        links.forEach((link) => {
            link.classList.toggle('is-active', link === selected);
            if (link === selected) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        panels.forEach((panel) => { panel.hidden = `#${panel.id}` !== selected.hash; });
    };
    invoiceTabs.addEventListener('click', (event) => {
        const link = event.target.closest('a[href^="#invoice-"]');
        if (link) activateInvoiceTab(link.hash);
    });
    window.addEventListener('hashchange', () => activateInvoiceTab(window.location.hash));
    activateInvoiceTab(window.location.hash);
}

const adminMenuToggle = document.querySelector('[data-admin-menu-toggle]');
if (adminMenuToggle instanceof HTMLButtonElement) {
    const setMenuOpen = (open) => {
        document.body.classList.toggle('mc-menu-open', open);
        adminMenuToggle.setAttribute('aria-expanded', String(open));
    };
    adminMenuToggle.addEventListener('click', () => setMenuOpen(!document.body.classList.contains('mc-menu-open')));
    document.querySelector('[data-admin-menu-backdrop]')?.addEventListener('click', () => setMenuOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('mc-menu-open')) {
            setMenuOpen(false);
            adminMenuToggle.focus();
        }
    });
}

if (validationErrors instanceof HTMLElement) {
    validationErrors.focus();
}

document.querySelectorAll('[data-confirm]').forEach((element) => {
    element.addEventListener('submit', (event) => {
        if (! window.confirm(element.getAttribute('data-confirm') ?? 'Continue?')) {
            event.preventDefault();
        }
    });
});

document.querySelectorAll('[data-role-capabilities]').forEach((matrix) => {
    const synchronizeViewCapabilities = (input) => {
        if (!(input instanceof HTMLInputElement) || ! ['view', 'view_own'].includes(input.dataset.capability)) return;

        const counterpartCapability = input.dataset.capability === 'view' ? 'view_own' : 'view';
        const counterpart = matrix.querySelector(
            `input[data-feature="${CSS.escape(input.dataset.feature ?? '')}"][data-capability="${counterpartCapability}"]`,
        );
        if (!(counterpart instanceof HTMLInputElement) || counterpart.matches(':disabled:not([data-role-mutual-exclusion])')) return;

        counterpart.disabled = input.checked;
        counterpart.toggleAttribute('data-role-mutual-exclusion', input.checked);
    };

    matrix.querySelectorAll('input[data-capability="view"], input[data-capability="view_own"]').forEach((input) => {
        input.addEventListener('change', () => synchronizeViewCapabilities(input));
        if (input.checked) synchronizeViewCapabilities(input);
    });
});

document.querySelectorAll('[data-mailbox-action]').forEach((button) => {
    button.addEventListener('click', async () => {
        const form = button.closest('[data-mailbox-form]');
        const status = form?.querySelector('[data-mailbox-status]');
        if (!(form instanceof HTMLFormElement) || !(status instanceof HTMLElement)) return;

        button.disabled = true;
        status.textContent = 'Checking mailbox…';

        try {
            const response = await fetch(button.dataset.mailboxAction, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message ?? Object.values(result.errors ?? {}).flat()[0] ?? 'Mailbox check failed.');

            if (button.hasAttribute('data-load-folders') && Array.isArray(result)) {
                const folder = form.querySelector('[data-mailbox-folder]');
                if (folder instanceof HTMLInputElement && result.length > 0) folder.value = result[0];
                status.textContent = `${result.length} folders found. The first selectable folder was filled in.`;
            } else {
                status.textContent = result.message ?? 'Mailbox connection is working.';
            }
        } catch (error) {
            status.textContent = error instanceof Error ? error.message : 'Mailbox check failed.';
        } finally {
            button.disabled = false;
        }
    });
});

document.querySelectorAll('[data-kb-vote]').forEach((container) => {
    container.querySelectorAll('[data-answer]').forEach((button) => {
        button.addEventListener('click', async () => {
            const responseElement = container.querySelector('[data-response]');
            if (!(button instanceof HTMLButtonElement) || !(responseElement instanceof HTMLElement)) return;

            container.querySelectorAll('button').forEach((item) => { item.disabled = true; });
            responseElement.textContent = 'Sending feedback…';
            try {
                const body = new FormData();
                body.set('articleid', container.dataset.article ?? '');
                body.set('answer', button.dataset.answer ?? '');
                const response = await fetch(container.dataset.url ?? '', {
                    method: 'POST',
                    body,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
                    },
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message ?? 'Unable to save feedback.');
                responseElement.textContent = result.message;
            } catch (error) {
                responseElement.textContent = error instanceof Error ? error.message : 'Unable to save feedback.';
                container.querySelectorAll('button').forEach((item) => { item.disabled = false; });
            }
        });
    });
});

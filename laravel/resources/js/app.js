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

const bindLocalTabs = (tabList) => {
    if (!(tabList instanceof HTMLElement)) return;
    const links = [...tabList.querySelectorAll('a[role="tab"][href^="#"]')];
    const panels = links.map((link) => document.querySelector(link.hash)).filter((panel) => panel instanceof HTMLElement);
    const activateTab = (hash) => {
        const selected = links.find((link) => link.hash === hash) ?? links[0];
        if (!selected) return;

        links.forEach((link) => {
            const active = link === selected;
            link.classList.toggle('is-active', active);
            link.setAttribute('aria-selected', String(active));
            link.tabIndex = active ? 0 : -1;
        });
        panels.forEach((panel) => {
            panel.hidden = `#${panel.id}` !== selected.hash;
        });
    };

    tabList.addEventListener('click', (event) => {
        const link = event.target.closest('a[role="tab"][href^="#"]');
        if (!link) return;
        event.preventDefault();
        history.replaceState(null, '', link.hash);
        activateTab(link.hash);
    });
    tabList.addEventListener('keydown', (event) => {
        const currentIndex = links.indexOf(document.activeElement);
        if (currentIndex < 0) return;

        let nextIndex = currentIndex;
        if (event.key === 'ArrowRight') nextIndex = (currentIndex + 1) % links.length;
        else if (event.key === 'ArrowLeft') nextIndex = (currentIndex - 1 + links.length) % links.length;
        else if (event.key === 'Home') nextIndex = 0;
        else if (event.key === 'End') nextIndex = links.length - 1;
        else return;

        event.preventDefault();
        const next = links[nextIndex];
        history.replaceState(null, '', next.hash);
        activateTab(next.hash);
        next.focus({ preventScroll: true });
    });
    window.addEventListener('hashchange', () => activateTab(window.location.hash));
    activateTab(window.location.hash);
};

document.querySelectorAll('[data-customer-profile-tabs], [data-customer-overview-tabs], [data-estimate-tabs]').forEach(bindLocalTabs);

document.querySelectorAll('button[data-confirm]').forEach((button) => {
    button.addEventListener('click', (event) => {
        if (! window.confirm(button.dataset.confirm ?? 'Continue?')) event.preventDefault();
    });
});

document.querySelectorAll('[data-invoice-tabs]').forEach((invoiceTabs) => {
    const prefix = '#invoice-';
    const panelAttribute = 'data-invoice-panel';
    const links = [...invoiceTabs.querySelectorAll(`a[href^="${prefix}"]`)];
    const panels = [...document.querySelectorAll(`[${panelAttribute}]`)];
    const more = invoiceTabs.querySelector('.mc-invoice-tab-more');
    const activateInvoiceTab = (hash) => {
        const selected = links.find((link) => link.hash === hash) ?? links[0];
        if (!selected) return;
        links.forEach((link) => {
            link.classList.toggle('is-active', link === selected);
            if (link === selected) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        panels.forEach((panel) => {
            panel.hidden = `#${panel.id}` !== selected.hash;
            panel.tabIndex = -1;
        });
        more?.querySelector('summary')?.classList.toggle('is-active', more.contains(selected));
        return document.querySelector(selected.hash);
    };
    invoiceTabs.addEventListener('click', (event) => {
        const link = event.target.closest(`a[href^="${prefix}"]`);
        if (!link) return;
        event.preventDefault();
        history.replaceState(null, '', link.hash);
        const panel = activateInvoiceTab(link.hash);
        if (more instanceof HTMLDetailsElement) more.open = false;
        panel?.focus({ preventScroll: true });
    });
    window.addEventListener('hashchange', () => activateInvoiceTab(window.location.hash));
    activateInvoiceTab(window.location.hash);
});

const estimateWorkspace = document.querySelector('.mc-estimate-workspace');
const estimateFullscreen = document.querySelector('[data-estimate-fullscreen]');
if (estimateWorkspace instanceof HTMLElement && estimateFullscreen instanceof HTMLButtonElement) {
    const setEstimateFullscreen = (expanded) => {
        estimateWorkspace.classList.toggle('is-document-expanded', expanded);
        estimateFullscreen.setAttribute('aria-pressed', String(expanded));
        const label = expanded ? 'Restore estimate details' : 'Expand document preview';
        estimateFullscreen.setAttribute('aria-label', label);
        estimateFullscreen.title = label;
    };
    estimateFullscreen.addEventListener('click', () => {
        setEstimateFullscreen(!estimateWorkspace.classList.contains('is-document-expanded'));
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && estimateWorkspace.classList.contains('is-document-expanded')) {
            setEstimateFullscreen(false);
            estimateFullscreen.focus();
        }
    });
}

const estimateZoomTarget = document.querySelector('[data-estimate-zoom-target]');
const estimateZoomValue = document.querySelector('[data-estimate-zoom-value]');
const estimateZoomIn = document.querySelector('[data-estimate-zoom-in]');
const estimateZoomOut = document.querySelector('[data-estimate-zoom-out]');
if (estimateZoomTarget instanceof HTMLElement
    && estimateZoomValue instanceof HTMLOutputElement
    && estimateZoomIn instanceof HTMLButtonElement
    && estimateZoomOut instanceof HTMLButtonElement) {
    let zoom = 1;
    const updateEstimateZoom = (value) => {
        zoom = Math.min(1.4, Math.max(0.7, Math.round(value * 100) / 100));
        estimateZoomTarget.style.setProperty('--mc-estimate-zoom', String(zoom));
        estimateZoomValue.value = `${Math.round(zoom * 100)}%`;
        estimateZoomValue.textContent = estimateZoomValue.value;
        estimateZoomOut.disabled = zoom <= 0.7;
        estimateZoomIn.disabled = zoom >= 1.4;
    };
    estimateZoomIn.addEventListener('click', () => updateEstimateZoom(zoom + 0.1));
    estimateZoomOut.addEventListener('click', () => updateEstimateZoom(zoom - 0.1));
    document.querySelector('[data-estimate-zoom-fit]')?.addEventListener('click', () => updateEstimateZoom(1));
}

document.querySelectorAll('.mc-invoice-action-menu').forEach((menu) => {
    document.addEventListener('click', (event) => {
        if (!menu.contains(event.target)) menu.open = false;
    });
    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            menu.open = false;
            menu.querySelector('summary')?.focus();
        }
    });
});

const invoiceList = document.querySelector('[data-invoice-workspace] #invoice-list');
if (invoiceList instanceof HTMLElement) {
    const listURL = new URL(document.querySelector('[data-invoice-back]')?.href ?? location.href);
    const key = `mc-invoice-list:${listURL.pathname}${listURL.search}`;
    const scrollContainer = invoiceList.querySelector('.mc-sales-table-wrap');
    if (!document.querySelector('[data-invoice-workspace].is-detail-view')) {
        try {
            const saved = JSON.parse(sessionStorage.getItem(key) ?? 'null');
            if (saved && Number.isFinite(saved.top)) {
                requestAnimationFrame(() => {
                    window.scrollTo(0, saved.top);
                    if (scrollContainer) scrollContainer.scrollLeft = Number(saved.left) || 0;
                });
                sessionStorage.removeItem(key);
            }
        } catch { /* List navigation also works when session storage is unavailable. */ }
    }
    invoiceList.addEventListener('click', (event) => {
        if (!event.target.closest('tbody a')) return;
        try {
            sessionStorage.setItem(key, JSON.stringify({ top: window.scrollY, left: scrollContainer?.scrollLeft ?? 0 }));
        } catch { /* Storage is optional; the URL retains the current filters. */ }
    });
}

const adminMenuToggle = document.querySelector('[data-admin-menu-toggle]');
const adminSidebar = document.querySelector('#admin-sidebar');
if (adminMenuToggle instanceof HTMLButtonElement && adminSidebar instanceof HTMLElement) {
    const mobile = window.matchMedia('(max-width: 800px)');
    const main = document.querySelector('.mc-app-main');
    const isMenuOpen = () => mobile.matches
        ? document.body.classList.contains('mc-menu-open')
        : !document.body.classList.contains('mc-sidebar-collapsed');
    const syncMenu = () => {
        const open = isMenuOpen();
        adminSidebar.inert = !open;
        adminSidebar.setAttribute('aria-hidden', String(!open));
        adminMenuToggle.setAttribute('aria-expanded', String(open));
        if (main instanceof HTMLElement) main.inert = mobile.matches && open;
    };
    const setMenuOpen = (open, restoreFocus = false) => {
        if (mobile.matches) document.body.classList.toggle('mc-menu-open', open);
        else document.body.classList.toggle('mc-sidebar-collapsed', !open);
        syncMenu();
        if (open && mobile.matches) adminSidebar.querySelector('a')?.focus();
        else if (restoreFocus) adminMenuToggle.focus();
    };
    adminMenuToggle.addEventListener('click', () => setMenuOpen(!isMenuOpen()));
    document.querySelector('[data-admin-menu-backdrop]')?.addEventListener('click', () => setMenuOpen(false, true));
    document.querySelector('[data-admin-menu-close]')?.addEventListener('click', () => setMenuOpen(false, true));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobile.matches && isMenuOpen()) {
            setMenuOpen(false, true);
        }
        if (event.key === 'Tab' && mobile.matches && isMenuOpen()) {
            const items = [...adminSidebar.querySelectorAll('a, button, summary, input')]
                .filter((item) => !item.disabled && item.getClientRects().length);
            const first = items[0];
            const last = items.at(-1);
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault(); last?.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault(); first?.focus();
            }
        }
    });
    mobile.addEventListener('change', () => {
        document.body.classList.remove('mc-menu-open');
        syncMenu();
    });
    syncMenu();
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

/* GPL-2.0-or-later. Local, progressive UI enhancement; no network/payment calls. */
(() => {
    'use strict';
    const switcher = document.querySelector('[data-asset-switch]');
    if (!switcher) return;
    const form = switcher.closest('form');
    const tabs = [...switcher.querySelectorAll('[role="tab"][data-asset]')];
    const panels = [...form.querySelectorAll('[data-asset-panel]')];
    if (tabs.length < 2 || panels.length !== tabs.length) return;
    let current = null;

    const select = (asset, focus = false) => {
        const selected = tabs.find(tab => tab.dataset.asset === asset);
        if (!selected) return;
        const changed = current !== null && current !== asset;
        tabs.forEach(tab => {
            const active = tab === selected;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
        });
        panels.forEach(panel => {
            const active = panel.dataset.assetPanel === asset;
            panel.hidden = !active;
            panel.setAttribute('role', 'tabpanel');
            panel.setAttribute('aria-labelledby', 'asset-tab-' + panel.dataset.assetPanel.toLowerCase());
            panel.tabIndex = active ? 0 : -1;
            panel.querySelectorAll('input[name="route_code"]').forEach(input => {
                // Hidden token routes cannot validate or appear in the posted form.
                input.disabled = !active;
                if (changed) input.checked = false;
            });
        });
        current = asset;
        if (focus) selected.focus();
    };
    tabs.forEach(tab => {
        tab.addEventListener('click', () => select(tab.dataset.asset));
        tab.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const index = tabs.indexOf(tab);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
                : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
            select(tabs[next].dataset.asset, true);
        });
    });
    // A back/forward-restored radio determines the initial asset, if any.
    const restored = panels.find(panel => panel.querySelector('input[name="route_code"]:checked'));
    select(restored ? restored.dataset.assetPanel : tabs[0].dataset.asset);
    switcher.hidden = false;
})();

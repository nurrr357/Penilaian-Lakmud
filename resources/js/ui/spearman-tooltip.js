/* Tooltip untuk diagram SVG Spearman. Data teks diambil dari atribut data-tip
   yang dibuat SpearmanChart; tidak ada library tambahan. */
export function mountSpearmanTooltips() {
    document.querySelectorAll('.spearman-chart-wrap').forEach(wrap => {
        if (wrap.dataset.tooltipReady === '1') return;
        wrap.dataset.tooltipReady = '1';

        const tip = document.createElement('div');
        tip.className = 'spearman-tooltip';
        tip.setAttribute('role', 'status');
        tip.hidden = true;
        wrap.append(tip);

        const hide = () => { tip.hidden = true; };

        const show = (target, x, y) => {
            const text = target.dataset.tip;
            if (!text) return;
            tip.textContent = text;
            tip.style.left = `${Math.min(window.innerWidth - 12, Math.max(12, x))}px`;
            tip.style.top = `${Math.max(12, y)}px`;
            tip.hidden = false;
        };

        wrap.addEventListener('pointermove', event => {
            const target = event.target.closest('[data-tip]');
            if (!target) { hide(); return; }
            show(target, event.clientX, event.clientY);
        });
        wrap.addEventListener('pointerleave', hide);
        wrap.addEventListener('pointerdown', hide);

        wrap.addEventListener('focusin', event => {
            const target = event.target.closest('[data-tip]');
            if (!target) return;
            const box = target.getBoundingClientRect();
            show(target, box.left + box.width / 2, box.top);
        });
        wrap.addEventListener('focusout', hide);
        wrap.addEventListener('scroll', hide, { passive: true });
    });
}

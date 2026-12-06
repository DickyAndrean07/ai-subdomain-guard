document.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) {
        return;
    }

    const form = target.closest('form[data-auto-submit="true"]');
    if (form instanceof HTMLFormElement && form.checkValidity()) {
        form.submit();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter') {
        return;
    }

    const target = event.target;
    if (!(target instanceof HTMLInputElement)) {
        return;
    }

    const form = target.closest('form[data-auto-submit="true"]');
    if (form instanceof HTMLFormElement && form.checkValidity()) {
        event.preventDefault();
        form.submit();
    }
});

function bindCategoryFocus() {
    document.querySelectorAll('[data-category-scope]').forEach((scope) => {
        if (!(scope instanceof HTMLElement) || scope.dataset.catBound === '1') {
            return;
        }
        scope.dataset.catBound = '1';

        const cards = Array.from(scope.querySelectorAll('[data-cat-card]'));
        const rows = Array.from(scope.querySelectorAll('[data-cat-row]'));
        const segs = Array.from(scope.querySelectorAll('[data-cat-seg]'));

        const clear = () => {
            scope.classList.remove('has-cat-focus');
            cards.forEach((el) => el.classList.remove('is-active'));
            rows.forEach((el) => el.classList.remove('is-active'));
            segs.forEach((el) => el.classList.remove('is-active'));
        };

        const highlight = (catKey, focusedCard = null) => {
            if (!catKey) {
                clear();
                return;
            }
            scope.classList.add('has-cat-focus');
            cards.forEach((el) => {
                const match = focusedCard ? el === focusedCard : el.getAttribute('data-cat-card') === catKey;
                el.classList.toggle('is-active', match);
            });
            rows.forEach((el) => {
                const match = el.getAttribute('data-cat-row') === catKey;
                el.classList.toggle('is-active', match);
                if (match && focusedCard) {
                    el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                }
            });
            segs.forEach((el) => {
                el.classList.toggle('is-active', el.getAttribute('data-cat-seg') === catKey);
            });
        };

        cards.forEach((card) => {
            const catKey = card.getAttribute('data-cat-card');
            card.addEventListener('pointerenter', () => highlight(catKey, card));
            card.addEventListener('pointerleave', clear);
            card.addEventListener('focus', () => highlight(catKey, card));
            card.addEventListener('blur', clear);
        });

        rows.forEach((row) => {
            const catKey = row.getAttribute('data-cat-row');
            row.addEventListener('pointerenter', () => highlight(catKey));
            row.addEventListener('pointerleave', clear);
            row.addEventListener('focus', () => highlight(catKey));
            row.addEventListener('blur', clear);
        });

        segs.forEach((seg) => {
            const catKey = seg.getAttribute('data-cat-seg');
            seg.addEventListener('pointerenter', () => highlight(catKey));
            seg.addEventListener('pointerleave', clear);
        });
    });
}

document.addEventListener('DOMContentLoaded', bindCategoryFocus);
document.addEventListener('livewire:navigated', bindCategoryFocus);
bindCategoryFocus();

function bindInstantTargetsFilter() {
    document.querySelectorAll('[data-targets-filter]').forEach((root) => {
        if (!(root instanceof HTMLElement) || root.dataset.filterBound === '1') {
            return;
        }
        root.dataset.filterBound = '1';

        const allLoaded = root.dataset.allLoaded === '1';
        const links = Array.from(root.querySelectorAll('[data-filter-cat]'));
        const items = Array.from(root.querySelectorAll('[data-target-item]'));
        const listEl = root.querySelector('[data-targets-list]');
        const emptyEl = root.querySelector('[data-targets-empty]');
        const titleEl = root.querySelector('[data-active-cat-title]');
        const countEl = root.querySelector('[data-active-cat-count]');
        const dotEl = root.querySelector('[data-active-cat-dot]');
        const searchInput = root.querySelector('[data-targets-search]');
        const resetLink = root.querySelector('[data-targets-reset]');
        const searchForm = searchInput ? searchInput.closest('form') : null;
        const totalCount = Number(root.dataset.totalCount || '0');

        let activeCat = (root.querySelector('[data-filter-cat].is-selected')?.getAttribute('data-filter-cat')) || 'all';

        const updateUrl = (cat, q) => {
            const url = new URL(window.location.href);
            if (cat && cat !== 'all') {
                url.searchParams.set('category', cat);
            } else {
                url.searchParams.delete('category');
            }
            if (q) {
                url.searchParams.set('q', q);
            } else {
                url.searchParams.delete('q');
            }
            window.history.replaceState({}, '', url.toString());
        };

        const applyClientFilter = (cat) => {
            activeCat = cat;
            const q = searchInput instanceof HTMLInputElement ? searchInput.value.trim().toLowerCase() : '';
            const activeLink = links.find((l) => l.getAttribute('data-filter-cat') === cat) || links[0];
            const label = activeLink?.getAttribute('data-cat-label') || 'Semua Kategori';
            const color = activeLink?.getAttribute('data-cat-color') || '#ceed93';

            links.forEach((l) => l.classList.toggle('is-selected', l === activeLink));
            if (titleEl) titleEl.textContent = label;
            if (dotEl instanceof HTMLElement) dotEl.style.background = color;

            let visible = 0;
            items.forEach((li) => {
                const itemCat = li.getAttribute('data-target-cat') || '';
                const itemText = li.getAttribute('data-target-text') || '';
                const show = (cat === 'all' || itemCat === cat) && (!q || itemText.includes(q));
                li.classList.toggle('hidden', !show);
                const badge = li.querySelector('[data-target-cat-badge]');
                if (badge) badge.classList.toggle('hidden', cat !== 'all');
                if (show) visible++;
            });

            if (countEl) countEl.textContent = `${visible} subdomain terdaftar`;
            if (listEl) listEl.classList.toggle('hidden', visible === 0);
            if (emptyEl) {
                emptyEl.classList.toggle('hidden', visible > 0);
                if (visible === 0) {
                    if (totalCount === 0) {
                        emptyEl.textContent = 'Belum ada target.';
                    } else if (q) {
                        emptyEl.textContent = `Tidak ada subdomain yang cocok dengan pencarian "${searchInput.value.trim()}".`;
                    } else {
                        emptyEl.textContent = `Belum ada subdomain terdaftar pada kategori ${label}.`;
                    }
                }
            }
            if (resetLink) resetLink.classList.toggle('hidden', !q);
            updateUrl(cat, searchInput instanceof HTMLInputElement ? searchInput.value.trim() : '');
        };

        if (allLoaded) {
            links.forEach((link) => {
                link.addEventListener('click', (event) => {
                    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                        return;
                    }
                    event.preventDefault();
                    applyClientFilter(link.getAttribute('data-filter-cat') || 'all');
                });
            });

            if (searchInput instanceof HTMLInputElement) {
                searchInput.addEventListener('input', () => applyClientFilter(activeCat));
            }
            if (searchForm instanceof HTMLFormElement) {
                searchForm.addEventListener('submit', (event) => {
                    event.preventDefault();
                    applyClientFilter(activeCat);
                });
            }
            if (resetLink) {
                resetLink.addEventListener('click', (event) => {
                    event.preventDefault();
                    if (searchInput instanceof HTMLInputElement) searchInput.value = '';
                    applyClientFilter(activeCat);
                });
            }
        } else {
            // If user opened a pre-filtered URL directly (e.g. after F5), swap content via fetch without scroll jump.
            links.forEach((link) => {
                link.addEventListener('click', async (event) => {
                    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                        return;
                    }
                    event.preventDefault();
                    const href = link.getAttribute('href');
                    if (!href) return;
                    try {
                        const res = await fetch(href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                        if (!res.ok) {
                            window.location.href = href;
                            return;
                        }
                        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                        const nextRoot = doc.querySelector('[data-targets-filter]');
                        if (nextRoot) {
                            root.replaceWith(nextRoot);
                            window.history.replaceState({}, '', href);
                            bindInstantTargetsFilter();
                        }
                    } catch {
                        window.location.href = href;
                    }
                });
            });
        }
    });
}

document.addEventListener('DOMContentLoaded', bindInstantTargetsFilter);
document.addEventListener('livewire:navigated', bindInstantTargetsFilter);
bindInstantTargetsFilter();

function bindMeterDial() {
    document.querySelectorAll('[data-meter-dial]').forEach((dial) => {
        if (!(dial instanceof HTMLElement) || dial.dataset.dialBound === '1') {
            return;
        }
        dial.dataset.dialBound = '1';

        let stops;
        try {
            stops = JSON.parse(dial.dataset.stops || '{}');
        } catch {
            return;
        }

        const valueEl = dial.querySelector('[data-meter-value]');
        const unitEl = dial.querySelector('[data-meter-unit]');
        const arcEl = dial.querySelector('[data-dial-arc]');
        const stopGroups = Array.from(dial.querySelectorAll('.dial-stop[data-dial-trigger]'));
        const triggers = Array.from(dial.querySelectorAll('[data-dial-trigger]'));
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const formatter = new Intl.NumberFormat('id-ID');

        let currentValue = Number(stops.center?.value ?? 0);
        let pinnedState = 'center';
        let rafId = 0;

        const animateNumber = (targetVal) => {
            if (!valueEl) return;
            if (rafId) cancelAnimationFrame(rafId);
            if (reducedMotion || currentValue === targetVal) {
                currentValue = targetVal;
                valueEl.textContent = formatter.format(targetVal);
                return;
            }
            const startVal = currentValue;
            const startTime = performance.now();
            const duration = 240;
            const step = (now) => {
                const t = Math.min(1, (now - startTime) / duration);
                const eased = 1 - Math.pow(1 - t, 3);
                const val = Math.round(startVal + (targetVal - startVal) * eased);
                valueEl.textContent = formatter.format(val);
                if (t < 1) {
                    rafId = requestAnimationFrame(step);
                } else {
                    currentValue = targetVal;
                    valueEl.textContent = formatter.format(targetVal);
                    rafId = 0;
                }
            };
            rafId = requestAnimationFrame(step);
        };

        const setState = (stateKey) => {
            const stop = stops[stateKey];
            if (!stop) return;
            dial.dataset.dialState = stateKey;
            animateNumber(Number(stop.value));
            if (unitEl) unitEl.textContent = String(stop.unit);
            if (arcEl instanceof SVGElement) {
                arcEl.setAttribute('stroke-dashoffset', String(stop.offset));
                arcEl.style.stroke = String(stop.color);
            }
            stopGroups.forEach((g) => {
                g.classList.toggle('is-active', g.getAttribute('data-dial-trigger') === stateKey);
            });
        };

        triggers.forEach((el) => {
            const stateKey = el.getAttribute('data-dial-trigger');
            if (!stateKey) return;
            el.addEventListener('pointerenter', () => setState(stateKey));
            el.addEventListener('focus', () => setState(stateKey));
            el.addEventListener('click', () => {
                pinnedState = stateKey;
                setState(stateKey);
            });
            el.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    pinnedState = stateKey;
                    setState(stateKey);
                }
            });
        });

        dial.addEventListener('pointerleave', () => setState(pinnedState));
    });
}

document.addEventListener('DOMContentLoaded', bindMeterDial);
document.addEventListener('livewire:navigated', bindMeterDial);
bindMeterDial();

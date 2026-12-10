document.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) {
        return;
    }

    const form = target.closest('form[data-auto-submit="true"]');
    if (form instanceof HTMLFormElement) {
        if (target.hasAttribute('data-report-manual-date')) {
            const periodInput = form.querySelector('[data-report-period-input]');
            if (periodInput instanceof HTMLInputElement) {
                periodInput.value = 'custom';
            }
            const anchorInput = form.querySelector('[data-report-anchor-input]');
            if (anchorInput instanceof HTMLInputElement) {
                anchorInput.disabled = true;
            }
        }
        if (form.checkValidity()) {
            form.submit();
        }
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
        const spotlight = document.querySelector('[data-host-spotlight]');
        const scrollHost = scope.querySelector('.hosts-bento');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        let activeSpotlightCard = null;
        let closeTimer = 0;
        let openRaf = 0;

        const iconForState = (state) => {
            if (state === 'ok') return '✓';
            if (state === 'warn') return '!';
            if (state === 'danger') return '✕';
            return '—';
        };

        const cancelPending = () => {
            if (closeTimer) {
                window.clearTimeout(closeTimer);
                closeTimer = 0;
            }
            if (openRaf) {
                cancelAnimationFrame(openRaf);
                openRaf = 0;
            }
        };

        const hideSpotlight = () => {
            cancelPending();
            activeSpotlightCard = null;
            scope.classList.remove('has-card-spotlight');
            if (spotlight instanceof HTMLElement) {
                spotlight.classList.remove('is-open', 'is-snapping');
            }
        };

        const renderSpotlightContent = (container, summary) => {
            container.textContent = '';
            container.style.setProperty('--cat-color', summary.color || '#ceed93');

            const inner = document.createElement('div');
            inner.className = 'host-spotlight-inner';

            const head = document.createElement('div');
            head.className = 'host-spotlight-head';

            const idBox = document.createElement('div');
            idBox.className = 'host-spotlight-id';
            const dot = document.createElement('span');
            dot.className = 'cat-dot';
            dot.style.background = summary.color || '#ceed93';
            const titleEl = document.createElement('strong');
            titleEl.textContent = String(summary.title || summary.host || '');
            const hostEl = document.createElement('small');
            const path = summary.path && summary.path !== '/' ? summary.path : '';
            hostEl.textContent = `${summary.host || ''}${path}`;
            idBox.append(dot, titleEl, hostEl);

            const badge = document.createElement('span');
            badge.className = `host-spotlight-badge ${summary.active ? 'is-active' : 'is-inactive'}`;
            badge.textContent = summary.active ? 'Aktif' : 'Nonaktif';
            head.append(idBox, badge);

            const list = document.createElement('ul');
            list.className = 'host-spotlight-list';
            const checks = Array.isArray(summary.checks) ? summary.checks : [];
            checks.forEach((item) => {
                const state = ['ok', 'warn', 'danger', 'none'].includes(item.state) ? item.state : 'none';
                const li = document.createElement('li');
                li.className = `host-spotlight-row is-${state}`;

                const icon = document.createElement('span');
                icon.className = 'host-spotlight-icon';
                icon.textContent = iconForState(state);

                const keyEl = document.createElement('span');
                keyEl.className = 'host-spotlight-key';
                keyEl.textContent = String(item.title || '');

                const valEl = document.createElement('span');
                valEl.className = 'host-spotlight-val';
                valEl.textContent = String(item.label || '');

                li.append(icon, keyEl, valEl);
                list.appendChild(li);
            });

            const foot = document.createElement('div');
            foot.className = 'host-spotlight-foot';
            const timeEl = document.createElement('span');
            timeEl.textContent = String(summary.checked_at || '');
            const ctaEl = document.createElement('em');
            ctaEl.textContent = 'Detail →';
            foot.append(timeEl, ctaEl);

            inner.append(head, list, foot);
            container.appendChild(inner);
        };

        const snapSpotlightGeometryToCard = (card) => {
            if (!(spotlight instanceof HTMLElement)) {
                return;
            }
            const cardRect = card.getBoundingClientRect();
            const cardIndex = cards.indexOf(card);
            const gridStyles = scrollHost instanceof HTMLElement ? window.getComputedStyle(scrollHost) : null;
            const colGap = gridStyles ? (parseFloat(gridStyles.columnGap) || 8) : 8;
            const rowGap = gridStyles ? (parseFloat(gridStyles.rowGap) || 8) : 8;

            // Detect real rendered grid columns & rows from live card rects
            let colCount = 1;
            if (cards.length > 1) {
                const firstTop = Math.round(cards[0].getBoundingClientRect().top);
                colCount = 0;
                for (let i = 0; i < cards.length; i++) {
                    if (Math.abs(Math.round(cards[i].getBoundingClientRect().top) - firstTop) <= 4) {
                        colCount++;
                    } else {
                        break;
                    }
                }
                colCount = Math.max(1, colCount);
            }

            const totalRows = Math.max(1, Math.ceil(cards.length / colCount));
            const col = cardIndex >= 0 ? (cardIndex % colCount) : 0;
            const row = cardIndex >= 0 ? Math.floor(cardIndex / colCount) : 0;

            // Decide exact 2x2 grid block (4 kotak) without leaving the grid boundaries
            const hostRect = scrollHost instanceof HTMLElement
                ? scrollHost.getBoundingClientRect()
                : { top: 10, bottom: window.innerHeight - 10 };
            const defaultWidth = colCount >= 2 ? (cardRect.width * 2 + colGap) : cardRect.width;
            const defaultHeight = cardRect.height * 2 + rowGap;

            const expandRight = col < colCount - 1 || colCount === 1;
            const fitsBelow = cardRect.top + defaultHeight <= Math.min(hostRect.bottom + 6, window.innerHeight - 10);
            const expandDown = totalRows === 1 || row === 0 ? true : (row < totalRows - 1 && fitsBelow);

            const startCol = expandRight ? col : Math.max(0, col - 1);
            const endCol = expandRight ? Math.min(colCount - 1, col + 1) : col;
            const startRow = expandDown ? row : Math.max(0, row - 1);
            const endRow = expandDown ? Math.min(totalRows - 1, row + 1) : row;

            const spanCols = Math.max(1, endCol - startCol + 1);
            const spanRows = Math.max(1, endRow - startRow + 1);

            let left = expandRight ? cardRect.left : (cardRect.right - defaultWidth);
            let top = expandDown ? cardRect.top : (cardRect.bottom - defaultHeight);
            let right = left + (spanCols >= 2 ? defaultWidth : cardRect.width);
            let bottom = top + (spanRows >= 2 ? defaultHeight : defaultHeight);

            // Snap pixel-perfectly to actual neighbor cell outer edges when present
            const topLeftCard = cards[startRow * colCount + startCol];
            const topRightCard = cards[startRow * colCount + endCol];
            const bottomLeftCard = cards[endRow * colCount + startCol];
            const bottomRightCard = cards[endRow * colCount + endCol];

            if (topLeftCard) {
                const r = topLeftCard.getBoundingClientRect();
                left = r.left;
                top = r.top;
            }
            if (topRightCard) {
                right = topRightCard.getBoundingClientRect().right;
            }
            if (bottomLeftCard) {
                bottom = bottomLeftCard.getBoundingClientRect().bottom;
            } else if (bottomRightCard) {
                bottom = bottomRightCard.getBoundingClientRect().bottom;
            }

            // Ensure 2-row height even when bottom row is partially filled
            if (bottom - top < cardRect.height * 1.5) {
                if (expandDown) {
                    bottom = top + defaultHeight;
                } else {
                    top = bottom - defaultHeight;
                }
            }

            const spotWidth = Math.min(window.innerWidth - 20, Math.round(right - left));
            const spotHeight = Math.round(bottom - top);

            left = Math.max(10, Math.min(window.innerWidth - spotWidth - 10, left));
            top = Math.max(10, Math.min(window.innerHeight - spotHeight - 10, top));

            const originX = expandRight ? 0 : 100;
            const originY = expandDown ? 0 : 100;
            const scaleX = Math.max(0.25, Math.min(1, cardRect.width / spotWidth));
            const scaleY = Math.max(0.25, Math.min(1, cardRect.height / spotHeight));

            spotlight.style.width = `${spotWidth}px`;
            spotlight.style.height = `${spotHeight}px`;
            spotlight.style.left = `${Math.round(left)}px`;
            spotlight.style.top = `${Math.round(top)}px`;
            spotlight.style.setProperty('--spot-ox', `${originX}%`);
            spotlight.style.setProperty('--spot-oy', `${originY}%`);
            spotlight.style.setProperty('--spot-sx', scaleX.toFixed(4));
            spotlight.style.setProperty('--spot-sy', scaleY.toFixed(4));
        };

        const showSpotlight = (card) => {
            if (!(spotlight instanceof HTMLElement)) {
                return;
            }
            const raw = card.getAttribute('data-host-summary');
            if (!raw) {
                hideSpotlight();
                return;
            }
            let summary;
            try {
                summary = JSON.parse(raw);
            } catch {
                hideSpotlight();
                return;
            }

            cancelPending();
            if (activeSpotlightCard === card && spotlight.classList.contains('is-open')) {
                return;
            }
            activeSpotlightCard = card;
            scope.classList.add('has-card-spotlight');

            renderSpotlightContent(spotlight, summary);

            if (reducedMotion) {
                snapSpotlightGeometryToCard(card);
                spotlight.classList.remove('is-snapping');
                spotlight.classList.add('is-open');
                return;
            }

            // FLIP: snap instantly to the hovered card's exact small rect (no fly-in from 0,0!)
            spotlight.classList.add('is-snapping');
            spotlight.classList.remove('is-open');
            snapSpotlightGeometryToCard(card);
            void spotlight.offsetWidth; // Force reflow at collapsed card rect + blur(18px)

            // Play: expand smoothly from card's corner to 2x2 grid block + blur -> sharp
            spotlight.classList.remove('is-snapping');
            openRaf = requestAnimationFrame(() => {
                openRaf = 0;
                if (activeSpotlightCard === card) {
                    spotlight.classList.add('is-open');
                }
            });
        };

        const clearNow = () => {
            scope.classList.remove('has-cat-focus', 'has-card-spotlight');
            cards.forEach((el) => el.classList.remove('is-active'));
            rows.forEach((el) => el.classList.remove('is-active'));
            segs.forEach((el) => el.classList.remove('is-active'));
            hideSpotlight();
        };

        const scheduleClear = () => {
            cancelPending();
            closeTimer = window.setTimeout(() => {
                closeTimer = 0;
                clearNow();
            }, 65);
        };

        const highlight = (catKey, focusedCard = null) => {
            cancelPending();
            if (!catKey) {
                clearNow();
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
            if (focusedCard instanceof HTMLElement) {
                showSpotlight(focusedCard);
            } else {
                hideSpotlight();
            }
        };

        cards.forEach((card) => {
            const catKey = card.getAttribute('data-cat-card');
            card.addEventListener('pointerenter', (event) => {
                if (event.pointerType === 'touch') return;
                highlight(catKey, card);
            });
            card.addEventListener('pointerleave', scheduleClear);
            card.addEventListener('focus', () => highlight(catKey, card));
            card.addEventListener('blur', clearNow);
        });

        rows.forEach((row) => {
            const catKey = row.getAttribute('data-cat-row');
            row.addEventListener('pointerenter', () => highlight(catKey));
            row.addEventListener('pointerleave', clearNow);
            row.addEventListener('focus', () => highlight(catKey));
            row.addEventListener('blur', clearNow);
        });

        segs.forEach((seg) => {
            const catKey = seg.getAttribute('data-cat-seg');
            seg.addEventListener('pointerenter', () => highlight(catKey));
            seg.addEventListener('pointerleave', clearNow);
        });

        if (scrollHost instanceof HTMLElement) {
            scrollHost.addEventListener('scroll', hideSpotlight, { passive: true });
        }
        window.addEventListener('resize', hideSpotlight, { passive: true });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                clearNow();
            }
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
            if (valueEl && typeof valueEl._cancelRoll === 'function') {
                valueEl._cancelRoll();
            }
            if (arcEl instanceof SVGElement) {
                arcEl.style.animation = 'none';
            }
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

function bindBentoPreload() {
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const formatter = new Intl.NumberFormat('id-ID');

    document.querySelectorAll('[data-bento-preload]').forEach((bento) => {
        if (!(bento instanceof HTMLElement) || bento.dataset.preloadBound === '1') {
            return;
        }
        bento.dataset.preloadBound = '1';

        if (reducedMotion) {
            return;
        }

        // 1. Snappy number roll / count-up towards exact real DB counts (0 stays 0)
        bento.querySelectorAll('[data-roll-number]').forEach((el) => {
            if (!(el instanceof HTMLElement)) {
                return;
            }
            const target = Number(el.dataset.rollNumber ?? '0');
            if (!Number.isFinite(target) || target <= 0) {
                return;
            }
            const delay = Math.max(0, Number(el.dataset.rollDelay ?? '280'));
            const duration = target >= 10 ? 1250 : 900;
            let rafId = 0;
            let timerId = 0;
            let cancelled = false;
            let lastStepAt = 0;

            el._cancelRoll = () => {
                cancelled = true;
                if (timerId) window.clearTimeout(timerId);
                if (rafId) cancelAnimationFrame(rafId);
            };

            el.textContent = formatter.format(0);
            timerId = window.setTimeout(() => {
                if (cancelled) return;
                const startTime = performance.now();
                const tick = (now) => {
                    if (cancelled) return;
                    const t = Math.min(1, (now - startTime) / duration);
                    if (t < 1 && now - lastStepAt < 38) {
                        rafId = requestAnimationFrame(tick);
                        return;
                    }
                    lastStepAt = now;
                    const eased = 1 - Math.pow(1 - t, 3);
                    let displayVal = Math.round(target * eased);
                    if (t < 0.55 && target >= 10) {
                        const jitter = Math.round(Math.sin(now * 0.03) * Math.max(1, target * 0.16));
                        displayVal = Math.max(1, Math.min(target, displayVal + jitter));
                    }
                    el.textContent = formatter.format(displayVal);
                    if (t < 1) {
                        rafId = requestAnimationFrame(tick);
                    } else {
                        el.textContent = formatter.format(target);
                        rafId = 0;
                    }
                };
                rafId = requestAnimationFrame(tick);
            }, delay);
        });

        // 2. Terminal typewriter reveal on intro-foot monospace caption
        bento.querySelectorAll('[data-terminal-reveal]').forEach((el) => {
            if (!(el instanceof HTMLElement)) {
                return;
            }
            const lines = el.innerHTML.split(/<br\s*\/?>/i).map((part) => {
                const tmp = document.createElement('span');
                tmp.innerHTML = part;
                return (tmp.textContent || '').trim();
            }).filter((line) => line.length > 0);

            if (lines.length === 0) {
                return;
            }

            const fullText = lines.join('\n');
            const totalChars = fullText.length;
            const duration = 1150;
            const delay = 280;

            const renderSlice = (count, showCursor) => {
                const visible = fullText.slice(0, count);
                const splitAt = Math.max(0, visible.length - 5);
                const settled = visible.slice(0, splitAt);
                const fresh = visible.slice(splitAt);

                el.textContent = '';
                const appendWithBreaks = (container, text, accent) => {
                    const parts = text.split('\n');
                    parts.forEach((segment, idx) => {
                        if (idx > 0) container.appendChild(document.createElement('br'));
                        if (segment.length > 0) {
                            if (accent) {
                                const span = document.createElement('span');
                                span.className = 'terminal-typing-accent';
                                span.textContent = segment;
                                container.appendChild(span);
                            } else {
                                container.appendChild(document.createTextNode(segment));
                            }
                        }
                    });
                };

                appendWithBreaks(el, settled, false);
                appendWithBreaks(el, fresh, showCursor);

                if (showCursor) {
                    const cursor = document.createElement('span');
                    cursor.className = 'terminal-cursor';
                    cursor.setAttribute('aria-hidden', 'true');
                    el.appendChild(cursor);
                }
            };

            el.style.minHeight = `${el.getBoundingClientRect().height}px`;
            renderSlice(0, true);

            window.setTimeout(() => {
                const startTime = performance.now();
                const tick = (now) => {
                    const t = Math.min(1, (now - startTime) / duration);
                    const chars = Math.min(totalChars, Math.ceil(totalChars * t));
                    renderSlice(chars, true);
                    if (t < 1) {
                        requestAnimationFrame(tick);
                    } else {
                        window.setTimeout(() => {
                            renderSlice(totalChars, false);
                            el.style.minHeight = '';
                        }, 360);
                    }
                };
                requestAnimationFrame(tick);
            }, delay);
        });
    });
}

document.addEventListener('DOMContentLoaded', bindBentoPreload);
document.addEventListener('livewire:navigated', bindBentoPreload);
bindBentoPreload();

function bindQueueFilters() {
    document.querySelectorAll('[data-queue-scope]').forEach((scope) => {
        if (!(scope instanceof HTMLElement) || scope.dataset.queueBound === '1') {
            return;
        }
        scope.dataset.queueBound = '1';

        const buttons = Array.from(scope.querySelectorAll('[data-queue-filter]'));
        const items = Array.from(scope.querySelectorAll('[data-attention-item]'));
        const emptyEl = scope.querySelector('[data-queue-filter-empty]');

        if (buttons.length === 0) {
            return;
        }

        const applyFilter = (track) => {
            buttons.forEach((btn) => {
                const active = btn.getAttribute('data-queue-filter') === track;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            let visible = 0;
            items.forEach((el) => {
                const match = track === 'all' || el.getAttribute('data-attention-item') === track;
                el.classList.toggle('hidden', !match);
                if (el instanceof HTMLElement) {
                    el.hidden = !match;
                }
                if (match) {
                    visible++;
                }
            });

            if (emptyEl) {
                const shouldHideEmpty = visible > 0 || items.length === 0;
                emptyEl.classList.toggle('hidden', shouldHideEmpty);
                if (emptyEl instanceof HTMLElement) {
                    emptyEl.hidden = shouldHideEmpty;
                }
            }
        };

        buttons.forEach((btn) => {
            btn.addEventListener('click', () => {
                applyFilter(btn.getAttribute('data-queue-filter') || 'all');
            });
        });
    });
}

document.addEventListener('DOMContentLoaded', bindQueueFilters);
document.addEventListener('livewire:navigated', bindQueueFilters);
bindQueueFilters();

function bindScheduleTimePreview() {
    document.querySelectorAll('[data-schedule-time-scope]').forEach((scope) => {
        if (!(scope instanceof HTMLElement) || scope.dataset.timeBound === '1') {
            return;
        }
        scope.dataset.timeBound = '1';

        const input = scope.querySelector('[data-schedule-time-input]');
        const label = scope.querySelector('[data-schedule-time-label]');
        const midnightHint = scope.querySelector('[data-schedule-midnight-hint]');
        const presets = Array.from(scope.querySelectorAll('[data-schedule-time-preset]'));

        if (!(input instanceof HTMLInputElement) || !(label instanceof HTMLElement)) {
            return;
        }

        const describeTime = (val) => {
            const match = /^(\d{2}):(\d{2})$/.exec((val || '').trim());
            if (!match) {
                return 'Belum dipilih';
            }
            const hour = Number(match[1]);
            const minute = Number(match[2]);
            let part = 'malam';
            if (hour === 0 && minute === 0) {
                part = 'tengah malam / dini hari';
            } else if (hour < 5) {
                part = 'dini hari';
            } else if (hour < 11) {
                part = 'pagi';
            } else if (hour < 15) {
                part = 'siang';
            } else if (hour < 18) {
                part = 'sore';
            }
            return `${match[1]}:${match[2]} WIB (${part})`;
        };

        const sync = () => {
            const val = input.value || '';
            label.textContent = describeTime(val);
            if (midnightHint instanceof HTMLElement) {
                midnightHint.classList.toggle('hidden', !val.startsWith('00:'));
            }
        };

        input.addEventListener('input', sync);
        input.addEventListener('change', sync);
        presets.forEach((btn) => {
            btn.addEventListener('click', () => {
                const preset = btn.getAttribute('data-schedule-time-preset');
                if (preset) {
                    input.value = preset;
                    sync();
                }
            });
        });

        sync();
    });
}

document.addEventListener('DOMContentLoaded', bindScheduleTimePreview);
document.addEventListener('livewire:navigated', bindScheduleTimePreview);
bindScheduleTimePreview();

(function () {
    const config = window.PeraPortalConfig || {};
    const root = document.getElementById('pera-portal-root');

    if (!root) {
        return;
    }

    const mode = ['internal', 'external', 'investor'].indexOf(String(config.mode || '').toLowerCase()) >= 0
        ? String(config.mode || '').toLowerCase()
        : 'external';

    root.classList.add('mode-' + mode);

    const svgPanel = root.querySelector('.pera-portal-panel--svg');
    const svgContainer = root.querySelector('.pera-portal-svg-placeholder');
    const detailsContainer = root.querySelector('.pera-portal-details-placeholder');
    const planContainer = root.querySelector('.pera-portal-plan-placeholder');
    const filtersContainer = root.querySelector('.pera-portal-filters');
    const countsContainer = root.querySelector('.pera-portal-counts');
    const floorSelect = root.querySelector('.pera-portal-floor-select');
    const shortlistCountEl = root.querySelector('[data-shortlist-count]');
    const shortlistClearBtn = root.querySelector('[data-shortlist-clear]');
    const compareContainer = root.querySelector('.pera-portal-compare');
    const compareBody = root.querySelector('[data-compare-body]');
    const shareContainer = root.querySelector('.pera-portal-share');
    const toastEl = root.querySelector('[data-share-toast]');
    const newWinLink = root.querySelector('[data-share="newwin"]');
    const summaryContainer = root.querySelector('.pera-portal-summary');
    const summaryTotalEl = root.querySelector('[data-summary-total]');
    const summaryPpsEl = root.querySelector('[data-summary-pps]');
    const summarySizeEl = root.querySelector('[data-summary-size]');
    const summaryCountEl = root.querySelector('[data-summary-count]');
    const quoteToolsContainer = root.querySelector('[data-quote-tools]');
    const colorModeButtons = root.querySelectorAll('[data-color-mode]');
    const restBase = typeof config.rest_url === 'string' ? config.rest_url : '';
    const headers = {
        'X-WP-Nonce': String(config.nonce || ''),
    };

    const urlParams = new URLSearchParams(window.location.search || '');
    const initialUnitsParam = String(urlParams.get('units') || '');
    const statusKeys = ['available', 'reserved', 'sold'];

    function preparePrintPlanFallback() {
        const printScope = document.getElementById('portal-print-scope');
        const scope = printScope || root;
        if (!scope || !scope.querySelector) {
            return;
        }

        const canvas = scope.querySelector('.portal-print-section--plan canvas');
        if (!canvas || scope.querySelector('img[data-print-temp="1"]')) {
            return;
        }

        try {
            const dataUrl = canvas.toDataURL('image/png');
            if (!dataUrl) {
                return;
            }

            const img = document.createElement('img');
            img.src = dataUrl;
            img.alt = 'Apartment plan print preview';
            img.className = 'portal-print-canvas-fallback';
            img.dataset.printTemp = '1';
            canvas.insertAdjacentElement('afterend', img);
        } catch (error) {
            return;
        }
    }

    window.addEventListener('afterprint', function () {
        document.querySelectorAll('img[data-print-temp="1"]').forEach(function (node) {
            if (node && node.parentNode) {
                node.parentNode.removeChild(node);
            }
        });
    });

    function safeText(v) {
        return (v == null) ? '' : String(v);
    }

    function isSafeHttpUrl(u) {
        const value = safeText(u).trim();
        if (!value) {
            return false;
        }

        try {
            const parsed = new URL(value, window.location.origin);
            return parsed.protocol === 'http:' || parsed.protocol === 'https:';
        } catch (e) {
            return false;
        }
    }

    function safeUrl(u) {
        return isSafeHttpUrl(u) ? new URL(safeText(u).trim(), window.location.origin).toString() : '';
    }

    function stripSvgDangerous(svgEl) {
        if (!svgEl || !svgEl.querySelectorAll) {
            return;
        }

        svgEl.querySelectorAll('script, foreignObject').forEach(function (node) {
            if (node.parentNode) {
                node.parentNode.removeChild(node);
            }
        });

        const allNodes = [svgEl].concat(Array.from(svgEl.querySelectorAll('*')));

        allNodes.forEach(function (node) {
            Array.from(node.attributes || []).forEach(function (attr) {
                const attrName = safeText(attr.name).toLowerCase();
                const attrValue = safeText(attr.value).trim();

                if (attrName.indexOf('on') === 0) {
                    node.removeAttribute(attr.name);
                    return;
                }

                if (attrName === 'href' || attrName === 'xlink:href' || attrName === 'src') {
                    if (/^\s*javascript:/i.test(attrValue)) {
                        node.removeAttribute(attr.name);
                    }
                }

                if (attrName === 'style') {
                    node.removeAttribute(attr.name);
                }
            });
        });
    }

    function parseUnitsParam(value) {
        if (!value) return [];

        return value
            .split(',')
            .map(function (v) {
                return v.trim();
            })
            .filter(function (v) {
                return v.length > 0;
            });
    }

    const initialShortlistCodes = parseUnitsParam(initialUnitsParam);

    const state = {
        buildingId: Number(urlParams.get('building_id') || config.building_id || 0),
        floorId: Number(urlParams.get('floor_id') || config.floor_id || 0),
        selectedUnitCode: String(urlParams.get('unit') || ''),
        colorMode: mode === 'investor' ? 'price' : 'availability',
    };

    let selectedElement = null;
    let selectedUnit = null;
    let unitsData = [];
    let svgUnits = [];
    let floorsData = [];
    const shortlist = new Map();
    const tooltip = document.createElement('div');
    tooltip.className = 'pera-portal-tooltip';
    tooltip.hidden = true;
    root.appendChild(tooltip);
    let tooltipPinned = false;
    function hideTooltip() {
        tooltip.hidden = true;
        tooltipPinned = false;
        tooltip.classList.remove('is-pinned');
    }
    root.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !tooltip.hidden) hideTooltip();
    });

    function normalizeStatus(status) {
        const normalized = String(status || '').toLowerCase();
        return statusKeys.indexOf(normalized) >= 0 ? normalized : 'available';
    }

    function shouldShowPrice() {
        return true;
    }

    function formatValue(value) {
        return value ?? '—';
    }

    function formatPrice(unit) {
        const price = unit && typeof unit.price === 'number' ? unit.price : null;
        if (price === null) {
            return '—';
        }
        return money(price,unit.currency);
    }

    function getHeatMetric(unit) {
        if (unit && typeof unit.price_per_sqm === 'number') {
            return unit.price_per_sqm;
        }

        return unit && typeof unit.price === 'number' ? unit.price : null;
    }

    const buildings = Array.isArray(config.buildings) ? config.buildings : [];
    const buildingSelect = root.querySelector('[data-building]');
    const compareNotice = root.querySelector('[data-compare-notice]');
    const retryComparison = root.querySelector('[data-compare-retry]');
    const jump = root.querySelector('[data-jump]');
    const storageKey = config.shortlist_scope ? 'pera-portal:' + config.shortlist_scope + ':' + mode : null;
    const number = new Intl.NumberFormat('en-GB', {maximumFractionDigits:2});
    const money = (value, currency) => Number.isFinite(value) ? number.format(value) + (currency ? ' ' + currency : '') : '—';
    const unitKey = unit => String(unit.id);
    let refreshTicket = 0;
    let switchTicket = 0;
    let restartSearch;
    let legacyCodes = initialShortlistCodes;
    let stored = '';
    try {
        if (storageKey && !urlParams.has('units')) stored = sessionStorage.getItem(storageKey) || '';
    } catch (_) { /* The URL also works when storage is disabled. */ }
    const selectedIds = new Set(parseUnitsParam(urlParams.get('compare_ids') ?? stored)
        .filter(id => /^[1-9]\d{0,17}$/.test(id)));

    function setShortlistCount() {
        const count = selectedIds.size;
        if (shortlistCountEl) shortlistCountEl.textContent = String(count);
        if (shortlistClearBtn) shortlistClearBtn.disabled = !count;
        for (const button of root.querySelectorAll('[data-jump]')) {
            button.disabled = !count;
            button.textContent = 'Compare (' + count + ')';
        }
        for (const button of root.querySelectorAll('[data-save-id]')) {
            const saved = selectedIds.has(button.dataset.saveId);
            button.setAttribute('aria-pressed', String(saved));
            button.textContent = saved ? 'Remove from shortlist' : 'Add to shortlist';
        }
        for (const entry of svgUnits) {
            entry.element.classList.toggle('is-shortlisted', selectedIds.has(unitKey(entry.unit)));
        }
    }

    function shortlistButton(unit) {
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.saveId = unitKey(unit);
        button.setAttribute('aria-label', 'Shortlist ' + unit.unit_code);
        button.onclick = () => toggleShortlist(unit);
        return button;
    }

    function renderCompareTable() {
        if (!compareBody || !compareContainer) return;
        compareBody.replaceChildren();
        if (!selectedIds.size) compareContainer.hidden = true;
        const units = [...selectedIds].map(id => shortlist.get(id)).filter(Boolean);
        if (!units.length) return;
        function line(label, read) {
            const tr = document.createElement('tr');
            const heading = document.createElement('th');
            heading.scope = 'row';
            heading.textContent = label;
            tr.append(heading);
            for (const unit of units) {
                const cell = document.createElement('td');
                const value = read(unit);
                if (value instanceof Node) cell.append(value);
                else cell.textContent = value === '' || value == null ? '—' : String(value).replaceAll('|',' · ');
                tr.append(cell);
            }
            compareBody.append(tr);
        }
        line('Unit', unit => {
            const box = document.createElement('div');
            const visit = document.createElement('button');
            visit.type = 'button';
            visit.textContent = unit.unit_code;
            visit.onclick = () => openComparedUnit(unit);
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = '×';
            remove.setAttribute('aria-label', 'Remove ' + unit.building_title + ' ' + unit.unit_code);
            remove.onclick = () => toggleShortlist(unit);
            box.append(visit, remove);
            return box;
        });
        line('Building', u => u.building_title);
        line('Floor', u => u.floor_number || u.floor_title);
        line('Layout', u => u.unit_type);
        line('Price', u => money(u.price,u.currency));
        line('Price / m²', u => money(u.price_per_sqm,u.currency));
        line('Payment options', offerComparison);
        line('Status', u => u.status);
        line('Gross m²', u => u.gross_size);
        line('Net m²', u => u.net_size);
        line('View', u => u.view);
        line('Orientation', u => u.orientation);
        line('Balcony', u => u.balcony);
        line('Terrace', u => u.terrace);
        line('Plan', u => {
            const url = safeUrl(u.detail_plan_url);
            if (!url) return '—';
            const link = document.createElement('a');
            link.href = url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = 'Open plan';
            if (/^image\/(jpeg|webp|png)$/i.test(u.detail_plan_mime) || /\.(png|webp|jpe?g)(\?|$)/i.test(url)) {
                const image = document.createElement('img');
                image.loading = 'lazy';
                image.alt = 'Plan for ' + u.unit_code;
                image.src = url;
                link.prepend(image);
            }
            return link;
        });
    }

    function updateShortlistUrl() {
        const params = new URLSearchParams(location.search);
        if (!legacyCodes.length) params.delete('units');
        const ids = [...selectedIds].join(',');
        if (ids) params.set('compare_ids', ids);
        else params.delete('compare_ids');
        try {
            if (storageKey) {
                if (ids) sessionStorage.setItem(storageKey,ids);
                else sessionStorage.removeItem(storageKey);
            }
        } catch (_) { /* Links still carry the IDs. */ }
        const query = params.toString();
        history.replaceState({}, '', location.pathname + (query ? '?' + query : '') + location.hash);
        syncShareLinks();
    }

    function updateSummary() {
        if (!summaryContainer) return;
        summaryContainer.hidden = !shortlist.size;
        const groups = new Map();
        let gross = 0;
        let areas = 0;
        for (const u of shortlist.values()) {
            if (Number.isFinite(u.gross_size)) { gross += u.gross_size; areas++; }
            if (!Number.isFinite(u.price)) continue;
            const group = groups.get(u.currency) || {sum:0, rates:[]};
            group.sum += u.price;
            if (Number.isFinite(u.price_per_sqm)) group.rates.push(u.price_per_sqm);
            groups.set(u.currency,group);
        }
        const totals = [], averages = [];
        for (const [currency, group] of groups) {
            totals.push(money(group.sum,currency));
            if (group.rates.length) averages.push(money(group.rates.reduce((a,b) => a+b,0)/group.rates.length,currency));
        }
        summaryTotalEl.textContent = totals.join(' · ') || '—';
        summaryPpsEl.textContent = averages.join(' · ') || '—';
        summarySizeEl.textContent = areas === shortlist.size && areas ? number.format(gross) : '—';
        summaryCountEl.textContent = String(shortlist.size);
    }

    function syncShortlist() {
        setShortlistCount();
        renderCompareTable();
        updateSummary();
        updateShortlistUrl();
    }

    async function refreshComparison() {
        const ticket = ++refreshTicket;
        const ids = [...selectedIds];
        retryComparison.hidden = true;
        compareNotice.textContent = ids.length ? 'Checking shortlist…' : '';
        const fresh = new Map();
        try {
            for (let i=0; i<ids.length; i+=40) {
                const batch = ids.slice(i,i+40);
                const data = await fetchJson('comparison?mode=' + mode + '&ids=' + batch.join(','));
                if (ticket !== refreshTicket) return;
                if (!Array.isArray(data)) throw Error('Invalid comparison');
                for (const unit of data) {
                    if (batch.includes(unitKey(unit))) fresh.set(unitKey(unit), unit);
                }
            }
            shortlist.clear();
            for (const id of ids) {
                if (fresh.has(id)) shortlist.set(id,fresh.get(id));
                else selectedIds.delete(id);
            }
            compareNotice.textContent = ids.length === shortlist.size ? '' : 'Unavailable units were removed from this shortlist.';
            syncShortlist();
        } catch (_) {
            if (ticket !== refreshTicket) return;
            compareNotice.textContent = 'Could not refresh comparison. Saved selections retained. Prices may be stale.';
            if (compareContainer) compareContainer.hidden = true;
            retryComparison.hidden = false;
        }
    }

    function showComparison() {
        if (!selectedIds.size) return;
        compareContainer.hidden = false;
        compareContainer.focus({preventScroll:true});
        compareContainer.scrollIntoView({block:'start'});
        refreshComparison();
    }

    function toggleShortlist(unit) {
        if (!unit?.id) return;
        const id = unitKey(unit);
        if (selectedIds.has(id)) {
            selectedIds.delete(id);
            shortlist.delete(id);
        } else {
            selectedIds.add(id);
            const floor = floorsData.find(item => Number(item.id) === Number(unit.floor_id || state.floorId));
            const building = buildings.find(item => Number(item.id) === state.buildingId);
            shortlist.set(id, {...unit, building_id:state.buildingId, building_title:building?.title,
                floor_id:unit.floor_id || state.floorId, floor_number:floor?.floor_number, floor_title:floor?.title});
        }
        syncShortlist();
        refreshComparison();
    }

    function clearShortlist() {
        legacyCodes = [];
        selectedIds.clear();
        shortlist.clear();
        syncShortlist();
        refreshComparison();
    }

    function updateDevelopmentContext() {
        const current = buildings.find(b=>Number(b.id)===Number(state.buildingId));
        if (!current || !config.office_selection_key) return;
        const heading = document.querySelector('.po-body[data-office="buildings"] .po-heading h1');
        if (heading) heading.textContent = [current.development_title,current.title].filter(Boolean).join(' / ');
        try {
            localStorage.setItem(config.office_selection_key,JSON.stringify({project:current.development_id,id:current.id}));
        } catch (_) { /* Navigation still works without storage. */ }
    }

    async function switchBuilding(id, preferredFloor) {
        const ticket = ++switchTicket;
        buildingSelect.disabled = true;
        compareNotice.textContent = 'Loading floors…';
        try {
            const floors = await fetchJson('floors?building_id=' + id + '&mode=' + mode);
            if (ticket !== switchTicket) return false;
            if (!Array.isArray(floors)) throw new Error('Invalid floor list');
            floorsData = floors;
            state.buildingId = id;
            state.floorId = floors.some(f => Number(f.id) === Number(preferredFloor))
                ? Number(preferredFloor) : Number(floors[0]?.id || 0);
            buildingSelect.value = String(id);
            updateDevelopmentContext();
            const building = buildings.find(b => Number(b.id) === id);
            if (building?.url) {
                const target = new URL(building.url, location.href);
                if (target.origin === location.origin) history.replaceState({}, '', target.pathname + location.search + location.hash);
            }
            populateFloorSelect();
            updateUrl(true);
            showTower = false;
            compareNotice.textContent = '';
            if (restartSearch) restartSearch(Boolean(preferredFloor));
            else startSearch();
            await loadFloor();
            return ticket === switchTicket && Boolean(state.floorId);
        } catch (_) {
            if (ticket === switchTicket) compareNotice.textContent = 'Unable to load this building. Please try again.';
            return false;
        } finally {
            if (ticket === switchTicket) {
                buildingSelect.disabled = false;
                buildingSelect.value = String(state.buildingId);
            }
        }
    }

    async function openComparedUnit(unit) {
        if (unit.building_id !== state.buildingId && !await switchBuilding(unit.building_id,unit.floor_id)) return;
        if (restartSearch && (!visibleUnit(unit) || !getEnabledStatuses().has(unit.status))) {
            search.reset();
        }
        await new Promise(resolve => setTimeout(resolve,0));
        compareContainer.hidden = true;
        await visitMatch(unit);
    }

    function setupComparison() {
        if (!jump || !compareContainer) return;
        root.querySelector('.pp-buildings').hidden = false;
        const groups = new Map();
        for (const building of buildings) {
            if (!building.development_title) {
                buildingSelect.add(new Option(building.title,building.id));
                continue;
            }
            const key = String(building.development_id);
            if (!groups.has(key)) {
                const group = document.createElement('optgroup');
                group.label = building.development_title;
                buildingSelect.append(group);
                groups.set(key,group);
            }
            groups.get(key).append(new Option(building.title,building.id));
        }
        updateDevelopmentContext();
        buildingSelect.value = String(state.buildingId);
        buildingSelect.parentElement.hidden = !buildings.length || !state.buildingId || !buildingSelect.value;
        buildingSelect.onchange = () => switchBuilding(Number(buildingSelect.value));
        root.querySelectorAll('[data-jump]').forEach(button => {button.onclick = showComparison;});
        root.querySelector('[data-return]').onclick = () => {
            compareContainer.hidden = true;
            jump.focus();
        };
        root.querySelector('[data-refresh]').onclick = retryComparison.onclick = refreshComparison;
        if (selectedIds.size) {
            legacyCodes = [];
            if (urlParams.has('compare_ids')) compareContainer.hidden = false;
            refreshComparison();
        }
        setShortlistCount();
    }


    // Client selection is explicit and lasts only for the current viewer document.
    // Never include a client identifier or contact details in a comparison URL.
    let deskClient = null;
    const deskHost = root.querySelector('[data-sales-desk]');
    if (deskHost) {
        deskHost.viewer = {
            units: () => [...selectedIds].map(Number),
            select(client) {
                deskClient = client;
                legacyCodes = [];
                selectedIds.clear();
                shortlist.clear();
                for (const id of client?.shortlist || []) selectedIds.add(String(id));
                compareContainer.hidden = true;
                syncShortlist();
                refreshComparison();
                if (selectedUnit) renderDetails(selectedUnit);
            },
            reload(client) {
                if (deskClient?.id === client.id) {
                    const quoteName = deskClient.name;
                    deskClient = client;
                    if (selectedUnit && client.name !== quoteName) renderDetails(selectedUnit);
                }
            }
        };
    }
    function getCurrentShareUrl() {
        return window.location.href;
    }

    function syncShareLinks() {
        if (newWinLink) {
            newWinLink.href = getCurrentShareUrl();
        }
    }

    function showShareToast(message) {
        if (!toastEl) {
            return;
        }

        toastEl.textContent = message;
        toastEl.hidden = false;

        window.clearTimeout(showShareToast.timeoutId);
        showShareToast.timeoutId = window.setTimeout(function () {
            toastEl.hidden = true;
        }, 1500);
    }

    function copyCurrentLinkToClipboard() {
        const url = getCurrentShareUrl();

        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            return navigator.clipboard.writeText(url);
        }

        try {
            const temp = document.createElement('textarea');
            temp.value = url;
            temp.setAttribute('readonly', 'readonly');
            temp.style.position = 'absolute';
            temp.style.left = '-9999px';
            document.body.appendChild(temp);
            temp.select();
            document.execCommand('copy');
            document.body.removeChild(temp);
        } catch (e) {}

        return Promise.resolve();
    }

    function showTooltip(unit, event, pinned = false) {
        if (tooltipPinned && !pinned) return;
        if (!unit || !event) {
            hideTooltip();
            return;
        }

        const firstLine = safeText(unit.unit_code || '—');
        const lines = [
            'Unit type: ' + safeText(unit.unit_type || '—'),
            'Availability: ' + safeText(unit.status || '—'),
        ];

        if (shouldShowPrice()) {
            lines.push('Price: ' + safeText(formatPrice(unit)));

            if (state.colorMode === 'price' && typeof unit.price_per_sqm === 'number') {
                lines.push('Price per m²: ' + money(unit.price_per_sqm,unit.currency) + ' / m²');
            }
        }

        tooltip.textContent = '';
        tooltipPinned = pinned;
        tooltip.classList.toggle('is-pinned', pinned);
        if (pinned) {
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'pera-portal-tooltip__close';
            close.setAttribute('aria-label', 'Close unit information');
            close.textContent = '×';
            close.addEventListener('click', event => {
                event.stopPropagation();
                hideTooltip();
            });
            tooltip.appendChild(close);
        }
        const firstLineEl = document.createElement('strong');
        firstLineEl.textContent = firstLine;
        tooltip.appendChild(firstLineEl);

        lines.forEach(function (line) {
            const lineEl = document.createElement('div');
            lineEl.textContent = line;
            tooltip.appendChild(lineEl);
        });
        tooltip.hidden = false;
        tooltip.style.visibility = 'hidden';

        const padding = 12;
        const rect = tooltip.getBoundingClientRect();
        const maxLeft = Math.max(padding, window.innerWidth - rect.width - padding);
        const maxTop = Math.max(padding, window.innerHeight - rect.height - padding);
        const left = Math.min(Math.max(event.clientX + 16, padding), maxLeft);
        const top = Math.min(Math.max(event.clientY + 16, padding), maxTop);

        tooltip.style.left = left + 'px';
        tooltip.style.top = top + 'px';
        tooltip.style.visibility = '';
    }

    function updateColorModeButtons() {
        colorModeButtons.forEach(function (button) {
            const isActive = button.getAttribute('data-color-mode') === state.colorMode;
            button.classList.toggle('is-active', isActive);
        });
    }

    function heatColorFromRatio(ratio) {
        const hue = 120 - Math.round(ratio * 120);
        return 'hsl(' + hue + ' 75% 78%)';
    }

    function applyColorMode() {
        root.classList.toggle('is-color-price', state.colorMode === 'price');

        if (state.colorMode !== 'price') {
            svgUnits.forEach(function (entry) {
                entry.element.style.removeProperty('--unit-heat-fill');
                entry.element.style.removeProperty('--unit-heat-opacity');
            });
            updateColorModeButtons();
            return;
        }

        const priced = unitsData.map(function (unit) {
            return getHeatMetric(unit);
        }).filter(function (value) {
            return value !== null;
        });

        const min = priced.length ? Math.min.apply(Math, priced) : 0;
        const max = priced.length ? Math.max.apply(Math, priced) : 0;
        const spread = max - min;

        svgUnits.forEach(function (entry) {
            const metricValue = getHeatMetric(entry.unit);
            if (metricValue === null) {
                entry.element.style.removeProperty('--unit-heat-fill');
                entry.element.style.setProperty('--unit-heat-opacity', '0.35');
                return;
            }

            const ratio = spread > 0 ? (metricValue - min) / spread : 0.5;
            entry.element.style.setProperty('--unit-heat-fill', heatColorFromRatio(ratio));
            entry.element.style.setProperty('--unit-heat-opacity', '0.55');
        });

        updateColorModeButtons();
    }

    function getEnabledStatuses() {
        const enabled = new Set(statusKeys);

        if (!filtersContainer) {
            return enabled;
        }

        enabled.clear();

        filtersContainer.querySelectorAll('[data-status-filter]').forEach(function (input) {
            if (input.checked) {
                enabled.add(normalizeStatus(input.getAttribute('data-status-filter')));
            }
        });

        return enabled;
    }

    function renderCounts() {
        if (!countsContainer) {
            return;
        }

        if (!state.floorId) {
            countsContainer.textContent = 'No inventory available yet.';
            return;
        }
        const enabledStatuses = getEnabledStatuses();
        const totals = {
            available: 0,
            reserved: 0,
            sold: 0,
        };
        let visibleTotal = 0;

        unitsData.forEach(function (unit) {
            totals[unit.status] += 1;
            if (enabledStatuses.has(unit.status) && visibleUnit(unit)) {
                visibleTotal += 1;
            }
        });

        countsContainer.textContent = 'Current floor · Total units: ' + unitsData.length + ' (Visible: ' + visibleTotal + ') · Available: ' + totals.available + ' · Reserved: ' + totals.reserved + ' · Sold: ' + totals.sold;
    }

    const paymentNumber = new Intl.NumberFormat('en-GB', {minimumFractionDigits:2, maximumFractionDigits:2});

    function paymentCard(plan, choose) {
        const card = document.createElement('section');
        card.className = 'pp-payment';
        const amount = minor => paymentNumber.format(minor / 100) + ' ' + plan.currency;
        const heading = document.createElement('strong');
        heading.textContent = plan.label;
        card.append(heading);
        function row(label, value, parent = card) {
            const line = document.createElement('div');
            const figure = document.createElement('b');
            figure.textContent = value;
            line.append(label, figure);
            parent.append(line);
        }
        row('List price',amount(plan.list_minor));
        row('Discount (' + plan.discount_bp / 100 + '%)',amount(plan.discount_minor));
        row('Final price',amount(plan.total_minor));
        row('Upfront (' + plan.deposit_bp / 100 + '%)',amount(plan.deposit_minor));
        if (plan.months) {
            row('Balance',amount(plan.balance_minor));
            const details = document.createElement('details');
            const summary = document.createElement('summary');
            summary.textContent = plan.months + (plan.months === 1 ? ' monthly payment' : ' monthly payments');
            details.append(summary);
            plan.instalments.forEach((value, i) => row('Month ' + (i+1),amount(value),details));
            const last = plan.instalments[plan.months-1];
            const first = plan.instalments[0];
            row('Monthly', first === last ? amount(first) : paymentNumber.format(last / 100) + ' – ' + amount(first));
            card.append(details);
        }
        if (choose) {
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('aria-pressed','false');
            button.textContent = 'Use ' + plan.label;
            button.onclick = () => choose(plan,button);
            card.append(button);
        }
        return card;
    }

    function offerComparison(unit) {
        if (unit.payment_error) return unit.payment_error;
        if (!unit.payment_plans?.length) return unit.payment_options;
        const box = document.createElement('div');
        unit.payment_plans.forEach(plan => box.append(paymentCard(plan)));
        return box;
    }

    async function createQuote(payload) {
        const response = await fetch(restBase + 'quotes', {
            method: 'POST',
            headers: Object.assign({'Content-Type': 'application/json'}, headers),
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        const data = await response.json();

        if (!response.ok) {
            throw Object.assign(new Error(data.message || 'Unable to create quote at this time.'), {status:response.status});
        }

        return data;
    }

    function renderQuoteTools(unit) {
        if (!quoteToolsContainer) {
            return;
        }

        if (!unit || !unit.id) {
            quoteToolsContainer.hidden = true;
            quoteToolsContainer.textContent = '';
            return;
        }

        quoteToolsContainer.hidden = false;
        quoteToolsContainer.innerHTML = '';

        const wrap = document.createElement('div');
        wrap.className = 'pera-portal-quote-box';

        const heading = document.createElement('h4');
        heading.textContent = 'Create Client Quote';
        wrap.appendChild(heading);

        const form = document.createElement('form');
        form.className = 'pera-portal-quote-form';
        form.innerHTML = ''
            + '<label>Quoted Price <input name="quoted_price" type="number" step="0.01" required></label>'
            + '<label>Currency <input name="currency" type="text" required></label>'
            + '<label>Expiry <input name="expires_at" type="datetime-local" required></label>'
            + '<label>Advisor Note <textarea name="consultant_note" rows="2"></textarea></label>'
            + '<label>Client Name <input name="client_name" type="text"></label>'
            + '<label>Client Email <input name="client_email" type="email"></label>'
            + '<label>Client Phone <input name="client_phone" type="tel"></label>'
            + '<button type="submit" class="button-like">Create Client Quote</button>';

        let quoteClient = deskClient;
        const nameInput = form.elements.client_name;
        const emailInput = form.elements.client_email;
        const phoneInput = form.elements.client_phone;
        const phoneField = window.PeraPortalPhone?.attach(phoneInput);
        const privacy = document.createElement('small');
        privacy.className = 'pp-quote-client-note';
        privacy.hidden = true;
        privacy.textContent = 'The client name will appear on the shared quote. Desk contact details stay private.';
        phoneInput.closest('label').after(privacy);
        const manual = {name:'',email:'',phone:'',phoneState:null};
        function showClient(client) {
            if (!quoteClient && client) {
                manual.name=nameInput.value;
                manual.email=emailInput.value;
                manual.phone=phoneInput.value;
                manual.phoneState=phoneField?.snapshot() ?? null;
            }
            quoteClient=client;
            nameInput.value=client?.name ?? manual.name;
            emailInput.value=client?.email ?? manual.email;
            const phone=client?.phone ?? manual.phone;
            if (phoneField) {
                if (!client && manual.phoneState) phoneField.restore(manual.phoneState);
                else phoneField.set(phone);
                phoneField.lock(Boolean(client));
            } else {phoneInput.value=phone;phoneInput.readOnly=Boolean(client);}
            nameInput.readOnly=emailInput.readOnly=Boolean(client);
            privacy.hidden=!client;
        }
        if (quoteClient) showClient(quoteClient);
        if (config.quote_client_lookup && !deskClient) {
            const lookup=document.createElement('div');
            lookup.className='pp-quote-lookup';
            const label=document.createElement('label');
            label.textContent='Find existing client';
            const input=document.createElement('input');
            input.type='search';
            input.placeholder='Name, email, phone or client ID';
            input.maxLength=150;
            input.autocomplete='off';
            label.append(input);
            const status=document.createElement('small');
            status.setAttribute('role','status');
            const matches=document.createElement('div');
            matches.className='pp-quote-matches';
            const clear=document.createElement('button');
            clear.type='button';
            clear.textContent='Use manual client details';
            clear.hidden=true;
            lookup.append(label,status,matches,clear);
            nameInput.closest('label').before(lookup);
            let timer,controller,ticket=0;
            function stop() {clearTimeout(timer);controller?.abort();ticket++;matches.replaceChildren();}
            clear.onclick=()=>{stop();showClient(null);input.value='';status.textContent='';clear.hidden=true;input.focus();};
            input.addEventListener('keydown',event=>{if(event.key==='Enter')event.preventDefault();});
            input.addEventListener('input',()=>{
                stop();
                const term=input.value.trim();
                status.textContent=term.length<2?'Enter at least two characters.':'Searching…';
                if (term.length<2) return;
                const active=ticket;
                timer=setTimeout(async ()=>{
                    controller=new AbortController();
                    const signal=controller.signal;
                    try {
                        const response=await fetch(restBase+'clients?'+new URLSearchParams({lookup:'quote',q:term}),{headers,credentials:'same-origin',cache:'no-store',signal});
                        if (!response.ok) throw Error(response.status===403?'Client search is not available for your account.':'Client search unavailable. Try again.');
                        const data=await response.json();
                        if (signal.aborted || active!==ticket || !form.isConnected) return;
                        const rows=Array.isArray(data.rows)?data.rows:[];
                        status.textContent=rows.length?'Choose a client.':'No matching clients. You can enter details manually.';
                        for (const client of rows) {
                            const button=document.createElement('button');
                            button.type='button';
                            button.textContent=[client.name+' #'+client.id,client.email,client.phone].filter(Boolean).join(' · ');
                            button.onclick=()=>{
                                stop();
                                showClient(client);
                                input.value=client.name;
                                status.textContent='Linked to '+client.name+' #'+client.id;
                                clear.hidden=false;
                            };
                            matches.append(button);
                        }
                    } catch(error) {
                        if (!signal.aborted && active===ticket && form.isConnected) status.textContent=error.message;
                    }
                },250);
            });
        }
        const priceInput = form.querySelector('input[name="quoted_price"]');
        const currencyInput = form.querySelector('input[name="currency"]');
        const result = document.createElement('div');
        result.className = 'pera-portal-quote-result';

        const panel = document.createElement('div');
        panel.className = 'pp-offers';
        const submit = form.querySelector('[type=submit]');
        let revision = '';
        let submitting = false;
        function choose(plan, button) {
            revision = plan.revision;
            priceInput.value = (plan.total_minor / 100).toFixed(2);
            currencyInput.value = plan.currency;
            for (const other of panel.querySelectorAll('[aria-pressed]')) {
                other.setAttribute('aria-pressed',String(other === button));
            }
            result.textContent = '';
            panel.querySelector('[data-log-plan]')?.remove();
            if (deskClient && quoteClient && deskHost?.recordPlan) {
                const log = bookingText('button','Log discussion for ' + quoteClient.name);
                log.type = 'button';
                log.dataset.logPlan = '';
                log.onclick = async () => {
                    log.disabled = true;
                    const terms = [unit.unit_code + ' (#' + unit.id + ')', plan.label,
                        'Total ' + money(plan.total_minor/100,plan.currency), 'Upfront ' + money(plan.deposit_minor/100,plan.currency),
                        plan.months + ' monthly payments', (plan.discount_bp/100) + '% discount'];
                    try {
                        await deskHost.recordPlan(quoteClient.id,terms.join(' · '));
                        log.textContent = 'Discussion recorded';
                    } catch (error) {
                        log.textContent = 'Check activity before retrying';
                        log.disabled = false;
                    }
                };
                panel.append(log);
            }
            submit.disabled = false;
        }
        async function loadOffers() {
            revision = '';
            submit.disabled = true;
            priceInput.readOnly = currencyInput.readOnly = true;
            panel.textContent = 'Loading payment options…';
            try {
                const rows = await fetchJson('comparison?mode=' + mode + '&ids=' + unit.id);
                const record = rows.find(row => Number(row.id) === Number(unit.id));
                if (!record) throw Error('This unit is unavailable.');
                if (record.payment_error) throw Error(record.payment_error);
                const offers = record.payment_plans || [];
                panel.replaceChildren();
                priceInput.value = record.price ?? '';
                currencyInput.value = record.currency || '';
                if (!offers.length) {
                    priceInput.readOnly = currencyInput.readOnly = false;
                    submit.disabled = false;
                    return;
                }
                const prompt = document.createElement('p');
                prompt.textContent = 'Choose a plan for the client quote. Monthly payments start one month after the upfront payment.';
                panel.append(prompt);
                offers.forEach(plan => panel.append(paymentCard(plan,choose)));
            } catch (error) {
                panel.textContent = error.message || 'Payment options unavailable.';
                const retry = document.createElement('button');
                retry.type = 'button';
                retry.textContent = 'Retry';
                retry.onclick = loadOffers;
                panel.append(retry);
            }
        }
        wrap.append(panel);
        loadOffers();

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (submit.disabled || submitting) return;
            const phone = quoteClient ? '' : (phoneField ? phoneField.value() : phoneInput.value);
            if (phone === null) {phoneInput.reportValidity();return;}
            submitting = true;
            submit.disabled = true;
            panel.inert = true;
            result.textContent = 'Creating quote…';

            const fd = new FormData(form);
            const payload = {
                unit_id: unit.id,
                desk_client: Number(quoteClient?.id || 0),
                payment_revision: revision,
                quoted_price: Number(fd.get('quoted_price') || 0),
                currency: String(fd.get('currency') || ''),
                expires_at: String(fd.get('expires_at') || ''),
                consultant_note: String(fd.get('consultant_note') || ''),
                client_name: String(fd.get('client_name') || ''),
                client_email: quoteClient ? '' : String(fd.get('client_email') || ''),
                client_phone: phone,
                source_context: 'portal',
            };

            try {
                const created = await createQuote(payload);
                result.innerHTML = ''
                    + '<p><strong>Reference:</strong> ' + safeText(created.quote_reference || '') + '</p>'
                    + '<p><a href="' + safeText(created.public_url || '#') + '" target="_blank" rel="noopener noreferrer">Open Quote</a></p>'
                    + '<p><button type="button" data-copy-quote="1">Copy Link</button></p>'
                    + (created.warning ? '<p>' + safeText(created.warning) + '</p>' : '');

                const copyBtn = result.querySelector('[data-copy-quote="1"]');
                if (copyBtn) {
                    copyBtn.addEventListener('click', async function () {
                        try {
                            await navigator.clipboard.writeText(String(created.public_url || ''));
                            copyBtn.textContent = 'Link copied';
                        } catch (error) {
                            copyBtn.textContent = 'Copy unavailable';
                        }
                    });
                }
            } catch (error) {
                result.textContent = String(error && error.message ? error.message : 'Unable to create quote at this time.');
                if (error.status === 409) await loadOffers();
            } finally {
                submitting = false;
                panel.inert = false;
                submit.disabled = priceInput.readOnly && !revision;
            }
        });

        wrap.appendChild(form);
        wrap.appendChild(result);
        quoteToolsContainer.appendChild(wrap);
    }

    function renderPlanPlaceholder(message) {
        if (!planContainer) {
            return;
        }

        planContainer.textContent = '';

        const emptyState = document.createElement('div');
        emptyState.className = 'pera-portal-plan-state';
        emptyState.textContent = message;
        planContainer.appendChild(emptyState);
    }

    // Only live reservation changes refresh the viewer. Avoid resetting a draft quote on each poll.
    let bookingRequest = 0;
    let lastClaims = null;
    const bookingStrip = root.querySelector('[data-bookings]');
    const bookingDate = time => new Date(time * 1000).toLocaleString();
    function bookingText(tag, value) {
        const node = document.createElement(tag);
        node.textContent = value;
        return node;
    }

    async function syncBookings(force = false) {
        if (!config.reservations || !bookingStrip || document.hidden || !state.floorId) return;
        const token = ++bookingRequest;
        const id = Number(selectedUnit?.id || 0);
        const building = state.buildingId;
        const floor = state.floorId;
        const valid = () => token === bookingRequest && building === state.buildingId &&
            floor === state.floorId && id === Number(selectedUnit?.id || 0);
        const panel = root.querySelector('[data-booking-panel]');
        try {
            const data = await fetchJson('reservations?building_id=' + building + '&unit_id=' + id);
            if (!valid()) return;
            const key = building + ':' + data.active.map(row => row.id).join(',');
            const changed = lastClaims !== null && lastClaims !== key;
            if (changed || force || (id && data.status && data.status !== selectedUnit.status)) {
                const rows = await fetchJson('units?floor_id=' + floor + '&mode=' + mode + (building ? '&building_id=' + building : ''));
                if (!valid()) return;
                const byId = new Map(rows.map(row => [Number(row.id),row.status]));
                for (const unit of unitsData) {
                    const status = byId.get(Number(unit.id));
                    if (status) unit.status = status;
                }
                for (const entry of svgUnits) {
                    const status = entry.unit.status;
                    if (entry.status === status) continue;
                    entry.element.classList.replace('status-' + entry.status,'status-' + status);
                    entry.element.dataset.status = entry.status = status;
                }
                const badge = detailsContainer.querySelector('.pera-portal-unit-card__status');
                if (selectedUnit && badge) {
                    badge.textContent = selectedUnit.status;
                    badge.className = 'pera-portal-unit-card__status pera-portal-unit-card__status--' + selectedUnit.status;
                }
                applyFilters();
                if (restartSearch) restartSearch(false, true);
                else if (ready && want3D) openExplorer();
                if (selectedIds.size) refreshComparison();
                if (!valid()) {
                    syncBookings();
                    return;
                }
            }
            if (!valid()) return;
            if (key !== lastClaims || force || bookingStrip.dataset.error) {
                delete bookingStrip.dataset.error;
                bookingStrip.hidden = false;
                const list = document.createElement('details');
                list.open = !!bookingStrip.querySelector('details[open]');
                list.append(bookingText('summary','Holds and reservations (' + data.active.length + ')'));
                for (const row of data.active) {
                    const label = row.unit_code + ' · ' + row.event + ' · ' + row.advisor +
                        (row.expires ? ' · until ' + bookingDate(row.expires) : '');
                    const button = bookingText('button',label);
                    button.type = 'button';
                    button.disabled = !building && floor !== row.floor_id;
                    button.onclick = async () => {
                        if (restartSearch && activeSearch) {
                            search.reset();
                            await new Promise(resolve => setTimeout(resolve,0));
                        }
                        await visitMatch({id:row.unit_id, floor_id:row.floor_id, status:'reserved'});
                        detailsContainer.scrollIntoView({block:'nearest'});
                    };
                    list.append(button);
                }
                bookingStrip.replaceChildren(list);
                lastClaims = key;
            }
            if (!panel?.isConnected || !id) return;
            const live = data.active.find(row => row.unit_id === id);
            if (quoteToolsContainer) {
                quoteToolsContainer.hidden = Boolean(live && !live.own && !data.manager);
            }
            const version = [live?.id,data.status,data.manager,data.hours,data.history[0]?.id].join(':');
            if (panel.dataset.version !== version) {
                drawBooking(panel,selectedUnit,data,live);
                panel.dataset.version = version;
            }
        } catch (_) {
            if (!valid()) return;
            bookingStrip.hidden = false;
            bookingStrip.dataset.error = '1';
            bookingStrip.textContent = 'Reservation updates interrupted. Retrying automatically.';
            if (panel && !panel.dataset.version) panel.textContent = 'Unable to check reservations.';
        }
    }

    function drawBooking(panel, unit, data, live) {
        panel.replaceChildren(bookingText('h4','Reservation'));
        function field(name,label,limit) {
            const wrap = bookingText('label',label);
            const input = document.createElement('input');
            input.name = name;
            input.maxLength = limit;
            input.autocomplete = 'off';
            wrap.append(input);
            panel.append(wrap);
            return input;
        }
        const feedback = bookingText('p','');
        feedback.setAttribute('role','status');
        function action(operation,label) {
            const button = bookingText('button',label);
            button.type = 'button';
            button.dataset.bookingAction = operation;
            button.onclick = async () => {
                const input = {operation,unit_id:unit.id,unit_code:unit.unit_code,price:unit.price,currency:unit.currency};
                if (live) input.event_id = live.id;
                if (operation === 'hold' && deskClient) input.desk_client = Number(deskClient.id);
                for (const el of panel.querySelectorAll('input')) input[el.name] = el.value.trim();
                const buttons = panel.querySelectorAll('button');
                buttons.forEach(el => {el.disabled = true;});
                feedback.textContent = 'Saving…';
                try {
                    const response = await fetch(restBase + 'reservations',{
                        method:'POST', credentials:'same-origin',
                        headers:{...headers,'Content-Type':'application/json'}, body:JSON.stringify(input)
                    });
                    const result = await response.json();
                    if (!response.ok) throw Error(result.message || 'Reservation update failed.');
                    feedback.textContent = 'Saved. Checking availability…';
                    await syncBookings(true);
                } catch (error) {
                    feedback.textContent = error.message || 'Check availability before retrying.';
                    buttons.forEach(el => {el.disabled = false;});
                    await syncBookings();
                }
            };
            panel.append(button);
        }
        if (!live && data.status === 'available') {
            if (deskClient) panel.append(bookingText('p','Client · ' + deskClient.name));
            else {
                field('client_ref','Client reference or CRM ID',100);
                panel.append(bookingText('small','Choose a Sales desk client to link this hold, or enter a reference only.'));
            }
            action('hold','Hold for ' + data.hours + ' hours');
        } else if (live) {
            const held = live.event === 'held';
            panel.append(bookingText('p',(held ? 'Held by ' : 'Reserved by ') + live.advisor +
                (held ? ' until ' + bookingDate(live.expires) : ' · approved')));
            if (live.client_ref) {
                panel.append(bookingText('p',live.client_ref + ' · List price at hold ' + money(live.price,live.currency)));
                if (live.deposit) panel.append(bookingText('p','Deposit ' + money(live.deposit,live.currency) + ' · ' + live.receipt_ref));
            }
            if (held && data.manager) {
                field('deposit','Deposit already received (' + live.currency + ', optional)',18).inputMode = 'decimal';
                field('receipt_ref','Receipt reference',100);
                action('approve','Approve reservation');
            }
            if (data.manager || (held && live.own)) {
                if (live.deposit) panel.append(bookingText('small','Releasing does not issue a refund.'));
                field('reason',held && data.manager ? 'Reason for rejection' : 'Reason for release',255);
                if (held && data.manager) action('reject','Reject hold');
                else action('release', held ? 'Release my hold' : 'Release reservation');
            }
        } else panel.append(bookingText('p','This unit cannot be held.'));
        panel.append(feedback);
        if (data.history.length) {
            const history = document.createElement('details');
            history.append(bookingText('summary','Reservation history'));
            for (const event of data.history) {
                history.append(bookingText('p',[bookingDate(event.created),event.event,event.actor,event.client_ref,
                    event.deposit ? money(event.deposit,event.currency) + ' / ' + event.receipt_ref : '',event.reason].filter(Boolean).join(' · ')));
            }
            panel.append(history);
        }
    }

    function addUnitMedia(wrap,unit) {
        if (!config.architecture || !state.buildingId) return;
        const building = state.buildingId;
        loadArchitecture(building).then(data => {
            if (!wrap.isConnected || state.buildingId !== building) return;
            const floor = data?.floors.find(row => row.id === state.floorId);
            const plan = floor?.units.find(row => row.id === Number(unit.id));
            if (!plan) return;
            const photo = document.createElement('img');
            const figure = document.createElement('figure');
            figure.className = 'pp-room-photo';
            const caption = document.createElement('figcaption');
            figure.append(photo,caption);
            figure.hidden = true;
            const buttons = document.createElement('div');
            buttons.className = 'pp-room-list';
            const preview = wrap.querySelector('.pera-portal-unit-plan__preview');
            function option(label,url,point) {
                const src = safeUrl(url);
                if (!src) return;
                const choice = bookingText('button',label);
                choice.type = 'button';
                choice.onclick = () => {
                    photo.src = src;
                    photo.alt = label;
                    caption.textContent = label;
                    figure.hidden = false;
                    for (const b of buttons.querySelectorAll('button')) b.setAttribute('aria-pressed',String(b===choice));
                };
                buttons.append(choice);
                if (point && preview) {
                    const pin = bookingText('button',String(point.index));
                    pin.type = 'button';
                    pin.title = label;
                    pin.setAttribute('aria-label',label);
                    pin.style.left = point.x + '%';
                    pin.style.top = point.y + '%';
                    pin.onclick = () => choice.click();
                    preview.append(pin);
                }
            }
            option('Apartment view',plan.photo);
            (plan.rooms || []).forEach((room,i) => option((i+1)+'. '+room.label,room.photo,{...room,index:i+1}));
            if (plan.tour && plan.tour.startsWith('https://')) {
                const tour = bookingText('a','Open apartment tour');
                tour.href = plan.tour;
                tour.target = '_blank';
                tour.rel = 'noopener noreferrer';
                buttons.append(tour);
            }
            if (buttons.childElementCount) wrap.append(buttons,figure);
        });
    }

    function renderDetails(unit) {
        if (!detailsContainer) {
            return;
        }

        detailsContainer.textContent = '';
        if (planContainer) {
            planContainer.textContent = '';
        }

        const card = document.createElement('section');
        card.className = 'pera-portal-unit-card';

        const codeValue = unit && unit.unit_code ? unit.unit_code : '-';
        const typeValue = unit && unit.unit_type ? unit.unit_type : '-';
        const netValue = unit && unit.net_size != null ? unit.net_size : '-';
        const grossValue = unit && unit.gross_size != null ? unit.gross_size : '-';
        const statusValue = unit && unit.status ? unit.status : '-';
        const priceValue = formatPrice(unit);

        const summary = document.createElement('div');
        summary.className = 'pera-portal-unit-card__summary';

        const identity = document.createElement('div');
        identity.className = 'pera-portal-unit-card__identity';
        const codeLabel = document.createElement('p');
        codeLabel.className = 'pera-portal-unit-card__eyebrow';
        codeLabel.textContent = 'Selected Unit';
        const codeText = document.createElement('h4');
        codeText.className = 'pera-portal-unit-card__code';
        codeText.textContent = safeText(codeValue);
        const typeText = document.createElement('p');
        typeText.className = 'pera-portal-unit-card__type';
        typeText.textContent = 'Type: ' + safeText(typeValue);
        identity.appendChild(codeLabel);
        identity.appendChild(codeText);
        identity.appendChild(typeText);

        const statusBadge = document.createElement('span');
        const normalizedStatus = normalizeStatus(statusValue);
        statusBadge.className = 'pera-portal-unit-card__status pera-portal-unit-card__status--' + normalizedStatus;
        statusBadge.textContent = safeText(statusValue);

        summary.appendChild(identity);
        summary.appendChild(statusBadge);
        card.appendChild(summary);

        const pricing = document.createElement('div');
        pricing.className = 'pera-portal-unit-card__price';
        const priceLabel = document.createElement('p');
        priceLabel.textContent = 'Guide Price';
        const priceText = document.createElement('p');
        priceText.className = 'pera-portal-unit-card__price-value';
        priceText.textContent = safeText(priceValue);
        pricing.appendChild(priceLabel);
        pricing.appendChild(priceText);
        card.appendChild(pricing);

        const facts = document.createElement('dl');
        facts.className = 'pera-portal-unit-card__facts';

        function appendFact(label, value) {
            const term = document.createElement('dt');
            term.textContent = label;
            const desc = document.createElement('dd');
            desc.textContent = safeText(value == null || value === '' ? '-' : value);
            facts.appendChild(term);
            facts.appendChild(desc);
        }

        appendFact('Net m²', netValue);
        appendFact('Gross m²', grossValue);
        appendFact('Code', codeValue);
        appendFact('Type', typeValue);
        for (const key of ['bedrooms','orientation','view','balcony','terrace']) {
            if (unit[key]) appendFact(key[0].toUpperCase() + key.slice(1), unit[key]);
        }

        card.appendChild(facts);

        const detailPlanUrl = unit && typeof unit.detail_plan_url === 'string' ? unit.detail_plan_url : '';
        const detailPlanMime = unit && typeof unit.detail_plan_mime === 'string' ? unit.detail_plan_mime.toLowerCase() : '';
        const imageExtensionPattern = /\.(jpg|jpeg|png)(?:$|[?#])/i;
        const isImagePlan = detailPlanMime.indexOf('image/') === 0 || imageExtensionPattern.test(detailPlanUrl);
        const safePlanUrl = safeUrl(detailPlanUrl);

        const planWrap = document.createElement('div');
        planWrap.className = 'pera-portal-unit-plan';

        const planHeader = document.createElement('div');
        planHeader.className = 'pera-portal-unit-plan__header';

        const planHeading = document.createElement('p');
        planHeading.className = 'pera-portal-unit-plan__title';
        planHeading.textContent = 'Plan Preview';

        const planContext = document.createElement('p');
        planContext.className = 'pera-portal-unit-plan__context';
        planContext.textContent = 'Unit ' + safeText(codeValue);

        planHeader.appendChild(planHeading);
        planHeader.appendChild(planContext);

        if (safePlanUrl) {
            const planLink = document.createElement('a');
            planLink.href = safePlanUrl;
            planLink.target = '_blank';
            planLink.rel = 'noopener noreferrer';
            planLink.className = 'button-like pera-portal-unit-plan__action';
            planLink.textContent = 'Open Full Plan';
            planHeader.appendChild(planLink);

            if (isImagePlan) {
                const previewWrap = document.createElement('div');
                previewWrap.className = 'pera-portal-unit-plan__preview';
                const preview = document.createElement('img');
                preview.src = safePlanUrl;
                preview.alt = 'Unit detail plan preview';
                preview.loading = 'lazy';
                previewWrap.appendChild(preview);
                planWrap.appendChild(previewWrap);
            }
        } else {
            const empty = document.createElement('p');
            empty.className = 'pera-portal-unit-plan__empty';
            empty.textContent = 'No plan is currently available for this unit.';
            planWrap.appendChild(empty);
        }

        planWrap.insertAdjacentElement('afterbegin', planHeader);

        card.append(shortlistButton(unit));
        detailsContainer.appendChild(card);
        if (config.reservations) {
            const panel = bookingText('section','Checking reservations…');
            panel.dataset.bookingPanel = '';
            detailsContainer.append(panel);
            syncBookings();
        }
        setShortlistCount();

        if (planContainer) {
            planContainer.appendChild(planWrap);
        } else {
            detailsContainer.appendChild(planWrap);
        }

        addUnitMedia(planWrap,unit);
        renderQuoteTools(unit);
    }

    function setMessage(target, message) {
        if (target) {
            target.textContent = message;
        }
    }

    function renderSvgWarning(message) {
        if (!svgContainer) {
            return;
        }

        const existing = svgContainer.querySelector('.pera-portal-svg-warning');
        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }

        if (!message) {
            return;
        }

        const warning = document.createElement('p');
        warning.className = 'pera-portal-svg-warning';
        warning.textContent = message;
        svgContainer.insertAdjacentElement('afterbegin', warning);
    }

    function clearSelection(message) {
        hideTooltip();
        if (selectedElement) {
            selectedElement.classList.remove('is-selected');
        }

        selectedElement = null;
        selectedUnit = null;

        if (planContainer) {
            renderPlanPlaceholder('Select a unit to review its plan and open the full layout.');
        }

        if (message) {
            setMessage(detailsContainer, message);
        }

        renderQuoteTools(null);
    }

    const search = root.querySelector('.pp-find');
    let inventory = null;
    let matchingIds = null;
    let activeSearch = false;
    let showTower = false;

    function visibleUnit(unit) {
        return !matchingIds || matchingIds.has(Number(unit.id));
    }

    async function visitMatch(unit) {
        showTower = false;
        if (!floorsData.some(f => Number(f.id) === Number(unit.floor_id))) return;
        if (Number(unit.floor_id) !== state.floorId || !unitsData.length) {
            floorSelect.value = String(unit.floor_id);
            state.floorId = Number(unit.floor_id);
            updateUrl(true);
            await loadFloor();
        } else if (want3D && ready) {
            await openExplorer();
        }
        if (state.floorId !== Number(unit.floor_id)) return;
        const match = svgUnits.find(entry => Number(entry.unit.id) === Number(unit.id));
        if (match && !match.element.classList.contains('is-hidden')) {
            match.element.dispatchEvent(new MouseEvent('click', {bubbles:true}));
        } else if (visibleUnit(unit)) {
            // Inventory can exist before an architect supplies the matching SVG.
            const record = unitsData.find(row => Number(row.id) === Number(unit.id));
            if (!record) {
                notice.textContent = 'This unit could not be opened. Refresh the search.';
                return;
            }
            clearSelection();
            selectedUnit = record;
            state.selectedUnitCode = record.unit_code;
            updateUrl(false);
            renderDetails(record);
            notice.textContent = 'Unit details available. No linked shape on this floor.';
        }
        (want3D ? host : svgPanel).scrollIntoView({block:'nearest'});
    }

    function startSearch() {
        if (!search || !filtersContainer || !floorsData.length) return;
        const find = selector => search.querySelector(selector);
        const extra = find('#pp-find-extra');
        const status = find('[role=status]');
        const toggle = find('[data-list]');
        const retry = find('[type=submit]');
        const results = find('[data-results]');
        const rows = find('[data-rows]');
        const checks = [...filtersContainer.querySelectorAll('[data-status-filter]')];
        const ranges = {floor_number:'Floor', gross_size:'Gross m²', net_size:'Net m²', price_per_sqm:'Price per m²'};
        for (const [key, title] of Object.entries(ranges)) {
            const field = document.createElement('fieldset');
            const legend = document.createElement('legend');
            legend.textContent = title;
            field.append(legend);
            for (const side of ['min','max']) {
                const input = document.createElement('input');
                input.name = key + '_' + side;
                input.type = 'number';
                input.step = 'any';
                if (key !== 'floor_number') input.min = '0';
                input.placeholder = side === 'min' ? 'Min' : 'Max';
                input.setAttribute('aria-label', title + ' ' + side);
                field.append(input);
            }
            find('[data-ranges]').append(field);
        }
        find('[data-status-slot]').append(filtersContainer);
        const controls = [...search.querySelectorAll('[name]')];
        const field = name => search.elements.namedItem(name);
        for (const el of controls) {
            const value = urlParams.get('pf_' + el.name);
            if (!value) continue;
            if (el.tagName === 'SELECT' && el.options.length === 1) el.add(new Option(value, value));
            el.value = value;
        }
        if (urlParams.has('pf_statuses')) {
            const enabled = urlParams.get('pf_statuses').split(',');
            checks.forEach(box => { box.checked = enabled.includes(box.dataset.statusFilter); });
        }
        function expand(open) {
            extra.hidden = !open;
            find('[data-expand]').setAttribute('aria-expanded', String(open));
            find('[data-expand]').textContent = open ? 'Fewer filters' : 'More filters';
        }
        expand(controls.some(el => extra.contains(el) && el.value));
        find('[data-expand]').onclick = () => expand(extra.hidden);
        function list(open) {
            results.hidden = !open;
            toggle.textContent = open ? 'Hide matches' : 'Show matches';
            toggle.setAttribute('aria-expanded', String(open));
        }
        toggle.onclick = () => list(results.hidden);
        const fmt = new Intl.NumberFormat('en-GB', {maximumFractionDigits:2});
        function renderRows() {
            const floors = new Map(floorsData.map((floor,i) => [Number(floor.id), i]));
            rows.replaceChildren();
            const sort = field('sort').value;
            const key = sort.replace('-', '');
            const ordered = [...inventory.matches].sort((a,b) => {
                if (key) {
                    if (key.startsWith('price') && a.currency !== b.currency) return a.currency.localeCompare(b.currency);
                    if (a[key] == null || b[key] == null) return Number(a[key] == null) - Number(b[key] == null);
                    if (a[key] !== b[key]) return (sort.startsWith('-') ? -1 : 1) * (a[key] - b[key]);
                }
                return floors.get(a.floor_id) - floors.get(b.floor_id) ||
                    a.unit_code.localeCompare(b.unit_code, undefined, {numeric:true});
            });
            for (const unit of ordered) {
                const button = document.createElement('button');
                button.type = 'button';
                const floor = floorsData[floors.get(unit.floor_id)];
                const text = [
                    [unit.unit_code, unit.unit_type, unit.floor_number !== '' ? 'Floor ' + unit.floor_number : floor?.title].filter(Boolean),
                    [unit.gross_size != null && fmt.format(unit.gross_size) + ' m² gross',
                     unit.net_size != null && fmt.format(unit.net_size) + ' m² net', unit.orientation, unit.view].filter(Boolean),
                    [unit.price != null && fmt.format(unit.price) + ' ' + unit.currency,
                     unit.price_per_sqm != null && fmt.format(unit.price_per_sqm) + '/m²', unit.status].filter(Boolean)
                ];
                for (const parts of text) {
                    const span = document.createElement('span');
                    span.textContent = parts.join(' · ');
                    button.append(span);
                }
                button.onclick = () => visitMatch(unit);
                const result = document.createElement('div');
                result.className = 'pp-result';
                result.append(button,shortlistButton(unit));
                rows.append(result);
            }
            setShortlistCount();
        }
        let timer, controller;
        function schedule(delay = 220, autoOpen = true) {
            clearTimeout(timer);
            controller?.abort();
            if (!floorsData.length) {
                inventory = null;
                matchingIds = null;
                activeSearch = false;
                showTower = false;
                rows.replaceChildren();
                list(false);
                search.hidden = true;
                status.textContent = '';
                toggle.hidden = true;
                return;
            }
            search.hidden = false;
            const query = new URLSearchParams({building_id:state.buildingId, mode});
            const url = new URL(location.href);
            let invalid = !search.checkValidity();
            activeSearch = false;
            for (const el of controls) {
                const value = el.value.trim();
                const param = 'pf_' + el.name;
                if (value) url.searchParams.set(param, value);
                else url.searchParams.delete(param);
                if (el.name === 'sort' || !value) continue;
                activeSearch = true;
                query.set(el.name, value);
                if (el.name.endsWith('_min')) {
                    const max = field(el.name.replace('_min','_max')).value;
                    if (max && Number(value) > Number(max)) invalid = true;
                }
            }
            const enabled = [...getEnabledStatuses()];
            if (enabled.length < checks.length) {
                activeSearch = true;
                query.set('statuses', enabled.join(','));
                url.searchParams.set('pf_statuses', enabled.join(','));
            } else url.searchParams.delete('pf_statuses');
            history.replaceState({}, '', url);
            syncShareLinks();
            retry.hidden = true;
            toggle.hidden = true;
            rows.replaceChildren();
            showTower = false;
            inventory = null;
            if (!activeSearch || invalid) matchingIds = null;
            applyFilters();
            if (want3D && ready && explorer?.overview) openExplorer();
            if (invalid) {
                status.textContent = 'Check the ranges. Minimums must not exceed maximums.';
                list(false);
                return;
            }
            status.textContent = 'Searching…';
            timer = setTimeout(async () => {
                const task = new AbortController();
                controller = task;
                try {
                    const response = await fetch(restBase + 'unit-search?' + query, {
                        credentials:'same-origin', headers, signal:task.signal, cache:'no-store'
                    });
                    if (!response.ok) throw Error('Search unavailable');
                    const data = await response.json();
                    if (task.signal.aborted) return;
                    if (!Array.isArray(data.matches) || !data.options || !data.layout) throw Error('Invalid inventory');
                    for (const name of ['bedrooms','currency','orientation','view']) {
                        const el = field(name);
                        const prior = el.value;
                        const values = new Set(data.options[name]);
                        if (prior) values.add(prior);
                        el.length = 1;
                        for (const v of [...values].sort((a,b) => a.localeCompare(b, undefined, {numeric:true}))) {
                            el.add(new Option(name === 'bedrooms' && v === '0' ? 'Studio' : v, v));
                        }
                        el.value = prior;
                    }
                    inventory = data;
                    matchingIds = activeSearch ? new Set(data.matches.map(row => Number(row.id))) : null;
                    const count = data.matches.length;
                    const levels = new Set(data.matches.map(row => row.floor_id)).size;
                    const money = ['price_min','price_max','price_per_sqm_min','price_per_sqm_max'].some(k => query.has(k));
                    status.textContent = count ? count + (count === 1 ? ' unit' : ' units') + ' across ' + levels +
                        (levels === 1 ? ' floor' : ' floors') : 'No matches. Try widening your filters.';
                    if (money && !field('currency').value && data.options.currency.length > 1) {
                        status.textContent += ' Prices use each unit’s currency. Choose one to compare.';
                    }
                    toggle.hidden = !count;
                    renderRows();
                    list(count > 0 && (autoOpen ? activeSearch : !results.hidden));
                    applyFilters();
                    showTower = activeSearch && count > 0;
                    if (spatial) spatial.disabled = !ready && !showTower;
                    if (want3D && (ready || showTower)) openExplorer();
                    else if (want3D) closeExplorer('No 3D matches on this floor.');
                } catch (error) {
                    if (task.signal.aborted) return;
                    matchingIds = null;
                    applyFilters();
                    status.textContent = 'Building search unavailable. Showing the current floor with status filters only.';
                    retry.hidden = false;
                    list(false);
                }
            }, delay);
        }
        restartSearch = (openingComparison, preserveList = false) => {
            matchingIds = null;
            if (openingComparison && activeSearch) {
                controls.forEach(el => { el.value = ''; });
                checks.forEach(box => { box.checked = true; });
                list(false);
            }
            schedule(0, !preserveList);
        };
        search.hidden = false;
        search.oninput = e => {
            if (!e.target.name) return;
            schedule(e.target.tagName === 'SELECT' ? 0 : 220, e.target.name !== 'sort');
        };
        search.onsubmit = e => { e.preventDefault(); schedule(0); };
        search.onreset = () => setTimeout(() => {
            checks.forEach(box => {box.checked = true;});
            expand(false);
            list(false);
            schedule(0);
        }, 0);
        filtersContainer.addEventListener('change', () => schedule(0));
        schedule(0);
    }

    function applyFilters() {
        const enabledStatuses = getEnabledStatuses();

        svgUnits.forEach(function (entry) {
            const isVisible = enabledStatuses.has(entry.status) && visibleUnit(entry.unit);
            entry.element.classList.toggle('is-hidden', !isVisible);
        });

        if (selectedUnit && (!enabledStatuses.has(selectedUnit.status) || !visibleUnit(selectedUnit))) {
            updateUrl(true);
            clearSelection('Select a visible unit to update details.');
        }

        renderCounts();
    }

    function findUnitElement(startNode) {
        let current = startNode;
        let depth = 0;

        while (current && depth <= 5) {
            if (current.classList && current.classList.contains('unit')) {
                return current;
            }

            current = current.parentElement;
            depth += 1;
        }

        return null;
    }

    function updateUrl(clearUnit) {
        const params = new URLSearchParams(window.location.search || '');

        if (state.buildingId > 0) {
            params.set('building_id', String(state.buildingId));
        } else {
            params.delete('building_id');
        }

        if (state.floorId > 0) {
            params.set('floor_id', String(state.floorId));
        } else {
            params.delete('floor_id');
        }

        if (clearUnit) {
            params.delete('unit');
            state.selectedUnitCode = '';
        } else if (state.selectedUnitCode) {
            params.set('unit', state.selectedUnitCode);
        } else {
            params.delete('unit');
        }

        const next = window.location.pathname + (params.toString() ? '?' + params.toString() : '') + window.location.hash;
        window.history.replaceState({}, '', next);
        syncShareLinks();
    }

    async function fetchJson(path) {
        const response = await fetch(restBase + path, {
            headers: headers,
            credentials: 'same-origin',
        });

        if (!response.ok) {
            const error = new Error('REST request failed: HTTP ' + response.status);
            error.status = response.status;
            throw error;
        }

        return response.json();
    }

    function populateFloorSelect() {
        if (!floorSelect) {
            return;
        }

        floorSelect.textContent = '';
        if (!floorsData.length) {
            floorSelect.add(new Option('No floors available', ''));
        }

        floorsData.forEach(function (floor) {
            const option = document.createElement('option');
            const number = String(floor.floor_number || '').trim();
            option.value = String(floor.id || '');
            option.textContent = number ? ('Floor ' + number + ' — ' + (floor.title || '')) : (floor.title || '');
            option.selected = Number(floor.id) === state.floorId;
            floorSelect.appendChild(option);
        });

        floorSelect.disabled = floorsData.length <= 1;
    }

    function selectUnit(unitCode) {
        hideTooltip();
        if (!unitCode) {
            return;
        }

        const match = svgUnits.find(function (entry) {
            return String(entry.unit.unit_code || '') === String(unitCode);
        });

        if (!match || !match.element || match.element.classList.contains('is-hidden')) {
            return;
        }

        if (selectedElement) {
            selectedElement.classList.remove('is-selected');
        }

        selectedElement = match.element;
        selectedUnit = match.unit;
        selectedElement.classList.add('is-selected');
        renderDetails(match.unit);
    }

    const switcher = root.querySelector('.pp3-switch');
    const host = root.querySelector('.pp3');
    let generation = 0;
    let explorer;
    let want3D = false;
    let ready = false;
    let request = 0;
    const [flat, spatial] = switcher ? switcher.querySelectorAll('button') : [];
    const notice = switcher?.querySelector('[role=status]');
    function display3D(active, message = '') {
        host.hidden = !active;
        root.classList.toggle('pp3-active', active);
        flat.setAttribute('aria-pressed', String(!active));
        spatial.setAttribute('aria-pressed', String(active));
        notice.textContent = message;
    }
    function closeExplorer(message = '') {
        request++;
        want3D = false;
        explorer?.destroy();
        explorer = null;
        display3D(false, message);
    }
    const architectureCache = new Map();
    async function loadArchitecture(id) {
        if (!config.architecture || !id) return null;
        if (!architectureCache.has(id)) {
            architectureCache.set(id,fetchJson('architecture?building_id=' + id)
                .then(data => data.model)
                .catch(() => { architectureCache.delete(id); return null; }));
        }
        return architectureCache.get(id);
    }
    function labelSchematicGeometry(geometry, mapped) {
        if (geometry?.source !== 'schematic' || !mapped) return;
        const caption = host.querySelector('[data-model-caption]');
        if (caption) caption.textContent = 'Plan-derived schematic · ' + geometry.floors.length +
            ' mapped floors · Approximate shape and alignment, not to scale. Use the 2D plan for actual layout. No sunlight or orientation assessment.';
        const compass = host.querySelector('[data-compass]');
        if (compass) compass.hidden = true;
        const canvas = host.querySelector('canvas');
        if (canvas) canvas.setAttribute('aria-label','Approximate plan-derived model. Select apartments using the buttons below.');
    }
    async function openExplorer() {
        if ((!ready && !showTower) || !host) return;
        hideTooltip();
        const ticket = ++request;
        want3D = true;
        notice.textContent = 'Loading 3D…';
        try {
            const [module, geometry] = await Promise.all([import(host.dataset.module),loadArchitecture(state.buildingId)]);
            if (ticket !== request) return;
            display3D(true);
            explorer ??= module.mount(host, () => closeExplorer('Graphics unavailable. Showing the 2D plan.'));
            const overview = host.querySelector('[data-overview]');
            overview.hidden = !activeSearch || !inventory?.matches.length;
            overview.textContent = showTower ? 'Current floor' : 'All matches';
            overview.disabled = showTower && !ready;
            overview.onclick = () => { showTower = !showTower; openExplorer(); };
            host.querySelector('[data-instructions]').textContent = showTower
                ? 'Gold segments match your filters. Select one to open its floor.'
                : 'Drag to rotate, pinch to zoom or tap a lower floor. The selected floor is shown on top.';
            if (showTower && inventory) {
                explorer.buildOverview(floorsData, inventory, visitMatch, geometry);
                labelSchematicGeometry(geometry,geometry?.floors.length>0);
                return;
            }
            explorer.build(svgUnits, floorsData, state.floorId, id => {
                floorSelect.value = String(id);
                floorSelect.dispatchEvent(new Event('change'));
            }, geometry);
            labelSchematicGeometry(geometry,geometry?.floors.some(f=>f.id===state.floorId));
        } catch (error) {
            if (ticket === request) closeExplorer('3D unavailable. Showing the 2D plan.');
        }
    }
    if (host && switcher && svgContainer && floorSelect) {
        switcher.hidden = false;
        flat.onclick = () => closeExplorer();
        spatial.onclick = () => { if (!want3D) openExplorer(); };
        new MutationObserver(() => {
            if (ready && want3D) explorer?.sync();
        }).observe(svgContainer, {subtree:true, attributes:true, attributeFilter:['class','style']});
    }

    async function loadFloor() {
        const token = ++generation;
        if (svgContainer) svgContainer.replaceChildren();
        request++;
        ready = false;
        svgUnits = [];
        unitsData = [];
        bookingRequest++;
        lastClaims = null;
        if (bookingStrip) {
            bookingStrip.hidden = true;
            bookingStrip.replaceChildren();
        }
        clearSelection('Loading floor plan and unit availability...');
        if (spatial) {
            spatial.disabled = true;
            display3D(false);
        }
        if (!restBase) {
            setMessage(svgContainer, 'Portal configuration is missing.');
            setMessage(detailsContainer, 'Unable to load portal data.');
            return;
        }

        if (!state.floorId) {
            if (spatial) closeExplorer();
            showTower = false;
            setMessage(svgContainer, state.buildingId ? 'No inventory available yet.' : 'Select a floor to view the plan.');
            setMessage(detailsContainer, state.buildingId ? 'No floors or apartments have been added to this building yet.' : 'Select a building to continue.');
            if (planContainer) renderPlanPlaceholder('No apartment plans available yet.');
            renderCounts();
            return;
        }
        renderSvgWarning('');

        try {
            const units = await fetchJson('units?floor_id=' + encodeURIComponent(String(state.floorId)) + (state.buildingId > 0 ? '&building_id=' + encodeURIComponent(String(state.buildingId)) : '') + '&mode=' + encodeURIComponent(mode));
            if (token !== generation) return;
            unitsData = (units || []).filter(unit => unit && unit.unit_code)
                .map(unit => Object.assign({}, unit, {status:normalizeStatus(unit.status)}));
            renderCounts();
            const selectedFloor = floorsData.find(function (floor) {
                return Number(floor && floor.id) === state.floorId;
            }) || null;
            const svgVersion = selectedFloor && selectedFloor.svg_version ? String(selectedFloor.svg_version) : '';
            const svgRequestPath = 'floor?floor_id=' + encodeURIComponent(String(state.floorId)) + (svgVersion ? '&ver=' + encodeURIComponent(svgVersion) : '');
            const svgResponse = await fetch(restBase + svgRequestPath, {
                credentials: 'same-origin',
            });

            if (token !== generation) return;
            if (!svgResponse.ok) {
                const svgError = new Error('SVG request failed: HTTP ' + svgResponse.status);
                svgError.status = svgResponse.status;
                svgError.isSvgRequest = true;
                throw svgError;
            }

            const svgSource = safeText(svgResponse.headers.get('X-Pera-Portal-SVG-Source')).toLowerCase();
            const svgWarningCode = safeText(svgResponse.headers.get('X-Pera-Portal-Warning')).toLowerCase();
            const svgText = await svgResponse.text();
            if (token !== generation) return;
            const parser = new DOMParser();
            const svgDoc = parser.parseFromString(svgText, 'image/svg+xml');
            const svgEl = svgDoc.documentElement;

            if (!svgEl || safeText(svgEl.nodeName).toLowerCase() !== 'svg') {
                const pe = svgDoc.querySelector && svgDoc.querySelector('parsererror');
                const detail = pe ? safeText(pe.textContent).trim().slice(0, 300) : svgText.slice(0, 300);
                throw new Error('SVG parse failed (root=' + safeText(svgEl && svgEl.nodeName) + '): ' + detail);
            }

            stripSvgDangerous(svgEl);

            if (svgContainer) {
                svgContainer.textContent = '';
                svgContainer.appendChild(document.importNode(svgEl, true));
                if (svgSource === 'fixture' || svgWarningCode === 'floor_svg_missing_using_fixture') {
                    renderSvgWarning('Showing a fallback floor plan while the main plan is being prepared.');
                }
            }

            const svg = svgContainer ? svgContainer.querySelector('svg') : null;
            if (!svg) {
                setMessage(detailsContainer, 'The floor plan is currently unavailable.');
                return;
            }

            const matchedSvgUnits = [];

            unitsData.forEach(function (unit) {
                const target = svg.querySelector('#' + CSS.escape(String(unit.unit_code)));
                if (!target || !target.classList) {
                    return;
                }

                const unitStatus = unit.status;

                target.classList.add('unit');
                target.classList.add('status-' + unitStatus);
                target.dataset.unitId = String(unit.id || '');
                target.dataset.unitCode = String(unit.unit_code || '');
                target.dataset.status = unitStatus;
                target.style.pointerEvents = 'all';

                matchedSvgUnits.push({
                    unit: unit,
                    element: target,
                    status: unitStatus,
                });
            });

            svgUnits = matchedSvgUnits;

            if (legacyCodes.length) {
                const legacy = legacyCodes;
                legacyCodes = [];
                for (const unit of unitsData) {
                    if (legacy.includes(unit.unit_code)) selectedIds.add(unitKey(unit));
                }
                updateShortlistUrl();
                if (selectedIds.size) showComparison();
            }
            setShortlistCount();

            if (!svgUnits.length) {
                setMessage(detailsContainer, unitsData.length ? 'No apartments linked to this floor plan. Use building search to view units.' : 'No apartments added to this floor yet.');
                renderCounts();
                return;
            }

            svg.addEventListener('click', function (event) {
                const target = findUnitElement(event.target);
                if (!target || target.classList.contains('is-hidden')) {
                    return;
                }

                const match = svgUnits.find(function (entry) {
                    return entry.element === target;
                });
                if (!match) {
                    return;
                }

                event.preventDefault();

                if (event.shiftKey === true) {
                    toggleShortlist(match.unit);
                    return;
                }

                if (selectedElement) {
                    selectedElement.classList.remove('is-selected');
                }

                target.classList.add('is-selected');
                selectedElement = target;
                selectedUnit = match.unit;
                state.selectedUnitCode = String(match.unit.unit_code || '');
                updateUrl(false);
                renderDetails(match.unit);
                if (event.isTrusted) showTooltip(match.unit, event, true);
                else hideTooltip();
            });

            svg.addEventListener('mousemove', function (event) {
                if (tooltipPinned) return;
                const target = findUnitElement(event.target);
                if (!target || target.classList.contains('is-hidden')) {
                    tooltip.hidden = true;
                    return;
                }

                const match = svgUnits.find(function (entry) {
                    return entry.element === target;
                });

                if (!match) {
                    tooltip.hidden = true;
                    return;
                }

                showTooltip(match.unit, event);
            });

            svg.addEventListener('mouseleave', function () {
                if (!tooltipPinned) hideTooltip();
            });

            applyFilters();
            applyColorMode();
            if (state.selectedUnitCode) {
                selectUnit(state.selectedUnitCode);
            }

            if (spatial) {
                ready = svgUnits.length > 0;
                spatial.disabled = !ready && !showTower;
                if ((ready || showTower) && want3D) openExplorer();
                if (!ready) notice.textContent = '3D requires a unit linked to the floor plan.';
            }
            if (!selectedUnit) {
                syncBookings();
                setMessage(detailsContainer, 'Step 2: Select any highlighted unit to view details and plan options.');
            }
        } catch (error) {
            if (token !== generation) return;
            const message = error && error.message ? error.message : 'Unknown error';

            if (error && (error.status === 401 || error.status === 403)) {
                setMessage(detailsContainer, 'Access unavailable. Please sign in with portal access.');
                setMessage(svgContainer, 'Unable to load floor plan. ' + message);
                return;
            }

            if (error && error.isSvgRequest === true && error.status === 404) {
                setMessage(svgContainer, 'Floor plan not available yet.');
                setMessage(detailsContainer, unitsData.length ? 'Units are available. Use building search until the floor plan is added.' : 'No apartments added to this floor yet.');
                return;
            }

            if (error && error.isSvgRequest === true && safeText(error.message).indexOf('SVG request failed') === 0) {
                setMessage(svgContainer, 'Unable to load floor plan. ' + message);
                setMessage(detailsContainer, 'Units loaded, but the floor plan failed to load.');
                return;
            }

            setMessage(svgContainer, 'Unable to load floor plan. ' + message);
            setMessage(detailsContainer, 'Unable to load units. ' + message);
        }
    }

    renderPlanPlaceholder('Select a unit to review its plan and open the full layout.');

    async function init() {
        if (filtersContainer) {
            filtersContainer.querySelectorAll('[data-status-filter]').forEach(function (input) {
                input.addEventListener('change', applyFilters);
            });
        }

        if (shortlistClearBtn) {
            shortlistClearBtn.addEventListener('click', clearShortlist);
        }

        if (shareContainer) {
            shareContainer.addEventListener('click', function (event) {
                const trigger = event.target && event.target.closest ? event.target.closest('[data-share]') : null;
                if (!trigger) {
                    return;
                }

                const action = String(trigger.getAttribute('data-share') || '');

                if (action === 'whatsapp') {
                    const shareUrl = 'https://wa.me/?text=' + encodeURIComponent(getCurrentShareUrl());
                    window.open(shareUrl, '_blank', 'noopener');
                    return;
                }

                if (action === 'copy') {
                    event.preventDefault();
                    copyCurrentLinkToClipboard().then(function () {
                        showShareToast('Link copied');
                    }).catch(function () {
                        showShareToast('Copy unavailable');
                    });
                    return;
                }

                if (action === 'print') {
                    event.preventDefault();
                    preparePrintPlanFallback();
                    window.print();
                    return;
                }

                if (action === 'newwin') {
                    syncShareLinks();
                }
            });
        }

        colorModeButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                const value = button.getAttribute('data-color-mode');
                if (value !== 'availability' && value !== 'price') {
                    return;
                }

                state.colorMode = value;
                applyColorMode();
            });
        });

        setShortlistCount();
        renderCompareTable();
        updateSummary();
        root.classList.toggle('is-color-price', state.colorMode === 'price');
        updateColorModeButtons();
        syncShareLinks();

        if (!restBase) {
            setMessage(svgContainer, 'Portal configuration is missing.');
            setMessage(detailsContainer, 'Unable to load portal data.');
            return;
        }

        if (state.buildingId > 0) {
            try {
                floorsData = await fetchJson('floors?building_id=' + encodeURIComponent(String(state.buildingId)) + '&mode=' + encodeURIComponent(mode));
                if (!Array.isArray(floorsData)) throw new Error('Invalid floor list');
                if (!floorsData.some(f => Number(f.id) === state.floorId)) {
                    state.floorId = Number(floorsData[0]?.id || 0);
                    state.selectedUnitCode = '';
                }
                populateFloorSelect();
                startSearch();
            } catch (error) {
                const message = error && error.message ? error.message : 'Unknown error';
                if (error && (error.status === 401 || error.status === 403)) {
                    setMessage(detailsContainer, 'Access unavailable. Please sign in with portal access.');
                    setMessage(svgContainer, 'Unable to load floors. ' + message);
                    return;
                }
                setMessage(svgContainer, 'Unable to load floors. ' + message);
                setMessage(detailsContainer, 'Unable to load floor options. ' + message);
                return;
            }

            if (floorSelect) {
                floorSelect.addEventListener('change', function () {
                    showTower = false;
                    state.floorId = Number(floorSelect.value || 0);
                    updateUrl(true);
                    loadFloor();
                });
            }
        } else {
            if (floorSelect) {
                floorSelect.disabled = true;
            }
            if (!state.floorId) {
                setMessage(svgContainer, 'Select a floor to view the plan.');
                setMessage(detailsContainer, 'Select a building to continue.');
                return;
            }
        }

        setupComparison();
        updateUrl(false);
        loadFloor();
    }

    if (config.reservations) {
        setInterval(() => syncBookings(), 15000);
        document.addEventListener('visibilitychange', () => syncBookings());
    }
    init();
})();

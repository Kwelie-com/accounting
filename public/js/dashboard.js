(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const grid = document.getElementById('widgetsContainer');
        if (!grid) return;

        const addWidgetBtn = document.getElementById('addWidgetBtn');
        const editLayoutBtn = document.getElementById('editLayoutBtn');
        const resetLayoutBtn = document.getElementById('resetLayoutBtn');
        const gearWrap = document.getElementById('dashGearWrap');
        const gearBtn = document.getElementById('dashGearBtn');
        const modalOverlay = document.getElementById('widgetModalOverlay');
        const modalBody = document.getElementById('widgetModalBody');
        const modalCloseBtn = document.getElementById('widgetModalClose');
        const modalCancelBtn = document.getElementById('widgetCancelBtn');
        const sizeMenu = document.getElementById('widgetSizeMenu');

        let isEditMode = false;
        let sortableInstance = null;
        let availableWidgetMetas = [];
        let currentWidgetForSizing = null;
        const chartInstances = new Map();


        function token(name, fallback) {
            const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
            return v || fallback;
        }
        const CHART_COLORS = {
            income:  () => token('--color-success', '#1E7E34'),
            expense: () => token('--color-danger', '#c0392b'),
            primary: () => token('--color-primary', '#0F5C46'),
            info:    () => token('--color-info', '#0B5ED7'),
            muted:   () => token('--color-muted', '#555'),
            text:    () => token('--color-text', '#1C2321'),
            border:  () => token('--color-table-border', '#ddd'),
        };
        function resolveColor(c) {
            if (!c) return CHART_COLORS.primary();
            if (typeof c === 'string' && CHART_COLORS[c]) return CHART_COLORS[c]();
            return c;
        }
        function compactNumber(v) {
            const n = Number(v);
            if (!isFinite(n)) return '';
            const abs = Math.abs(n);
            if (abs >= 1e9) return (n / 1e9).toFixed(1).replace(/\.0$/, '') + 'B';
            if (abs >= 1e6) return (n / 1e6).toFixed(1).replace(/\.0$/, '') + 'M';
            if (abs >= 1e4) return (n / 1e3).toFixed(1).replace(/\.0$/, '') + 'k';
            return n.toLocaleString(undefined, { maximumFractionDigits: 0 });
        }
        function money(v) {
            return Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }


        function baseOptions(spec) {
            const o = spec.options || {};
            const legend = o.legend !== false;
            return {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: legend,
                        position: o.legendPosition || 'top',
                        labels: {
                            color: CHART_COLORS.text(),
                            usePointStyle: true,
                            boxWidth: 8,
                            font: { size: 11 },
                        },
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const v = ctx.parsed && typeof ctx.parsed === 'object' ? ctx.parsed.y ?? ctx.parsed.x : ctx.parsed;
                                return ' ' + ctx.dataset.label + ': ' + money(v);
                            },
                        },
                    },
                },
            };
        }

        function initChart(canvas) {
            let spec;
            try { spec = JSON.parse(canvas.getAttribute('data-chart')); } catch (e) { return; }
            if (typeof Chart === 'undefined') return;
            const colors = (spec.datasets || []).map(d => resolveColor(d.color));
            const type = spec.type || 'bar';
            const o = baseOptions(spec);
            const opts = spec.options || {};

            if (type === 'doughnut' || type === 'pie') {
                o.cutout = type === 'doughnut' ? (opts.cutout || '62%') : 0;
                o.plugins.legend.position = opts.legendPosition || 'right';
                o.plugins.tooltip.callbacks.label = function (ctx) {
                    const total = ctx.dataset.data.reduce((a, b) => a + Math.abs(Number(b)), 0) || 1;
                    const pct = (Math.abs(Number(ctx.parsed)) / total * 100).toFixed(1);
                    return ' ' + ctx.label + ': ' + money(ctx.parsed) + ' (' + pct + '%)';
                };
                const sliceColors = (spec.sliceColors || []).map(resolveColor);
                const bg = sliceColors.length ? sliceColors : colors;
                new Chart(canvas, {
                    type: type,
                    data: { labels: spec.labels, datasets: [{ data: spec.datasets[0].data, backgroundColor: bg, borderWidth: 0, hoverOffset: 6 }] },
                    options: o,
                });
            } else if (type === 'line') {
                o.scales = {
                    x: { ticks: { color: CHART_COLORS.muted(), font: { size: 10 }, maxRotation: 0 }, grid: { display: false } },
                    y: { beginAtZero: !!opts.beginAtZero, ticks: { color: CHART_COLORS.muted(), font: { size: 10 }, callback: compactNumber }, grid: { color: CHART_COLORS.border() } },
                };
                const datasets = (spec.datasets || []).map((d, i) => ({
                    label: d.label,
                    data: d.data,
                    borderColor: colors[i],
                    backgroundColor: colors[i] + '22',
                    fill: !!opts.fill,
                    tension: 0.3,
                    borderWidth: 2,
                    pointRadius: 2,
                    pointHoverRadius: 5,
                    hidden: !!d.hidden,
                }));
                new Chart(canvas, { type: 'line', data: { labels: spec.labels, datasets: datasets }, options: o });
            } else {
                o.scales = {
                    x: { stacked: !!opts.stacked, ticks: { color: CHART_COLORS.muted(), font: { size: 10 }, maxRotation: 0 }, grid: { display: false } },
                    y: { stacked: !!opts.stacked, beginAtZero: true, ticks: { color: CHART_COLORS.muted(), font: { size: 10 }, callback: compactNumber }, grid: { color: CHART_COLORS.border() } },
                };
                const datasets = (spec.datasets || []).map((d, i) => ({
                    label: d.label,
                    data: d.data,
                    backgroundColor: colors[i],
                    borderRadius: 4,
                    maxBarThickness: 28,
                    hidden: !!d.hidden,
                }));
                new Chart(canvas, { type: 'bar', data: { labels: spec.labels, datasets: datasets }, options: o });
            }
        }

        function bootCharts(scope) {
            scope.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
                if (chartInstances.has(canvas)) { chartInstances.get(canvas).destroy(); chartInstances.delete(canvas); }
                initChart(canvas);
                if (typeof Chart !== 'undefined') chartInstances.set(canvas, Chart.getChart(canvas));
            });
        }

        function bootWidgetInteractions(scope) {
            scope.querySelectorAll('[data-ai-chat-launcher]').forEach(function (btn) {
                if (btn.dataset.aiChatWired) return;
                btn.dataset.aiChatWired = '1';
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    var fab = document.getElementById('aichat-fab');
                    if (fab) { fab.click(); }
                    else { window.location.href = 'ai_chat.php'; }
                });
            });
        }


        function createWidgetHeader(widgetData, widgetMeta) {
            const header = document.createElement('div');
            header.className = 'dash-widget-header';
            const title = document.createElement('span');
            title.className = 'dash-widget-title';
            title.textContent = widgetMeta ? widgetMeta.name : widgetData.widget_file;
            const controls = document.createElement('div');
            controls.className = 'dash-widget-controls';
            const settingsBtn = document.createElement('button');
            settingsBtn.className = 'dash-widget-btn';
            settingsBtn.type = 'button';
            settingsBtn.innerHTML = '&#9881;';
            settingsBtn.title = 'Change size';
            settingsBtn.setAttribute('aria-label', 'Change widget size');
            settingsBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                currentWidgetForSizing = e.target.closest('.dash-widget');
                const rect = settingsBtn.getBoundingClientRect();
                sizeMenu.style.top = (rect.bottom + 4) + 'px';
                sizeMenu.style.left = (rect.left - sizeMenu.offsetWidth + settingsBtn.offsetWidth) + 'px';
                sizeMenu.style.display = 'block';
            });
            const closeBtn = document.createElement('button');
            closeBtn.className = 'dash-widget-btn';
            closeBtn.type = 'button';
            closeBtn.innerHTML = '&times;';
            closeBtn.title = 'Remove widget';
            closeBtn.setAttribute('aria-label', 'Remove widget');
            closeBtn.addEventListener('click', function () { deleteWidget(widgetData.widget_file, header.parentElement); });
            controls.appendChild(settingsBtn);
            controls.appendChild(closeBtn);
            header.appendChild(title);
            header.appendChild(controls);
            return header;
        }

        function loadWidget(widgetData, widgetMeta) {
            fetch('index.php?action=load_widget&file=' + encodeURIComponent(widgetData.widget_file))
                .then(function (r) { return r.text(); })
                .then(function (htmlContent) {
                    const widgetDiv = document.createElement('div');
                    widgetDiv.className = 'dash-widget widget-' + (widgetData.widget_size || 'medium');
                    widgetDiv.dataset.widgetFile = widgetData.widget_file;
                    widgetDiv.dataset.order = widgetData.display_order;
                    widgetDiv.appendChild(createWidgetHeader(widgetData, widgetMeta));
                    const body = document.createElement('div');
                    body.className = 'dash-widget-body';
                    body.innerHTML = htmlContent;
                    const badge = body.querySelector('[data-widget-badge]');
                    if (badge) {
                        badge.classList.add('dash-widget-badge');
                        const titleEl = widgetDiv.querySelector('.dash-widget-title');
                        if (titleEl) titleEl.appendChild(badge);
                    }
                    widgetDiv.appendChild(body);
                    grid.appendChild(widgetDiv);
                    bootCharts(widgetDiv);
                    bootWidgetInteractions(widgetDiv);
                    sortWidgetsOnLoad();
                })
                .catch(function (err) { console.error('Failed to load widget:', err); });
        }

        function sortWidgetsOnLoad() {
            const widgets = Array.from(grid.querySelectorAll('.dash-widget'));
            widgets.sort(function (a, b) { return parseInt(a.dataset.order, 10) - parseInt(b.dataset.order, 10); });
            widgets.forEach(function (w) { grid.appendChild(w); });
        }

        function loadUserLayout() {
            grid.innerHTML = '';
            chartInstances.forEach(function (c) { c.destroy(); });
            chartInstances.clear();
            Promise.all([
                fetch('index.php?action=get_layout').then(function (r) { return r.json(); }),
                fetch('index.php?action=list_widgets').then(function (r) { return r.json(); }),
            ]).then(function (res) {
                const layoutData = res[0];
                const widgetListData = res[1];
                if (layoutData.success && layoutData.layout) {
                    const widgetMetas = new Map((widgetListData.widgets || []).map(function (w) { return [w.file, w]; }));
                    layoutData.layout.forEach(function (widgetData) {
                        const widgetMeta = widgetMetas.get(widgetData.widget_file);
                        if (widgetMeta) loadWidget(widgetData, widgetMeta);
                    });
                }
            }).catch(function (err) { console.error('Error loading dashboard:', err); });
        }


        function saveWidgetOrder() {
            const widgets = grid.querySelectorAll('.dash-widget');
            const layoutUpdates = Array.from(widgets).map(function (widget, index) {
                return { widget_file: widget.dataset.widgetFile, display_order: index };
            });
            fetch('index.php?action=save_order', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(layoutUpdates),
            }).catch(function (err) { console.error('Failed to save widget order:', err); });
        }

        function toggleEditMode() {
            isEditMode = !isEditMode;
            grid.classList.toggle('is-editing', isEditMode);
            const editLabel = editLayoutBtn && editLayoutBtn.querySelector('span');
            if (editLabel) editLabel.textContent = isEditMode ? 'Done Editing' : 'Edit Layout';
            if (isEditMode) {
                sortableInstance = new Sortable(grid, {
                    animation: 150,
                    handle: '.dash-widget-header',
                    ghostClass: 'sortable-ghost',
                    dragClass: 'sortable-drag',
                    onEnd: saveWidgetOrder,
                });
            } else if (sortableInstance) {
                sortableInstance.destroy();
                sortableInstance = null;
            }
        }

        function deleteWidget(widgetFile, widgetDiv) {
            if (!confirm('Are you sure you want to remove this widget?')) return;
            fetch('index.php?action=delete_widget', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN || '' },
                body: JSON.stringify({ file: widgetFile }),
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) widgetDiv.remove();
                    else alert('Failed to remove widget.');
                })
                .catch(function (err) { console.error('Failed to delete widget:', err); });
        }

        function saveWidgetSize(widgetFile, newSize) {
            fetch('index.php?action=save_widget_size', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ widget_file: widgetFile, widget_size: newSize }),
            }).catch(function (err) { console.error('Failed to save widget size:', err); });
        }


        function openAddWidgetModal() {
            modalBody.innerHTML = '';
            const existing = Array.from(grid.querySelectorAll('.dash-widget')).map(function (w) { return w.dataset.widgetFile; });
            fetch('index.php?action=list_widgets')
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) { alert(data.message || 'No widgets available.'); return; }
                    availableWidgetMetas = data.widgets || [];
                    const toShow = availableWidgetMetas.filter(function (w) { return !existing.includes(w.file); });
                    if (toShow.length === 0) {
                        modalBody.innerHTML = '<div class="dash-modal-empty">All available widgets are already on your dashboard.</div>';
                    } else {
                        toShow.forEach(function (w) {
                            const card = document.createElement('div');
                            card.className = 'widget-pick-card';
                            card.setAttribute('role', 'button');
                            card.setAttribute('tabindex', '0');
                            card.innerHTML =
                                '<div class="widget-pick-name"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>' +
                                '<span></span></div>' +
                                '<div class="widget-pick-desc"></div>';
                            card.querySelector('.widget-pick-name span').textContent = w.name;
                            card.querySelector('.widget-pick-desc').textContent = w.description;
                            const add = function () {
                                const newWidgetData = {
                                    widget_file: w.file,
                                    widget_size: 'medium',
                                    display_order: grid.querySelectorAll('.dash-widget').length,
                                };
                                fetch('index.php?action=add_widget', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify(newWidgetData),
                                }).then(function (r) { return r.json(); }).then(function (res) {
                                    if (res.success) loadWidget(newWidgetData, w);
                                    else alert('Failed to add widget.');
                                });
                                closeModal();
                            };
                            card.addEventListener('click', add);
                            card.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); add(); } });
                            modalBody.appendChild(card);
                        });
                    }
                    modalOverlay.classList.add('open');
                })
                .catch(function (err) { console.error('Failed to list widgets:', err); });
        }
        function closeModal() { modalOverlay.classList.remove('open'); }


        function openGearMenu() {
            if (!gearWrap) return;
            gearWrap.classList.add('open');
            if (gearBtn) gearBtn.setAttribute('aria-expanded', 'true');
        }
        function closeGearMenu() {
            if (!gearWrap) return;
            gearWrap.classList.remove('open');
            if (gearBtn) gearBtn.setAttribute('aria-expanded', 'false');
        }
        function toggleGearMenu() {
            if (!gearWrap) return;
            if (gearWrap.classList.contains('open')) closeGearMenu(); else openGearMenu();
        }


        if (gearBtn) gearBtn.addEventListener('click', function (e) { e.stopPropagation(); toggleGearMenu(); });
        document.addEventListener('click', function (e) {
            if (gearWrap && gearWrap.classList.contains('open') && !gearWrap.contains(e.target)) closeGearMenu();
        });

        if (addWidgetBtn) addWidgetBtn.addEventListener('click', function () { closeGearMenu(); openAddWidgetModal(); });
        if (editLayoutBtn) editLayoutBtn.addEventListener('click', function () { closeGearMenu(); toggleEditMode(); });
        if (resetLayoutBtn) resetLayoutBtn.addEventListener('click', function () {
            closeGearMenu();
            if (!confirm('Reset your dashboard to the default layout? All customizations will be lost.')) return;
            fetch('index.php?action=reset_layout', {
                method: 'POST',
                headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' },
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        if (isEditMode) toggleEditMode();
                        loadUserLayout();
                    } else alert('Failed to reset layout.');
                });
        });
        if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeModal);
        if (modalCancelBtn) modalCancelBtn.addEventListener('click', closeModal);
        modalOverlay.addEventListener('click', function (e) { if (e.target === modalOverlay) closeModal(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeModal(); closeGearMenu(); } });

        if (sizeMenu) {
            sizeMenu.addEventListener('click', function (e) {
                e.stopPropagation();
                if (e.target.dataset.size && currentWidgetForSizing) {
                    const newSize = e.target.dataset.size;
                    const widgetFile = currentWidgetForSizing.dataset.widgetFile;
                    currentWidgetForSizing.classList.remove('widget-small', 'widget-medium', 'widget-large');
                    currentWidgetForSizing.classList.add('widget-' + newSize);
                    saveWidgetSize(widgetFile, newSize);
                }
                sizeMenu.style.display = 'none';
            });
            document.addEventListener('click', function () { sizeMenu.style.display = 'none'; });
        }

        document.addEventListener('dashboard:layout-changed', function () {
            if (isEditMode) toggleEditMode();
            loadUserLayout();
        });

        loadUserLayout();
    });
})();
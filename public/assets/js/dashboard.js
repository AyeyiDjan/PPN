/* ========================================================================
   Private Personal Network - Shell Layout & Live Dashboard Stats Module
   ======================================================================== */

document.addEventListener('DOMContentLoaded', function () {
    // -----------------------------------------------------------------
    // 1. Mobile Sidebar Toggle & Backdrop Overlay (Global Shell)
    // -----------------------------------------------------------------
    const sidebar = document.querySelector('.sidebar-wrapper');
    const toggleBtn = document.querySelector('.sidebar-toggle-btn');

    const overlay = document.createElement('div');
    overlay.className = 'sidebar-overlay';
    document.body.appendChild(overlay);

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show', sidebar.classList.contains('show'));
        });

        overlay.addEventListener('click', function () {
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
        });
    }

    // -----------------------------------------------------------------
    // 2. Desktop Sidebar Minimize Interaction (Global Shell)
    // -----------------------------------------------------------------
    const desktopToggleBtn = document.querySelector('#desktop-sidebar-toggle');
    if (desktopToggleBtn) {
        desktopToggleBtn.addEventListener('click', function () {
            document.body.classList.toggle('sidebar-minimized');

            const icon = desktopToggleBtn.querySelector('i');
            if (icon) {
                icon.className = document.body.classList.contains('sidebar-minimized')
                    ? 'bi bi-chevron-bar-right'
                    : 'bi bi-chevron-bar-left';
            }

            setTimeout(function () {
                window.dispatchEvent(new Event('resize'));
            }, 300);
        });
    }

    // -----------------------------------------------------------------
    // 3. Fullscreen Toggle Interaction (Global Shell)
    // -----------------------------------------------------------------
    const fullscreenBtn = document.querySelector('#btn-fullscreen');
    if (fullscreenBtn) {
        function updateFullscreenIcon(isFullscreen) {
            const icon = fullscreenBtn.querySelector('i');
            if (icon) {
                icon.className = isFullscreen
                    ? 'bi bi-fullscreen-exit'
                    : 'bi bi-arrows-fullscreen';
            }
        }

        fullscreenBtn.addEventListener('click', function () {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().then(function () {
                    updateFullscreenIcon(true);
                }).catch(function (err) {
                    console.error('Error attempting to enable fullscreen mode: ' + err.message);
                });
            } else {
                document.exitFullscreen().then(function () {
                    updateFullscreenIcon(false);
                }).catch(function (err) {
                    console.error('Error attempting to exit fullscreen mode: ' + err.message);
                });
            }
        });

        document.addEventListener('fullscreenchange', function () {
            updateFullscreenIcon(Boolean(document.fullscreenElement));
        });
    }

    // -----------------------------------------------------------------
    // 4. Shared Helpers (Auth Redirect & Sidebar Reconnect Badge)
    // -----------------------------------------------------------------
    const sidebarReconnectBadge = document.querySelector('#sidebar-reconnect-badge');

    function handleAuthRedirect(status) {
        if (status === 401) {
            window.location.href = '/login';
            return true;
        }
        if (status === 423) {
            window.location.href = '/lock';
            return true;
        }
        return false;
    }

    function syncSidebarReconnectBadge(statOrOverdue, upcoming7dArg) {
        if (!sidebarReconnectBadge) return;

        let rawOverdue = 0;
        let rawUpcoming7d = 0;
        if (statOrOverdue && typeof statOrOverdue === 'object') {
            rawOverdue = statOrOverdue.overdue_count ?? statOrOverdue.overdue ?? 0;
            rawUpcoming7d = statOrOverdue.upcoming_7d_count ?? statOrOverdue.upcoming_7d ?? 0;
        } else {
            rawOverdue = statOrOverdue ?? 0;
            rawUpcoming7d = upcoming7dArg ?? 0;
        }

        const overdue = Number(rawOverdue);
        const upcoming7d = Number(rawUpcoming7d);

        sidebarReconnectBadge.classList.remove('is-overdue', 'is-upcoming');

        if (Number.isFinite(overdue) && overdue > 0) {
            const label = overdue + ' overdue check-in' + (overdue === 1 ? '' : 's');
            sidebarReconnectBadge.textContent = String(overdue);
            sidebarReconnectBadge.classList.add('is-overdue');
            sidebarReconnectBadge.classList.remove('d-none');
            sidebarReconnectBadge.setAttribute('title', label);
            sidebarReconnectBadge.setAttribute('aria-label', label);
        } else if (Number.isFinite(upcoming7d) && upcoming7d > 0) {
            const label = upcoming7d + ' upcoming check-in' + (upcoming7d === 1 ? '' : 's') + ' in the next 7 days';
            sidebarReconnectBadge.textContent = String(upcoming7d);
            sidebarReconnectBadge.classList.add('is-upcoming');
            sidebarReconnectBadge.classList.remove('d-none');
            sidebarReconnectBadge.setAttribute('title', label);
            sidebarReconnectBadge.setAttribute('aria-label', label);
        } else {
            sidebarReconnectBadge.textContent = '';
            sidebarReconnectBadge.classList.add('d-none');
            sidebarReconnectBadge.removeAttribute('title');
            sidebarReconnectBadge.removeAttribute('aria-label');
        }
    }

    window.ppnSyncReconnectBadge = syncSidebarReconnectBadge;

    function safeRelativeUrl(url) {
        if (typeof url !== 'string') return null;
        const trimmed = url.trim();
        if (trimmed.indexOf('/') === 0 && trimmed.indexOf('//') !== 0) {
            return trimmed;
        }
        return null;
    }

    // -----------------------------------------------------------------
    // 5. Homepage Dashboard API Integration
    // -----------------------------------------------------------------
    const dashboardPageEl = document.querySelector('#dashboard-page');

    if (!dashboardPageEl) {
        if (sidebarReconnectBadge) {
            async function loadSidebarReconnectBadge() {
                const endpoint = sidebarReconnectBadge.getAttribute('data-reconnect-stat-endpoint')
                    || '/api/v1/dashboard/reconnect-stat';
                try {
                    const response = await fetch(endpoint, {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    });
                    if (handleAuthRedirect(response.status)) return;
                    const payload = await response.json().catch(function () { return null; });
                    if (!response.ok || !payload || !payload.data || !payload.data.reconnect_stat) {
                        return;
                    }
                    syncSidebarReconnectBadge(payload.data.reconnect_stat);
                } catch (err) {
                    // Ignore transient background badge errors on secondary pages
                }
            }

            loadSidebarReconnectBadge();
            [
                'ppn:contacts-updated',
                'ppn:circles-updated',
                'ppn:interactions-updated',
                'ppn:reconnect-updated',
                'ppn:reminders-updated',
            ].forEach(function (evtName) {
                document.addEventListener(evtName, loadSidebarReconnectBadge);
            });
        }
        return;
    }

    const statsEndpoint = dashboardPageEl.getAttribute('data-stats-endpoint') || '/api/v1/dashboard/stats';
    const dashboardAlertEl = document.querySelector('#dashboard-alert');
    const datePickerTrigger = document.querySelector('#date-picker-trigger');
    const dateRangeResetBtn = document.querySelector('#date-range-reset');
    const selectedRangeText = document.querySelector('#selected-date-range');

    const activeRange = {
        startDate: null,
        endDate: null,
        isCustom: false,
    };

    let requestSeq = 0;
    let abortController = null;
    let datePickerInstance = null;
    let dashboardReloadTimer = null;

    function scheduleDashboardReload() {
        if (dashboardReloadTimer) clearTimeout(dashboardReloadTimer);
        dashboardReloadTimer = setTimeout(function () {
            dashboardReloadTimer = null;
            loadDashboardStats();
        }, 0);
    }

    let activityChart = null;
    let currentActivityCategoriesKey = null;
    let donutChart = null;
    let contactsSparkChart = null;
    let reconnectSparkChart = null;

    const currentSparkUnits = {
        contacts: 'contacts',
        reconnect: 'due',
    };

    const currentDonutState = {
        counts: [],
        totalValue: '0',
        isEmpty: true,
        labelCount: 1,
    };

    function showDashboardError(message) {
        if (!dashboardAlertEl) return;
        dashboardAlertEl.className = 'alert alert-danger mb-4';
        dashboardAlertEl.textContent = message || 'Unable to load dashboard stats from the server.';
        dashboardAlertEl.classList.remove('d-none');
    }

    function hideDashboardError() {
        if (!dashboardAlertEl || !dashboardAlertEl.classList.contains('alert-danger')) return;
        dashboardAlertEl.textContent = '';
        dashboardAlertEl.classList.add('d-none');
    }

    function renderDateRange(dateRange) {
        if (!dateRange) return;
        if (selectedRangeText && dateRange.label) {
            selectedRangeText.textContent = dateRange.label;
        }
        if (datePickerInstance && Array.isArray(dateRange.default_dates) && dateRange.default_dates.length === 2) {
            datePickerInstance.setDate(dateRange.default_dates, false);
        }
        if (dateRangeResetBtn) {
            const isCustom = Boolean(dateRange.is_custom || activeRange.isCustom);
            dateRangeResetBtn.classList.toggle('d-none', !isCustom);
        }
    }

    function renderHighlight(highlight) {
        if (!highlight) return;
        const badgeEl = document.querySelector('#dashboard-highlight-badge');
        const dateEl = document.querySelector('#dashboard-highlight-date');
        const textEl = document.querySelector('#dashboard-highlight-text');
        const ctaLinkEl = document.querySelector('#alert-link-statistics');
        const ctaLabelEl = document.querySelector('#dashboard-highlight-cta-label');

        if (badgeEl) badgeEl.textContent = highlight.badge || 'Today';
        if (dateEl) dateEl.textContent = highlight.date || '—';
        if (textEl) textEl.textContent = highlight.text || '';
        if (ctaLabelEl) ctaLabelEl.textContent = highlight.cta_label || 'View Reminders';

        if (ctaLinkEl) {
            const safeHref = safeRelativeUrl(highlight.url);
            if (safeHref) {
                ctaLinkEl.setAttribute('href', safeHref);
            }
        }
    }

    function renderSparkline(kind, elementSelector, seriesName, data, color) {
        const el = document.querySelector(elementSelector);
        if (!el || typeof ApexCharts === 'undefined') return;

        const cleanData = Array.isArray(data) ? data.map(function (v) { return Number(v) || 0; }) : [];
        const isContacts = kind === 'contacts';
        const existingChart = isContacts ? contactsSparkChart : reconnectSparkChart;

        if (existingChart) {
            existingChart.updateOptions({
                colors: [color],
            }, false, true);
            existingChart.updateSeries([{
                name: seriesName,
                data: cleanData,
            }]);
            return;
        }

        const options = {
            series: [{
                name: seriesName,
                data: cleanData,
            }],
            chart: {
                type: 'area',
                height: 45,
                sparkline: {
                    enabled: true,
                },
                fontFamily: 'Plus Jakarta Sans, sans-serif',
            },
            stroke: {
                curve: 'smooth',
                width: 2,
            },
            fill: {
                opacity: 0.1,
                type: 'solid',
            },
            colors: [color],
            yaxis: {
                min: 0,
            },
            tooltip: {
                fixed: {
                    enabled: false,
                },
                x: {
                    show: false,
                },
                y: {
                    title: {
                        formatter: function () {
                            return '';
                        },
                    },
                    formatter: function (val) {
                        const unit = isContacts ? currentSparkUnits.contacts : currentSparkUnits.reconnect;
                        return val + ' ' + unit;
                    },
                },
                marker: {
                    show: false,
                },
            },
        };

        const chart = new ApexCharts(el, options);
        chart.render();

        if (isContacts) {
            contactsSparkChart = chart;
        } else {
            reconnectSparkChart = chart;
        }
    }

    function renderContactsStat(stat) {
        if (!stat) return;
        const labelEl = document.querySelector('#dashboard-contacts-label');
        const valueEl = document.querySelector('#dashboard-contacts-value');
        const badgeEl = document.querySelector('#dashboard-contacts-trend-badge');
        const iconEl = document.querySelector('#dashboard-contacts-trend-icon');
        const trendTextEl = document.querySelector('#dashboard-contacts-trend-text');

        if (labelEl) labelEl.textContent = stat.label || 'Total Contacts';
        if (valueEl) valueEl.textContent = String(typeof stat.value === 'number' ? stat.value : (stat.value || 0));
        if (badgeEl) {
            badgeEl.className = 'trend-badge ' + (stat.trend_direction === 'down' ? 'trend-down' : 'trend-up');
        }
        if (iconEl) {
            iconEl.className = stat.trend_direction === 'down' ? 'bi bi-arrow-down-right' : 'bi bi-arrow-up-right';
        }
        if (trendTextEl) trendTextEl.textContent = stat.trend || '';

        currentSparkUnits.contacts = stat.unit || 'contacts';
        renderSparkline(
            'contacts',
            '#income-sparkline',
            stat.label || 'Total Contacts',
            stat.sparkline || [],
            '#22C55E'
        );
    }

    function renderReconnectStat(stat) {
        if (!stat) return;
        const labelEl = document.querySelector('#dashboard-reconnect-label');
        const valueEl = document.querySelector('#dashboard-reconnect-value');
        const badgeEl = document.querySelector('#dashboard-reconnect-trend-badge');
        const iconEl = document.querySelector('#dashboard-reconnect-trend-icon');
        const trendTextEl = document.querySelector('#dashboard-reconnect-trend-text');

        const isUp = stat.trend_direction === 'up';

        if (labelEl) labelEl.textContent = stat.label || 'Reconnect Due';
        if (valueEl) valueEl.textContent = String(typeof stat.value === 'number' ? stat.value : (stat.value || 0));
        if (badgeEl) {
            badgeEl.className = 'trend-badge ' + (isUp ? 'trend-up' : 'trend-down');
        }
        if (iconEl) {
            iconEl.className = isUp ? 'bi bi-check2-circle' : 'bi bi-clock-history';
        }
        if (trendTextEl) trendTextEl.textContent = stat.trend || '';

        if (!activeRange.isCustom) {
            syncSidebarReconnectBadge(stat);
        }

        currentSparkUnits.reconnect = stat.unit || 'due';
        renderSparkline(
            'reconnect',
            '#return-sparkline',
            stat.label || 'Reconnect Due',
            stat.sparkline || [],
            isUp ? '#22C55E' : '#EF4444'
        );
    }

    function renderActivityChart(activity) {
        if (!activity) return;
        const titleEl = document.querySelector('#dashboard-activity-title');
        const legendAEl = document.querySelector('#dashboard-activity-legend-a');
        const legendBEl = document.querySelector('#dashboard-activity-legend-b');
        const headlineEl = document.querySelector('#dashboard-activity-headline');
        const trendEl = document.querySelector('#dashboard-activity-trend');
        const chartEl = document.querySelector('#revenue-chart');

        if (titleEl) titleEl.textContent = activity.title || 'Relationship Activity';
        if (legendAEl) legendAEl.textContent = activity.series_a_name || 'Interactions';
        if (legendBEl) legendBEl.textContent = activity.series_b_name || 'Check-Ins & Links';
        if (headlineEl) headlineEl.textContent = activity.headline || '0 Interactions';
        if (trendEl) {
            trendEl.className = 'trend-badge fs-xs ' + (activity.trend_direction === 'down' ? 'trend-down' : 'trend-up');
            trendEl.textContent = activity.trend || '';
        }

        if (!chartEl || typeof ApexCharts === 'undefined') return;

        const categories = (Array.isArray(activity.categories) ? activity.categories : []).map(function (c) {
            return String(c);
        });
        const seriesA = Array.isArray(activity.series_a) ? activity.series_a : [];
        const seriesB = Array.isArray(activity.series_b) ? activity.series_b : [];
        const normalizedSeriesA = categories.map(function (_, idx) {
            return Number(seriesA[idx]) || 0;
        });
        const normalizedSeriesB = categories.map(function (_, idx) {
            return Number(seriesB[idx]) || 0;
        });
        const seriesAName = activity.series_a_name || 'Interactions';
        const seriesBName = activity.series_b_name || 'Check-Ins & Links';
        const categoriesKey = categories.join('|');

        if (activityChart && categoriesKey === currentActivityCategoriesKey) {
            activityChart.updateSeries([
                { name: seriesAName, data: normalizedSeriesA },
                { name: seriesBName, data: normalizedSeriesB },
            ]);
            return;
        }

        if (activityChart) {
            activityChart.destroy();
            activityChart = null;
        }

        currentActivityCategoriesKey = categoriesKey;

        const columnWidth = categories.length <= 1
            ? '20%'
            : (categories.length === 2 ? '28%' : (categories.length <= 4 ? '36%' : '48%'));

        const options = {
            series: [
                { name: seriesAName, data: normalizedSeriesA },
                { name: seriesBName, data: normalizedSeriesB },
            ],
            chart: {
                type: 'bar',
                height: 220,
                stacked: false,
                toolbar: { show: false },
                zoom: { enabled: false },
                fontFamily: 'Plus Jakarta Sans, sans-serif',
            },
            colors: ['#072F1F', '#B4F105'],
            states: {
                hover: {
                    filter: { type: 'none' },
                },
            },
            plotOptions: {
                bar: {
                    horizontal: false,
                    columnWidth: columnWidth,
                    borderRadius: 0,
                    hideZeroBarsWhenGrouped: true,
                },
            },
            dataLabels: { enabled: false },
            stroke: {
                show: true,
                width: 2,
                colors: ['transparent'],
            },
            legend: { show: false },
            grid: {
                borderColor: '#E9EFEF',
                strokeDashArray: 4,
                yaxis: { lines: { show: true } },
                xaxis: { lines: { show: false } },
                padding: { top: 0, right: 0, bottom: 0, left: 0 },
            },
            xaxis: {
                type: 'category',
                categories: categories,
                tickPlacement: 'between',
                labels: {
                    rotate: 0,
                    trim: false,
                    hideOverlappingLabels: true,
                    style: {
                        colors: '#6C7E75',
                        fontSize: '11px',
                        fontWeight: 500,
                    },
                },
                axisBorder: { show: false },
                axisTicks: { show: false },
            },
            yaxis: {
                min: 0,
                forceNiceScale: true,
                labels: { show: false },
            },
            fill: { opacity: 1 },
            tooltip: {
                y: {
                    formatter: function (val) {
                        return val + ' logged';
                    },
                },
                theme: 'dark',
            },
        };

        activityChart = new ApexCharts(chartEl, options);
        activityChart.render();
    }

    function renderUpcomingItems(items) {
        const listEl = document.querySelector('#dashboard-upcoming-list');
        if (!listEl) return;

        while (listEl.firstChild) {
            listEl.removeChild(listEl.firstChild);
        }

        if (!Array.isArray(items) || items.length === 0) {
            const emptyEl = document.createElement('div');
            emptyEl.className = 'text-muted-green small py-3 text-center';
            emptyEl.textContent = activeRange.isCustom
                ? 'No milestones or check-ins in the selected date range.'
                : 'No upcoming milestones or due check-ins right now.';
            listEl.appendChild(emptyEl);
            return;
        }

        const allowedBadgeClasses = ['text-success', 'text-danger', 'text-warning', 'text-main'];

        items.forEach(function (item) {
            const link = document.createElement('a');
            link.className = 'transaction-item text-decoration-none';

            if (item && typeof item.modal === 'string' && item.modal.indexOf('#') === 0) {
                link.setAttribute('href', '#');
                link.setAttribute('data-open-modal', item.modal);
                link.setAttribute('data-mode', 'create');
                if (item.modal_fields && typeof item.modal_fields === 'object') {
                    link.setAttribute('data-fields', JSON.stringify(item.modal_fields));
                }
            } else {
                const safeHref = safeRelativeUrl(item ? item.url : null) || '/reminders';
                link.setAttribute('href', safeHref);
            }

            const iconWrap = document.createElement('div');
            iconWrap.className = 'transaction-icon bg-forest-light text-lime';
            const icon = document.createElement('i');
            const rawIcon = item && typeof item.icon === 'string' ? item.icon.trim() : '';
            const safeIcon = /^bi-[a-z0-9-]+$/.test(rawIcon) ? rawIcon : 'bi-bell-fill';
            icon.className = 'bi ' + safeIcon;
            iconWrap.appendChild(icon);

            const infoWrap = document.createElement('div');
            infoWrap.className = 'transaction-info';

            const nameDiv = document.createElement('div');
            nameDiv.className = 'transaction-name';
            nameDiv.textContent = (item && item.title) ? String(item.title) : '';

            const subDiv = document.createElement('div');
            subDiv.className = 'transaction-date';
            subDiv.textContent = (item && item.subtitle) ? String(item.subtitle) : '';

            infoWrap.appendChild(nameDiv);
            infoWrap.appendChild(subDiv);

            const badgeDiv = document.createElement('div');
            const rawBadgeClass = item && typeof item.badge_class === 'string' ? item.badge_class.trim() : 'text-main';
            const safeBadgeClass = allowedBadgeClasses.indexOf(rawBadgeClass) !== -1 ? rawBadgeClass : 'text-main';
            badgeDiv.className = 'transaction-amount ' + safeBadgeClass;
            badgeDiv.textContent = (item && item.badge) ? String(item.badge) : '';

            link.appendChild(iconWrap);
            link.appendChild(infoWrap);
            link.appendChild(badgeDiv);
            listEl.appendChild(link);
        });
    }

    function renderCirclesOverview(bars) {
        const containerEl = document.querySelector('#dashboard-circles-list');
        if (!containerEl) return;

        while (containerEl.firstChild) {
            containerEl.removeChild(containerEl.firstChild);
        }

        if (!Array.isArray(bars) || bars.length === 0) {
            const emptyEl = document.createElement('div');
            emptyEl.className = 'text-muted-green small py-3 text-center';
            emptyEl.textContent = 'No circles configured yet.';
            containerEl.appendChild(emptyEl);
            return;
        }

        const allowedBarClasses = ['bg-lime-accent', 'bg-lime-accent opacity-50', 'bg-brand-orange'];

        bars.forEach(function (bar) {
            const wrapper = document.createElement('div');
            wrapper.className = 'progress-container';

            const labelRow = document.createElement('div');
            labelRow.className = 'progress-label-row';

            const labelSpan = document.createElement('span');
            labelSpan.className = 'progress-label';
            labelSpan.textContent = (bar && bar.label) ? String(bar.label) : '';

            const valueSpan = document.createElement('span');
            valueSpan.className = 'progress-value';
            valueSpan.textContent = (bar && bar.value !== undefined && bar.value !== null) ? String(bar.value) : '0';

            labelRow.appendChild(labelSpan);
            labelRow.appendChild(valueSpan);

            const rawPercent = bar && typeof bar.percent === 'number' ? bar.percent : Number(bar ? bar.percent : 0);
            const pct = Number.isFinite(rawPercent) ? Math.max(0, Math.min(100, Math.round(rawPercent))) : 0;

            const progressEl = document.createElement('div');
            progressEl.className = 'progress';
            progressEl.setAttribute('role', 'progressbar');
            progressEl.setAttribute('aria-label', labelSpan.textContent);
            progressEl.setAttribute('aria-valuenow', String(pct));
            progressEl.setAttribute('aria-valuemin', '0');
            progressEl.setAttribute('aria-valuemax', '100');

            const barEl = document.createElement('div');
            const rawBarClass = bar && typeof bar.bar_class === 'string' ? bar.bar_class.trim() : 'bg-lime-accent';
            const safeBarClass = allowedBarClasses.indexOf(rawBarClass) !== -1 ? rawBarClass : 'bg-lime-accent';
            barEl.className = 'progress-bar ' + safeBarClass;
            barEl.style.width = pct + '%';

            progressEl.appendChild(barEl);
            wrapper.appendChild(labelRow);
            wrapper.appendChild(progressEl);
            containerEl.appendChild(wrapper);
        });
    }

    function renderNetworkDonut(donut) {
        if (!donut) return;
        const titleEl = document.querySelector('#dashboard-network-title');
        const legendsEl = document.querySelector('#dashboard-network-legends');
        const chartEl = document.querySelector('#views-chart');

        if (titleEl) titleEl.textContent = donut.title || 'Network Breakdown';

        const labels = Array.isArray(donut.labels) && donut.labels.length
            ? donut.labels
            : ['Professional', 'Family', 'Social'];
        const colors = Array.isArray(donut.colors) && donut.colors.length === labels.length
            ? donut.colors
            : ['#B4F105', '#051C12', '#F97316'];
        const legendClasses = Array.isArray(donut.legend_classes) ? donut.legend_classes : [];
        const allowedLegendClasses = ['bg-lime-accent', 'bg-forest-medium', 'bg-brand-orange'];

        if (legendsEl) {
            while (legendsEl.firstChild) {
                legendsEl.removeChild(legendsEl.firstChild);
            }

            labels.forEach(function (label, idx) {
                const item = document.createElement('div');
                item.className = 'chart-legend-item';

                const dot = document.createElement('span');
                const cls = typeof legendClasses[idx] === 'string' ? legendClasses[idx].trim() : '';
                if (allowedLegendClasses.indexOf(cls) !== -1) {
                    dot.className = 'legend-dot ' + cls;
                } else {
                    dot.className = 'legend-dot';
                    const hex = typeof colors[idx] === 'string' && /^#[0-9A-Fa-f]{6}$/.test(colors[idx])
                        ? colors[idx]
                        : '#6C7E75';
                    dot.style.backgroundColor = hex;
                }

                const text = document.createElement('span');
                text.className = 'text-muted-green';
                text.textContent = String(label);

                item.appendChild(dot);
                item.appendChild(text);
                legendsEl.appendChild(item);
            });
        }

        if (!chartEl || typeof ApexCharts === 'undefined') return;

        const isEmpty = Boolean(donut.is_empty) || Number(donut.total_count || 0) === 0;
        const nextSeries = isEmpty
            ? [1]
            : (Array.isArray(donut.series) ? donut.series.map(function (v) { return Number(v) || 0; }) : []);
        const nextLabels = isEmpty ? ['No links yet'] : labels;
        const nextColors = isEmpty ? ['#E9EFEF'] : colors;
        const nextTotalLabel = donut.total_label || 'Total Links';

        const stateChanged = currentDonutState.isEmpty !== isEmpty
            || currentDonutState.labelCount !== nextLabels.length;

        currentDonutState.counts = isEmpty ? [] : (Array.isArray(donut.counts) ? donut.counts : []);
        currentDonutState.totalValue = String(donut.total_value !== undefined && donut.total_value !== null ? donut.total_value : '0');
        currentDonutState.isEmpty = isEmpty;
        currentDonutState.labelCount = nextLabels.length;

        if (donutChart && stateChanged) {
            donutChart.destroy();
            donutChart = null;
        }

        if (donutChart) {
            donutChart.updateOptions({
                labels: nextLabels,
                colors: nextColors,
                plotOptions: {
                    pie: {
                        donut: {
                            labels: {
                                total: {
                                    label: nextTotalLabel,
                                },
                            },
                        },
                    },
                },
            }, false, true);
            donutChart.updateSeries(nextSeries);
            return;
        }

        const options = {
            series: nextSeries,
            chart: {
                type: 'donut',
                height: 250,
                fontFamily: 'Plus Jakarta Sans, sans-serif',
            },
            labels: nextLabels,
            colors: nextColors,
            states: {
                hover: {
                    filter: { type: 'none' },
                },
                active: {
                    filter: { type: 'none' },
                },
            },
            legend: { show: false },
            dataLabels: { enabled: false },
            plotOptions: {
                pie: {
                    donut: {
                        size: '72%',
                        background: 'transparent',
                        labels: {
                            show: true,
                            name: {
                                show: true,
                                fontSize: '12px',
                                fontWeight: 500,
                                color: '#6C7E75',
                                offsetY: -8,
                            },
                            value: {
                                show: true,
                                fontSize: '26px',
                                fontWeight: 800,
                                color: '#0B130F',
                                offsetY: 8,
                                formatter: function (val) {
                                    return currentDonutState.isEmpty ? '0' : (val + '%');
                                },
                            },
                            total: {
                                show: true,
                                label: nextTotalLabel,
                                fontSize: '11px',
                                fontWeight: 500,
                                color: '#6C7E75',
                                formatter: function () {
                                    return currentDonutState.totalValue;
                                },
                            },
                        },
                    },
                },
            },
            tooltip: {
                enabled: !isEmpty,
                theme: 'dark',
                y: {
                    formatter: function (val, opts) {
                        const idx = opts && typeof opts.seriesIndex === 'number' ? opts.seriesIndex : -1;
                        const count = idx >= 0 && typeof currentDonutState.counts[idx] === 'number'
                            ? currentDonutState.counts[idx]
                            : null;
                        return count !== null ? (val + '% (' + count + ' links)') : (val + '%');
                    },
                },
            },
        };

        donutChart = new ApexCharts(chartEl, options);
        donutChart.render();
    }

    async function loadDashboardStats() {
        const seq = ++requestSeq;
        if (abortController) {
            abortController.abort();
        }
        abortController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        const params = new URLSearchParams();
        if (activeRange.isCustom && activeRange.startDate && activeRange.endDate) {
            params.set('start_date', activeRange.startDate);
            params.set('end_date', activeRange.endDate);
        }

        const queryString = params.toString();
        const url = queryString ? (statsEndpoint + '?' + queryString) : statsEndpoint;

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: abortController ? abortController.signal : undefined,
            });

            if (seq !== requestSeq) return;
            if (handleAuthRedirect(response.status)) return;

            const payload = await response.json().catch(function () { return null; });
            if (seq !== requestSeq) return;

            if (!response.ok || !payload || !payload.data) {
                showDashboardError((payload && payload.message) || 'Failed to load dashboard stats.');
                return;
            }

            hideDashboardError();
            const data = payload.data;

            renderDateRange(data.date_range);
            renderHighlight(data.highlight);
            renderContactsStat(data.contacts_stat);
            renderReconnectStat(data.reconnect_stat);
            renderActivityChart(data.activity_chart);
            renderUpcomingItems(data.upcoming_items);
            renderCirclesOverview(data.circles_overview);
            renderNetworkDonut(data.network_donut);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (seq !== requestSeq) return;
            showDashboardError('Network error while loading dashboard stats.');
        }
    }

    // Initialize Flatpickr date range selector before first API load
    if (datePickerTrigger && selectedRangeText && typeof flatpickr !== 'undefined') {
        datePickerInstance = flatpickr(datePickerTrigger, {
            mode: 'range',
            dateFormat: 'Y-m-d',
            onChange: function (selectedDates, dateStr, instance) {
                if (selectedDates.length === 1) {
                    selectedRangeText.textContent = instance.formatDate(selectedDates[0], 'F j, Y');
                    return;
                }

                if (selectedDates.length === 2) {
                    const start = instance.formatDate(selectedDates[0], 'Y-m-d');
                    const end = instance.formatDate(selectedDates[1], 'Y-m-d');
                    const startStr = instance.formatDate(selectedDates[0], 'F j, Y');
                    const endStr = instance.formatDate(selectedDates[1], 'F j, Y');
                    selectedRangeText.textContent = start === end ? startStr : (startStr + ' - ' + endStr);

                    if (start !== activeRange.startDate || end !== activeRange.endDate || !activeRange.isCustom) {
                        activeRange.startDate = start;
                        activeRange.endDate = end;
                        activeRange.isCustom = true;
                        if (dateRangeResetBtn) dateRangeResetBtn.classList.remove('d-none');
                        loadDashboardStats();
                    }
                }
            },
            onClose: function (selectedDates, dateStr, instance) {
                if (selectedDates.length === 1) {
                    const day = instance.formatDate(selectedDates[0], 'Y-m-d');
                    const dayLabel = instance.formatDate(selectedDates[0], 'F j, Y');
                    selectedRangeText.textContent = dayLabel;

                    if (day !== activeRange.startDate || day !== activeRange.endDate || !activeRange.isCustom) {
                        activeRange.startDate = day;
                        activeRange.endDate = day;
                        activeRange.isCustom = true;
                        if (dateRangeResetBtn) dateRangeResetBtn.classList.remove('d-none');
                        loadDashboardStats();
                    }
                }
            },
        });
    }

    if (dateRangeResetBtn) {
        dateRangeResetBtn.addEventListener('click', function () {
            activeRange.startDate = null;
            activeRange.endDate = null;
            activeRange.isCustom = false;
            dateRangeResetBtn.classList.add('d-none');
            loadDashboardStats();
        });
    }

    // Refresh dashboard stats whenever mutations occur in modals
    [
        'ppn:contacts-updated',
        'ppn:circles-updated',
        'ppn:interactions-updated',
        'ppn:relationships-updated',
        'ppn:relationship-types-updated',
        'ppn:reminders-updated',
        'ppn:reconnect-updated',
    ].forEach(function (evtName) {
        document.addEventListener(evtName, function () {
            scheduleDashboardReload();
        });
    });

    loadDashboardStats();
});

import './bootstrap';
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

const navToggle = document.querySelector('.nav-toggle');
const navLinks = document.querySelector('.nav-links');

if (navToggle && navLinks) {
    navToggle.addEventListener('click', () => {
        const isOpen = navLinks.classList.toggle('open');
        navToggle.setAttribute('aria-expanded', String(isOpen));
    });
}

const chartDataElement = document.getElementById('dashboard-chart-data');

if (chartDataElement) {
    const chartData = JSON.parse(chartDataElement.textContent || '{}');
    const gridColor = '#edf1f6';
    const labelColor = '#7d8ba0';
    const currency = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    });
    const lineOptions = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { intersect: false, mode: 'index' },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#142640',
                padding: 11,
                displayColors: false,
            },
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { color: labelColor, maxRotation: 0, autoSkip: true, font: { size: 9 } },
                border: { display: false },
            },
            y: {
                beginAtZero: true,
                grid: { color: gridColor },
                ticks: { color: labelColor, precision: 0, font: { size: 9 } },
                border: { display: false },
            },
        },
    };

    const reservationsCanvas = document.getElementById('reservations-chart');
    if (reservationsCanvas) {
        new Chart(reservationsCanvas, {
            type: 'line',
            data: {
                labels: chartData.reservations.labels,
                datasets: [{
                    label: 'Reservasi',
                    data: chartData.reservations.values,
                    borderColor: '#4386d5',
                    backgroundColor: 'rgba(67, 134, 213, 0.12)',
                    pointBackgroundColor: '#4386d5',
                    pointRadius: 3,
                    tension: 0.35,
                    fill: true,
                }],
            },
            options: lineOptions,
        });
    }

    const revenueCanvas = document.getElementById('revenue-chart');
    if (revenueCanvas) {
        new Chart(revenueCanvas, {
            type: 'line',
            data: {
                labels: chartData.revenue.labels,
                datasets: [{
                    label: 'Pendapatan',
                    data: chartData.revenue.values,
                    borderColor: '#2c9b79',
                    backgroundColor: 'rgba(44, 155, 121, 0.12)',
                    pointBackgroundColor: '#2c9b79',
                    pointRadius: 3,
                    tension: 0.35,
                    fill: true,
                }],
            },
            options: {
                ...lineOptions,
                scales: {
                    ...lineOptions.scales,
                    y: {
                        ...lineOptions.scales.y,
                        ticks: {
                            ...lineOptions.scales.y.ticks,
                            callback: (value) => currency.format(value),
                        },
                    },
                },
                plugins: {
                    ...lineOptions.plugins,
                    tooltip: {
                        ...lineOptions.plugins.tooltip,
                        callbacks: {
                            label: (context) => currency.format(context.parsed.y),
                        },
                    },
                },
            },
        });
    }

    const statusCanvas = document.getElementById('reservation-status-chart');
    if (statusCanvas) {
        new Chart(statusCanvas, {
            type: 'doughnut',
            data: {
                labels: chartData.reservation_status.labels,
                datasets: [{
                    data: chartData.reservation_status.values,
                    backgroundColor: ['#4386d5', '#e7aa42', '#2c9b79', '#8269c8', '#e26a72', '#47a7b9'],
                    borderWidth: 0,
                    hoverOffset: 5,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '66%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { color: labelColor, usePointStyle: true, pointStyle: 'circle', padding: 16, font: { size: 10 } },
                    },
                    tooltip: { backgroundColor: '#142640', padding: 11 },
                },
            },
        });
    }

    const tenantGrowthCanvas = document.getElementById('tenant-growth-chart');
    if (tenantGrowthCanvas) {
        new Chart(tenantGrowthCanvas, {
            type: 'bar',
            data: {
                labels: chartData.tenant_growth.labels,
                datasets: [{
                    label: 'Tenant baru',
                    data: chartData.tenant_growth.values,
                    backgroundColor: 'rgba(130, 105, 200, 0.78)',
                    borderRadius: 5,
                    maxBarThickness: 30,
                }],
            },
            options: lineOptions,
        });
    }

    const popularFieldsCanvas = document.getElementById('popular-fields-chart');
    if (popularFieldsCanvas) {
        new Chart(popularFieldsCanvas, {
            type: 'bar',
            data: {
                labels: chartData.popular_fields.labels,
                datasets: [{
                    label: 'Jumlah pemesanan',
                    data: chartData.popular_fields.values,
                    backgroundColor: 'rgba(67, 134, 213, 0.78)',
                    borderRadius: 5,
                    maxBarThickness: 30,
                }],
            },
            options: {
                ...lineOptions,
                indexAxis: 'y',
                scales: {
                    x: {
                        ...lineOptions.scales.y,
                        ticks: { ...lineOptions.scales.y.ticks, precision: 0 },
                    },
                    y: {
                        ...lineOptions.scales.x,
                        ticks: { ...lineOptions.scales.x.ticks, autoSkip: false },
                    },
                },
            },
        });
    }
}

const sidebar = document.getElementById('super-admin-sidebar');
const sidebarToggle = document.getElementById('super-admin-toggle');
const backdrop = document.getElementById('super-admin-backdrop');
const loading = document.getElementById('super-admin-loading');

const closeSidebar = () => {
    sidebar?.classList.remove('sidebar-open');
    backdrop?.setAttribute('hidden', '');
    sidebarToggle?.setAttribute('aria-expanded', 'false');
};

sidebarToggle?.addEventListener('click', () => {
    const isOpen = sidebar?.classList.toggle('sidebar-open') ?? false;
    if (isOpen) {
        backdrop?.removeAttribute('hidden');
    } else {
        backdrop?.setAttribute('hidden', '');
    }
    sidebarToggle.setAttribute('aria-expanded', String(isOpen));
});

backdrop?.addEventListener('click', closeSidebar);
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeSidebar();
});

document.querySelectorAll('.super-admin-shell a[href]').forEach((link) => {
    link.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (link.target === '_blank' || link.getAttribute('href')?.startsWith('#')) return;
        if (loading) loading.hidden = false;
        closeSidebar();
    });
});

document.querySelectorAll('.super-admin-shell form').forEach((form) => {
    form.addEventListener('submit', () => {
        if (loading) loading.hidden = false;
    });
});

const priceRuleList = document.getElementById('price-rule-list');
const priceRuleTemplate = document.getElementById('price-rule-template');
const addPriceRuleButton = document.getElementById('add-price-rule');

addPriceRuleButton?.addEventListener('click', () => {
    if (!priceRuleList || !priceRuleTemplate) return;
    const index = Number(priceRuleList.dataset.nextIndex || '0');
    const rule = priceRuleTemplate.content.cloneNode(true);
    rule.querySelectorAll('[name]').forEach((input) => {
        input.name = input.name.replaceAll('__INDEX__', String(index));
    });
    priceRuleList.append(rule);
    priceRuleList.dataset.nextIndex = String(index + 1);
});

priceRuleList?.addEventListener('click', (event) => {
    const button = event.target.closest('.remove-price-rule');
    if (!button) return;
    const rows = priceRuleList.querySelectorAll('.price-rule-row');
    if (rows.length <= 1) {
        rows[0]?.querySelector('[name$="[price]"]')?.focus();
        return;
    }
    button.closest('.price-rule-row')?.remove();
});

const fieldPhotoInput = document.getElementById('field-photo-input');
const fieldPhotoPreview = document.getElementById('field-photo-preview');
const previewObjectUrls = [];

fieldPhotoInput?.addEventListener('change', () => {
    if (!fieldPhotoPreview) return;
    previewObjectUrls.forEach((url) => URL.revokeObjectURL(url));
    previewObjectUrls.length = 0;
    fieldPhotoPreview.replaceChildren();

    Array.from(fieldPhotoInput.files || []).forEach((file) => {
        const url = URL.createObjectURL(file);
        previewObjectUrls.push(url);
        const figure = document.createElement('figure');
        const image = document.createElement('img');
        const caption = document.createElement('figcaption');
        image.src = url;
        image.alt = file.name;
        caption.textContent = file.name;
        figure.append(image, caption);
        fieldPhotoPreview.append(figure);
    });
});

document.querySelectorAll('.operating-day-toggle').forEach((toggle) => {
    const updateDay = () => {
        const intervalSection = toggle.closest('.schedule-day-card')?.querySelector('.operating-hours-intervals');
        if (!intervalSection) return;
        intervalSection.hidden = toggle.checked;
        intervalSection.querySelectorAll('input, button').forEach((control) => {
            control.disabled = toggle.checked;
        });
    };

    toggle.addEventListener('change', updateDay);
    updateDay();
});

document.querySelectorAll('.schedule-week-grid').forEach((week) => {
    week.addEventListener('click', (event) => {
        const addButton = event.target.closest('.add-operating-interval');
        if (addButton) {
            const dayCard = addButton.closest('.schedule-day-card');
            const list = dayCard?.querySelector('.operating-interval-list');
            const template = document.getElementById('operating-interval-template');
            if (!list || !template) return;
            const day = addButton.dataset.day;
            const index = Number(list.dataset.nextIndex || '0');
            const interval = template.content.cloneNode(true);
            interval.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name
                    .replaceAll('__DAY__', day)
                    .replaceAll('__INDEX__', String(index));
            });
            list.append(interval);
            list.dataset.nextIndex = String(index + 1);
            return;
        }

        const removeButton = event.target.closest('.remove-operating-interval');
        if (removeButton) {
            removeButton.closest('.operating-interval-row')?.remove();
        }
    });
});

document.querySelectorAll('.schedule-fields-control').forEach((control) => {
    const toggle = control.querySelector('.schedule-all-fields-toggle');
    const selection = control.querySelector('.schedule-field-selection');
    if (!toggle || !selection) return;

    const form = control.closest('form');
    const typeSelect = form?.querySelector('select[name="type"]');
    const updateSelection = () => {
        const isMaintenance = typeSelect?.value === 'maintenance';
        if (isMaintenance && toggle.checked) toggle.checked = false;
        toggle.disabled = Boolean(isMaintenance);
        selection.hidden = toggle.checked;
        selection.querySelectorAll('input').forEach((input) => {
            input.disabled = toggle.checked;
        });
    };

    toggle.addEventListener('change', updateSelection);
    typeSelect?.addEventListener('change', updateSelection);
    updateSelection();
});

document.querySelectorAll('[data-schedule-availability]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const output = form.querySelector('.schedule-availability-result');
        if (!output) return;
        output.textContent = 'Memeriksa jadwal...';
        output.dataset.state = 'loading';

        try {
            const url = new URL(form.action, window.location.origin);
            new FormData(form).forEach((value, key) => url.searchParams.set(key, String(value)));
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const result = await response.json();
            if (!response.ok) {
                const messages = Object.values(result.errors || {}).flat();
                throw new Error(messages.join(' ') || `Pemeriksaan gagal (HTTP ${response.status}).`);
            }
            output.textContent = result.available
                ? 'Lapangan tersedia pada rentang waktu ini.'
                : 'Lapangan tidak tersedia pada rentang waktu ini.';
            output.dataset.state = result.available ? 'available' : 'unavailable';
        } catch (error) {
            output.textContent = error instanceof Error ? error.message : 'Pemeriksaan ketersediaan gagal.';
            output.dataset.state = 'error';
        }
    });
});

const bookingForm = document.getElementById('customer-booking-form');
if (bookingForm) {
    const dateInput = bookingForm.querySelector('#booking-date');
    const durationInput = bookingForm.querySelector('#booking-duration');
    const startTimeInput = bookingForm.querySelector('#booking-start-time');
    const slotsStatus = bookingForm.querySelector('#booking-slots-status');
    const quotePanel = bookingForm.querySelector('#booking-quote');
    const submitButton = bookingForm.querySelector('#booking-submit');
    let availabilityRequestId = 0;
    let quoteRequestId = 0;
    const currency = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    });

    const resetQuote = (message) => {
        quotePanel.replaceChildren();
        const label = document.createElement('strong');
        label.textContent = message;
        quotePanel.append(label);
        submitButton.disabled = true;
    };

    const requestAvailability = async () => {
        const requestId = ++availabilityRequestId;
        quoteRequestId++;
        startTimeInput.replaceChildren(new Option('Memuat slot...', ''));
        startTimeInput.disabled = true;
        resetQuote('Pilih slot untuk melihat rincian biaya.');
        slotsStatus.textContent = 'Memeriksa ketersediaan...';
        slotsStatus.dataset.state = 'loading';

        try {
            const url = new URL(bookingForm.dataset.availabilityUrl, window.location.origin);
            url.search = new URLSearchParams({
                date: dateInput.value,
                duration_minutes: durationInput.value,
            }).toString();
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const result = await response.json();
            if (requestId !== availabilityRequestId) return;
            if (!response.ok) {
                const messages = Object.values(result.errors || {}).flat();
                throw new Error(messages.join(' ') || `Pemeriksaan gagal (HTTP ${response.status}).`);
            }

            startTimeInput.replaceChildren(new Option('Pilih jam mulai', ''));
            result.times.forEach((time) => startTimeInput.add(new Option(time, time)));
            startTimeInput.disabled = result.times.length === 0;
            slotsStatus.textContent = result.times.length
                ? `${result.times.length} slot tersedia.`
                : 'Tidak ada slot tersedia pada tanggal dan durasi tersebut.';
            slotsStatus.dataset.state = result.times.length ? 'available' : 'unavailable';
        } catch (error) {
            if (requestId !== availabilityRequestId) return;
            startTimeInput.replaceChildren(new Option('Slot tidak dapat dimuat', ''));
            slotsStatus.textContent = error instanceof Error ? error.message : 'Pemeriksaan ketersediaan gagal.';
            slotsStatus.dataset.state = 'error';
        }
    };

    const requestQuote = async () => {
        const requestId = ++quoteRequestId;
        if (!startTimeInput.value) {
            resetQuote('Pilih slot untuk melihat rincian biaya.');
            return;
        }

        resetQuote('Menghitung biaya...');
        try {
            const url = new URL(bookingForm.dataset.quoteUrl, window.location.origin);
            url.search = new URLSearchParams({
                date: dateInput.value,
                start_time: startTimeInput.value,
                duration_minutes: durationInput.value,
            }).toString();
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const result = await response.json();
            if (requestId !== quoteRequestId) return;
            if (!response.ok) {
                const messages = Object.values(result.errors || {}).flat();
                throw new Error(messages.join(' ') || `Perhitungan biaya gagal (HTTP ${response.status}).`);
            }

            quotePanel.replaceChildren();
            const title = document.createElement('strong');
            title.textContent = `Total ${currency.format(Number(result.total))}`;
            quotePanel.append(title);
            const summary = document.createElement('span');
            summary.textContent = `${result.starts_at.slice(11, 16)}–${result.ends_at.slice(11, 16)} · ${result.duration_minutes} menit`;
            quotePanel.append(summary);
            result.lines.forEach((line) => {
                const row = document.createElement('span');
                row.textContent = `${line.starts_at.slice(11, 16)}–${line.ends_at.slice(11, 16)} · ${currency.format(Number(line.unit_price_per_hour))}/jam · subtotal ${currency.format(Number(line.amount))}`;
                quotePanel.append(row);
            });
            submitButton.disabled = false;
        } catch (error) {
            if (requestId !== quoteRequestId) return;
            resetQuote(error instanceof Error ? error.message : 'Perhitungan biaya gagal.');
        }
    };

    dateInput.addEventListener('change', requestAvailability);
    durationInput.addEventListener('change', requestAvailability);
    startTimeInput.addEventListener('change', requestQuote);
    bookingForm.addEventListener('submit', () => {
        submitButton.disabled = true;
        submitButton.textContent = 'Menyimpan reservasi...';
    });

    requestAvailability();
}

window.addEventListener('pageshow', () => {
    previewObjectUrls.forEach((url) => URL.revokeObjectURL(url));
    if (loading) loading.hidden = true;
});

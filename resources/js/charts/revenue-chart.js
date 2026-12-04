import {
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    LinearScale,
    Tooltip,
} from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

const formatRupiah = (value) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);

export function initRevenueChart(canvas) {
    const dataEl = document.getElementById('revenue-chart-data');
    if (!canvas || !dataEl) {
        return null;
    }

    let series = [];
    try {
        series = JSON.parse(dataEl.textContent || '[]');
    } catch {
        return null;
    }

    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels: series.map((item) => item.label),
            datasets: [
                {
                    label: 'Pendapatan',
                    data: series.map((item) => item.revenue),
                    backgroundColor: '#10b981',
                    hoverBackgroundColor: '#059669',
                    borderRadius: 4,
                    maxBarThickness: 24,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => formatRupiah(ctx.parsed.y || 0),
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        maxRotation: 0,
                        autoSkip: true,
                        maxTicksLimit: 10,
                        color: '#64748b',
                        font: { size: 11 },
                    },
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        color: '#64748b',
                        font: { size: 11 },
                        callback: (value) => formatRupiah(Number(value)),
                    },
                    grid: { color: '#e2e8f0' },
                },
            },
        },
    });
}

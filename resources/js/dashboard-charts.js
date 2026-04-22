import Chart from 'chart.js/auto';

let dashboardCharts = [];

const parseValues = (rawValues = '') =>
    rawValues
        .split(',')
        .map((value) => Number(value.trim()))
        .filter((value) => Number.isFinite(value));

const registerChart = (chart) => {
    dashboardCharts.push(chart);
    return chart;
};

const destroyCharts = () => {
    dashboardCharts.forEach((chart) => chart.destroy());
    dashboardCharts = [];
};

const initSparklines = (rootElement) => {
    const sparklineCanvases = rootElement.querySelectorAll('.dashboard-sparkline');

    sparklineCanvases.forEach((canvas) => {
        const values = parseValues(canvas.dataset.sparklineValues);
        if (values.length < 2) {
            return;
        }

        const color = canvas.dataset.sparklineColor || '#10b981';

        registerChart(
            new Chart(canvas, {
                type: 'line',
                data: {
                    labels: values.map((_, index) => `P${index + 1}`),
                    datasets: [
                        {
                            data: values,
                            borderColor: color,
                            borderWidth: 2,
                            fill: false,
                            tension: 0.42,
                            pointRadius: 0,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false,
                        },
                        tooltip: {
                            enabled: false,
                        },
                    },
                    scales: {
                        x: {
                            display: false,
                        },
                        y: {
                            display: false,
                        },
                    },
                    elements: {
                        line: {
                            capBezierPoints: true,
                        },
                    },
                },
            }),
        );
    });
};

const initBrandChart = () => {
    const canvas = document.getElementById('dashboard-brand-chart');
    if (!canvas) {
        return;
    }

    registerChart(
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: ['Acis RC', 'Acis MM', 'Sollux Lab', 'Quattro', 'Giga Axion', 'Oce BR', 'Olu EQ'],
                datasets: [
                    {
                        label: 'Unit Terjual',
                        data: [62, 54, 38, 28, 61, 37, 46],
                        backgroundColor: '#f59e0b',
                        borderRadius: 6,
                        borderSkipped: false,
                        maxBarThickness: 34,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        backgroundColor: '#0f172a',
                    },
                },
                scales: {
                    x: {
                        grid: {
                            display: false,
                        },
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 10,
                        },
                        grid: {
                            color: '#e2e8f0',
                        },
                    },
                },
            },
        }),
    );
};

const initCategoryChart = () => {
    const canvas = document.getElementById('dashboard-category-chart');
    if (!canvas) {
        return;
    }

    registerChart(
        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: ['E-Vapes', 'Adaptor', 'Aki', 'Oil', 'Lainnya'],
                datasets: [
                    {
                        data: [30, 22, 18, 14, 16],
                        backgroundColor: ['#4f8ee9', '#ef4444', '#f59e0b', '#22c55e', '#9333ea'],
                        borderWidth: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8,
                        },
                    },
                },
            },
        }),
    );
};

const initOutgoingChart = () => {
    const canvas = document.getElementById('dashboard-outgoing-chart');
    if (!canvas) {
        return;
    }

    registerChart(
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: [
                    'Adaptor 9V',
                    'Aki 1856 4V',
                    'Neraca 50KG',
                    'Aki Jow 4V',
                    'Aki Cross Fit',
                    'Adaptor 2A',
                    'Aki BC 560',
                    'Aki JM 260',
                ],
                datasets: [
                    {
                        label: 'Persentase Keluar',
                        data: [37, 14, 50, 50, 50, 50, 50, 50],
                        backgroundColor: '#7c3aed',
                        borderRadius: 999,
                        borderSkipped: false,
                        barThickness: 8,
                    },
                ],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        callbacks: {
                            label: (context) => `${context.raw}%`,
                        },
                    },
                },
                scales: {
                    x: {
                        min: 0,
                        max: 60,
                        grid: {
                            color: '#e2e8f0',
                        },
                        ticks: {
                            callback: (value) => `${value}%`,
                        },
                    },
                    y: {
                        grid: {
                            display: false,
                        },
                    },
                },
            },
        }),
    );
};

export const initDashboardCharts = () => {
    const rootElement = document.querySelector('[data-dashboard-root]');
    if (!rootElement) {
        return;
    }

    destroyCharts();

    Chart.defaults.color = '#64748b';
    Chart.defaults.font.family = 'Figtree, ui-sans-serif, system-ui, sans-serif';

    initSparklines(rootElement);
    initBrandChart();
    initCategoryChart();
    initOutgoingChart();
};

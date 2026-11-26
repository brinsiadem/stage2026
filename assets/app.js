import './bootstrap.js';
import './styles/app.css';

const themeStorageKey = 'smartfinance-theme';

const getPreferredTheme = () => {
    try {
        const storedTheme = window.localStorage.getItem(themeStorageKey);

        if (storedTheme) {
            return storedTheme;
        }
    } catch (error) {
        return 'light';
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
};

const updateThemeToggles = (theme) => {
    document.querySelectorAll('[data-theme-toggle]').forEach((toggle) => {
        const isDark = theme === 'dark';
        const icon = toggle.querySelector('i');

        toggle.setAttribute('aria-label', isDark ? 'Activer le mode clair' : 'Activer le mode sombre');
        toggle.setAttribute('title', isDark ? 'Mode clair' : 'Mode sombre');

        if (icon) {
            icon.className = isDark ? 'bi bi-sun' : 'bi bi-moon-stars';
        }
    });
};

const applyTheme = (theme, persist = true) => {
    document.documentElement.dataset.theme = theme;
    document.documentElement.setAttribute('data-bs-theme', theme);
    updateThemeToggles(theme);

    if (!persist) {
        return;
    }

    try {
        window.localStorage.setItem(themeStorageKey, theme);
    } catch (error) {
        // Storage can be disabled by the browser; the visible theme still changes.
    }
};

applyTheme(document.documentElement.dataset.theme || getPreferredTheme(), false);

document.addEventListener('click', (event) => {
    const themeToggle = event.target.closest('[data-theme-toggle]');

    if (themeToggle) {
        const currentTheme = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
        applyTheme(currentTheme === 'dark' ? 'light' : 'dark');
    }

    const toggle = event.target.closest('[data-trend-toggle]');

    document.querySelectorAll('.trend-dropdown.is-open').forEach((dropdown) => {
        if (!toggle || !dropdown.contains(toggle)) {
            dropdown.classList.remove('is-open');
            dropdown.querySelector('.trend-select')?.setAttribute('aria-expanded', 'false');
        }
    });

    if (!toggle) {
        return;
    }

    const dropdown = toggle.closest('.trend-dropdown');

    if (!dropdown) {
        return;
    }

    const isOpen = dropdown.classList.toggle('is-open');
    toggle.setAttribute('aria-expanded', String(isOpen));
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }

    document.querySelectorAll('.trend-dropdown.is-open').forEach((dropdown) => {
        dropdown.classList.remove('is-open');
        dropdown.querySelector('.trend-select')?.setAttribute('aria-expanded', 'false');
    });
});

document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('advancedFinanceChart');

    if (!canvas) {
        return;
    }

    const parse = (value) => {
        try {
            return JSON.parse(value || '[]');
        } catch (error) {
            return [];
        }
    };

    const labels = parse(canvas.dataset.labels);
    const income = parse(canvas.dataset.income);
    const expense = parse(canvas.dataset.expense);
    const balance = parse(canvas.dataset.balance);
    const currency = canvas.dataset.currency || '';
    const metric = canvas.dataset.metric || 'balance';
    const visible = {
        income: metric === 'income' || metric === 'comparison',
        expense: metric === 'expense' || metric === 'comparison',
        balance: metric === 'balance' || metric === 'comparison',
    };

    const drawFallbackChart = () => {
        const max = Math.max(1, ...income, ...expense, ...balance);
        const width = 100;
        const height = 72;
        const bottom = 62;
        const colors = {
            income: '#0f766e',
            expense: '#be123c',
            balance: '#1d4ed8',
        };
        const points = (values) => values.map((value, index) => {
            const x = values.length > 1 ? (index / (values.length - 1)) * width : width / 2;
            const y = bottom - ((Number(value) || 0) / max) * 54;

            return `${x.toFixed(2)},${y.toFixed(2)}`;
        }).join(' ');
        const dots = (values, key) => values.map((value, index) => {
            const x = values.length > 1 ? (index / (values.length - 1)) * width : width / 2;
            const y = bottom - ((Number(value) || 0) / max) * 54;
            const label = labels[index] || '';

            return `<circle class="interactive-chart-dot" cx="${x.toFixed(2)}" cy="${y.toFixed(2)}" r="1.5" fill="${colors[key]}"><title>${label} - ${Number(value || 0).toFixed(2)} ${currency}</title></circle>`;
        }).join('');
        const lines = [
            visible.income ? `<polyline points="${points(income)}" stroke="${colors.income}"></polyline>${dots(income, 'income')}` : '',
            visible.expense ? `<polyline points="${points(expense)}" stroke="${colors.expense}"></polyline>${dots(expense, 'expense')}` : '',
            visible.balance ? `<polyline points="${points(balance)}" stroke="${colors.balance}"></polyline>${dots(balance, 'balance')}` : '',
        ].join('');
        const legend = [
            visible.income ? `<span><i style="background:${colors.income}"></i> Revenus</span>` : '',
            visible.expense ? `<span><i style="background:${colors.expense}"></i> Depenses</span>` : '',
            visible.balance ? `<span><i style="background:${colors.balance}"></i> Solde</span>` : '',
        ].join('');

        const fallback = document.createElement('div');
        fallback.className = 'interactive-chart-fallback';
        fallback.innerHTML = `
            <svg viewBox="0 0 ${width} ${height}" preserveAspectRatio="none" role="img" aria-label="Graphique financier interactif">
                <line x1="0" y1="${bottom}" x2="${width}" y2="${bottom}"></line>
                <line x1="0" y1="44" x2="${width}" y2="44"></line>
                <line x1="0" y1="26" x2="${width}" y2="26"></line>
                ${lines}
            </svg>
            <div class="interactive-chart-legend">
                ${legend}
            </div>
        `;

        canvas.replaceWith(fallback);
    };

    if (!window.Chart) {
        drawFallbackChart();

        return;
    }

    try {
        new window.Chart(canvas, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'Revenus',
                    data: income,
                    borderColor: '#0f766e',
                    backgroundColor: 'rgba(15, 118, 110, 0.12)',
                    tension: 0.35,
                    fill: true,
                    hidden: !visible.income,
                },
                {
                    label: 'Depenses',
                    data: expense,
                    borderColor: '#be123c',
                    backgroundColor: 'rgba(190, 18, 60, 0.1)',
                    tension: 0.35,
                    fill: true,
                    hidden: !visible.expense,
                },
                {
                    label: 'Solde',
                    data: balance,
                    borderColor: '#1d4ed8',
                    backgroundColor: 'rgba(29, 78, 216, 0.08)',
                    tension: 0.35,
                    fill: false,
                    hidden: !visible.balance,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { labels: { boxWidth: 12, usePointStyle: true } },
            },
            scales: {
                y: { beginAtZero: true, grid: { color: 'rgba(148, 163, 184, 0.2)' } },
                x: { grid: { display: false } },
            },
        },
        });
    } catch (error) {
        drawFallbackChart();
    }
});

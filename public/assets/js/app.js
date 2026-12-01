/* Veltron Digital — interface behaviour */
(function () {
  'use strict';

  var Veltron = {};

  /* ------------------------------------------------------------ theme */
  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    document.cookie = 'veltron_theme=' + theme + ';path=/;max-age=31536000;SameSite=Lax';
    try { localStorage.setItem('veltron-theme', theme); } catch (e) { /* ignore */ }
    document.querySelectorAll('[data-theme-icon]').forEach(function (icon) {
      icon.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
    });
    document.querySelectorAll('[data-theme-label]').forEach(function (label) {
      label.textContent = theme === 'dark' ? 'Light mode' : 'Dark mode';
    });
  }

  Veltron.toggleTheme = function () {
    var current = document.documentElement.getAttribute('data-theme') || 'light';
    applyTheme(current === 'dark' ? 'light' : 'dark');
  };

  /* ------------------------------------------------------------ sidebar */
  function closeSidebar() {
    document.querySelectorAll('.sidebar.open, .admin-sidebar.open').forEach(function (el) { el.classList.remove('open'); });
    var backdrop = document.getElementById('sidebarBackdrop');
    if (backdrop) { backdrop.classList.remove('show'); }
  }

  Veltron.toggleSidebar = function () {
    var sidebar = document.querySelector('.sidebar, .admin-sidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar) { return; }
    sidebar.classList.toggle('open');
    if (backdrop) { backdrop.classList.toggle('show', sidebar.classList.contains('open')); }
  };

  /* ------------------------------------------------------------ boot */
  document.addEventListener('DOMContentLoaded', function () {
    var stored = null;
    try { stored = localStorage.getItem('veltron-theme'); } catch (e) { /* ignore */ }
    if (stored) { applyTheme(stored); }

    document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
      button.addEventListener('click', Veltron.toggleTheme);
    });
    document.querySelectorAll('[data-sidebar-toggle]').forEach(function (button) {
      button.addEventListener('click', Veltron.toggleSidebar);
    });
    var backdrop = document.getElementById('sidebarBackdrop');
    if (backdrop) { backdrop.addEventListener('click', closeSidebar); }

    var navToggle = document.querySelector('[data-nav-toggle]');
    if (navToggle) {
      navToggle.addEventListener('click', function () {
        var menu = document.getElementById('mobileMenu');
        if (menu) { menu.classList.toggle('open'); }
      });
    }

    /* password visibility */
    document.querySelectorAll('[data-pw-toggle]').forEach(function (button) {
      button.addEventListener('click', function () {
        var input = document.querySelector(button.getAttribute('data-pw-toggle'));
        if (!input) { return; }
        var isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        button.innerHTML = isPassword ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
      });
    });

    /* confirm dangerous actions */
    document.addEventListener('submit', function (event) {
      var form = event.target;
      if (!(form instanceof HTMLFormElement)) { return; }
      var message = form.getAttribute('data-confirm');
      if (message && !window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
      }
    }, true);

    /* copy buttons */
    document.querySelectorAll('[data-copy]').forEach(function (button) {
      button.addEventListener('click', function () {
        var value = button.getAttribute('data-copy');
        if (!value) { return; }
        navigator.clipboard.writeText(value).then(function () {
          var original = button.innerHTML;
          button.innerHTML = '<i class="bi bi-check2"></i> Copied';
          setTimeout(function () { button.innerHTML = original; }, 1800);
        });
      });
    });

    /* dismissal */
    document.querySelectorAll('[data-dismiss]').forEach(function (button) {
      button.addEventListener('click', function () {
        var target = button.closest('.alert, .toast-card');
        if (target) { target.remove(); }
      });
    });
    document.querySelectorAll('.toast-card').forEach(function (card) {
      setTimeout(function () {
        card.style.transition = 'opacity .4s, transform .4s';
        card.style.opacity = '0';
        card.style.transform = 'translateX(12px)';
        setTimeout(function () { card.remove(); }, 420);
      }, 6500);
    });

    /* auto-submit filters */
    document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
      select.addEventListener('change', function () {
        var form = select.closest('form');
        if (form) { form.submit(); }
      });
    });

    /* amount quick-picks */
    document.querySelectorAll('[data-amount]').forEach(function (button) {
      button.addEventListener('click', function () {
        var target = document.querySelector(button.getAttribute('data-amount-target') || '#amount');
        if (target) {
          target.value = button.getAttribute('data-amount');
          target.focus();
          target.dispatchEvent(new Event('input', { bubbles: true }));
        }
      });
    });

    /* client-side table filter */
    document.querySelectorAll('[data-table-filter]').forEach(function (input) {
      var table = document.querySelector(input.getAttribute('data-table-filter'));
      if (!table) { return; }
      input.addEventListener('input', function () {
        var needle = input.value.toLowerCase();
        table.querySelectorAll('tbody tr').forEach(function (row) {
          row.style.display = row.textContent.toLowerCase().indexOf(needle) === -1 ? 'none' : '';
        });
      });
    });

    /* notification read (progressive enhancement) */
    document.querySelectorAll('[data-mark-read]').forEach(function (button) {
      button.addEventListener('click', function (event) {
        event.preventDefault();
        var url = button.getAttribute('data-mark-read');
        var token = document.querySelector('meta[name="csrf-token"]');
        fetch(url, {
          method: 'POST',
          headers: {
            'X-CSRF-Token': token ? token.getAttribute('content') : '',
            'X-Requested-With': 'XMLHttpRequest'
          },
          credentials: 'same-origin'
        }).then(function () { window.location.href = button.getAttribute('href') || '/notifications'; })
          .catch(function () { window.location.href = button.getAttribute('href') || '/notifications'; });
      });
    });

    initCharts();
    initMarketChart();
  });

  /* ------------------------------------------------------------ charts */
  function brandColors() {
    var dark = document.documentElement.getAttribute('data-theme') === 'dark';
    return {
      text: dark ? '#93A1B8' : '#667085',
      grid: dark ? 'rgba(255,255,255,.07)' : 'rgba(16,27,53,.07)',
      blue: '#246BFD',
      cyan: '#16C7E8',
      green: '#16A36A'
    };
  }

  function initCharts() {
    if (typeof Chart === 'undefined') { return; }
    var colors = brandColors();
    Chart.defaults.font.family = "'Inter', sans-serif";
    Chart.defaults.color = colors.text;

    document.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
      var type = canvas.getAttribute('data-chart') || 'line';
      var labels = [];
      var values = [];
      var values2 = [];
      try {
        labels = JSON.parse(canvas.getAttribute('data-labels') || '[]');
        values = JSON.parse(canvas.getAttribute('data-values') || '[]');
        values2 = JSON.parse(canvas.getAttribute('data-values-2') || '[]');
      } catch (e) { return; }

      var datasets = [{
        label: canvas.getAttribute('data-label') || 'Series',
        data: values,
        borderColor: colors.blue,
        backgroundColor: type === 'bar' ? 'rgba(36,107,253,.85)' : 'rgba(36,107,253,.12)',
        borderWidth: 2.4,
        pointRadius: 0,
        pointHoverRadius: 4,
        tension: .4,
        fill: type === 'line',
        borderRadius: type === 'bar' ? 6 : 0,
        maxBarThickness: 26
      }];

      if (values2.length) {
        datasets.push({
          label: canvas.getAttribute('data-label-2') || 'Series 2',
          data: values2,
          borderColor: colors.cyan,
          backgroundColor: 'rgba(22,199,232,.12)',
          borderWidth: 2.4,
          pointRadius: 0,
          tension: .4,
          fill: false,
          borderDash: [4, 4]
        });
      }

      new Chart(canvas, {
        type: type,
        data: { labels: labels, datasets: datasets },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          plugins: {
            legend: { display: datasets.length > 1, position: 'bottom', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, padding: 18, font: { size: 11 } } },
            tooltip: {
              backgroundColor: '#101B35', padding: 12, cornerRadius: 10, displayColors: false,
              callbacks: {
                label: function (ctx) {
                  var prefix = canvas.getAttribute('data-currency');
                  return (prefix ? prefix + ' ' : '') + Number(ctx.parsed.y).toLocaleString(undefined, { maximumFractionDigits: 2 });
                }
              }
            }
          },
          scales: {
            x: { grid: { display: false }, ticks: { font: { size: 11 }, maxRotation: 0 } },
            y: {
              beginAtZero: true,
              grid: { color: colors.grid, drawBorder: false },
              ticks: { font: { size: 11 }, maxTicksLimit: 5 }
            }
          }
        }
      });
    });

    document.querySelectorAll('canvas[data-spark]').forEach(function (canvas) {
      var values = [];
      try { values = JSON.parse(canvas.getAttribute('data-spark') || '[]'); } catch (e) { return; }
      if (!values.length) { return; }
      var up = values[values.length - 1] >= values[0];
      new Chart(canvas, {
        type: 'line',
        data: { labels: values.map(function (_, i) { return i; }), datasets: [{ data: values, borderColor: up ? '#34D399' : '#FF8A8E', borderWidth: 1.6, pointRadius: 0, tension: .4, fill: false }] },
        options: {
          responsive: true, maintainAspectRatio: false,
          plugins: { legend: { display: false }, tooltip: { enabled: false } },
          scales: { x: { display: false }, y: { display: false } },
          animation: false
        }
      });
    });

    document.querySelectorAll('canvas[data-doughnut]').forEach(function (canvas) {
      var values = [];
      var labels = [];
      try {
        values = JSON.parse(canvas.getAttribute('data-doughnut') || '[]');
        labels = JSON.parse(canvas.getAttribute('data-labels') || '[]');
      } catch (e) { return; }
      new Chart(canvas, {
        type: 'doughnut',
        data: {
          labels: labels,
          datasets: [{
            data: values,
            backgroundColor: ['#246BFD', '#16C7E8', '#16A36A', '#F5A623', '#7C5CFF', '#E5484D'],
            borderWidth: 0,
            hoverOffset: 6
          }]
        },
        options: {
          responsive: true, maintainAspectRatio: false, cutout: '68%',
          plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, padding: 14, font: { size: 11 } } }
          }
        }
      });
    });
  }

  /* ------------------------------------------------------------ market chart */
  function initMarketChart() {
    var canvas = document.querySelector('canvas[data-market-chart]');
    if (!canvas || typeof Chart === 'undefined') { return; }
    var coin = canvas.getAttribute('data-market-chart') || 'bitcoin';
    var select = document.querySelector('[data-market-range]');
    var spinner = document.getElementById('marketChartSpinner');

    function load(days) {
      if (spinner) { spinner.classList.remove('hidden'); }
      fetch('/crypto/chart?coin=' + encodeURIComponent(coin) + '&days=' + days, {
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin'
      }).then(function (response) { return response.json(); })
        .then(function (payload) {
          if (!payload.ok || !payload.prices) { return; }
          var ctx = canvas.getContext('2d');
          var gradient = ctx.createLinearGradient(0, 0, 0, canvas.height || 220);
          gradient.addColorStop(0, 'rgba(36,107,253,.28)');
          gradient.addColorStop(1, 'rgba(36,107,253,0)');
          if (canvas._chart) { canvas._chart.destroy(); }
          canvas._chart = new Chart(canvas, {
            type: 'line',
            data: {
              labels: payload.labels,
              datasets: [{
                label: coin.toUpperCase(),
                data: payload.prices,
                borderColor: '#246BFD',
                backgroundColor: gradient,
                borderWidth: 2.2,
                pointRadius: 0,
                tension: .35,
                fill: true
              }]
            },
            options: {
              responsive: true, maintainAspectRatio: false,
              plugins: { legend: { display: false }, tooltip: { backgroundColor: '#101B35', padding: 10, displayColors: false } },
              scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 6, font: { size: 10 } } },
                y: { grid: { color: 'rgba(16,27,53,.07)' }, ticks: { maxTicksLimit: 5, font: { size: 10 }, callback: function (v) { return '$' + Number(v).toLocaleString(); } } }
              }
            }
          });
        })
        .catch(function () { /* keep the last rendered chart */ })
        .finally(function () { if (spinner) { spinner.classList.add('hidden'); } });
    }

    if (select) { select.addEventListener('change', function () { load(select.value); }); }
    load(select ? select.value : 7);
  }

  window.Veltron = Veltron;
})();

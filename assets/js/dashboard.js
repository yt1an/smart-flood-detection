(function () {
  'use strict';

  function applyBarHeights() {
    var bars = document.querySelectorAll('.chart-bar[data-pct]');
    bars.forEach(function (bar) {
      var pct = parseInt(bar.getAttribute('data-pct') || '0', 10);
      bar.style.height = Math.max(0, Math.min(100, pct)) + '%';
    });

    var tankFill = document.getElementById('water-tank-fill');
    if (tankFill && tankFill.hasAttribute('data-level')) {
      var lvl = parseInt(tankFill.getAttribute('data-level') || '10', 10);
      tankFill.style.height = Math.max(5, Math.min(100, lvl)) + '%';
    }
  }

  function escapeHtml(str) {
    var div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  function updateDashboard(data) {
    if (!data || !data.ok) {
      return;
    }

    var dateEl = document.getElementById('current-date');
    if (dateEl && data.date_label) {
      dateEl.textContent = data.date_label;
    }

    // Card 1: Device connection
    var devCard = document.getElementById('device-status-card');
    var devUpdated = document.getElementById('device-last-updated');
    var devVal = document.getElementById('device-status-value');
    if (devCard && data.device) {
      devCard.classList.remove('status-card--green', 'status-card--red');
      devCard.classList.add(data.device.connected ? 'status-card--green' : 'status-card--red');
      if (devUpdated) devUpdated.textContent = data.device.last_updated_text;
      if (devVal) devVal.textContent = data.device.status_text;
    }

    // Card 2: Water level
    var wlMeta = document.getElementById('water-level-meta');
    var wlVal = document.getElementById('water-level-value');
    if (data.reading) {
      if (wlMeta) wlMeta.textContent = data.reading.recorded_at_label;
      if (wlVal) wlVal.textContent = data.reading.water_level_m + ' m';
    }

    // Card 3: Flood alerts
    var alertCard = document.getElementById('flood-alert-card');
    var alertMeta = document.getElementById('alert-card-meta');
    var alertVal = document.getElementById('alert-card-value');
    if (alertCard && data.alert_summary) {
      alertCard.classList.remove('status-card--green', 'status-card--warning', 'status-card--red');
      if (data.alert_summary.level === 'danger') {
        alertCard.classList.add('status-card--red');
      } else if (data.alert_summary.level === 'warning') {
        alertCard.classList.add('status-card--warning');
      } else {
        alertCard.classList.add('status-card--green');
      }
      if (alertMeta) alertMeta.textContent = data.alert_summary.subtitle;
      if (alertVal) alertVal.textContent = data.alert_summary.title;
    }

    // Panel 1: Visual indicator
    var indStatus = document.getElementById('indicator-status');
    var chartStatus = document.getElementById('chart-status-label');
    var tankDanger = document.getElementById('water-tank-danger');
    var tankFill = document.getElementById('water-tank-fill');
    if (data.reading) {
      if (indStatus) indStatus.textContent = data.reading.status_label;
      if (chartStatus) chartStatus.textContent = data.reading.status_label;
      if (tankDanger) {
        tankDanger.classList.toggle('is-active', data.reading.flood_status === 'danger');
      }
      if (tankFill) {
        var pct = Math.min(100, Math.max(5, Math.round((data.reading.water_level_num / 5.0) * 100)));
        tankFill.setAttribute('data-level', String(pct));
        tankFill.style.height = pct + '%';
      }

      var dots = document.querySelectorAll('#severity-scale .severity-dot');
      if (dots.length === 3) {
        dots[0].classList.toggle('is-current', data.reading.flood_status === 'danger');
        dots[1].classList.toggle('is-current', data.reading.flood_status === 'warning');
        dots[2].classList.toggle('is-current', data.reading.flood_status === 'normal');
      }
    }

    // Panel 2: 12-hour chart bars
    var barsLayer = document.getElementById('chart-bars-layer');
    if (barsLayer && Array.isArray(data.chart_series)) {
      barsLayer.innerHTML = data.chart_series.map(function (b) {
        if (b.level === null) {
          return '<div class="chart-bar-col" title="No reading"></div>';
        }
        var pct = Math.min(100, Math.max(4, Math.round((b.level / 5.0) * 100)));
        var cls = 'chart-bar chart-bar--' + escapeHtml(b.status);
        return '<div class="chart-bar-col" title="' + escapeHtml(Number(b.level).toFixed(2)) + ' m">' +
               '<div class="' + cls + '" data-pct="' + pct + '"></div></div>';
      }).join('');
      applyBarHeights();
    }

    // Panel 3: Alert history
    var alertList = document.getElementById('alert-history-list');
    if (alertList && Array.isArray(data.alerts)) {
      if (data.alerts.length === 0) {
        alertList.innerHTML = '<p class="alert-empty-state">No alerts recorded yet.</p>';
      } else {
        alertList.innerHTML = '<ul class="alert-feed-list">' + data.alerts.map(function (a) {
          var badgeCls = 'status-badge status-badge--' + escapeHtml(a.alert_level);
          return '<li class="alert-feed-item">' +
            '<div class="alert-feed-top">' +
              '<span class="' + badgeCls + '">' + escapeHtml(a.alert_level.toUpperCase()) + '</span>' +
              '<span class="alert-feed-time">' + escapeHtml(a.time_label) + '</span>' +
            '</div>' +
            '<p class="alert-feed-msg">' + escapeHtml(a.message) + '</p>' +
          '</li>';
        }).join('') + '</ul>';
      }
    }
  }

  function poll() {
    fetch('api/dashboard_data.php', { credentials: 'same-origin' })
      .then(function (res) {
        if (res.status === 401) {
          window.location.href = 'login.php';
          return null;
        }
        return res.json();
      })
      .then(function (data) {
        if (data) updateDashboard(data);
      })
      .catch(function () {
        // Ignore transient network errors during polling
      });
  }

  applyBarHeights();
  setInterval(poll, 5000);
})();

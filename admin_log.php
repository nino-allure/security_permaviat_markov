<?php

	require_once __DIR__ . '/settings/connect_datebase.php'; 
	require_once __DIR__ . '/settings/logger.php';    

	function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

	function fetchAll($mysqli, $sql, $types = '', $params = []) {
		$st = $mysqli->prepare($sql);
		if ($types !== '') $st->bind_param($types, ...$params);
		$st->execute();
		$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
		$st->close();
		return $rows;
	}

	function param($key) { return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : ''; }

	$labels = actionLabels();
	$colors = actionColors();

	$f = [
		'date_from' => param('date_from'),
		'date_to'   => param('date_to'),
		'time_from' => param('time_from'),
		'time_to'   => param('time_to'),
		'action'    => param('action'),
		'user'      => param('user'),
		'ip'        => param('ip'),
		'q'         => param('q'),
	];
	if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date_from'])) $f['date_from'] = '';
	if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date_to']))   $f['date_to']   = '';
	if (!preg_match('/^\d{2}:\d{2}$/', $f['time_from'])) $f['time_from'] = '';
	if (!preg_match('/^\d{2}:\d{2}$/', $f['time_to']))   $f['time_to']   = '';
	if (!isset($labels[$f['action']])) $f['action'] = '';

	$where = []; $types = ''; $params = [];

	if ($f['date_from'] !== '') { $where[] = "l.created_at >= ?"; $types .= 's'; $params[] = $f['date_from'] . ' 00:00:00'; }
	if ($f['date_to']   !== '') { $where[] = "l.created_at <= ?"; $types .= 's'; $params[] = $f['date_to'] . ' 23:59:59'; }

	if ($f['time_from'] !== '' && $f['time_to'] !== '') {
		if ($f['time_from'] <= $f['time_to']) {
			$where[] = "TIME(l.created_at) BETWEEN ? AND ?";
		} else {
			$where[] = "(TIME(l.created_at) >= ? OR TIME(l.created_at) <= ?)";
		}
		$types .= 'ss'; $params[] = $f['time_from'] . ':00'; $params[] = $f['time_to'] . ':59';
	} elseif ($f['time_from'] !== '') {
		$where[] = "TIME(l.created_at) >= ?"; $types .= 's'; $params[] = $f['time_from'] . ':00';
	} elseif ($f['time_to'] !== '') {
		$where[] = "TIME(l.created_at) <= ?"; $types .= 's'; $params[] = $f['time_to'] . ':59';
	}

	if ($f['action'] !== '') { $where[] = "l.action = ?"; $types .= 's'; $params[] = $f['action']; }
	if ($f['user']   !== '') { $where[] = "l.login = ?";  $types .= 's'; $params[] = $f['user']; }
	if ($f['ip']     !== '') { $where[] = "l.ip LIKE ?";  $types .= 's'; $params[] = '%' . addcslashes($f['ip'], '%_\\') . '%'; }
	if ($f['q']      !== '') { $where[] = "l.description LIKE ?"; $types .= 's'; $params[] = '%' . addcslashes($f['q'], '%_\\') . '%'; }

	$whereSql   = $where ? 'WHERE ' . implode(' AND ', $where) : '';
	$hasFilters = count($where) > 0;

	$logRows = fetchAll(
		$mysqli,
		"SELECT l.*, u.session_start, u.session_end, u.last_activity
		   FROM `logs` l
		   LEFT JOIN `users` u ON u.id = l.user_id
		   $whereSql
		  ORDER BY l.created_at DESC, l.id DESC",
		$types, $params
	);
	$total = count($logRows);

	$loginList = fetchAll($mysqli, "SELECT DISTINCT `login` FROM `logs` WHERE `login` IS NOT NULL AND `login` <> '' ORDER BY `login`");

	$tlRows = fetchAll($mysqli, "SELECT DATE(l.created_at) AS d, l.action AS a, COUNT(*) AS c FROM `logs` l $whereSql GROUP BY d, a ORDER BY d", $types, $params);
	$days = array_values(array_unique(array_column($tlRows, 'd')));

	$tlLabels = []; $tlIndex = []; $tlTitle = 'Активность по дням';
	if (count($days) === 1) {

		$tlTitle = 'Активность по часам за ' . date('d.m.Y', strtotime($days[0]));
		$tlRows = fetchAll($mysqli, "SELECT HOUR(l.created_at) AS d, l.action AS a, COUNT(*) AS c FROM `logs` l $whereSql GROUP BY d, a ORDER BY d", $types, $params);
		for ($i = 0; $i < 24; $i++) { $tlLabels[] = sprintf('%02d:00', $i); $tlIndex[$i] = $i; }
	} elseif (count($days) > 1) {
		$first = new DateTime($days[0]);
		$last  = new DateTime($days[count($days) - 1]);
		if ($first->diff($last)->days <= 120) {
			for ($dt = clone $first; $dt <= $last; $dt->modify('+1 day')) {
				$tlIndex[$dt->format('Y-m-d')] = count($tlLabels);
				$tlLabels[] = $dt->format('d.m');
			}
		} else {
			foreach ($days as $d) { $tlIndex[$d] = count($tlLabels); $tlLabels[] = date('d.m', strtotime($d)); }
		}
	}
	$tlSeries = [];
	foreach ($labels as $key => $name) {
		$data = array_fill(0, count($tlLabels), 0);
		foreach ($tlRows as $r) {
			if ($r['a'] === $key && isset($tlIndex[$r['d']])) $data[$tlIndex[$r['d']]] += (int)$r['c'];
		}
		if (array_sum($data) > 0) $tlSeries[] = ['key' => $key, 'name' => $name, 'color' => $colors[$key], 'data' => $data];
	}

	$byAction = [];
	foreach (fetchAll($mysqli, "SELECT l.action AS a, COUNT(*) AS c FROM `logs` l $whereSql GROUP BY a ORDER BY c DESC", $types, $params) as $r) {
		if (isset($labels[$r['a']])) $byAction[] = ['name' => $labels[$r['a']], 'color' => $colors[$r['a']], 'value' => (int)$r['c']];
	}

	$byHour = array_fill(0, 24, 0);
	foreach (fetchAll($mysqli, "SELECT HOUR(l.created_at) AS h, COUNT(*) AS c FROM `logs` l $whereSql GROUP BY h", $types, $params) as $r) {
		$byHour[(int)$r['h']] = (int)$r['c'];
	}

	$topUsers = [];
	foreach (fetchAll($mysqli, "SELECT COALESCE(l.login, '(гость)') AS u, COUNT(*) AS c FROM `logs` l $whereSql GROUP BY u ORDER BY c DESC LIMIT 10", $types, $params) as $r) {
		$topUsers[] = ['name' => $r['u'], 'value' => (int)$r['c']];
	}

	$chart = [
		'timeline' => ['title' => $tlTitle, 'labels' => $tlLabels, 'series' => $tlSeries],
		'byAction' => $byAction,
		'byHour'   => $byHour,
		'topUsers' => $topUsers,
	];
	$chartJson = json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

	$singleUser = ($f['user'] !== '');
?>
<style>

.al-card {
	background: #FFFFFF;
	box-shadow: 0 2px 2px 0 rgba(0,0,0,.14), 0 3px 1px -2px rgba(0,0,0,.12), 0 1px 5px 0 rgba(0,0,0,.2);
	padding: 24px;
	margin-bottom: 24px;
	font-size: 14px;
	scroll-margin-top: 120px;
}
.al-title { font-size: 20px; font-weight: bold; margin-bottom: 16px; }
.al-sub { font-size: 13px; font-weight: normal; color: #5F6368; margin-left: 10px; }

.al-scroll { overflow-x: auto; }
.al-table { width: 100%; border-collapse: collapse; }
.al-table th, .al-table td { padding: 10px 12px; text-align: left; border-bottom: 1px solid #E0E3E7; vertical-align: top; }
.al-table th { background: #F1F3F4; font-weight: normal; color: #5F6368; white-space: nowrap; }
.al-table tr:hover td { background: #F8F9FA; }
.al-nowrap { white-space: nowrap; }
.al-online { color: #188038; font-weight: bold; }
.al-offline { color: #5F6368; }
.al-empty { text-align: center; color: #5F6368; padding: 30px 0; }
.al-badge { display: inline-block; color: #FFFFFF; padding: 3px 10px; border-radius: 12px; font-size: 12px; }

.al-filters { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-end; }
.al-filters label { display: flex; flex-direction: column; font-size: 13px; color: #5F6368; min-width: 150px; }
.al-filters input, .al-filters select {
	margin-top: 6px; padding: 9px 10px; font-size: 14px; font-family: inherit;
	border: 1px solid #DADCE0; border-radius: 4px; background: #FFFFFF; color: #202124;
}
.al-actions { display: flex; gap: 10px; }
.al-btn {
	display: inline-block; border: none; cursor: pointer; text-decoration: none; font-family: inherit;
	background: #1A73E8; color: #FFFFFF; padding: 10px 20px; border-radius: 4px; font-size: 14px;
}
.al-btn:hover { background: #1A60E8; }
.al-btn-light { background: #F1F3F4; color: #202124; }
.al-btn-light:hover { background: #E0E3E7; }

.al-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
.al-chart { border: 1px solid #E0E3E7; padding: 16px; min-width: 0; }
.al-wide { grid-column: 1 / -1; }
.al-chart-title { font-size: 15px; margin-bottom: 8px; }
.al-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: 13px; margin-top: 8px; color: #202124; }
.al-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 6px; }
#chartActions { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 10px; }
#chartActions svg { max-width: 300px; }
#chartActions .al-legend { flex-direction: column; }
@media (max-width: 900px) { .al-grid { grid-template-columns: 1fr; } }
</style>
				<div class="al-card" id="filters">
					<div class="al-title">Фильтры событий</div>
					<form method="get" action="admin.php#log" class="al-filters">
						<label>Дата с
							<input type="date" name="date_from" value="<?= h($f['date_from']) ?>">
						</label>
						<label>Дата по
							<input type="date" name="date_to" value="<?= h($f['date_to']) ?>">
						</label>
						<label>Время с
							<input type="time" name="time_from" value="<?= h($f['time_from']) ?>">
						</label>
						<label>Время по
							<input type="time" name="time_to" value="<?= h($f['time_to']) ?>">
						</label>
						<label>Тип события
							<select name="action">
								<option value="">Все</option>
								<?php foreach ($labels as $key => $name) { ?>
								<option value="<?= h($key) ?>" <?= $f['action'] === $key ? 'selected' : '' ?>><?= h($name) ?></option>
								<?php } ?>
							</select>
						</label>
						<label>Пользователь
							<select name="user">
								<option value="">Все</option>
								<?php foreach ($loginList as $l) { ?>
								<option value="<?= h($l['login']) ?>" <?= $f['user'] === $l['login'] ? 'selected' : '' ?>><?= h($l['login']) ?></option>
								<?php } ?>
							</select>
						</label>
						<label>IP-адрес
							<input type="text" name="ip" placeholder="192.168." value="<?= h($f['ip']) ?>">
						</label>
						<label>Текст события
							<input type="text" name="q" placeholder="поиск по описанию" value="<?= h($f['q']) ?>">
						</label>
						<div class="al-actions">
							<button type="submit" class="al-btn">Применить</button>
							<a href="admin.php#log" class="al-btn al-btn-light">Сбросить</a>
						</div>
					</form>
				</div>

				<div class="al-card" id="log">
					<div class="al-title">
						Журнал событий
						<span class="al-sub">
							всего: <?= $total ?>
							<?= $hasFilters ? '(фильтры применены)' : '' ?>
						</span>
					</div>
					<div class="al-scroll">
						<table class="al-table">
							<tr>
								<th>№</th>
								<th>Дата и время</th>
								<th>IP пользователя</th>
								<th>Пользователь</th>
								<th>Действие</th>
								<th>Событие</th>
								<th>Последняя сессия</th>
								<th>Статус</th>
							</tr>
							<?php foreach ($logRows as $r) {
								$hasUser = $r['user_id'] !== null && $r['last_activity'] !== null;
								$online  = $hasUser && isOnline($r['last_activity'], $r['session_end']);
								$a = isset($labels[$r['action']]) ? $r['action'] : '';
							?>
							<tr>
								<td><?= (int)$r['id'] ?></td>
								<td class="al-nowrap"><?= h(date('d.m.Y H:i:s', strtotime($r['created_at']))) ?></td>
								<td><?= h($r['ip']) ?></td>
								<td><?= $r['login'] !== null && $r['login'] !== '' ? h($r['login']) : '<span class="al-offline">гость</span>' ?></td>
								<td class="al-nowrap"><span class="al-badge" style="background: <?= $a ? h($colors[$a]) : '#5F6368' ?>"><?= h($a ? $labels[$a] : $r['action']) ?></span></td>
								<td><?= h($r['description']) ?></td>
								<td class="al-nowrap"><?= $hasUser ? h(formatDuration(sessionSeconds($r['session_start'], $r['session_end'], $r['last_activity']))) : '—' ?></td>
								<td class="al-nowrap <?= $online ? 'al-online' : 'al-offline' ?>"><?= $hasUser ? h(lastSeenText($r['last_activity'], $r['session_end'])) : '—' ?></td>
							</tr>
							<?php } ?>
							<?php if (!$logRows) { ?>
							<tr><td colspan="8" class="al-empty">Событий по выбранным фильтрам нет</td></tr>
							<?php } ?>
						</table>
					</div>

				</div>

				<div class="al-card" id="charts">
					<div class="al-title">
						Визуализация данных журнала
						<span class="al-sub">
							<?= $singleUser ? 'пользователь: ' . h($f['user']) . ' · ' : '' ?>графики строятся по тем же фильтрам, что и таблица (<?= $total ?> событий)
						</span>
					</div>

					<div class="al-grid">
						<div class="al-chart al-wide">
							<div class="al-chart-title" id="timelineTitle"></div>
							<div id="chartTimeline"></div>
							<div class="al-legend" id="legendTimeline"></div>
						</div>
						<div class="al-chart">
							<div class="al-chart-title">Доли типов событий</div>
							<div id="chartActions"></div>
						</div>
						<div class="al-chart">
							<div class="al-chart-title">Активность по часам суток</div>
							<div id="chartHours"></div>
						</div>
						<div class="al-chart al-wide">
							<div class="al-chart-title">Самые активные пользователи (число событий)</div>
							<div id="chartUsers"></div>
						</div>
					</div>
				</div>

<script>
			var CHART = <?= $chartJson ?>;

			var NS = 'http://www.w3.org/2000/svg';

			function el(tag, attrs, parent, text) {
				var e = document.createElementNS(NS, tag);
				for (var k in attrs) e.setAttribute(k, attrs[k]);
				if (text !== undefined) e.textContent = text;
				if (parent) parent.appendChild(e);
				return e;
			}

			function mkSvg(box, w, h) {
				box.innerHTML = '';
				var svg = el('svg', { viewBox: '0 0 ' + w + ' ' + h, width: '100%', 'font-family': 'pat_fonts, Arial, sans-serif' });
				box.appendChild(svg);
				return svg;
			}

			function showEmpty(box) {
				box.innerHTML = '<div class="al-empty">Нет данных для выбранных фильтров</div>';
			}

			function niceStep(raw) {
				if (raw <= 1) return 1;
				var p = Math.pow(10, Math.floor(Math.log(raw) / Math.LN10));
				var f = raw / p;
				return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * p;
			}

			function escapeHtml(s) {
				return String(s).replace(/[&<>"']/g, function (c) {
					return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
				});
			}

			function drawBars(box, labels, series) {
				var n = labels.length, totals = [], i, j;
				for (i = 0; i < n; i++) {
					totals[i] = 0;
					for (j = 0; j < series.length; j++) totals[i] += series[j].data[i];
				}
				if (!n || Math.max.apply(null, totals) === 0) { showEmpty(box); return; }

				var W = 640, H = 280, m = { l: 42, r: 10, t: 12, b: 34 };
				var iw = W - m.l - m.r, ih = H - m.t - m.b;
				var svg = mkSvg(box, W, H);
				var step = niceStep(Math.max.apply(null, totals) / 4), top = step * 4;

				for (i = 0; i <= 4; i++) {
					var y = m.t + ih - ih * i / 4;
					el('line', { x1: m.l, x2: W - m.r, y1: y, y2: y, stroke: '#E0E3E7' }, svg);
					el('text', { x: m.l - 6, y: y + 4, 'text-anchor': 'end', 'font-size': 11, fill: '#5F6368' }, svg, String(i * step));
				}

				var bw = iw / n, bar = Math.min(bw * 0.72, 38), every = Math.ceil(n / 12);
				for (i = 0; i < n; i++) {
					var x = m.l + bw * i + (bw - bar) / 2, y0 = m.t + ih;
					for (j = 0; j < series.length; j++) {
						var v = series[j].data[i];
						if (!v) continue;
						var hh = ih * v / top;
						var rect = el('rect', { x: x, y: y0 - hh, width: bar, height: hh, fill: series[j].color }, svg);
						el('title', {}, rect, labels[i] + ' — ' + series[j].name + ': ' + v);
						y0 -= hh;
					}
					if (i % every === 0) {
						el('text', { x: x + bar / 2, y: H - 12, 'text-anchor': 'middle', 'font-size': 11, fill: '#5F6368' }, svg, labels[i]);
					}
				}
				el('line', { x1: m.l, x2: W - m.r, y1: m.t + ih, y2: m.t + ih, stroke: '#9AA0A6' }, svg);
			}

			function drawDonut(box, items) {
				var total = 0, i;
				for (i = 0; i < items.length; i++) total += items[i].value;
				if (!total) { showEmpty(box); return; }

				var W = 300, H = 260, cx = 150, cy = 130, R = 100, r = 62;
				var svg = mkSvg(box, W, H);
				var angle = -Math.PI / 2;

				function pt(rad, a) { return (cx + rad * Math.cos(a)).toFixed(2) + ' ' + (cy + rad * Math.sin(a)).toFixed(2); }

				for (i = 0; i < items.length; i++) {
					var frac = items[i].value / total, a2 = angle + frac * 2 * Math.PI, node;
					if (frac > 0.9999) {
						node = el('circle', { cx: cx, cy: cy, r: (R + r) / 2, fill: 'none', stroke: items[i].color, 'stroke-width': R - r }, svg);
					} else {
						var large = frac > 0.5 ? 1 : 0;
						var d = 'M ' + pt(R, angle) + ' A ' + R + ' ' + R + ' 0 ' + large + ' 1 ' + pt(R, a2) +
								' L ' + pt(r, a2) + ' A ' + r + ' ' + r + ' 0 ' + large + ' 0 ' + pt(r, angle) + ' Z';
						node = el('path', { d: d, fill: items[i].color, stroke: '#fff', 'stroke-width': 2 }, svg);
					}
					el('title', {}, node, items[i].name + ': ' + items[i].value + ' (' + Math.round(frac * 100) + '%)');
					angle = a2;
				}
				el('text', { x: cx, y: cy + 4, 'text-anchor': 'middle', 'font-size': 26, fill: '#202124' }, svg, String(total));
				el('text', { x: cx, y: cy + 24, 'text-anchor': 'middle', 'font-size': 12, fill: '#5F6368' }, svg, 'событий');

				var lg = document.createElement('div');
				lg.className = 'al-legend';
				for (i = 0; i < items.length; i++) {
					lg.innerHTML += '<span><i style="background:' + items[i].color + '"></i>' + escapeHtml(items[i].name) + ' — ' + items[i].value + '</span>';
				}
				box.appendChild(lg);
			}

			function drawHBars(box, items, color) {
				if (!items.length) { showEmpty(box); return; }
				var W = 640, rowH = 30, H = items.length * rowH + 14, lw = 130, i;
				var svg = mkSvg(box, W, H);
				var max = 1;
				for (i = 0; i < items.length; i++) max = Math.max(max, items[i].value);
				for (i = 0; i < items.length; i++) {
					var y = 8 + i * rowH, name = items[i].name;
					var w = (W - lw - 50) * items[i].value / max;
					el('text', { x: lw - 8, y: y + 17, 'text-anchor': 'end', 'font-size': 12, fill: '#202124' }, svg, name.length > 16 ? name.slice(0, 15) + '…' : name);
					var rect = el('rect', { x: lw, y: y + 3, width: Math.max(w, 2), height: 18, rx: 3, fill: color }, svg);
					el('title', {}, rect, name + ': ' + items[i].value);
					el('text', { x: lw + w + 6, y: y + 17, 'font-size': 12, fill: '#5F6368' }, svg, String(items[i].value));
				}
			}

			(function () {

				document.getElementById('timelineTitle').textContent = CHART.timeline.title;
				drawBars(document.getElementById('chartTimeline'), CHART.timeline.labels, CHART.timeline.series);
				var lg = '';
				CHART.timeline.series.forEach(function (s) {
					lg += '<span><i style="background:' + s.color + '"></i>' + escapeHtml(s.name) + '</span>';
				});
				document.getElementById('legendTimeline').innerHTML = lg;

				drawDonut(document.getElementById('chartActions'), CHART.byAction);

				var hl = [];
				for (var h = 0; h < 24; h++) hl.push(('0' + h).slice(-2));
				drawBars(document.getElementById('chartHours'), hl, [{ name: 'Событий', color: '#1A73E8', data: CHART.byHour }]);

				drawHBars(document.getElementById('chartUsers'), CHART.topUsers, '#1A73E8');
			})();
</script>

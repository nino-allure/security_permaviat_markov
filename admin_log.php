<?php

require_once __DIR__ . '/settings/connect_datebase.php';
require_once __DIR__ . '/settings/logger.php';

function h($value)
{
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function fetchAll($mysqli, $sql, $types = '', $params = [])
{
	$stmt = $mysqli->prepare($sql);

	if ($types !== '') {
		$stmt->bind_param($types, ...$params);
	}

	$stmt->execute();
	$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
	$stmt->close();

	return $rows;
}

function param($key)
{
	if (!isset($_GET[$key]) || !is_string($_GET[$key])) {
		return '';
	}

	return trim($_GET[$key]);
}

$labels = actionLabels();
$colors = actionColors();

$filters = [
	'date_from' => param('date_from'),
	'date_to' => param('date_to'),
	'time_from' => param('time_from'),
	'time_to' => param('time_to'),
	'action' => param('action'),
	'user' => param('user'),
	'ip' => param('ip'),
	'q' => param('q'),
];

// Проверяем даты и время, чтобы в запрос не попали случайные значения.
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_from'])) {
	$filters['date_from'] = '';
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_to'])) {
	$filters['date_to'] = '';
}

if (!preg_match('/^\d{2}:\d{2}$/', $filters['time_from'])) {
	$filters['time_from'] = '';
}

if (!preg_match('/^\d{2}:\d{2}$/', $filters['time_to'])) {
	$filters['time_to'] = '';
}

if (!isset($labels[$filters['action']])) {
	$filters['action'] = '';
}

$where = [];
$types = '';
$params = [];

if ($filters['date_from'] !== '') {
	$where[] = 'l.created_at >= ?';
	$types .= 's';
	$params[] = $filters['date_from'] . ' 00:00:00';
}

if ($filters['date_to'] !== '') {
	$where[] = 'l.created_at <= ?';
	$types .= 's';
	$params[] = $filters['date_to'] . ' 23:59:59';
}

if ($filters['time_from'] !== '' && $filters['time_to'] !== '') {
	if ($filters['time_from'] <= $filters['time_to']) {
		$where[] = 'TIME(l.created_at) BETWEEN ? AND ?';
	} else {
		// Если начало позже окончания, значит выбран промежуток через полночь.
		$where[] = '(TIME(l.created_at) >= ? OR TIME(l.created_at) <= ?)';
	}

	$types .= 'ss';
	$params[] = $filters['time_from'] . ':00';
	$params[] = $filters['time_to'] . ':59';
} elseif ($filters['time_from'] !== '') {
	$where[] = 'TIME(l.created_at) >= ?';
	$types .= 's';
	$params[] = $filters['time_from'] . ':00';
} elseif ($filters['time_to'] !== '') {
	$where[] = 'TIME(l.created_at) <= ?';
	$types .= 's';
	$params[] = $filters['time_to'] . ':59';
}

if ($filters['action'] !== '') {
	$where[] = 'l.action = ?';
	$types .= 's';
	$params[] = $filters['action'];
}

if ($filters['user'] !== '') {
	$where[] = 'l.login = ?';
	$types .= 's';
	$params[] = $filters['user'];
}

if ($filters['ip'] !== '') {
	$where[] = 'l.ip LIKE ?';
	$types .= 's';
	$params[] = '%' . addcslashes($filters['ip'], '%\\_\\\\') . '%';
}

if ($filters['q'] !== '') {
	$where[] = 'l.description LIKE ?';
	$types .= 's';
	$params[] = '%' . addcslashes($filters['q'], '%\\_\\\\') . '%';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$hasFilters = !empty($where);

$logRows = fetchAll(
	$mysqli,
	"SELECT l.*, u.session_start, u.session_end, u.last_activity
     FROM `logs` l
     LEFT JOIN `users` u ON u.id = l.user_id
     $whereSql
     ORDER BY l.created_at DESC, l.id DESC",
	$types,
	$params
);

$total = count($logRows);

$loginList = fetchAll(
	$mysqli,
	"SELECT DISTINCT `login`
     FROM `logs`
     WHERE `login` IS NOT NULL AND `login` <> ''
     ORDER BY `login`"
);



?>

<link rel="stylesheet" href="style.css">

<div class="al-card" id="filters">

	<div class="al-title">Фильтры событий</div>

	<form method="get" action="admin_log.php#log" class="al-filters">

		<label>Дата с

			<input type="date" name="date_from" value="<?= h($filters['date_from']) ?>">

		</label>

		<label>Дата по

			<input type="date" name="date_to" value="<?= h($filters['date_to']) ?>">

		</label>

		<label>Время с

			<input type="time" name="time_from" value="<?= h($filters['time_from']) ?>">

		</label>

		<label>Время по

			<input type="time" name="time_to" value="<?= h($filters['time_to']) ?>">

		</label>

		<label>Тип события

			<select name="action">

				<option value="">Все</option>

				<?php foreach ($labels as $key => $name) { ?>

					<option value="<?= h($key) ?>" <?= $filters['action'] === $key ? 'selected' : '' ?>><?= h($name) ?>
					</option>

				<?php } ?>

			</select>

		</label>

		<label>Пользователь

			<select name="user">

				<option value="">Все</option>

				<?php foreach ($loginList as $l) { ?>

					<option value="<?= h($l['login']) ?>" <?= $filters['user'] === $l['login'] ? 'selected' : '' ?>>
						<?= h($l['login']) ?></option>

				<?php } ?>

			</select>

		</label>

		<label>IP-адрес

			<input type="text" name="ip" placeholder="192.168." value="<?= h($filters['ip']) ?>">

		</label>

		<label>Текст события

			<input type="text" name="q" placeholder="поиск по описанию" value="<?= h($filters['q']) ?>">

		</label>

		<div class="al-actions">

			<button type="submit" class="al-btn">Применить</button>

			<a href="admin_log.php#log" class="al-btn al-btn-light">Сбросить</a>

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

				$online = $hasUser && isOnline($r['last_activity'], $r['session_end']);

				$a = isset($labels[$r['action']]) ? $r['action'] : '';

				?>

				<tr>

					<td><?= (int) $r['id'] ?></td>

					<td class="al-nowrap"><?= h(date('d.m.Y H:i:s', strtotime($r['created_at']))) ?></td>

					<td><?= h($r['ip']) ?></td>

					<td><?= $r['login'] !== null && $r['login'] !== '' ? h($r['login']) : '<span class="al-offline">гость</span>' ?>
					</td>

					<td class="al-nowrap"><span class="al-badge"
							style="background: <?= $a ? h($colors[$a]) : '#5F6368' ?>"><?= h($a ? $labels[$a] : $r['action']) ?></span>
					</td>

					<td><?= h($r['description']) ?></td>

					<td class="al-nowrap">
						<?= $hasUser ? h(formatDuration(sessionSeconds($r['session_start'], $r['session_end'], $r['last_activity']))) : '—' ?>
					</td>

					<td class="al-nowrap <?= $online ? 'al-online' : 'al-offline' ?>">
						<?= $hasUser ? h(lastSeenText($r['last_activity'], $r['session_end'])) : '—' ?></td>

				</tr>

			<?php } ?>

			<?php if (!$logRows) { ?>

				<tr>
					<td colspan="8" class="al-empty">Событий по выбранным фильтрам нет</td>
				</tr>

			<?php } ?>

		</table>

	</div>

</div>
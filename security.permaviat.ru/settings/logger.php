<?php
	date_default_timezone_set('Asia/Yekaterinburg');

	define('LOG_FILE', __DIR__ . '/../log.txt');
	define('ONLINE_TIMEOUT', 300);

	function getIp() {
		$keys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
		foreach ($keys as $key) {
			if (!empty($_SERVER[$key])) {
				$parts = explode(',', $_SERVER[$key]);
				$ip = trim($parts[0]);
				if (filter_var($ip, FILTER_VALIDATE_IP)) {
					return $ip;
				}
			}
		}
		return '0.0.0.0';
	}

	function actionLabels() {
		return [
			'register'   => 'Регистрация',
			'login'      => 'Авторизация',
			'logout'     => 'Выход',
			'recovery'   => 'Восстановление пароля',
			'comment'    => 'Комментарий'
		];
	}

	function actionColors() {
		return [
			'register'   => '#188038',
			'login'      => '#1A73E8',
			'logout'     => '#5F6368',
			'recovery'   => '#E37400',
			'comment'    => '#9334E6'
		];
	}

	function logEvent($mysqli, $action, $description, $userId = null, $login = null) {
		$ip   = getIp();
		$now  = date('Y-m-d H:i:s');
		$description = mb_substr($description, 0, 1000);
		if ($login !== null) $login = mb_substr($login, 0, 255);

		// 1) таблица logs
		try {
			$stmt = $mysqli->prepare("INSERT INTO `logs` (`created_at`, `ip`, `user_id`, `login`, `action`, `description`) VALUES (?, ?, ?, ?, ?, ?)");
			$stmt->bind_param('ssisss', $now, $ip, $userId, $login, $action, $description);
			$stmt->execute();
			$stmt->close();
		} catch (Throwable $e) {
		}

		$clean = preg_replace('/[\r\n]+/', ' ', $description);
		$line  = '[' . $now . '] [' . $action . '] IP: ' . $ip . ' | ' . $clean . PHP_EOL;
		@file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
	}

	function plural($n, $one, $few, $many) {
		$n = abs($n) % 100;
		$n1 = $n % 10;
		if ($n > 10 && $n < 20) return $many;
		if ($n1 > 1 && $n1 < 5) return $few;
		if ($n1 == 1) return $one;
		return $many;
	}

	function formatDuration($sec) {
		if ($sec === null || $sec === '') return '—';
		$sec = max(0, (int)$sec);
		if ($sec < 60) return $sec . ' сек';
		$h = intdiv($sec, 3600);
		$m = intdiv($sec % 3600, 60);
		$parts = [];
		if ($h) $parts[] = $h . ' ч';
		if ($m) $parts[] = $m . ' мин';
		return implode(' ', $parts);
	}

	function sessionSeconds($start, $end, $lastActivity) {
		if (!$start) return null;
		$to = $end ? $end : $lastActivity;
		if (!$to) return null;
		return max(0, strtotime($to) - strtotime($start));
	}

	function isOnline($lastActivity, $sessionEnd) {
		if (!$lastActivity || $sessionEnd) return false;
		return (time() - strtotime($lastActivity)) <= ONLINE_TIMEOUT;
	}

	function lastSeenText($lastActivity, $sessionEnd) {
		if (!$lastActivity) return 'ещё не входил';
		if (isOnline($lastActivity, $sessionEnd)) return 'онлайн';
		$diff = max(0, time() - strtotime($lastActivity));
		if ($diff < 60) return 'был в сети только что';
		$min = intdiv($diff, 60);
		if ($min < 60) return 'был в сети ' . $min . ' ' . plural($min, 'минуту', 'минуты', 'минут') . ' назад';
		$h = intdiv($min, 60);
		if ($h < 24) return 'был в сети ' . $h . ' ' . plural($h, 'час', 'часа', 'часов') . ' назад';
		$d = intdiv($h, 24);
		return 'был в сети ' . $d . ' ' . plural($d, 'день', 'дня', 'дней') . ' назад';
	}

	function beginUserSession($mysqli, $userId) {
		$prev = null;
		$stmt = $mysqli->prepare("SELECT `session_start`, `session_end`, `last_activity` FROM `users` WHERE `id` = ?");
		$stmt->bind_param('i', $userId);
		$stmt->execute();
		$row = $stmt->get_result()->fetch_assoc();
		$stmt->close();
		if ($row) $prev = sessionSeconds($row['session_start'], $row['session_end'], $row['last_activity']);

		$now = date('Y-m-d H:i:s');
		$ip  = getIp();
		$upd = $mysqli->prepare("UPDATE `users` SET `session_start` = ?, `session_end` = NULL, `last_activity` = ?, `last_ip` = ? WHERE `id` = ?");
		$upd->bind_param('sssi', $now, $now, $ip, $userId);
		$upd->execute();
		$upd->close();

		$_SESSION['prev_session_seconds'] = $prev;
		return $prev;
	}

	function endUserSession($mysqli, $userId) {
		$stmt = $mysqli->prepare("SELECT `session_start` FROM `users` WHERE `id` = ?");
		$stmt->bind_param('i', $userId);
		$stmt->execute();
		$row = $stmt->get_result()->fetch_assoc();
		$stmt->close();

		$now = date('Y-m-d H:i:s');
		$upd = $mysqli->prepare("UPDATE `users` SET `session_end` = ?, `last_activity` = ? WHERE `id` = ?");
		$upd->bind_param('ssi', $now, $now, $userId);
		$upd->execute();
		$upd->close();

		return ($row && $row['session_start']) ? max(0, strtotime($now) - strtotime($row['session_start'])) : null;
	}

	function touchActivity($mysqli) {
		if (session_status() !== PHP_SESSION_ACTIVE) return;
		if (empty($_SESSION['user']) || (int)$_SESSION['user'] <= 0) return;
		try {
			$id  = (int)$_SESSION['user'];
			$now = date('Y-m-d H:i:s');
			$ip  = getIp();
			$stmt = $mysqli->prepare("UPDATE `users` SET `last_activity` = ?, `last_ip` = ? WHERE `id` = ? AND `session_end` IS NULL");
			$stmt->bind_param('ssi', $now, $ip, $id);
			$stmt->execute();
			$stmt->close();
		} catch (Throwable $e) {
		}
	}

	function sessionBanner() {
		if (!array_key_exists('prev_session_seconds', $_SESSION)) return '';
		$prev = $_SESSION['prev_session_seconds'];
		$text = ($prev === null)
			? 'Это ваш первый вход в систему.'
			: 'Продолжительность вашей предыдущей сессии: <b>' . htmlspecialchars(formatDuration($prev)) . '</b>.';
		return '<div style="background:#E8F0FE;border-left:4px solid #1A73E8;font-size:14px;padding:12px 16px;margin-bottom:20px;">' . $text . '</div>';
	}
?>

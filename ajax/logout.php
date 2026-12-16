<?php
	session_start();
	include("../settings/connect_datebase.php");
	if (isset($_SESSION['user']) && $_SESSION['user'] != -1) {
		$q = $mysqli->query("SELECT `login` FROM `users` WHERE `id` = ".(int)$_SESSION['user']);
		$u = $q ? $q->fetch_assoc() : null;
		$duration = endUserSession($mysqli, (int)$_SESSION['user']);
		logEvent($mysqli, 'logout', 'Пользователь с логином: ' . ($u ? $u['login'] : '') . ' вышел из профиля (длительность сессии: ' . formatDuration($duration) . ')', (int)$_SESSION['user'], $u ? $u['login'] : null);
	}
	session_destroy();
?>
<?
    session_start();
	include("../settings/connect_datebase.php");

    $IdUser = $_SESSION['user'];
    $Message = $_POST["Message"];
    $IdPost = $_POST["IdPost"];

    $mysqli->query("INSERT INTO `comments`(`IdUser`, `IdPost`, `Messages`) VALUES ({$IdUser}, {$IdPost}, '{$Message}');");

	$q = $mysqli->query("SELECT `login` FROM `users` WHERE `id` = ".(int)$IdUser);
	$u = $q ? $q->fetch_assoc() : null;
	logEvent($mysqli, 'comment', 'Пользователь с логином: ' . ($u ? $u['login'] : '') . ' оставил комментарий к новости №' . (int)$IdPost, (int)$IdUser, $u ? $u['login'] : null);
?>
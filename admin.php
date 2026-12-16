<?php
session_start();
include("./settings/connect_datebase.php");

if (isset($_SESSION['user'])) {
	if ($_SESSION['user'] != -1) {
		$user_query = $mysqli->query("SELECT * FROM `users` WHERE `id` = " . $_SESSION['user']); // проверяем
		while ($user_read = $user_query->fetch_row()) {
			if ($user_read[3] == 0)
				header("Location: index.php");
		}
	} else
		header("Location: login.php");
} else {
	header("Location: login.php");
	echo "Пользователя не существует";
}
?>
<!DOCTYPE HTML>
<html>

<head>
	<script src="https://code.jquery.com/jquery-1.8.3.js"></script>
	<meta charset="utf-8">
	<title> Admin панель </title>

	<link rel="stylesheet" href="style.css">
</head>

<body>
	<div class="top-menu">

		<a href=#><img src="img/logo1.png" /></a>
		<div class="name">
			<a href="index.php">
				<div class="subname">БЗОПАСНОСТЬ ВЕБ-ПРИЛОЖЕНИЙ</div>
				Пермский авиационный техникум им. А. Д. Швецова
			</a>
		</div>
	</div>
	<div class="space"> </div>
	<div class="main">
		<div class="content">
			<input type="button" class="button" value="Выйти" onclick="logout() "/>

			<div class="name">Административная панель</div>

			<p>Административная панель служит для создания, редактирования и удаления записей на сайте.</p>

			<a href="admin_log.php" 
			style="display: inline-block; font-size: 14px; padding: 12px; background-color: #1a73e8; color: #ffffff; border-radius: 8px; text-decoration: none; cursor: pointer; transition: background-color 0.2s ease, color 0.2s ease;" 
			onmouseover="this.style.backgroundColor='#dadce0'; this.style.color='#000000';" 
			onmouseout="this.style.backgroundColor='#1a73e8'; this.style.color='#ffffff';">
			Логи
			</a>

			<div class="footer">
				© КГАПОУ "Авиатехникум", 2020
				<a href=#>Конфиденциальность</a>
				<a href=#>Условия</a>
			</div>
		</div>
	</div>

	<script>
		function logout() {
			$.ajax({
				url: "ajax/logout.php",
				type: 'POST', // важно!
				data: {},
				cache: false,
				dataType: 'html',
				processData: false,
				contentType: false,
				success: function (_data) {
					window.location.href = 'login.php';
				},
				error: function (xhr, status, error) {
					console.log("Системная ошибка!", status, error);
				}
			});
		}
	</script>
</body>

</html>
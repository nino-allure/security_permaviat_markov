<?php
	$mysqli = new mysqli('127.0.0.1', 'root', '', 'security');
	
	include_once(__DIR__ . '/logger.php');
	$user_ip = getIp();

	setcookie("IP", $user_ip);

	setcookie("Datetime", date("Y-m-d H:i:s"));
	touchActivity($mysqli);
?>
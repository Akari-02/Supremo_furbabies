<?php
session_start();

/* Log the user out */
$_SESSION["logged_in"] = false;

/* Remove only the active login information */
unset($_SESSION["username"]);
unset($_SESSION["fullname"]);
unset($_SESSION["email"]);

header("Location: home.php");
exit();
?>
<?php
// Defensive redirect from singular service.php to services.php
$queryString = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
header("Location: services.php" . $queryString, true, 301);
exit;

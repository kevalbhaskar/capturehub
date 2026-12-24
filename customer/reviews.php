<?php
// Alias and redirect for reviews.php -> review.php
$query = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
header("Location: review.php" . $query, true, 301);
exit;

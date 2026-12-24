<?php
// Start the session
session_start();

// Unset all of the session variables
 $_SESSION = array();

// Destroy the session completely
session_destroy();

// Send the user back to the homepage
header("Location: index.php");
exit;
?>
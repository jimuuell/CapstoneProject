<?php
// 1. Start the session
// You must start the session to be able to access and destroy it.
session_start();

// 2. Unset all session variables
// This clears all data like $_SESSION['user_id'], $_SESSION['first_name'], etc.
$_SESSION = array();

// 3. Destroy the session
// This invalidates the user's session ID.
session_destroy();

header("Location: ../index.php");

// 5. Ensure no further code is executed
exit;
?>

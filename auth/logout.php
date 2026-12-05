<?php
// 1. Simulan ang session para ma-access ang mga data na kailangang i-delete
session_start();

// 2. Unset lahat ng session variables
$_SESSION = array();

// 3. Kung gumagamit ka ng cookies para sa session (standard PHP), burahin din ito
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 4. Tuluyan nang sirain ang session sa server
session_destroy();

// 5. I-redirect ang user pabalik sa login page
// Siguraduhin na tama ang path papunta sa login.php mo
header("Location: ../auth/login.php");
exit;
?>
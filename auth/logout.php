<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Sign out only with a POST (the form carries the CSRF token), so a link
// on another site cannot sign people out.
if (is_post()) {
    Auth::logout();
    redirect('auth/login.php', ['out' => 1]);
}
$current = Auth::user();
redirect($current !== null ? Auth::homeFor($current['role']) : 'auth/login.php');

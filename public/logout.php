<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/');
}
if (!verify_csrf()) {
    http_response_code(403);
    exit('Invalid request.');
}

logout_user();
set_flash('success', 'You have been logged out.');
redirect('/login.php');

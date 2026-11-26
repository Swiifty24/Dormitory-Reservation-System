<?php
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid request security token.');
}

$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;

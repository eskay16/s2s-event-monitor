<?php
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/helpers/logger.php';

function require_auth(): void{
    $key = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if (!hash_equals(API_KEY, $key)) {
        json_response(['error' => 'Unauthorized'], 401);
    }
}

function json_response(array $data, int $code = 200): void{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
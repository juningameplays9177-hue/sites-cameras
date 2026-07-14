<?php
require_once __DIR__ . '/lib/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
echo json_encode(deploy_status_json(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

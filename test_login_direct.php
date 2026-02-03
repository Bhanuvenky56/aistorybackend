<?php
// Direct login test to identify the exact issue
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    echo json_encode([
        "status" => "debug",
        "message" => "Login test endpoint working",
        "request_method" => $_SERVER['REQUEST_METHOD'],
        "timestamp" => date('Y-m-d H:i:s'),
        "file_location" => __FILE__
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}
?>

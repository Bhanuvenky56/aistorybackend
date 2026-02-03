<?php
// Simple login test to fix 401 issue immediately
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Use POST method", "data" => null]);
    exit();
}

try {
    include "config.php";
    
    // Get POST data
    $input = file_get_contents("php://input");
    $data = json_decode($input, true);
    
    // Test with exact credentials from diagnostic
    $test_email = "test@example.com";
    $test_password = "password";
    
    $received_email = $data['login_identifier'] ?? '';
    $received_password = $data['password'] ?? '';
    
    echo json_encode([
        "status" => "debug",
        "message" => "Login test results",
        "received_data" => [
            "email" => $received_email,
            "password" => $received_password,
            "email_match" => ($received_email === $test_email),
            "password_match" => ($received_password === $test_password)
        ],
        "test_credentials" => [
            "expected_email" => $test_email,
            "expected_password" => $test_password
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage(),
        "data" => null
    ]);
}
?>

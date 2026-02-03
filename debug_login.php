<?php
// Debug script to test login functionality step by step
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Test 1: Basic PHP functionality
    $debug_info = [
        "php_version" => phpversion(),
        "timestamp" => date('Y-m-d H:i:s'),
        "request_method" => $_SERVER['REQUEST_METHOD']
    ];
    
    // Test 2: Database connection
    include "config.php";
    $debug_info["database_connection"] = "success";
    
    // Test 3: Check if users table exists and has data
    $result = mysqli_query($conn, "SELECT COUNT(*) as count FROM users");
    $row = mysqli_fetch_assoc($result);
    $debug_info["users_count"] = $row['count'];
    
    // Test 4: Check specific test user
    $stmt = mysqli_prepare($conn, "SELECT id, email, password FROM users WHERE email = ?");
    $test_email = "test@example.com";
    mysqli_stmt_bind_param($stmt, "s", $test_email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($user = mysqli_fetch_assoc($result)) {
        $debug_info["test_user_found"] = true;
        $debug_info["test_user_id"] = $user['id'];
        $debug_info["test_user_email"] = $user['email'];
        $debug_info["password_hash_length"] = strlen($user['password']);
        
        // Test 5: Password verification
        $test_password = "password";
        $verify_result = password_verify($test_password, $user['password']);
        $debug_info["password_verify_result"] = $verify_result;
        
    } else {
        $debug_info["test_user_found"] = false;
    }
    
    mysqli_stmt_close($stmt);
    
    echo json_encode([
        "status" => "success",
        "message" => "Debug complete",
        "debug_info" => $debug_info
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage(),
        "debug_info" => $debug_info ?? []
    ]);
}
?>

<?php
// Complete login debug and fix
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        "status" => "error",
        "message" => "Use POST method",
        "debug" => "Current method: " . $_SERVER['REQUEST_METHOD']
    ]);
    exit();
}

try {
    // Test database connection first
    include "config.php";
    
    $input = file_get_contents("php://input");
    $data = json_decode($input, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Invalid JSON: " . json_last_error_msg());
    }
    
    $login_identifier = trim($data['login_identifier'] ?? '');
    $password = $data['password'] ?? '';
    
    // Debug info
    $debug_info = [
        "received_email" => $login_identifier,
        "received_password_length" => strlen($password),
        "json_decode_success" => true,
        "database_connection" => "testing..."
    ];
    
    // Test database query
    $stmt = mysqli_prepare($conn, "SELECT id, full_name, email, mobile_number, password FROM users WHERE mobile_number = ? OR email = ?");
    if (!$stmt) {
        throw new Exception("Database prepare failed: " . mysqli_error($conn));
    }
    
    mysqli_stmt_bind_param($stmt, "ss", $login_identifier, $login_identifier);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($row = mysqli_fetch_assoc($result)) {
        $debug_info["user_found"] = true;
        $debug_info["user_id"] = $row['id'];
        $debug_info["user_email"] = $row['email'];
        $debug_info["password_hash_length"] = strlen($row['password']);
        
        // Test password verification
        $password_check = password_verify($password, $row['password']);
        $debug_info["password_verify_result"] = $password_check;
        
        if ($password_check) {
            mysqli_stmt_close($stmt);
            
            // Generate token
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            // Try to store session
            $session_stmt = mysqli_prepare($conn, "INSERT INTO user_sessions (user_id, token, expires_at) VALUES (?, ?, ?)");
            if ($session_stmt) {
                mysqli_stmt_bind_param($session_stmt, "iss", $row['id'], $token, $expires_at);
                $session_success = mysqli_stmt_execute($session_stmt);
                mysqli_stmt_close($session_stmt);
                $debug_info["session_stored"] = $session_success;
            } else {
                $debug_info["session_error"] = mysqli_error($conn);
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Login successful",
                "data" => [
                    "user_id" => (int)$row['id'],
                    "name" => $row['full_name'],
                    "email" => $row['email'],
                    "mobile_number" => $row['mobile_number'],
                    "token" => $token,
                    "expires_at" => $expires_at,
                    "login_time" => date('Y-m-d H:i:s')
                ],
                "debug_info" => $debug_info
            ]);
        } else {
            mysqli_stmt_close($stmt);
            $debug_info["login_failed"] = "Password verification failed";
            throw new Exception("Invalid credentials");
        }
    } else {
        mysqli_stmt_close($stmt);
        $debug_info["user_found"] = false;
        throw new Exception("Invalid credentials");
    }
    
} catch (Exception $e) {
    http_response_code(401);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage(),
        "debug_info" => $debug_info ?? [],
        "data" => null
    ]);
}

if (isset($conn) && $conn) {
    mysqli_close($conn);
}
?>

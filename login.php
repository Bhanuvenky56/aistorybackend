<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed. Use POST.",
        "data" => null
    ]);
    exit();
}

try {
    include "config.php";
    
    // Read JSON input
    $input = file_get_contents("php://input");
    $data = json_decode($input, true);
    
    // Check if JSON is valid
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Invalid JSON data");
    }
    
    $login_identifier = trim($data['login_identifier'] ?? ''); // Can be mobile or email
    $password = $data['password'] ?? '';
    
    // DEBUG: Log the received data
    error_log("LOGIN DEBUG: Received login_identifier: " . $login_identifier);
    error_log("LOGIN DEBUG: Received password: " . $password);
    
    // Validate input
    if (empty($login_identifier) || empty($password)) {
        throw new Exception("Email/Mobile number and password are required");
    }
    
    // Fetch user by mobile number or email
    $stmt = mysqli_prepare($conn, "SELECT id, full_name, email, mobile_number, password FROM users WHERE mobile_number = ? OR email = ?");
    if (!$stmt) {
        throw new Exception("Database prepare failed: " . mysqli_error($conn));
    }
    
    mysqli_stmt_bind_param($stmt, "ss", $login_identifier, $login_identifier);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($row = mysqli_fetch_assoc($result)) {
        // DEBUG: Log found user
        error_log("LOGIN DEBUG: Found user - ID: " . $row['id'] . ", Email: " . $row['email']);
        error_log("LOGIN DEBUG: Password hash from DB: " . $row['password']);
        
        // Verify password
        $password_check = password_verify($password, $row['password']);
        error_log("LOGIN DEBUG: Password verify result: " . ($password_check ? 'TRUE' : 'FALSE'));
        
        if ($password_check) {
            mysqli_stmt_close($stmt);
            
            // Generate a proper session token
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            // Store session in database
            $session_stmt = mysqli_prepare($conn, 
                "INSERT INTO user_sessions (user_id, token, expires_at, created_at) VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE token = VALUES(token), expires_at = VALUES(expires_at), updated_at = NOW()"
            );
            
            if ($session_stmt) {
                mysqli_stmt_bind_param($session_stmt, "iss", $row['id'], $token, $expires_at);
                mysqli_stmt_execute($session_stmt);
                mysqli_stmt_close($session_stmt);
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
                ]
            ]);
        } else {
            mysqli_stmt_close($stmt);
            // Add delay to prevent brute force attacks
            sleep(1);
            throw new Exception("Invalid credentials");
        }
    } else {
        mysqli_stmt_close($stmt);
        // Add delay to prevent user enumeration
        sleep(1);
        throw new Exception("Invalid credentials");
    }
    
} catch (Exception $e) {
    http_response_code(401);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage(),
        "data" => null
    ]);
} finally {
    if (isset($conn) && $conn) {
        mysqli_close($conn);
    }
}
?>

<?php
// Working login that matches registration exactly
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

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
    // Use same database connection as registration
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "ai_story_generator_db";

    $conn = mysqli_connect($servername, $username, $password, $dbname);
    if (!$conn) {
        throw new Exception("Database connection failed: " . mysqli_connect_error());
    }
    mysqli_set_charset($conn, "utf8mb4");
    
    $input = file_get_contents("php://input");
    $data = json_decode($input, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Invalid JSON data");
    }
    
    $login_identifier = trim($data['login_identifier'] ?? '');
    $password_input = $data['password'] ?? '';
    
    if (empty($login_identifier) || empty($password_input)) {
        throw new Exception("Email/Mobile number and password are required");
    }
    
    // Query exactly like registration expects
    $stmt = mysqli_prepare($conn, "SELECT id, full_name, email, mobile_number, password FROM users WHERE email = ? OR mobile_number = ?");
    if (!$stmt) {
        throw new Exception("Database prepare failed: " . mysqli_error($conn));
    }
    
    mysqli_stmt_bind_param($stmt, "ss", $login_identifier, $login_identifier);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if ($row = mysqli_fetch_assoc($result)) {
        // Use same password verification as registration uses for hashing
        if (password_verify($password_input, $row['password'])) {
            mysqli_stmt_close($stmt);
            
            // Generate token
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            // Store session (create table if not exists)
            mysqli_query($conn, "CREATE TABLE IF NOT EXISTS user_sessions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                token VARCHAR(64) UNIQUE NOT NULL,
                expires_at TIMESTAMP NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )");
            
            $session_stmt = mysqli_prepare($conn, "INSERT INTO user_sessions (user_id, token, expires_at) VALUES (?, ?, ?)");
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
            sleep(1);
            throw new Exception("Invalid credentials");
        }
    } else {
        mysqli_stmt_close($stmt);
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
}

if (isset($conn) && $conn) {
    mysqli_close($conn);
}
?>

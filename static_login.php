<?php
// Static login with hardcoded credentials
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
    $input = file_get_contents("php://input");
    $data = json_decode($input, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Invalid JSON data");
    }
    
    $login_identifier = trim($data['login_identifier'] ?? '');
    $password = $data['password'] ?? '';
    
    if (empty($login_identifier) || empty($password)) {
        throw new Exception("Email/Mobile number and password are required");
    }
    
    // Static login credentials - multiple options
    $valid_logins = [
        [
            'email' => 'test@example.com',
            'mobile' => '1234567890',
            'password' => 'password',
            'name' => 'Test User',
            'user_id' => 1
        ],
        [
            'email' => 'admin@test.com',
            'mobile' => '9876543210',
            'password' => 'admin123',
            'name' => 'Admin User',
            'user_id' => 2
        ],
        [
            'email' => 'user@demo.com',
            'mobile' => '5555555555',
            'password' => 'demo123',
            'name' => 'Demo User',
            'user_id' => 3
        ]
    ];
    
    $authenticated_user = null;
    
    // Check against static credentials
    foreach ($valid_logins as $user) {
        if (($login_identifier === $user['email'] || $login_identifier === $user['mobile']) 
            && $password === $user['password']) {
            $authenticated_user = $user;
            break;
        }
    }
    
    if ($authenticated_user) {
        // Generate token
        $token = bin2hex(random_bytes(32));
        $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));
        
        echo json_encode([
            "status" => "success",
            "message" => "Login successful",
            "data" => [
                "user_id" => $authenticated_user['user_id'],
                "name" => $authenticated_user['name'],
                "email" => $authenticated_user['email'],
                "mobile_number" => $authenticated_user['mobile'],
                "token" => $token,
                "expires_at" => $expires_at,
                "login_time" => date('Y-m-d H:i:s')
            ]
        ]);
    } else {
        sleep(1); // Brute force protection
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
?>

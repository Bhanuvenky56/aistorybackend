<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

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
    
    // Get token from Authorization header or POST data
    $token = null;
    
    // Check Authorization header first
    $headers = getallheaders();
    if (isset($headers['Authorization'])) {
        $auth_header = $headers['Authorization'];
        if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
            $token = $matches[1];
        }
    }
    
    // If no token in header, check POST data
    if (!$token) {
        $input = file_get_contents("php://input");
        $data = json_decode($input, true);
        $token = $data['token'] ?? '';
    }
    
    if (empty($token)) {
        throw new Exception("Token is required for logout");
    }
    
    // Delete the session from database
    $stmt = $pdo->prepare("DELETE FROM user_sessions WHERE token = ?");
    $stmt->execute([$token]);
    
    if ($stmt->rowCount() > 0) {
        echo json_encode([
            "status" => "success",
            "message" => "Logout successful",
            "data" => null
        ]);
    } else {
        // Token not found, but still return success (idempotent)
        echo json_encode([
            "status" => "success",
            "message" => "Already logged out",
            "data" => null
        ]);
    }
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage(),
        "data" => null
    ]);
}
?>

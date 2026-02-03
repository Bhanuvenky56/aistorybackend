<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    include "config.php";
    
    // Get authorization header
    $headers = getallheaders();
    $token = $headers['Authorization'] ?? '';
    
    if (empty($token)) {
        throw new Exception("Authorization token required");
    }
    
    // Remove 'Bearer ' prefix if present
    $token = str_replace('Bearer ', '', $token);
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get user profile
        $user_id = $_GET['user_id'] ?? '';
        
        if (empty($user_id)) {
            throw new Exception("User ID is required");
        }
        
        $stmt = mysqli_prepare($conn, "SELECT id, full_name, email, mobile_number, flat_number, created_at FROM users WHERE id = ?");
        if (!$stmt) {
            throw new Exception("Database prepare failed: " . mysqli_error($conn));
        }
        
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if ($row = mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);
            
            echo json_encode([
                "status" => "success",
                "message" => "Profile retrieved successfully",
                "data" => [
                    "user_id" => (int)$row['id'],
                    "full_name" => $row['full_name'],
                    "email" => $row['email'],
                    "mobile_number" => $row['mobile_number'],
                    "flat_number" => $row['flat_number'],
                    "member_since" => $row['created_at']
                ]
            ]);
        } else {
            mysqli_stmt_close($stmt);
            throw new Exception("User not found");
        }
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        // Update user profile
        $input = file_get_contents("php://input");
        $data = json_decode($input, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Invalid JSON data");
        }
        
        $user_id = $data['user_id'] ?? '';
        $name = trim($data['full_name'] ?? '');
        $email = trim($data['email'] ?? '');
        $mobile = trim($data['mobile_number'] ?? '');
        $flat = trim($data['flat_number'] ?? '');
        
        if (empty($user_id) || empty($name) || empty($email) || empty($mobile)) {
            throw new Exception("User ID, name, email, and mobile number are required");
        }
        
        // Validate email format
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid email format");
        }
        
        // Validate mobile number format
        if (!preg_match('/^[0-9+\-\s()]{10,15}$/', $mobile)) {
            throw new Exception("Invalid mobile number format");
        }
        
        // Check if email or mobile already exists for other users
        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE (email = ? OR mobile_number = ?) AND id != ?");
        if (!$check) {
            throw new Exception("Database prepare failed: " . mysqli_error($conn));
        }
        
        mysqli_stmt_bind_param($check, "ssi", $email, $mobile, $user_id);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);
        
        if (mysqli_stmt_num_rows($check) > 0) {
            mysqli_stmt_close($check);
            throw new Exception("Email or mobile number already exists");
        }
        mysqli_stmt_close($check);
        
        // Update user profile
        $stmt = mysqli_prepare($conn, 
            "UPDATE users SET full_name = ?, email = ?, mobile_number = ?, flat_number = ?, updated_at = NOW() WHERE id = ?"
        );
        
        if (!$stmt) {
            throw new Exception("Database prepare failed: " . mysqli_error($conn));
        }
        
        mysqli_stmt_bind_param($stmt, "ssssi", $name, $email, $mobile, $flat, $user_id);
        
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            
            echo json_encode([
                "status" => "success",
                "message" => "Profile updated successfully",
                "data" => [
                    "user_id" => (int)$user_id,
                    "full_name" => $name,
                    "email" => $email,
                    "mobile_number" => $mobile,
                    "flat_number" => $flat
                ]
            ]);
        } else {
            mysqli_stmt_close($stmt);
            throw new Exception("Profile update failed: " . mysqli_error($conn));
        }
        
    } else {
        throw new Exception("Method not allowed");
    }
    
} catch (Exception $e) {
    http_response_code(400);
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

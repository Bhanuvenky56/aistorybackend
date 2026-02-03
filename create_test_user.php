<?php
// Script to create a test user with proper password hash
include "config.php";

// Test credentials
$email = 'test@example.com';
$password = 'password';
$name = 'Test User';
$mobile = '1234567890';
$flat = 'A101';

// Generate proper password hash
$password_hash = password_hash($password, PASSWORD_DEFAULT);

echo "Creating test user with:\n";
echo "Email: $email\n";
echo "Password: $password\n";
echo "Hash: $password_hash\n\n";

try {
    // Delete existing user if exists
    $delete_stmt = mysqli_prepare($conn, "DELETE FROM users WHERE email = ?");
    mysqli_stmt_bind_param($delete_stmt, "s", $email);
    mysqli_stmt_execute($delete_stmt);
    mysqli_stmt_close($delete_stmt);
    
    // Insert new user with proper hash
    $stmt = mysqli_prepare($conn, 
        "INSERT INTO users (full_name, mobile_number, email, flat_number, password, created_at) 
         VALUES (?, ?, ?, ?, ?, NOW())"
    );
    
    if (!$stmt) {
        throw new Exception("Database prepare failed: " . mysqli_error($conn));
    }
    
    mysqli_stmt_bind_param($stmt, "sssss", $name, $mobile, $email, $flat, $password_hash);
    
    if (mysqli_stmt_execute($stmt)) {
        $user_id = mysqli_insert_id($conn);
        echo "SUCCESS: User created with ID: $user_id\n";
        
        // Test password verification
        $verify_result = password_verify($password, $password_hash);
        echo "Password verification test: " . ($verify_result ? 'PASS' : 'FAIL') . "\n";
        
    } else {
        throw new Exception("Insert failed: " . mysqli_error($conn));
    }
    
    mysqli_stmt_close($stmt);
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

mysqli_close($conn);
?>

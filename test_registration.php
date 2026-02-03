<?php
// Test registration functionality
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Test database connection
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "ai_story_generator_db";

    $conn = mysqli_connect($servername, $username, $password, $dbname);
    if (!$conn) {
        throw new Exception("Database connection failed: " . mysqli_connect_error());
    }
    mysqli_set_charset($conn, "utf8mb4");
    
    // Check users table structure
    $result = mysqli_query($conn, "SHOW COLUMNS FROM users");
    $columns = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $columns[] = $row;
    }
    
    // Check existing users
    $users_result = mysqli_query($conn, "SELECT COUNT(*) as count FROM users");
    $user_count = mysqli_fetch_assoc($users_result)['count'];
    
    // Check for unique constraints
    $constraints_result = mysqli_query($conn, "SHOW INDEX FROM users WHERE Key_name LIKE 'uniq_%'");
    $constraints = [];
    while ($row = mysqli_fetch_assoc($constraints_result)) {
        $constraints[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Registration test complete",
        "data" => [
            "database_connection" => "working",
            "user_count" => $user_count,
            "table_columns" => $columns,
            "unique_constraints" => $constraints,
            "timestamp" => date('Y-m-d H:i:s')
        ]
    ]);
    
} catch (Exception $e) {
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

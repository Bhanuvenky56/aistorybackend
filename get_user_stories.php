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

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed. Use GET.",
        "data" => null
    ]);
    exit();
}

try {
    include "config.php";
    
    $user_id = $_GET['user_id'] ?? null;
    $limit = $_GET['limit'] ?? 10;
    $offset = $_GET['offset'] ?? 0;
    
    // Validate input
    if (empty($user_id)) {
        throw new Exception("User ID is required");
    }
    
    // Verify user exists
    $user_check = mysqli_prepare($conn, "SELECT id FROM users WHERE id = ?");
    mysqli_stmt_bind_param($user_check, "i", $user_id);
    mysqli_stmt_execute($user_check);
    $user_result = mysqli_stmt_get_result($user_check);
    
    if (mysqli_num_rows($user_result) === 0) {
        mysqli_stmt_close($user_check);
        throw new Exception("Invalid user ID");
    }
    mysqli_stmt_close($user_check);
    
    // Get user's stories
    $stmt = mysqli_prepare($conn, 
        "SELECT id, genre, story_content, story_length, created_at 
         FROM ai_stories 
         WHERE user_id = ? 
         ORDER BY created_at DESC 
         LIMIT ? OFFSET ?"
    );
    
    if (!$stmt) {
        throw new Exception("Database prepare failed: " . mysqli_error($conn));
    }
    
    mysqli_stmt_bind_param($stmt, "iii", $user_id, $limit, $offset);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $stories = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $stories[] = [
            "story_id" => (int)$row['id'],
            "genre" => $row['genre'],
            "story_content" => $row['story_content'],
            "story_length" => $row['story_length'],
            "created_at" => $row['created_at']
        ];
    }
    
    mysqli_stmt_close($stmt);
    
    echo json_encode([
        "status" => "success",
        "message" => "Stories retrieved successfully",
        "data" => $stories
    ]);
    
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

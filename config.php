<?php
// Database configuration for AI Story Generator
$servername = "localhost";
$username = "root";
$password = "";  // Empty for XAMPP default
$dbname = "ai_story_generator_db";

// Create both PDO and mysqli connections for compatibility
try {
    $pdo = new PDO("mysql:host=$servername;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // Also create mysqli connection for login.php compatibility
    $conn = mysqli_connect($servername, $username, $password, $dbname);
    if (!$conn) {
        throw new Exception("MySQLi connection failed: " . mysqli_connect_error());
    }
    mysqli_set_charset($conn, "utf8mb4");
    
} catch(Exception $e) {
    http_response_code(500);
    die(json_encode([
        'status' => 'error',
        'message' => 'Database connection failed: ' . $e->getMessage(),
        'data' => null
    ]));
}

// JWT Secret Key (change this in production)
define('JWT_SECRET', 'your-secret-key-change-in-production');

// File upload configuration
define('UPLOAD_DIR', '../uploads/');
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);

// API Configuration
define('API_VERSION', '1.0');
define('API_BASE_URL', 'http://localhost/backend-api/');

// Story generation limits
define('MAX_STORY_LENGTH', 5000);
define('MIN_STORY_LENGTH', 100);
define('MAX_STORIES_PER_USER_PER_DAY', 50);

// Notification settings
define('NOTIFICATION_RETENTION_DAYS', 30);

// Helper functions
function validateToken($token) {
    global $pdo;
    
    if (empty($token) || strlen($token) < 32) {
        return false;
    }
    
    try {
        // Check if token exists in sessions table
        $stmt = $pdo->prepare("SELECT user_id, expires_at FROM user_sessions WHERE token = ? AND expires_at > NOW()");
        $stmt->execute([$token]);
        $session = $stmt->fetch();
        
        return $session !== false;
    } catch (PDOException $e) {
        error_log("Token validation error: " . $e->getMessage());
        return false;
    }
}

function getUserIdFromToken($token) {
    global $pdo;
    
    if (empty($token)) {
        return null;
    }
    
    try {
        // Get user ID from valid session
        $stmt = $pdo->prepare("SELECT user_id FROM user_sessions WHERE token = ? AND expires_at > NOW()");
        $stmt->execute([$token]);
        $session = $stmt->fetch();
        
        return $session ? (int)$session['user_id'] : null;
    } catch (PDOException $e) {
        error_log("Token parsing error: " . $e->getMessage());
        return null;
    }
}

function logActivity($userId, $action, $details = null) {
    global $pdo;
    
    try {
        $sql = "INSERT INTO user_activity_logs (user_id, action, details, created_at) 
                VALUES (:user_id, :action, :details, NOW())";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':action' => $action,
            ':details' => $details ? json_encode($details) : null
        ]);
    } catch (PDOException $e) {
        error_log("Activity logging error: " . $e->getMessage());
    }
}

function sendResponse($status, $message, $data = null, $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data,
        'timestamp' => date('Y-m-d H:i:s'),
        'api_version' => API_VERSION
    ]);
    exit;
}

function validateInput($data, $required = []) {
    $errors = [];
    
    foreach ($required as $field) {
        if (!isset($data[$field]) || empty(trim($data[$field]))) {
            $errors[] = "Field '$field' is required";
        }
    }
    
    return $errors;
}

function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

// Create upload directory if it doesn't exist
if (!file_exists(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}
?>

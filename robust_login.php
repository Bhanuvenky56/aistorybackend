<?php
// Robust login.php based on ChatGPT's solution
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Use POST", "data" => null]);
    exit;
}

/**
 * Read input as JSON if present; otherwise fall back to $_POST.
 */
$raw = file_get_contents("php://input");
$data = [];
if (!empty($raw)) {
    $json = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
        $data = $json;
    }
}
if (empty($data)) {
    $data = $_POST; // form-data fallback
}

$login_identifier = isset($data['login_identifier']) ? trim((string)$data['login_identifier']) : '';
$password_input   = isset($data['password']) ? (string)$data['password'] : '';

if ($login_identifier === '' || $password_input === '') {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "login_identifier and password are required", "data" => null]);
    exit;
}

$servername = "localhost";
$username   = "root";
$dbpassword = "";
$dbname     = "ai_story_generator_db";

$conn = mysqli_connect($servername, $username, $dbpassword, $dbname);
if (!$conn) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "DB connection failed", "data" => null]);
    exit;
}
mysqli_set_charset($conn, "utf8mb4");

$sql = "SELECT id, full_name, email, mobile_number, password
        FROM users
        WHERE email = ? OR mobile_number = ?
        LIMIT 1";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "DB prepare failed", "data" => null]);
    mysqli_close($conn);
    exit;
}

mysqli_stmt_bind_param($stmt, "ss", $login_identifier, $login_identifier);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$user = $result ? mysqli_fetch_assoc($result) : null;

mysqli_stmt_close($stmt);

if (!$user) {
    // Invalid identifier
    usleep(300000); // small delay to reduce brute force signal
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Invalid credentials", "data" => null]);
    mysqli_close($conn);
    exit;
}

$stored_hash = (string)$user['password'];

/**
 * Optional: detect obvious truncation. bcrypt should be 60 chars.
 * If you used argon2id, hashes will be longer.
 */
if (strlen($stored_hash) < 50 || $stored_hash[0] !== '$') {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Stored password hash looks invalid/truncated. Check DB column type (use VARCHAR(255)).",
        "data" => ["hash_length" => strlen($stored_hash)]
    ]);
    mysqli_close($conn);
    exit;
}

if (!password_verify($password_input, $stored_hash)) {
    usleep(300000);
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Invalid credentials", "data" => null]);
    mysqli_close($conn);
    exit;
}

// Optional: rehash if algorithm/cost changed
if (password_needs_rehash($stored_hash, PASSWORD_DEFAULT)) {
    $new_hash = password_hash($password_input, PASSWORD_DEFAULT);
    $upd = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
    if ($upd) {
        mysqli_stmt_bind_param($upd, "si", $new_hash, $user['id']);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);
    }
}

// Generate session token
$token = bin2hex(random_bytes(32));
$expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));

// Create session table if not exists and store session
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS user_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(64) UNIQUE NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$session_stmt = mysqli_prepare($conn, "INSERT INTO user_sessions (user_id, token, expires_at) VALUES (?, ?, ?)");
if ($session_stmt) {
    mysqli_stmt_bind_param($session_stmt, "iss", $user['id'], $token, $expires_at);
    mysqli_stmt_execute($session_stmt);
    mysqli_stmt_close($session_stmt);
}

http_response_code(200);
echo json_encode([
    "status" => "success",
    "message" => "Login successful",
    "data" => [
        "user_id" => (int)$user['id'],
        "name" => $user['full_name'],
        "email" => $user['email'],
        "mobile_number" => $user['mobile_number'],
        "token" => $token,
        "expires_at" => $expires_at,
        "login_time" => date('Y-m-d H:i:s')
    ]
]);

mysqli_close($conn);
?>

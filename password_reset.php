<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

function generateResetToken() {
    return bin2hex(random_bytes(32));
}

function sendPasswordResetEmail($email, $token) {
    // In production, implement actual email sending
    // For now, just log the reset link
    $resetLink = "http://localhost/reset-password?token=$token";
    
    error_log("Password reset link for $email: $resetLink");
    
    // Simulate email sending success
    return true;
}

function requestPasswordReset($email) {
    global $pdo;
    
    try {
        // Check if user exists
        $sql = "SELECT user_id, name FROM users WHERE email = :email";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            // Don't reveal if email exists or not for security
            return true;
        }
        
        // Generate reset token
        $token = generateResetToken();
        $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        // Store reset token
        $sql = "INSERT INTO password_reset_tokens (user_id, token, expires_at, created_at) 
                VALUES (:user_id, :token, :expires_at, NOW())";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $user['user_id'],
            ':token' => $token,
            ':expires_at' => $expiresAt
        ]);
        
        // Send email
        $emailSent = sendPasswordResetEmail($email, $token);
        
        // Log activity
        logActivity($user['user_id'], 'password_reset_requested', ['email' => $email]);
        
        return $emailSent;
        
    } catch (PDOException $e) {
        error_log("Password reset request error: " . $e->getMessage());
        return false;
    }
}

function validateResetToken($token) {
    global $pdo;
    
    try {
        $sql = "SELECT prt.*, u.email, u.name 
                FROM password_reset_tokens prt
                JOIN users u ON prt.user_id = u.user_id
                WHERE prt.token = :token 
                AND prt.expires_at > NOW() 
                AND prt.is_used = 0";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':token' => $token]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Validate reset token error: " . $e->getMessage());
        return false;
    }
}

function resetPassword($token, $newPassword) {
    global $pdo;
    
    try {
        // Validate token
        $tokenData = validateResetToken($token);
        if (!$tokenData) {
            return false;
        }
        
        // Hash new password
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        
        // Update user password
        $sql = "UPDATE users SET password = :password WHERE user_id = :user_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':password' => $hashedPassword,
            ':user_id' => $tokenData['user_id']
        ]);
        
        // Mark token as used
        $sql = "UPDATE password_reset_tokens SET is_used = 1 WHERE token = :token";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':token' => $token]);
        
        // Log activity
        logActivity($tokenData['user_id'], 'password_reset_completed');
        
        return true;
        
    } catch (PDOException $e) {
        error_log("Reset password error: " . $e->getMessage());
        return false;
    }
}

function cleanupExpiredTokens() {
    global $pdo;
    
    try {
        $sql = "DELETE FROM password_reset_tokens WHERE expires_at < NOW()";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        
        return $stmt->rowCount();
        
    } catch (PDOException $e) {
        error_log("Cleanup expired tokens error: " . $e->getMessage());
        return 0;
    }
}

// Main API handler
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'POST':
        $action = $input['action'] ?? 'request';
        
        switch ($action) {
            case 'request':
                $email = $input['email'] ?? null;
                
                if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    sendResponse('error', 'Valid email address is required', null, 400);
                }
                
                $success = requestPasswordReset($email);
                
                if ($success) {
                    sendResponse('success', 'If an account with this email exists, a password reset link has been sent.');
                } else {
                    sendResponse('error', 'Failed to process password reset request', null, 500);
                }
                break;
                
            case 'reset':
                $token = $input['token'] ?? null;
                $newPassword = $input['new_password'] ?? null;
                
                if (!$token || !$newPassword) {
                    sendResponse('error', 'Token and new password are required', null, 400);
                }
                
                if (strlen($newPassword) < 6) {
                    sendResponse('error', 'Password must be at least 6 characters long', null, 400);
                }
                
                $success = resetPassword($token, $newPassword);
                
                if ($success) {
                    sendResponse('success', 'Password has been reset successfully');
                } else {
                    sendResponse('error', 'Invalid or expired reset token', null, 400);
                }
                break;
                
            default:
                sendResponse('error', 'Invalid action', null, 400);
                break;
        }
        break;
        
    case 'GET':
        $action = $_GET['action'] ?? 'validate';
        
        switch ($action) {
            case 'validate':
                $token = $_GET['token'] ?? null;
                
                if (!$token) {
                    sendResponse('error', 'Token is required', null, 400);
                }
                
                $tokenData = validateResetToken($token);
                
                if ($tokenData) {
                    sendResponse('success', 'Token is valid', [
                        'email' => $tokenData['email'],
                        'expires_at' => $tokenData['expires_at']
                    ]);
                } else {
                    sendResponse('error', 'Invalid or expired token', null, 400);
                }
                break;
                
            case 'cleanup':
                $cleaned = cleanupExpiredTokens();
                sendResponse('success', "Cleaned up $cleaned expired tokens", ['cleaned_count' => $cleaned]);
                break;
                
            default:
                sendResponse('error', 'Invalid action', null, 400);
                break;
        }
        break;
        
    default:
        sendResponse('error', 'Method not allowed', null, 405);
        break;
}
?>

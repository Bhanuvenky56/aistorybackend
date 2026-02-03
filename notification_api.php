<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

function getUserNotifications($userId, $limit = 20, $offset = 0) {
    global $pdo;
    
    try {
        $sql = "SELECT * FROM user_notifications 
                WHERE user_id = :user_id 
                ORDER BY created_at DESC 
                LIMIT :limit OFFSET :offset";
        
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Get notifications error: " . $e->getMessage());
        return [];
    }
}

function createNotification($userId, $title, $message, $type = 'info') {
    global $pdo;
    
    try {
        $sql = "INSERT INTO user_notifications (user_id, title, message, type, is_read, created_at) 
                VALUES (:user_id, :title, :message, :type, 0, NOW())";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':title' => $title,
            ':message' => $message,
            ':type' => $type
        ]);
        
        return $pdo->lastInsertId();
        
    } catch (PDOException $e) {
        error_log("Create notification error: " . $e->getMessage());
        return false;
    }
}

function markNotificationAsRead($notificationId, $userId) {
    global $pdo;
    
    try {
        $sql = "UPDATE user_notifications 
                SET is_read = 1, read_at = NOW() 
                WHERE notification_id = :notification_id AND user_id = :user_id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':notification_id' => $notificationId,
            ':user_id' => $userId
        ]);
        
        return $stmt->rowCount() > 0;
        
    } catch (PDOException $e) {
        error_log("Mark notification as read error: " . $e->getMessage());
        return false;
    }
}

function markAllNotificationsAsRead($userId) {
    global $pdo;
    
    try {
        $sql = "UPDATE user_notifications 
                SET is_read = 1, read_at = NOW() 
                WHERE user_id = :user_id AND is_read = 0";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        
        return $stmt->rowCount();
        
    } catch (PDOException $e) {
        error_log("Mark all notifications as read error: " . $e->getMessage());
        return false;
    }
}

function deleteNotification($notificationId, $userId) {
    global $pdo;
    
    try {
        $sql = "DELETE FROM user_notifications 
                WHERE notification_id = :notification_id AND user_id = :user_id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':notification_id' => $notificationId,
            ':user_id' => $userId
        ]);
        
        return $stmt->rowCount() > 0;
        
    } catch (PDOException $e) {
        error_log("Delete notification error: " . $e->getMessage());
        return false;
    }
}

function getUnreadNotificationCount($userId) {
    global $pdo;
    
    try {
        $sql = "SELECT COUNT(*) as unread_count 
                FROM user_notifications 
                WHERE user_id = :user_id AND is_read = 0";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['unread_count'] ?? 0;
        
    } catch (PDOException $e) {
        error_log("Get unread count error: " . $e->getMessage());
        return 0;
    }
}

// Main API handler
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

// Get user ID from Authorization header or input
$userId = $input['user_id'] ?? $_GET['user_id'] ?? null;

if (!$userId) {
    echo json_encode([
        'status' => 'error',
        'message' => 'User ID is required',
        'data' => null
    ]);
    exit;
}

switch ($method) {
    case 'GET':
        $action = $_GET['action'] ?? 'list';
        
        switch ($action) {
            case 'list':
                $limit = $_GET['limit'] ?? 20;
                $offset = $_GET['offset'] ?? 0;
                
                $notifications = getUserNotifications($userId, $limit, $offset);
                $unreadCount = getUnreadNotificationCount($userId);
                
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Notifications retrieved successfully',
                    'data' => [
                        'notifications' => $notifications,
                        'unread_count' => $unreadCount
                    ]
                ]);
                break;
                
            case 'unread_count':
                $unreadCount = getUnreadNotificationCount($userId);
                
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Unread count retrieved successfully',
                    'data' => ['unread_count' => $unreadCount]
                ]);
                break;
                
            default:
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Invalid action',
                    'data' => null
                ]);
                break;
        }
        break;
        
    case 'POST':
        $action = $input['action'] ?? 'create';
        
        switch ($action) {
            case 'create':
                $title = $input['title'] ?? '';
                $message = $input['message'] ?? '';
                $type = $input['type'] ?? 'info';
                
                if (empty($title) || empty($message)) {
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Title and message are required',
                        'data' => null
                    ]);
                    exit;
                }
                
                $notificationId = createNotification($userId, $title, $message, $type);
                
                if ($notificationId) {
                    echo json_encode([
                        'status' => 'success',
                        'message' => 'Notification created successfully',
                        'data' => ['notification_id' => $notificationId]
                    ]);
                } else {
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Failed to create notification',
                        'data' => null
                    ]);
                }
                break;
                
            default:
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Invalid action',
                    'data' => null
                ]);
                break;
        }
        break;
        
    case 'PUT':
        $action = $input['action'] ?? 'mark_read';
        
        switch ($action) {
            case 'mark_read':
                $notificationId = $input['notification_id'] ?? null;
                
                if ($notificationId) {
                    $success = markNotificationAsRead($notificationId, $userId);
                } else {
                    $success = markAllNotificationsAsRead($userId);
                }
                
                if ($success !== false) {
                    echo json_encode([
                        'status' => 'success',
                        'message' => 'Notification(s) marked as read',
                        'data' => ['affected_rows' => $success]
                    ]);
                } else {
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Failed to mark notification(s) as read',
                        'data' => null
                    ]);
                }
                break;
                
            default:
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Invalid action',
                    'data' => null
                ]);
                break;
        }
        break;
        
    case 'DELETE':
        $notificationId = $input['notification_id'] ?? null;
        
        if (!$notificationId) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Notification ID is required',
                'data' => null
            ]);
            exit;
        }
        
        $success = deleteNotification($notificationId, $userId);
        
        if ($success) {
            echo json_encode([
                'status' => 'success',
                'message' => 'Notification deleted successfully',
                'data' => null
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to delete notification',
                'data' => null
            ]);
        }
        break;
        
    default:
        echo json_encode([
            'status' => 'error',
            'message' => 'Method not allowed',
            'data' => null
        ]);
        break;
}
?>

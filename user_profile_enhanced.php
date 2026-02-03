<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'db.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

// Get user ID from query parameter, Authorization header, or input
$user_id = null;
if (isset($_GET['user_id'])) {
    $user_id = (int)$_GET['user_id'];
} elseif (isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $auth_header = $_SERVER['HTTP_AUTHORIZATION'];
    if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
        $token = $matches[1];
        // In a real app, you'd validate the JWT token here
        // For now, we'll extract user_id from token or use a default
        $user_id = 1; // Default for demo
    }
} elseif (isset($input['user_id'])) {
    $user_id = $input['user_id'];
}

if (!$user_id) {
    // For development, default to user ID 1 if no user_id provided
    $user_id = 1;
}

switch ($method) {
    case 'GET':
        getUserProfile($conn, $user_id);
        break;
    case 'PUT':
        updateUserProfile($conn, $user_id, $input);
        break;
    case 'POST':
        if (isset($input['action'])) {
            switch ($input['action']) {
                case 'update_avatar':
                    updateUserAvatar($conn, $user_id, $input);
                    break;
                case 'get_statistics':
                    getUserStatistics($conn, $user_id);
                    break;
                default:
                    http_response_code(400);
                    echo json_encode(['error' => 'Invalid action']);
            }
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Action required']);
        }
        break;
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}

function getUserProfile($conn, $user_id) {
    try {
        $stmt = $conn->prepare("
            SELECT u.*, us.theme_preference, us.language_preference, us.font_size,
                   us.notifications_enabled, us.email_notifications, us.push_notifications,
                   us.sound_enabled, us.vibration_enabled,
                   np.story_generation, np.new_features, np.community_updates,
                   np.quiet_hours_enabled, np.quiet_hours_start, np.quiet_hours_end
            FROM users u
            LEFT JOIN user_settings us ON u.id = us.user_id
            LEFT JOIN notification_preferences np ON u.id = np.user_id
            WHERE u.id = ? AND u.is_active = TRUE
        ");
        
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($user = $result->fetch_assoc()) {
            // Remove sensitive data
            unset($user['password']);
            
            // Convert numeric boolean fields to actual booleans
            $user['is_active'] = (bool)$user['is_active'];
            $user['notifications_enabled'] = isset($user['notifications_enabled']) ? (bool)$user['notifications_enabled'] : true;
            $user['email_notifications'] = isset($user['email_notifications']) ? (bool)$user['email_notifications'] : true;
            $user['push_notifications'] = isset($user['push_notifications']) ? (bool)$user['push_notifications'] : true;
            $user['sound_enabled'] = isset($user['sound_enabled']) ? (bool)$user['sound_enabled'] : true;
            $user['vibration_enabled'] = isset($user['vibration_enabled']) ? (bool)$user['vibration_enabled'] : true;
            
            // Convert numeric fields to proper integers
            $user['id'] = (int)$user['id'];
            
            // Get user statistics
            $stats = getUserStatisticsData($conn, $user_id);
            
            // Format join date
            $user['join_date_formatted'] = date('M Y', strtotime($user['join_date']));
            
            // Format response to match Android UserProfile model
            $response = [
                'status' => 'success',
                'message' => 'Profile loaded successfully',
                'data' => [
                    'user' => $user,
                    'stats' => [
                        'total_stories' => (int)$stats['stories_created'],
                        'total_favorites' => (int)$stats['favorites_count'],
                        'stories_this_week' => 0, // Can be calculated if needed
                        'stories_this_month' => 0, // Can be calculated if needed
                        'total_views' => 0 // Can be calculated if needed
                    ]
                ]
            ];
            
            echo json_encode($response);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'User not found']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}

function updateUserProfile($conn, $user_id, $data) {
    try {
        $conn->begin_transaction();
        
        // Update user basic info
        if (isset($data['full_name']) || isset($data['email']) || isset($data['bio'])) {
            $updates = [];
            $params = [];
            $types = "";
            
            if (isset($data['full_name'])) {
                $updates[] = "full_name = ?";
                $params[] = $data['full_name'];
                $types .= "s";
            }
            
            if (isset($data['email'])) {
                $updates[] = "email = ?";
                $params[] = $data['email'];
                $types .= "s";
            }
            
            if (isset($data['bio'])) {
                $updates[] = "bio = ?";
                $params[] = $data['bio'];
                $types .= "s";
            }
            
            $params[] = $user_id;
            $types .= "i";
            
            $stmt = $conn->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?");
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
        }
        
        // Update user settings
        if (isset($data['settings'])) {
            $settings = $data['settings'];
            $stmt = $conn->prepare("
                INSERT INTO user_settings (user_id, theme_preference, language_preference, font_size,
                                         notifications_enabled, email_notifications, push_notifications,
                                         sound_enabled, vibration_enabled)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                theme_preference = VALUES(theme_preference),
                language_preference = VALUES(language_preference),
                font_size = VALUES(font_size),
                notifications_enabled = VALUES(notifications_enabled),
                email_notifications = VALUES(email_notifications),
                push_notifications = VALUES(push_notifications),
                sound_enabled = VALUES(sound_enabled),
                vibration_enabled = VALUES(vibration_enabled)
            ");
            
            $stmt->bind_param("issiiiiii", 
                $user_id,
                $settings['theme_preference'] ?? 'system',
                $settings['language_preference'] ?? 'en',
                $settings['font_size'] ?? 'medium',
                $settings['notifications_enabled'] ?? true,
                $settings['email_notifications'] ?? true,
                $settings['push_notifications'] ?? true,
                $settings['sound_enabled'] ?? true,
                $settings['vibration_enabled'] ?? true
            );
            $stmt->execute();
        }
        
        // Update notification preferences
        if (isset($data['notifications'])) {
            $notifications = $data['notifications'];
            $stmt = $conn->prepare("
                INSERT INTO notification_preferences (user_id, story_generation, new_features, community_updates,
                                                    quiet_hours_enabled, quiet_hours_start, quiet_hours_end)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                story_generation = VALUES(story_generation),
                new_features = VALUES(new_features),
                community_updates = VALUES(community_updates),
                quiet_hours_enabled = VALUES(quiet_hours_enabled),
                quiet_hours_start = VALUES(quiet_hours_start),
                quiet_hours_end = VALUES(quiet_hours_end)
            ");
            
            $stmt->bind_param("iiiiiss",
                $user_id,
                $notifications['story_generation'] ?? true,
                $notifications['new_features'] ?? true,
                $notifications['community_updates'] ?? false,
                $notifications['quiet_hours_enabled'] ?? false,
                $notifications['quiet_hours_start'] ?? '22:00:00',
                $notifications['quiet_hours_end'] ?? '07:00:00'
            );
            $stmt->execute();
        }
        
        $conn->commit();
        
        // Log activity
        logUserActivity($conn, $user_id, 'profile_updated', $data);
        
        echo json_encode([
            'success' => true,
            'message' => 'Profile updated successfully'
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Update failed: ' . $e->getMessage()]);
    }
}

function updateUserAvatar($conn, $user_id, $data) {
    try {
        if (!isset($data['avatar_url'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Avatar URL required']);
            return;
        }
        
        $stmt = $conn->prepare("UPDATE users SET avatar_url = ? WHERE id = ?");
        $stmt->bind_param("si", $data['avatar_url'], $user_id);
        $stmt->execute();
        
        echo json_encode([
            'success' => true,
            'message' => 'Avatar updated successfully',
            'avatar_url' => $data['avatar_url']
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Avatar update failed: ' . $e->getMessage()]);
    }
}

function getUserStatistics($conn, $user_id) {
    $stats = getUserStatisticsData($conn, $user_id);
    echo json_encode([
        'success' => true,
        'statistics' => $stats
    ]);
}

function getUserStatisticsData($conn, $user_id) {
    $stats = [];
    
    // Stories created
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM ai_stories WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['stories_created'] = $result->fetch_assoc()['count'];
    
    // Favorites count
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM user_favorites WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['favorites_count'] = $result->fetch_assoc()['count'];
    
    // Days active (based on activity log)
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT DATE(created_at)) as days 
        FROM user_activity_log 
        WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['days_active'] = $result->fetch_assoc()['days'];
    
    // Shared stories count
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM user_activity_log 
        WHERE user_id = ? AND activity_type = 'story_shared'
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['shared_stories'] = $result->fetch_assoc()['count'];
    
    return $stats;
}

function logUserActivity($conn, $user_id, $activity_type, $activity_data = null) {
    try {
        $stmt = $conn->prepare("
            INSERT INTO user_activity_log (user_id, activity_type, activity_data, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?)
        ");
        
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;
        $data_json = $activity_data ? json_encode($activity_data) : null;
        
        $stmt->bind_param("issss", $user_id, $activity_type, $data_json, $ip_address, $user_agent);
        $stmt->execute();
    } catch (Exception $e) {
        // Log activity errors silently
        error_log("Activity logging failed: " . $e->getMessage());
    }
}
?>

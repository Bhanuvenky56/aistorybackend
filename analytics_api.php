<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

function getUserStats($userId) {
    global $pdo;
    
    try {
        $sql = "SELECT 
                    COUNT(s.story_id) as total_stories,
                    COUNT(CASE WHEN s.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as stories_this_week,
                    COUNT(CASE WHEN s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as stories_this_month,
                    AVG(s.average_rating) as avg_story_rating,
                    SUM(s.view_count) as total_views,
                    SUM(s.share_count) as total_shares,
                    COUNT(f.favorite_id) as total_favorites_received
                FROM users u
                LEFT JOIN ai_stories s ON u.user_id = s.user_id
                LEFT JOIN user_favorites f ON s.story_id = f.story_id
                WHERE u.user_id = :user_id
                GROUP BY u.user_id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Get user stats error: " . $e->getMessage());
        return null;
    }
}

function getStoryAnalytics($storyId, $userId) {
    global $pdo;
    
    try {
        $sql = "SELECT 
                    s.*,
                    COUNT(DISTINCT sr.rating_id) as rating_count,
                    AVG(sr.rating) as average_rating,
                    COUNT(DISTINCT sc.comment_id) as comment_count,
                    COUNT(DISTINCT f.favorite_id) as favorite_count
                FROM ai_stories s
                LEFT JOIN story_ratings sr ON s.story_id = sr.story_id
                LEFT JOIN story_comments sc ON s.story_id = sc.story_id AND sc.is_deleted = 0
                LEFT JOIN user_favorites f ON s.story_id = f.story_id
                WHERE s.story_id = :story_id AND s.user_id = :user_id
                GROUP BY s.story_id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':story_id' => $storyId, ':user_id' => $userId]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Get story analytics error: " . $e->getMessage());
        return null;
    }
}

function getGenrePopularity($userId = null, $days = 30) {
    global $pdo;
    
    try {
        $sql = "SELECT 
                    genre,
                    COUNT(*) as story_count,
                    AVG(average_rating) as avg_rating,
                    SUM(view_count) as total_views
                FROM ai_stories 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)";
        
        $params = [':days' => $days];
        
        if ($userId) {
            $sql .= " AND user_id = :user_id";
            $params[':user_id'] = $userId;
        }
        
        $sql .= " GROUP BY genre ORDER BY story_count DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Get genre popularity error: " . $e->getMessage());
        return [];
    }
}

function getActivityTimeline($userId, $days = 30) {
    global $pdo;
    
    try {
        $sql = "SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as stories_created
                FROM ai_stories 
                WHERE user_id = :user_id 
                AND created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
                GROUP BY DATE(created_at)
                ORDER BY date DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId, ':days' => $days]);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Get activity timeline error: " . $e->getMessage());
        return [];
    }
}

function getTopStories($userId = null, $limit = 10, $period = 'all') {
    global $pdo;
    
    try {
        $sql = "SELECT 
                    s.*,
                    u.name as author_name,
                    (s.view_count * 1 + s.share_count * 2 + s.rating_count * 3) as popularity_score
                FROM ai_stories s
                JOIN users u ON s.user_id = u.user_id
                WHERE 1=1";
        
        $params = [];
        
        if ($userId) {
            $sql .= " AND s.user_id = :user_id";
            $params[':user_id'] = $userId;
        }
        
        if ($period !== 'all') {
            $days = match($period) {
                'week' => 7,
                'month' => 30,
                'year' => 365,
                default => 30
            };
            $sql .= " AND s.created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)";
            $params[':days'] = $days;
        }
        
        $sql .= " ORDER BY popularity_score DESC LIMIT :limit";
        $params[':limit'] = $limit;
        
        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Get top stories error: " . $e->getMessage());
        return [];
    }
}

function getEngagementMetrics($userId, $days = 30) {
    global $pdo;
    
    try {
        $sql = "SELECT 
                    COUNT(DISTINCT s.story_id) as stories_created,
                    COUNT(DISTINCT f.favorite_id) as favorites_given,
                    COUNT(DISTINCT sr.rating_id) as ratings_given,
                    COUNT(DISTINCT sc.comment_id) as comments_made,
                    COUNT(DISTINCT n.notification_id) as notifications_received
                FROM users u
                LEFT JOIN ai_stories s ON u.user_id = s.user_id AND s.created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
                LEFT JOIN user_favorites f ON u.user_id = f.user_id AND f.created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
                LEFT JOIN story_ratings sr ON u.user_id = sr.user_id AND sr.created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
                LEFT JOIN story_comments sc ON u.user_id = sc.user_id AND sc.created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
                LEFT JOIN user_notifications n ON u.user_id = n.user_id AND n.created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
                WHERE u.user_id = :user_id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId, ':days' => $days]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Get engagement metrics error: " . $e->getMessage());
        return null;
    }
}

function getSystemStats() {
    global $pdo;
    
    try {
        $sql = "SELECT 
                    (SELECT COUNT(*) FROM users) as total_users,
                    (SELECT COUNT(*) FROM ai_stories) as total_stories,
                    (SELECT COUNT(*) FROM ai_stories WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as stories_today,
                    (SELECT COUNT(*) FROM ai_stories WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) as stories_this_week,
                    (SELECT AVG(average_rating) FROM ai_stories WHERE average_rating > 0) as avg_story_rating,
                    (SELECT COUNT(*) FROM user_favorites) as total_favorites,
                    (SELECT COUNT(*) FROM story_ratings) as total_ratings";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Get system stats error: " . $e->getMessage());
        return null;
    }
}

// Main API handler
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'GET':
        $action = $_GET['action'] ?? 'user_stats';
        
        switch ($action) {
            case 'user_stats':
                $userId = $_GET['user_id'] ?? null;
                
                if (!$userId) {
                    sendResponse('error', 'User ID is required', null, 400);
                }
                
                $stats = getUserStats($userId);
                
                if ($stats) {
                    sendResponse('success', 'User stats retrieved successfully', $stats);
                } else {
                    sendResponse('error', 'Failed to retrieve user stats', null, 500);
                }
                break;
                
            case 'story_analytics':
                $storyId = $_GET['story_id'] ?? null;
                $userId = $_GET['user_id'] ?? null;
                
                if (!$storyId || !$userId) {
                    sendResponse('error', 'Story ID and User ID are required', null, 400);
                }
                
                $analytics = getStoryAnalytics($storyId, $userId);
                
                if ($analytics) {
                    sendResponse('success', 'Story analytics retrieved successfully', $analytics);
                } else {
                    sendResponse('error', 'Story not found or access denied', null, 404);
                }
                break;
                
            case 'genre_popularity':
                $userId = $_GET['user_id'] ?? null;
                $days = (int)($_GET['days'] ?? 30);
                
                $genreStats = getGenrePopularity($userId, $days);
                
                sendResponse('success', 'Genre popularity retrieved successfully', $genreStats);
                break;
                
            case 'activity_timeline':
                $userId = $_GET['user_id'] ?? null;
                $days = (int)($_GET['days'] ?? 30);
                
                if (!$userId) {
                    sendResponse('error', 'User ID is required', null, 400);
                }
                
                $timeline = getActivityTimeline($userId, $days);
                
                sendResponse('success', 'Activity timeline retrieved successfully', $timeline);
                break;
                
            case 'top_stories':
                $userId = $_GET['user_id'] ?? null;
                $limit = (int)($_GET['limit'] ?? 10);
                $period = $_GET['period'] ?? 'all';
                
                $topStories = getTopStories($userId, $limit, $period);
                
                sendResponse('success', 'Top stories retrieved successfully', $topStories);
                break;
                
            case 'engagement_metrics':
                $userId = $_GET['user_id'] ?? null;
                $days = (int)($_GET['days'] ?? 30);
                
                if (!$userId) {
                    sendResponse('error', 'User ID is required', null, 400);
                }
                
                $metrics = getEngagementMetrics($userId, $days);
                
                if ($metrics) {
                    sendResponse('success', 'Engagement metrics retrieved successfully', $metrics);
                } else {
                    sendResponse('error', 'Failed to retrieve engagement metrics', null, 500);
                }
                break;
                
            case 'system_stats':
                $stats = getSystemStats();
                
                if ($stats) {
                    sendResponse('success', 'System stats retrieved successfully', $stats);
                } else {
                    sendResponse('error', 'Failed to retrieve system stats', null, 500);
                }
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

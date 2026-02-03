<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

// Get user ID from Authorization header or input
$user_id = getUserIdFromAuth();

if (!$user_id) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized - User ID required']);
    exit;
}

switch ($method) {
    case 'GET':
        if (isset($_GET['action'])) {
            switch ($_GET['action']) {
                case 'list':
                    getUserStories($conn, $user_id, $_GET);
                    break;
                case 'get':
                    getStoryById($conn, $_GET['story_id'], $user_id);
                    break;
                case 'favorites':
                    getFavoriteStories($conn, $user_id, $_GET);
                    break;
                case 'recent':
                    getRecentStories($conn, $user_id, $_GET);
                    break;
                case 'drafts':
                    getDraftStories($conn, $user_id, $_GET);
                    break;
                case 'by_genre':
                    getStoriesByGenre($conn, $user_id, $_GET['genre'], $_GET);
                    break;
                case 'analytics':
                    getStoryAnalytics($conn, $user_id, $_GET['story_id']);
                    break;
                default:
                    getUserStories($conn, $user_id, $_GET);
            }
        } else {
            getUserStories($conn, $user_id, $_GET);
        }
        break;
    case 'POST':
        if (isset($input['action'])) {
            switch ($input['action']) {
                case 'create':
                    createStory($conn, $user_id, $input);
                    break;
                case 'generate':
                    generateStoryFromImage($conn, $user_id, $input);
                    break;
                case 'regenerate':
                    regenerateStory($conn, $user_id, $input);
                    break;
                case 'toggle_favorite':
                    toggleFavorite($conn, $user_id, $input['story_id']);
                    break;
                case 'share':
                    shareStory($conn, $user_id, $input);
                    break;
                default:
                    createStory($conn, $user_id, $input);
            }
        } else {
            createStory($conn, $user_id, $input);
        }
        break;
    case 'PUT':
        if (isset($input['story_id'])) {
            updateStory($conn, $user_id, $input['story_id'], $input);
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Story ID required']);
        }
        break;
    case 'DELETE':
        if (isset($input['story_id'])) {
            deleteStory($conn, $user_id, $input['story_id']);
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Story ID required']);
        }
        break;
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}

function getUserStories($conn, $user_id, $params = []) {
    try {
        $page = isset($params['page']) ? (int)$params['page'] : 1;
        $limit = isset($params['limit']) ? (int)$params['limit'] : 10;
        $offset = ($page - 1) * $limit;
        
        $where_conditions = ["s.user_id = ?"];
        $bind_params = [$user_id];
        $bind_types = "i";
        
        // Add filters
        if (isset($params['genre']) && !empty($params['genre'])) {
            $where_conditions[] = "s.genre = ?";
            $bind_params[] = $params['genre'];
            $bind_types .= "s";
        }
        
        if (isset($params['search']) && !empty($params['search'])) {
            $where_conditions[] = "(s.title LIKE ? OR s.story_content LIKE ?)";
            $search_term = '%' . $params['search'] . '%';
            $bind_params[] = $search_term;
            $bind_params[] = $search_term;
            $bind_types .= "ss";
        }
        
        if (isset($params['status'])) {
            $where_conditions[] = "s.status = ?";
            $bind_params[] = $params['status'];
            $bind_types .= "s";
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        // Get total count
        $count_stmt = $conn->prepare("
            SELECT COUNT(*) as total 
            FROM ai_stories s 
            WHERE $where_clause
        ");
        $count_stmt->bind_param($bind_types, ...$bind_params);
        $count_stmt->execute();
        $total = $count_stmt->get_result()->fetch_assoc()['total'];
        
        // Get stories with pagination
        $stmt = $conn->prepare("
            SELECT s.*, 
                   CASE WHEN f.id IS NOT NULL THEN 1 ELSE 0 END as is_favorited,
                   sa.view_count, sa.share_count, sa.like_count,
                   TIMESTAMPDIFF(MINUTE, s.created_at, NOW()) as minutes_ago
            FROM ai_stories s
            LEFT JOIN user_favorites f ON s.id = f.story_id AND f.user_id = ?
            LEFT JOIN story_analytics sa ON s.id = sa.story_id AND sa.user_id = ?
            WHERE $where_clause
            ORDER BY s.created_at DESC
            LIMIT ? OFFSET ?
        ");
        
        $final_params = array_merge([$user_id, $user_id], $bind_params, [$limit, $offset]);
        $final_types = "ii" . $bind_types . "ii";
        
        $stmt->bind_param($final_types, ...$final_params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $stories = [];
        while ($row = $result->fetch_assoc()) {
            $row['character_names'] = json_decode($row['character_names'], true);
            $row['tags'] = json_decode($row['tags'], true);
            $row['created_at_formatted'] = formatTimeAgo($row['minutes_ago']);
            $row['read_time'] = calculateReadTime($row['word_count']);
            $stories[] = $row;
        }
        
        echo json_encode([
            'success' => true,
            'stories' => $stories,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => ceil($total / $limit),
                'total_items' => $total,
                'items_per_page' => $limit
            ]
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}

function generateStoryFromImage($conn, $user_id, $data) {
    try {
        if (!isset($data['image_data']) && !isset($data['image_url'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Image data or URL required']);
            return;
        }
        
        // Simulate AI story generation process
        $story_data = [
            'title' => $data['title'] ?? 'AI Generated Story',
            'genre' => $data['genre'] ?? 'Fantasy',
            'story_content' => generateAIStoryContent($data),
            'story_length' => $data['story_length'] ?? 'medium',
            'writing_style' => $data['writing_style'] ?? 'descriptive',
            'tone' => $data['tone'] ?? 'mysterious',
            'character_names' => $data['character_names'] ?? [],
            'image_url' => $data['image_url'] ?? null,
            'image_data' => $data['image_data'] ?? null,
            'status' => 'completed'
        ];
        
        $story_id = createStoryRecord($conn, $user_id, $story_data);
        
        // Log activity
        logUserActivity($conn, $user_id, 'story_generated', [
            'story_id' => $story_id,
            'genre' => $story_data['genre'],
            'method' => 'image_upload'
        ]);
        
        echo json_encode([
            'success' => true,
            'story_id' => $story_id,
            'story' => array_merge($story_data, ['id' => $story_id]),
            'message' => 'Story generated successfully'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Story generation failed: ' . $e->getMessage()]);
    }
}

function createStoryRecord($conn, $user_id, $data) {
    $stmt = $conn->prepare("
        INSERT INTO ai_stories (user_id, title, genre, story_content, story_length, 
                              writing_style, tone, character_names, image_url, 
                              image_data, word_count, tags, status, is_public)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $character_names = isset($data['character_names']) ? json_encode($data['character_names']) : null;
    $tags = isset($data['tags']) ? json_encode($data['tags']) : null;
    $word_count = str_word_count($data['story_content']);
    
    $stmt->bind_param("isssssssssissi",
        $user_id,
        $data['title'],
        $data['genre'],
        $data['story_content'],
        $data['story_length'] ?? 'medium',
        $data['writing_style'] ?? 'descriptive',
        $data['tone'] ?? 'neutral',
        $character_names,
        $data['image_url'] ?? null,
        $data['image_data'] ?? null,
        $word_count,
        $tags,
        $data['status'] ?? 'completed',
        $data['is_public'] ?? false
    );
    
    $stmt->execute();
    return $conn->insert_id;
}

function generateAIStoryContent($data) {
    // Simulate AI story generation based on image and parameters
    $templates = [
        'fantasy' => "In a realm where magic flows like rivers and ancient trees whisper secrets of forgotten times, a young adventurer discovered a hidden path that would change their destiny forever. The mystical elements in the image revealed a world of wonder and danger, where every shadow held a secret and every light promised adventure.",
        'sci-fi' => "In the year 2157, aboard a distant space station, Captain {character} received a mysterious signal from an unknown galaxy. The advanced technology visible in the image suggested a civilization far beyond human understanding, with sleek designs and otherworldly architecture that defied conventional physics.",
        'mystery' => "Detective {character} arrived at the scene where nothing was as it seemed. The image revealed clues that had been overlooked by others - subtle details that would unravel a conspiracy spanning decades. Every element in the photograph told a story of deception and hidden truths.",
        'romance' => "In the charming setting captured in this image, two souls were destined to meet. The romantic atmosphere, with its soft lighting and intimate details, created the perfect backdrop for a love story that would transcend time and circumstance.",
        'horror' => "The image revealed something that should have remained hidden. In the shadows and corners of the photograph, malevolent forces stirred, waiting for the perfect moment to emerge and terrorize the unsuspecting. The very air seemed to whisper warnings of ancient evils.",
        'adventure' => "The scene in the image called out to brave hearts and adventurous spirits. Hidden treasures, dangerous quests, and legendary artifacts awaited those bold enough to answer the call. Every detail in the photograph hinted at epic journeys and heroic deeds."
    ];
    
    $genre = strtolower($data['genre'] ?? 'fantasy');
    $base_story = $templates[$genre] ?? $templates['fantasy'];
    
    // Replace character placeholders
    if (isset($data['character_names']) && !empty($data['character_names'])) {
        $character = $data['character_names'][0];
        $base_story = str_replace('{character}', $character, $base_story);
    }
    
    // Extend story based on length
    $length = $data['story_length'] ?? 'medium';
    switch ($length) {
        case 'short':
            return $base_story;
        case 'long':
            return $base_story . "\n\nAs the adventure unfolded, new challenges emerged that would test every skill and courage our heroes possessed. The journey ahead promised both triumph and tragedy, with unexpected allies and dangerous enemies waiting around every corner. The fate of entire worlds hung in the balance, and only through determination and wisdom could the ultimate goal be achieved.";
        default: // medium
            return $base_story . "\n\nThe adventure had only just begun, and already the stakes were higher than anyone could have imagined. With courage in their hearts and determination in their souls, our heroes prepared for the challenges that lay ahead.";
    }
}

function toggleFavorite($conn, $user_id, $story_id) {
    try {
        // Check if already favorited
        $check_stmt = $conn->prepare("SELECT id FROM user_favorites WHERE user_id = ? AND story_id = ?");
        $check_stmt->bind_param("ii", $user_id, $story_id);
        $check_stmt->execute();
        $exists = $check_stmt->get_result()->fetch_assoc();
        
        if ($exists) {
            // Remove from favorites
            $stmt = $conn->prepare("DELETE FROM user_favorites WHERE user_id = ? AND story_id = ?");
            $stmt->bind_param("ii", $user_id, $story_id);
            $stmt->execute();
            $is_favorite = false;
        } else {
            // Add to favorites
            $stmt = $conn->prepare("INSERT INTO user_favorites (user_id, story_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $user_id, $story_id);
            $stmt->execute();
            $is_favorite = true;
        }
        
        echo json_encode([
            'success' => true,
            'is_favorite' => $is_favorite,
            'message' => $is_favorite ? 'Added to favorites' : 'Removed from favorites'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to toggle favorite: ' . $e->getMessage()]);
    }
}

function getFavoriteStories($conn, $user_id, $params = []) {
    try {
        $page = isset($params['page']) ? (int)$params['page'] : 1;
        $limit = isset($params['limit']) ? (int)$params['limit'] : 10;
        $offset = ($page - 1) * $limit;
        
        $stmt = $conn->prepare("
            SELECT s.*, sa.view_count, sa.share_count, sa.like_count,
                   TIMESTAMPDIFF(MINUTE, s.created_at, NOW()) as minutes_ago
            FROM ai_stories s
            INNER JOIN user_favorites f ON s.id = f.story_id
            LEFT JOIN story_analytics sa ON s.id = sa.story_id AND sa.user_id = ?
            WHERE f.user_id = ?
            ORDER BY f.created_at DESC
            LIMIT ? OFFSET ?
        ");
        
        $stmt->bind_param("iiii", $user_id, $user_id, $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $stories = [];
        while ($row = $result->fetch_assoc()) {
            $row['character_names'] = json_decode($row['character_names'], true);
            $row['tags'] = json_decode($row['tags'], true);
            $row['is_favorited'] = 1;
            $row['created_at_formatted'] = formatTimeAgo($row['minutes_ago']);
            $row['read_time'] = calculateReadTime($row['word_count']);
            $stories[] = $row;
        }
        
        echo json_encode([
            'success' => true,
            'stories' => $stories
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}

function getDraftStories($conn, $user_id, $params = []) {
    try {
        $stmt = $conn->prepare("
            SELECT s.*, 
                   TIMESTAMPDIFF(MINUTE, s.updated_at, NOW()) as minutes_ago
            FROM ai_stories s
            WHERE s.user_id = ? AND s.status = 'draft'
            ORDER BY s.updated_at DESC
        ");
        
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $stories = [];
        while ($row = $result->fetch_assoc()) {
            $row['character_names'] = json_decode($row['character_names'], true);
            $row['tags'] = json_decode($row['tags'], true);
            $row['created_at_formatted'] = formatTimeAgo($row['minutes_ago']);
            $row['read_time'] = calculateReadTime($row['word_count']);
            $stories[] = $row;
        }
        
        echo json_encode([
            'success' => true,
            'stories' => $stories
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}

// Helper functions
function getUserIdFromAuth() {
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $auth_header = $_SERVER['HTTP_AUTHORIZATION'];
        if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
            // In production, validate JWT token here
            return 1; // Default for demo
        }
    }
    return isset($_POST['user_id']) ? $_POST['user_id'] : (isset($_GET['user_id']) ? $_GET['user_id'] : null);
}

function formatTimeAgo($minutes) {
    if ($minutes < 60) {
        return $minutes . ' minutes ago';
    } elseif ($minutes < 1440) {
        $hours = floor($minutes / 60);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } else {
        $days = floor($minutes / 1440);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    }
}

function calculateReadTime($word_count) {
    $minutes = ceil($word_count / 200); // Average reading speed
    return $minutes . ' min read';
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
        error_log("Activity logging failed: " . $e->getMessage());
    }
}
?>

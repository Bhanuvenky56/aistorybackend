<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

function searchStories($query, $filters = []) {
    global $pdo;
    
    try {
        $sql = "SELECT s.*, u.name as author_name 
                FROM ai_stories s 
                JOIN users u ON s.user_id = u.user_id 
                WHERE s.story_content LIKE :query 
                OR s.genre LIKE :query 
                OR s.story_title LIKE :query";
        
        $params = [':query' => "%$query%"];
        
        // Add filters
        if (!empty($filters['genre'])) {
            $sql .= " AND s.genre = :genre";
            $params[':genre'] = $filters['genre'];
        }
        
        if (!empty($filters['user_id'])) {
            $sql .= " AND s.user_id = :user_id";
            $params[':user_id'] = $filters['user_id'];
        }
        
        $sql .= " ORDER BY s.created_at DESC LIMIT 20";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Search stories error: " . $e->getMessage());
        return [];
    }
}

function searchTemplates($query) {
    // Search in story assets templates
    $templates = [];
    $genres = ['fantasy', 'sci-fi', 'mystery', 'romance', 'horror'];
    
    foreach ($genres as $genre) {
        $templateFile = "../story-assets/$genre/story_templates.json";
        if (file_exists($templateFile)) {
            $genreTemplates = json_decode(file_get_contents($templateFile), true);
            
            if (isset($genreTemplates["{$genre}_templates"])) {
                foreach ($genreTemplates["{$genre}_templates"] as $template) {
                    if (stripos($template['name'], $query) !== false || 
                        stripos($template['description'], $query) !== false) {
                        $template['genre'] = $genre;
                        $templates[] = $template;
                    }
                }
            }
        }
    }
    
    return $templates;
}

function searchUsers($query) {
    global $pdo;
    
    try {
        $sql = "SELECT user_id, name, email, created_at 
                FROM users 
                WHERE name LIKE :query 
                OR email LIKE :query 
                LIMIT 10";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':query' => "%$query%"]);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Search users error: " . $e->getMessage());
        return [];
    }
}

// Main API handler
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'GET':
        $query = $_GET['query'] ?? '';
        $type = $_GET['type'] ?? 'all'; // all, stories, templates, users
        $filters = $_GET['filters'] ?? [];
        
        if (empty($query)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Search query is required',
                'data' => null
            ]);
            exit;
        }
        
        $results = [];
        
        switch ($type) {
            case 'stories':
                $results['stories'] = searchStories($query, $filters);
                break;
                
            case 'templates':
                $results['templates'] = searchTemplates($query);
                break;
                
            case 'users':
                $results['users'] = searchUsers($query);
                break;
                
            case 'all':
            default:
                $results['stories'] = searchStories($query, $filters);
                $results['templates'] = searchTemplates($query);
                $results['users'] = searchUsers($query);
                break;
        }
        
        echo json_encode([
            'status' => 'success',
            'message' => 'Search completed successfully',
            'data' => $results
        ]);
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

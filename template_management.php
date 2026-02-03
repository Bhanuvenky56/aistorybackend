<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

function getTemplatesByCategory($category = null, $search = null, $page = 1, $limit = 20) {
    $templates = [];
    $genres = $category ? [$category] : ['fantasy', 'sci-fi', 'mystery', 'romance', 'horror'];
    
    foreach ($genres as $genre) {
        $templateFile = "../story-assets/$genre/story_templates.json";
        if (file_exists($templateFile)) {
            $genreTemplates = json_decode(file_get_contents($templateFile), true);
            
            if (isset($genreTemplates["{$genre}_templates"])) {
                foreach ($genreTemplates["{$genre}_templates"] as $template) {
                    $template['genre'] = $genre;
                    $template['category'] = ucfirst($genre);
                    
                    // Add search filter
                    if ($search && 
                        stripos($template['name'], $search) === false && 
                        stripos($template['description'], $search) === false) {
                        continue;
                    }
                    
                    $templates[] = $template;
                }
            }
        }
    }
    
    // Add pagination
    $offset = ($page - 1) * $limit;
    return array_slice($templates, $offset, $limit);
}

function getTemplateById($templateId, $genre) {
    $templateFile = "../story-assets/$genre/story_templates.json";
    if (file_exists($templateFile)) {
        $genreTemplates = json_decode(file_get_contents($templateFile), true);
        
        if (isset($genreTemplates["{$genre}_templates"])) {
            foreach ($genreTemplates["{$genre}_templates"] as $template) {
                if ($template['id'] === $templateId) {
                    $template['genre'] = $genre;
                    $template['category'] = ucfirst($genre);
                    return $template;
                }
            }
        }
    }
    
    return null;
}

function getPopularTemplates($limit = 10) {
    global $pdo;
    
    try {
        // Get template usage from database
        $sql = "SELECT template_id, genre, usage_count, average_rating 
                FROM story_templates 
                ORDER BY usage_count DESC, average_rating DESC 
                LIMIT :limit";
        
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        $popularTemplates = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Merge with template data from JSON files
        $templates = [];
        foreach ($popularTemplates as $popular) {
            $template = getTemplateById($popular['template_id'], $popular['genre']);
            if ($template) {
                $template['usage_count'] = $popular['usage_count'];
                $template['average_rating'] = $popular['average_rating'];
                $templates[] = $template;
            }
        }
        
        return $templates;
        
    } catch (PDOException $e) {
        error_log("Get popular templates error: " . $e->getMessage());
        return getTemplatesByCategory(null, null, 1, $limit);
    }
}

function useTemplate($userId, $templateId, $genre, $customizations = []) {
    global $pdo;
    
    try {
        // Get template data
        $template = getTemplateById($templateId, $genre);
        if (!$template) {
            return false;
        }
        
        // Process template with customizations
        $processedTemplate = processTemplateWithCustomizations($template, $customizations);
        
        // Update usage count
        updateTemplateUsage($templateId, $genre);
        
        // Log activity
        logActivity($userId, 'template_used', [
            'template_id' => $templateId,
            'genre' => $genre,
            'customizations' => $customizations
        ]);
        
        return $processedTemplate;
        
    } catch (Exception $e) {
        error_log("Use template error: " . $e->getMessage());
        return false;
    }
}

function processTemplateWithCustomizations($template, $customizations) {
    $processedTemplate = $template;
    
    // Replace placeholders in template
    if (isset($template['template'])) {
        $templateText = $template['template'];
        
        // Replace common placeholders
        $placeholders = [
            '{hero_name}' => $customizations['hero_name'] ?? 'Alex',
            '{setting}' => $customizations['setting'] ?? 'a mystical land',
            '{quest_objective}' => $customizations['quest_objective'] ?? 'save the world',
            '{villain_name}' => $customizations['villain_name'] ?? 'the Dark Lord',
            '{magical_ability}' => $customizations['magical_ability'] ?? 'control the elements',
            '{mentor_name}' => $customizations['mentor_name'] ?? 'the wise sage',
            '{creatures}' => $customizations['creatures'] ?? 'shadow beasts',
            '{magical_item}' => $customizations['magical_item'] ?? 'the Crystal of Power'
        ];
        
        foreach ($placeholders as $placeholder => $value) {
            $templateText = str_replace($placeholder, $value, $templateText);
        }
        
        $processedTemplate['processed_template'] = $templateText;
    }
    
    return $processedTemplate;
}

function updateTemplateUsage($templateId, $genre) {
    global $pdo;
    
    try {
        // Check if template exists in database
        $sql = "SELECT template_id FROM story_templates WHERE template_id = :template_id AND genre = :genre";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':template_id' => $templateId, ':genre' => $genre]);
        
        if ($stmt->rowCount() > 0) {
            // Update usage count
            $sql = "UPDATE story_templates SET usage_count = usage_count + 1 WHERE template_id = :template_id AND genre = :genre";
        } else {
            // Insert new template record
            $sql = "INSERT INTO story_templates (template_id, genre, usage_count, created_at) VALUES (:template_id, :genre, 1, NOW())";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':template_id' => $templateId, ':genre' => $genre]);
        
    } catch (PDOException $e) {
        error_log("Update template usage error: " . $e->getMessage());
    }
}

function rateTemplate($userId, $templateId, $genre, $rating) {
    global $pdo;
    
    try {
        // Validate rating
        if ($rating < 1 || $rating > 5) {
            return false;
        }
        
        // Insert or update rating
        $sql = "INSERT INTO template_ratings (template_id, genre, user_id, rating, created_at) 
                VALUES (:template_id, :genre, :user_id, :rating, NOW())
                ON DUPLICATE KEY UPDATE rating = :rating, updated_at = NOW()";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':template_id' => $templateId,
            ':genre' => $genre,
            ':user_id' => $userId,
            ':rating' => $rating
        ]);
        
        // Update average rating
        updateTemplateAverageRating($templateId, $genre);
        
        // Log activity
        logActivity($userId, 'template_rated', [
            'template_id' => $templateId,
            'genre' => $genre,
            'rating' => $rating
        ]);
        
        return true;
        
    } catch (PDOException $e) {
        error_log("Rate template error: " . $e->getMessage());
        return false;
    }
}

function updateTemplateAverageRating($templateId, $genre) {
    global $pdo;
    
    try {
        $sql = "UPDATE story_templates SET 
                average_rating = (
                    SELECT AVG(rating) FROM template_ratings 
                    WHERE template_id = :template_id AND genre = :genre
                ),
                rating_count = (
                    SELECT COUNT(*) FROM template_ratings 
                    WHERE template_id = :template_id AND genre = :genre
                )
                WHERE template_id = :template_id AND genre = :genre";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':template_id' => $templateId, ':genre' => $genre]);
        
    } catch (PDOException $e) {
        error_log("Update template average rating error: " . $e->getMessage());
    }
}

function getTemplateCategories() {
    return [
        'fantasy' => 'Fantasy',
        'sci-fi' => 'Science Fiction',
        'mystery' => 'Mystery',
        'romance' => 'Romance',
        'horror' => 'Horror'
    ];
}

// Main API handler
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'GET':
        $action = $_GET['action'] ?? 'list';
        
        switch ($action) {
            case 'list':
                $category = $_GET['category'] ?? null;
                $search = $_GET['search'] ?? null;
                $page = (int)($_GET['page'] ?? 1);
                $limit = (int)($_GET['limit'] ?? 20);
                
                $templates = getTemplatesByCategory($category, $search, $page, $limit);
                
                sendResponse('success', 'Templates retrieved successfully', [
                    'templates' => $templates,
                    'page' => $page,
                    'limit' => $limit,
                    'total' => count($templates)
                ]);
                break;
                
            case 'popular':
                $limit = (int)($_GET['limit'] ?? 10);
                $templates = getPopularTemplates($limit);
                
                sendResponse('success', 'Popular templates retrieved successfully', $templates);
                break;
                
            case 'categories':
                $categories = getTemplateCategories();
                
                sendResponse('success', 'Template categories retrieved successfully', $categories);
                break;
                
            case 'get':
                $templateId = $_GET['template_id'] ?? null;
                $genre = $_GET['genre'] ?? null;
                
                if (!$templateId || !$genre) {
                    sendResponse('error', 'Template ID and genre are required', null, 400);
                }
                
                $template = getTemplateById($templateId, $genre);
                
                if ($template) {
                    sendResponse('success', 'Template retrieved successfully', $template);
                } else {
                    sendResponse('error', 'Template not found', null, 404);
                }
                break;
                
            default:
                sendResponse('error', 'Invalid action', null, 400);
                break;
        }
        break;
        
    case 'POST':
        $action = $input['action'] ?? 'use';
        
        switch ($action) {
            case 'use':
                $userId = $input['user_id'] ?? null;
                $templateId = $input['template_id'] ?? null;
                $genre = $input['genre'] ?? null;
                $customizations = $input['customizations'] ?? [];
                
                if (!$userId || !$templateId || !$genre) {
                    sendResponse('error', 'User ID, template ID, and genre are required', null, 400);
                }
                
                $processedTemplate = useTemplate($userId, $templateId, $genre, $customizations);
                
                if ($processedTemplate) {
                    sendResponse('success', 'Template processed successfully', $processedTemplate);
                } else {
                    sendResponse('error', 'Failed to process template', null, 500);
                }
                break;
                
            case 'rate':
                $userId = $input['user_id'] ?? null;
                $templateId = $input['template_id'] ?? null;
                $genre = $input['genre'] ?? null;
                $rating = $input['rating'] ?? null;
                
                if (!$userId || !$templateId || !$genre || !$rating) {
                    sendResponse('error', 'User ID, template ID, genre, and rating are required', null, 400);
                }
                
                $success = rateTemplate($userId, $templateId, $genre, $rating);
                
                if ($success) {
                    sendResponse('success', 'Template rated successfully');
                } else {
                    sendResponse('error', 'Failed to rate template', null, 500);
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

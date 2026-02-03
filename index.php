<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// API Documentation and Health Check
$apiInfo = [
    'name' => 'AI Story Generator API',
    'version' => '1.0.0',
    'description' => 'Complete backend API for AI Story Generator mobile application',
    'status' => 'active',
    'timestamp' => date('Y-m-d H:i:s'),
    'endpoints' => [
        'authentication' => [
            'POST /login.php' => 'User login with email/mobile and password',
            'POST /register.php' => 'User registration with validation',
            'POST /password_reset.php' => 'Password reset request and confirmation'
        ],
        'story_management' => [
            'GET /story_management.php' => 'Get user stories with filters',
            'POST /story_management.php' => 'Create/generate new story',
            'PUT /story_management.php' => 'Update existing story',
            'DELETE /story_management.php' => 'Delete story'
        ],
        'image_processing' => [
            'POST /image_upload.php' => 'Upload and analyze images for story generation'
        ],
        'templates' => [
            'GET /template_management.php' => 'Get story templates by category',
            'POST /template_management.php' => 'Use template with customizations'
        ],
        'user_profile' => [
            'GET /user_profile_enhanced.php' => 'Get user profile and statistics',
            'PUT /user_profile_enhanced.php' => 'Update user profile information'
        ],
        'notifications' => [
            'GET /notification_api.php' => 'Get user notifications',
            'POST /notification_api.php' => 'Create notification',
            'PUT /notification_api.php' => 'Mark notifications as read',
            'DELETE /notification_api.php' => 'Delete notification'
        ],
        'search' => [
            'GET /search_api.php' => 'Search stories, templates, and users'
        ],
        'analytics' => [
            'GET /analytics_api.php' => 'Get user stats, story analytics, and system metrics'
        ]
    ],
    'database' => [
        'setup_files' => [
            'setup_ai_story_database.sql' => 'Main database schema setup',
            'update_database_schema.sql' => 'Additional tables and features'
        ]
    ],
    'configuration' => [
        'config.php' => 'Database connection and helper functions',
        'db.php' => 'Legacy database connection (mysqli)'
    ]
];

// Health check
try {
    require_once 'config.php';
    $apiInfo['database_status'] = 'connected';
    $apiInfo['database_name'] = 'ai_story_generator_db';
} catch (Exception $e) {
    $apiInfo['database_status'] = 'error';
    $apiInfo['database_error'] = $e->getMessage();
}

// Check if required directories exist
$apiInfo['directories'] = [
    'uploads' => file_exists('../uploads/') ? 'exists' : 'missing',
    'story_assets' => file_exists('../story-assets/') ? 'exists' : 'missing'
];

// List available API files
$apiFiles = [];
$files = scandir(__DIR__);
foreach ($files as $file) {
    if (pathinfo($file, PATHINFO_EXTENSION) === 'php' && $file !== 'index.php') {
        $apiFiles[] = $file;
    }
}
$apiInfo['available_apis'] = $apiFiles;

echo json_encode($apiInfo, JSON_PRETTY_PRINT);
?>

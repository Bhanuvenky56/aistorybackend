<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'db.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Get user ID from Authorization header
$user_id = getUserIdFromAuth();

if (!$user_id) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized - User ID required']);
    exit;
}

// Handle different upload types
if (isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'upload_file':
            handleFileUpload($conn, $user_id);
            break;
        case 'upload_base64':
            handleBase64Upload($conn, $user_id);
            break;
        case 'analyze_image':
            analyzeUploadedImage($conn, $user_id);
            break;
        case 'get_upload_history':
            getUploadHistory($conn, $user_id);
            break;
        default:
            handleFileUpload($conn, $user_id);
    }
} else {
    handleFileUpload($conn, $user_id);
}

function handleFileUpload($conn, $user_id) {
    try {
        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['error' => 'No valid image file uploaded']);
            return;
        }
        
        $file = $_FILES['image'];
        
        // Validate file type
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowed_types)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid file type. Only JPEG, PNG, GIF, and WebP are allowed']);
            return;
        }
        
        // Validate file size (max 10MB)
        $max_size = 10 * 1024 * 1024; // 10MB
        if ($file['size'] > $max_size) {
            http_response_code(400);
            echo json_encode(['error' => 'File too large. Maximum size is 10MB']);
            return;
        }
        
        // Create upload directory if it doesn't exist
        $upload_dir = '../uploads/images/' . date('Y/m/');
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        // Generate unique filename
        $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid('img_' . $user_id . '_') . '.' . $file_extension;
        $file_path = $upload_dir . $filename;
        
        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $file_path)) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save uploaded file']);
            return;
        }
        
        // Get image dimensions
        $image_info = getimagesize($file_path);
        $width = $image_info[0];
        $height = $image_info[1];
        
        // Save to database
        $stmt = $conn->prepare("
            INSERT INTO uploaded_images (user_id, original_filename, stored_filename, file_path, 
                                       file_size, mime_type, width, height, upload_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'completed')
        ");
        
        $stmt->bind_param("isssisii", 
            $user_id,
            $file['name'],
            $filename,
            $file_path,
            $file['size'],
            $file['type'],
            $width,
            $height
        );
        
        $stmt->execute();
        $upload_id = $conn->insert_id;
        
        // Generate thumbnail
        $thumbnail_path = generateThumbnail($file_path, $upload_dir, $filename);
        
        // Update database with thumbnail path
        if ($thumbnail_path) {
            $update_stmt = $conn->prepare("UPDATE uploaded_images SET thumbnail_path = ? WHERE id = ?");
            $update_stmt->bind_param("si", $thumbnail_path, $upload_id);
            $update_stmt->execute();
        }
        
        // Log activity
        logUserActivity($conn, $user_id, 'image_uploaded', [
            'upload_id' => $upload_id,
            'filename' => $file['name'],
            'file_size' => $file['size']
        ]);
        
        echo json_encode([
            'success' => true,
            'upload_id' => $upload_id,
            'file_url' => getFileUrl($file_path),
            'thumbnail_url' => $thumbnail_path ? getFileUrl($thumbnail_path) : null,
            'file_info' => [
                'filename' => $file['name'],
                'size' => $file['size'],
                'type' => $file['type'],
                'dimensions' => ['width' => $width, 'height' => $height]
            ],
            'message' => 'Image uploaded successfully'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Upload failed: ' . $e->getMessage()]);
    }
}

function handleBase64Upload($conn, $user_id) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['image_data']) || !isset($input['filename'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Image data and filename required']);
            return;
        }
        
        // Decode base64 image
        $image_data = $input['image_data'];
        if (strpos($image_data, 'data:image/') === 0) {
            $image_data = substr($image_data, strpos($image_data, ',') + 1);
        }
        
        $decoded_data = base64_decode($image_data);
        if ($decoded_data === false) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid base64 image data']);
            return;
        }
        
        // Create upload directory
        $upload_dir = '../uploads/images/' . date('Y/m/');
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        // Generate filename
        $file_extension = pathinfo($input['filename'], PATHINFO_EXTENSION);
        $filename = uniqid('img_' . $user_id . '_') . '.' . $file_extension;
        $file_path = $upload_dir . $filename;
        
        // Save file
        if (file_put_contents($file_path, $decoded_data) === false) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save image']);
            return;
        }
        
        // Get image info
        $image_info = getimagesize($file_path);
        $width = $image_info[0];
        $height = $image_info[1];
        $mime_type = $image_info['mime'];
        $file_size = filesize($file_path);
        
        // Save to database
        $stmt = $conn->prepare("
            INSERT INTO uploaded_images (user_id, original_filename, stored_filename, file_path, 
                                       file_size, mime_type, width, height, upload_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'completed')
        ");
        
        $stmt->bind_param("isssisii", 
            $user_id,
            $input['filename'],
            $filename,
            $file_path,
            $file_size,
            $mime_type,
            $width,
            $height
        );
        
        $stmt->execute();
        $upload_id = $conn->insert_id;
        
        echo json_encode([
            'success' => true,
            'upload_id' => $upload_id,
            'file_url' => getFileUrl($file_path),
            'file_info' => [
                'filename' => $input['filename'],
                'size' => $file_size,
                'type' => $mime_type,
                'dimensions' => ['width' => $width, 'height' => $height]
            ],
            'message' => 'Image uploaded successfully'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Upload failed: ' . $e->getMessage()]);
    }
}

function analyzeUploadedImage($conn, $user_id) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['upload_id'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Upload ID required']);
            return;
        }
        
        // Get image info from database
        $stmt = $conn->prepare("
            SELECT * FROM uploaded_images 
            WHERE id = ? AND user_id = ?
        ");
        $stmt->bind_param("ii", $input['upload_id'], $user_id);
        $stmt->execute();
        $image = $stmt->get_result()->fetch_assoc();
        
        if (!$image) {
            http_response_code(404);
            echo json_encode(['error' => 'Image not found']);
            return;
        }
        
        // Simulate AI image analysis
        $analysis = performImageAnalysis($image['file_path']);
        
        // Save analysis to database
        $analysis_stmt = $conn->prepare("
            INSERT INTO image_analysis (upload_id, user_id, detected_objects, scene_description, 
                                      suggested_genres, color_palette, analysis_confidence)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        
        $analysis_stmt->bind_param("iissssd",
            $input['upload_id'],
            $user_id,
            json_encode($analysis['objects']),
            $analysis['scene_description'],
            json_encode($analysis['suggested_genres']),
            json_encode($analysis['colors']),
            $analysis['confidence']
        );
        
        $analysis_stmt->execute();
        
        echo json_encode([
            'success' => true,
            'analysis' => $analysis,
            'message' => 'Image analysis completed'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Analysis failed: ' . $e->getMessage()]);
    }
}

function getUploadHistory($conn, $user_id) {
    try {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
        $offset = ($page - 1) * $limit;
        
        $stmt = $conn->prepare("
            SELECT ui.*, ia.scene_description, ia.suggested_genres
            FROM uploaded_images ui
            LEFT JOIN image_analysis ia ON ui.id = ia.upload_id
            WHERE ui.user_id = ?
            ORDER BY ui.created_at DESC
            LIMIT ? OFFSET ?
        ");
        
        $stmt->bind_param("iii", $user_id, $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $uploads = [];
        while ($row = $result->fetch_assoc()) {
            $row['file_url'] = getFileUrl($row['file_path']);
            $row['thumbnail_url'] = $row['thumbnail_path'] ? getFileUrl($row['thumbnail_path']) : null;
            $row['suggested_genres'] = json_decode($row['suggested_genres'], true);
            $uploads[] = $row;
        }
        
        echo json_encode([
            'success' => true,
            'uploads' => $uploads
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to get upload history: ' . $e->getMessage()]);
    }
}

function generateThumbnail($source_path, $upload_dir, $filename) {
    try {
        $thumbnail_dir = $upload_dir . 'thumbnails/';
        if (!file_exists($thumbnail_dir)) {
            mkdir($thumbnail_dir, 0755, true);
        }
        
        $thumbnail_filename = 'thumb_' . $filename;
        $thumbnail_path = $thumbnail_dir . $thumbnail_filename;
        
        // Get image info
        $image_info = getimagesize($source_path);
        $mime_type = $image_info['mime'];
        
        // Create image resource
        switch ($mime_type) {
            case 'image/jpeg':
                $source = imagecreatefromjpeg($source_path);
                break;
            case 'image/png':
                $source = imagecreatefrompng($source_path);
                break;
            case 'image/gif':
                $source = imagecreatefromgif($source_path);
                break;
            default:
                return null;
        }
        
        if (!$source) {
            return null;
        }
        
        // Calculate thumbnail dimensions
        $source_width = imagesx($source);
        $source_height = imagesy($source);
        $thumb_width = 300;
        $thumb_height = ($source_height / $source_width) * $thumb_width;
        
        // Create thumbnail
        $thumbnail = imagecreatetruecolor($thumb_width, $thumb_height);
        
        // Preserve transparency for PNG and GIF
        if ($mime_type === 'image/png' || $mime_type === 'image/gif') {
            imagealphablending($thumbnail, false);
            imagesavealpha($thumbnail, true);
            $transparent = imagecolorallocatealpha($thumbnail, 255, 255, 255, 127);
            imagefilledrectangle($thumbnail, 0, 0, $thumb_width, $thumb_height, $transparent);
        }
        
        // Resize image
        imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $thumb_width, $thumb_height, $source_width, $source_height);
        
        // Save thumbnail
        switch ($mime_type) {
            case 'image/jpeg':
                imagejpeg($thumbnail, $thumbnail_path, 85);
                break;
            case 'image/png':
                imagepng($thumbnail, $thumbnail_path);
                break;
            case 'image/gif':
                imagegif($thumbnail, $thumbnail_path);
                break;
        }
        
        // Clean up
        imagedestroy($source);
        imagedestroy($thumbnail);
        
        return $thumbnail_path;
        
    } catch (Exception $e) {
        error_log("Thumbnail generation failed: " . $e->getMessage());
        return null;
    }
}

function performImageAnalysis($file_path) {
    // Simulate AI image analysis
    // In production, this would integrate with actual AI services like Google Vision, AWS Rekognition, etc.
    
    $sample_analyses = [
        [
            'objects' => ['person', 'tree', 'sky', 'grass'],
            'scene_description' => 'A person standing in a peaceful forest setting with tall trees and natural lighting',
            'suggested_genres' => ['Fantasy', 'Adventure', 'Mystery'],
            'colors' => ['#2E7D32', '#4CAF50', '#8BC34A', '#FFC107'],
            'confidence' => 0.85
        ],
        [
            'objects' => ['building', 'city', 'lights', 'night'],
            'scene_description' => 'Urban cityscape at night with illuminated buildings and modern architecture',
            'suggested_genres' => ['Sci-Fi', 'Mystery', 'Romance'],
            'colors' => ['#1A237E', '#3F51B5', '#9C27B0', '#FF9800'],
            'confidence' => 0.92
        ],
        [
            'objects' => ['ocean', 'waves', 'sunset', 'horizon'],
            'scene_description' => 'Serene ocean view during sunset with gentle waves and warm colors',
            'suggested_genres' => ['Romance', 'Adventure', 'Drama'],
            'colors' => ['#FF5722', '#FF9800', '#FFC107', '#03A9F4'],
            'confidence' => 0.88
        ]
    ];
    
    // Return random analysis for demo
    return $sample_analyses[array_rand($sample_analyses)];
}

function getFileUrl($file_path) {
    // Convert file path to URL
    $base_url = 'http://' . $_SERVER['HTTP_HOST'];
    $relative_path = str_replace('../', '/', $file_path);
    return $base_url . $relative_path;
}

function getUserIdFromAuth() {
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $auth_header = $_SERVER['HTTP_AUTHORIZATION'];
        if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
            // In production, validate JWT token here
            return 1; // Default for demo
        }
    }
    return isset($_POST['user_id']) ? $_POST['user_id'] : null;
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

<?php
// Simple test script to verify backend functionality
header("Content-Type: application/json");

echo json_encode([
    "status" => "success",
    "message" => "Backend is working",
    "php_version" => phpversion(),
    "timestamp" => date('Y-m-d H:i:s')
]);
?>

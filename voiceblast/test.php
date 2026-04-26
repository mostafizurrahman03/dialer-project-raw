<?php
require_once 'config.php';
header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'message' => 'Voice Blasting API v1.0',
    'timestamp' => date('Y-m-d H:i:s'),
    'server' => $_SERVER['SERVER_NAME'],
    'https' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'endpoints' => [
        '/test.php' => 'Test connection',
        '/campaign.php?action=create' => 'Create campaign',
        '/upload.php' => 'Upload voice file',
        '/upload_numbers.php' => 'Upload numbers',
        '/blast.php' => 'Start voice blast'
    ]
], JSON_PRETTY_PRINT);
?>

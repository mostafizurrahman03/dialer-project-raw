<?php
require_once 'config.php';
header('Content-Type: application/json');

$campaign_id = $_GET['campaign_id'] ?? '';
if(empty($campaign_id)) {
    echo json_encode(['success' => false, 'message' => 'campaign_id required']);
    exit;
}

echo json_encode([
    'success' => true,
    'campaign_id' => $campaign_id,
    'status' => 'active',
    'timestamp' => date('Y-m-d H:i:s')
], JSON_PRETTY_PRINT);
?>

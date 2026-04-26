<?php
require_once 'Database.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'POST method required']);
    exit;
}

$campaignId = $_POST['campaign_id'] ?? '';
$voiceFile = $_POST['voice_file'] ?? '';
$limit = $_POST['limit'] ?? 10;

if (empty($campaignId) || empty($voiceFile)) {
    echo json_encode(['success' => false, 'message' => 'campaign_id and voice_file required']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// Get list
$result = $conn->query("SELECT list_id FROM vicidial_lists WHERE campaign_id = '$campaignId' LIMIT 1");
if ($result->num_rows == 0) {
    echo json_encode(['success' => false, 'message' => 'No list found for campaign']);
    exit;
}

$row = $result->fetch_assoc();
$listId = $row['list_id'];

// Get ANY numbers (ignore status for testing)
$numbers = $conn->query("
    SELECT lead_id, phone_number 
    FROM vicidial_list 
    WHERE list_id = '$listId'
    LIMIT $limit
");

$callResults = [];

if ($numbers->num_rows > 0) {
    while ($row = $numbers->fetch_assoc()) {
        $phone = $row['phone_number'];
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        $sipNumber = substr($cleanPhone, 1); // Remove leading 0
        
        // METHOD 1: Create call file (most reliable)
        $callFile = "/var/spool/asterisk/outgoing/call_" . time() . rand(100,999) . ".call";
        
        $content = "Channel: Local/$sipNumber@from-internal\n";
        $content .= "Context: from-internal\n";
        $content .= "Extension: $sipNumber\n";
        $content .= "Priority: 1\n";
        $content .= "CallerID: \"VoiceBlast\" <$cleanPhone>\n";
        $content .= "Set: AGI_SCRIPT=agi://127.0.0.1/playvoice.php?file=" . urlencode($voiceFile) . "&campaign=" . urlencode($campaignId) . "\n";
        $content .= "MaxRetries: 1\n";
        $content .= "RetryTime: 30\n";
        $content .= "WaitTime: 45\n";
        
        if (file_put_contents($callFile, $content)) {
            chmod($callFile, 0644);
            $status = 'queued';
            $message = "Call file created";
            
            // Update status
            $conn->query("UPDATE vicidial_list SET status = 'CALLFILE' WHERE lead_id = " . $row['lead_id']);
        } else {
            $status = 'failed';
            $message = "Failed to create call file";
        }
        
        $callResults[] = [
            'lead_id' => $row['lead_id'],
            'number' => $phone,
            'sip_number' => $sipNumber,
            'status' => $status,
            'message' => $message,
            'call_file' => basename($callFile)
        ];
        
        usleep(100000); // 0.1s delay
    }
}

echo json_encode([
    'success' => true,
    'message' => 'Voice blast processed',
    'data' => [
        'campaign_id' => $campaignId,
        'voice_file' => $voiceFile,
        'list_id' => $listId,
        'total_calls' => count($callResults),
        'method' => 'call_file',
        'spool_dir' => '/var/spool/asterisk/outgoing/',
        'call_results' => $callResults
    ]
], JSON_PRETTY_PRINT);
?>

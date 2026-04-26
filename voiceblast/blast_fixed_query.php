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

// Get list and numbers
$result = $conn->query("SELECT list_id FROM vicidial_lists WHERE campaign_id = '$campaignId' LIMIT 1");

if ($result->num_rows == 0) {
    echo json_encode(['success' => false, 'message' => 'No list found for campaign']);
    exit;
}

$row = $result->fetch_assoc();
$listId = $row['list_id'];

echo "<!-- Debug: list_id = $listId -->\n";

$numbers = $conn->query("
    SELECT lead_id, phone_number 
    FROM vicidial_list 
    WHERE list_id = '$listId' 
    AND status IN ('NEW', 'READY') 
    LIMIT $limit
");

echo "<!-- Debug: num_rows = " . $numbers->num_rows . " -->\n";

$callResults = [];

if ($numbers->num_rows > 0) {
    while ($row = $numbers->fetch_assoc()) {
        $phone = $row['phone_number'];
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        
        // Remove leading 0
        $sipNumber = substr($cleanPhone, 1);
        
        // Update status
        $conn->query("UPDATE vicidial_list SET status = 'DIALING' WHERE lead_id = " . $row['lead_id']);
        
        // Try direct CLI command
        $cliCmd = "asterisk -rx 'channel originate SIP/{$sipNumber}@VB_RD extension s@from-internal' 2>&1";
        $output = shell_exec($cliCmd);
        
        if (strpos($output, 'Extension does not exist') === false && 
            strpos($output, 'Unable to create channel') === false) {
            $status = 'queued';
            $message = "Dialing: {$sipNumber} via VB_RD";
        } else {
            $status = 'failed';
            $message = substr($output, 0, 100);
        }
        
        $callResults[] = [
            'lead_id' => $row['lead_id'],
            'number' => $phone,
            'sip_number' => $sipNumber,
            'status' => $status,
            'message' => $message
        ];
        
        usleep(300000); // 0.3s delay
    }
}

echo json_encode([
    'success' => true,
    'message' => 'Voice blast executed',
    'data' => [
        'campaign_id' => $campaignId,
        'voice_file' => $voiceFile,
        'list_id' => $listId,
        'total_calls' => count($callResults),
        'call_results' => $callResults
    ]
], JSON_PRETTY_PRINT);
?>

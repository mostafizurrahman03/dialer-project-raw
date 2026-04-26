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

$numbers = $conn->query("
    SELECT lead_id, phone_number 
    FROM vicidial_list 
    WHERE list_id = $listId 
    AND status = 'NEW' 
    LIMIT $limit
");

$callResults = [];
while ($row = $numbers->fetch_assoc()) {
    $phone = $row['phone_number'];
    
    // Convert: 01927666222 → 501927666222
    $dialNumber = '50' . substr(preg_replace('/[^0-9]/', '', $phone), 1);
    
    // Update status
    $conn->query("UPDATE vicidial_list SET status = 'QUEUED' WHERE lead_id = " . $row['lead_id']);
    
    // METHOD 1: Direct AGI execution (bypass AMI)
    $agiScript = "/var/lib/asterisk/agi-bin/playvoice.php";
    $voicePath = "/srv/www/htdocs/ZhdVvjVEFjrrg0DoTdrWKnw4SVhVqVew/{$campaignId}/{$voiceFile}";
    
    // Create AGI script that includes dialing
    $tempAgi = "/tmp/agi_dial_".time().".sh";
    file_put_contents($tempAgi, "#!/bin/bash\n".
        "echo 'ANSWER'\n".
        "echo 'WAIT 1'\n".
        "echo 'EXEC Playback {$voicePath}'\n".
        "echo 'EXEC Dial SIP/{$dialNumber:2}@VB_RD,30,tTor'\n".
        "echo 'HANGUP'\n");
    chmod($tempAgi, 0755);
    
    // Execute via Asterisk CLI
    $cliCmd = "asterisk -rx 'agi exec {$tempAgi}' 2>&1";
    $output = shell_exec($cliCmd);
    
    if (strpos($output, 'successfully') !== false || strpos($output, '200 result=') !== false) {
        $status = 'queued';
        $message = "Dialing: {$dialNumber}";
    } else {
        $status = 'failed';
        $message = "CLI error: " . substr($output, 0, 100);
    }
    
    $callResults[] = [
        'lead_id' => $row['lead_id'],
        'original' => $phone,
        'dial_number' => $dialNumber,
        'status' => $status,
        'message' => $message
    ];
    
    unlink($tempAgi);
    usleep(300000); // 0.3s delay
}

echo json_encode([
    'success' => true,
    'message' => 'Voice blast processed via CLI',
    'data' => [
        'campaign_id' => $campaignId,
        'voice_file' => $voiceFile,
        'total_calls' => count($callResults),
        'call_results' => $callResults
    ]
], JSON_PRETTY_PRINT);
?>

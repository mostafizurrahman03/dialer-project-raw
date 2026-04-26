<?php
require_once 'Database.php';
header('Content-Type: text/plain'); // Changed to text for debugging

echo "=== DEBUG MODE ===\n";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "ERROR: POST method required\n";
    exit;
}

$campaignId = $_POST['campaign_id'] ?? '';
$voiceFile = $_POST['voice_file'] ?? '';
$limit = $_POST['limit'] ?? 10;

echo "Campaign ID: $campaignId\n";
echo "Voice File: $voiceFile\n";
echo "Limit: $limit\n";

if (empty($campaignId) || empty($voiceFile)) {
    echo "ERROR: campaign_id and voice_file required\n";
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// Get list
$result = $conn->query("SELECT list_id FROM vicidial_lists WHERE campaign_id = '$campaignId' LIMIT 1");
echo "List query rows: " . $result->num_rows . "\n";

if ($result->num_rows == 0) {
    echo "ERROR: No list found for campaign\n";
    exit;
}

$row = $result->fetch_assoc();
$listId = $row['list_id'];
echo "List ID: $listId\n";

// Get numbers
$numbers = $conn->query("
    SELECT lead_id, phone_number 
    FROM vicidial_list 
    WHERE list_id = '$listId' 
    AND status IN ('NEW', 'READY') 
    LIMIT $limit
");

echo "Numbers found: " . $numbers->num_rows . "\n";

if ($numbers->num_rows > 0) {
    while ($row = $numbers->fetch_assoc()) {
        echo "\n--- Processing Number ---\n";
        echo "Lead ID: " . $row['lead_id'] . "\n";
        echo "Phone: " . $row['phone_number'] . "\n";
        
        $phone = $row['phone_number'];
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        $sipNumber = substr($cleanPhone, 1);
        
        echo "Clean: $cleanPhone\n";
        echo "SIP Number: $sipNumber\n";
        
        // Test Asterisk command
        $testCmd = "asterisk -rx 'sip show peers' | grep -c VB_RD";
        $trunkExists = shell_exec($testCmd);
        echo "VB_RD trunk exists: " . trim($trunkExists) . "\n";
        
        // Try call
        $cliCmd = "asterisk -rx 'channel originate SIP/{$sipNumber}@VB_RD extension s@from-internal' 2>&1";
        echo "Command: $cliCmd\n";
        
        $output = shell_exec($cliCmd);
        echo "Output: $output\n";
        
        if (strpos($output, 'Extension does not exist') === false && 
            strpos($output, 'Unable to create channel') === false) {
            echo "STATUS: SUCCESS\n";
        } else {
            echo "STATUS: FAILED\n";
        }
    }
} else {
    echo "No numbers with status NEW or READY found.\n";
    echo "Available statuses:\n";
    
    $statusQuery = $conn->query("SELECT DISTINCT status FROM vicidial_list WHERE list_id = '$listId'");
    while ($statusRow = $statusQuery->fetch_assoc()) {
        echo "- " . $statusRow['status'] . "\n";
    }
}

echo "\n=== DEBUG END ===\n";
?>

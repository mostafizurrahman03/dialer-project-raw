<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Content-Type: text/plain\n\n";
echo "=== DEBUG START ===\n";

require_once 'Database.php';

// Get POST data
$campaignId = $_POST['campaign_id'] ?? 'VOICE001';
$voiceFile = $_POST['voice_file'] ?? 'VOICE001_693953317ddca.gsm';
$limit = $_POST['limit'] ?? 1;

echo "Campaign: $campaignId\n";
echo "Voice File: $voiceFile\n";
echo "Limit: $limit\n";

// Test Database
try {
    $db = new Database();
    $conn = $db->getConnection();
    echo "Database connected\n";
    
    // Get list
    $result = $conn->query("SELECT list_id FROM vicidial_lists WHERE campaign_id = '$campaignId' LIMIT 1");
    echo "List query result: " . $result->num_rows . " rows\n";
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $listId = $row['list_id'];
        echo "List ID: $listId\n";
        
        // Get numbers
        $numbers = $conn->query("SELECT phone_number FROM vicidial_list WHERE list_id = '$listId' LIMIT $limit");
        echo "Numbers found: " . $numbers->num_rows . "\n";
        
        if ($numbers->num_rows > 0) {
            while ($row = $numbers->fetch_assoc()) {
                $phone = $row['phone_number'];
                $clean = preg_replace('/[^0-9]/', '', $phone);
                $dialNum = substr($clean, 1);
                
                echo "\nProcessing: $phone -> $dialNum\n";
                
                // Create call file
                $callFile = "/var/spool/asterisk/outgoing/test_" . time() . ".call";
                $content = "Channel: Local/$dialNum@from-internal\nContext: from-internal\nExtension: $dialNum\n";
                
                if (file_put_contents($callFile, $content)) {
                    echo "Call file created: $callFile\n";
                    chmod($callFile, 0644);
                } else {
                    echo "Failed to create call file\n";
                }
            }
        }
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "\n=== DEBUG END ===\n";
?>

<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json');

require_once 'Database.php';

$campaignId = $_POST['campaign_id'] ?? 'VOICE001';
$voiceFile = $_POST['voice_file'] ?? 'VOICE001_693953317ddca.gsm';
$limit = $_POST['limit'] ?? 1;

$response = [
    'success' => false,
    'message' => '',
    'data' => []
];

try {
    $db = new Database();
    $conn = $db->getConnection();
    
    // Get list
    $result = $conn->query("SELECT list_id FROM vicidial_lists WHERE campaign_id = '$campaignId' LIMIT 1");
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $listId = $row['list_id'];
        
        // Get numbers
        $numbers = $conn->query("SELECT lead_id, phone_number FROM vicidial_list WHERE list_id = '$listId' LIMIT $limit");
        
        $callResults = [];
        
        if ($numbers->num_rows > 0) {
            while ($row = $numbers->fetch_assoc()) {
                $phone = $row['phone_number'];
                $leadId = $row['lead_id'];
                $clean = preg_replace('/[^0-9]/', '', $phone);
                $dialNum = substr($clean, 1); // Remove leading 0
                
                // Create call file in /tmp (writable location)
                $callDir = '/tmp/asterisk_outgoing/';
                if (!file_exists($callDir)) {
                    mkdir($callDir, 0777, true);
                }
                
                $callFile = $callDir . 'call_' . time() . '_' . $clean . '.call';
                $content = "Channel: Local/$dialNum@from-internal\n";
                $content .= "Context: from-internal\n";
                $content .= "Extension: $dialNum\n";
                $content .= "Priority: 1\n";
                $content .= "CallerID: \"VoiceBlast\" <$clean>\n";
                $content .= "Set: AGI_SCRIPT=agi://127.0.0.1/playvoice.php?file=" . urlencode($voiceFile) . "&campaign=" . urlencode($campaignId) . "\n";
                $content .= "WaitTime: 30\n";
                $content .= "MaxRetries: 1\n";
                
                if (file_put_contents($callFile, $content)) {
                    chmod($callFile, 0644);
                    
                    // Move to Asterisk spool (if we have permission)
                    $spoolFile = '/var/spool/asterisk/outgoing/' . basename($callFile);
                    if (@rename($callFile, $spoolFile)) {
                        $status = 'queued';
                        $message = "Call file: " . basename($spoolFile);
                    } else {
                        // Keep in /tmp and let cronjob move it
                        $status = 'created';
                        $message = "Call file in /tmp: " . basename($callFile);
                    }
                    
                    // Update database
                    $conn->query("UPDATE vicidial_list SET status = 'CALLING' WHERE lead_id = $leadId");
                } else {
                    $status = 'failed';
                    $message = "Permission denied";
                }
                
                $callResults[] = [
                    'lead_id' => $leadId,
                    'number' => $phone,
                    'dial_number' => $dialNum,
                    'status' => $status,
                    'message' => $message
                ];
            }
            
            $response['success'] = true;
            $response['message'] = 'Voice blast processed';
            $response['data'] = [
                'campaign_id' => $campaignId,
                'voice_file' => $voiceFile,
                'list_id' => $listId,
                'total_calls' => count($callResults),
                'call_results' => $callResults
            ];
        } else {
            $response['message'] = 'No numbers found';
        }
    } else {
        $response['message'] = 'No list found for campaign';
    }
} catch (Exception $e) {
    $response['message'] = 'Error: ' . $e->getMessage();
}

echo json_encode($response, JSON_PRETTY_PRINT);
?>

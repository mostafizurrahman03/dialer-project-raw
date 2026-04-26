<?php
require_once 'Database.php';
require_once 'AsteriskManager.php';

header('Content-Type: application/json');

class VoiceBlastFixed {
    private $db;
    private $asterisk;
    
    public function __construct() {
        $this->db = new Database();
        $this->asterisk = new AsteriskManager();
    }
    
    public function startBlast($campaignId, $voiceFile, $limit = 10, $callerId = 'VoiceBlast') {
        try {
            // Connect to Asterisk
            $this->asterisk->connect();
            
            // Get list_id for campaign
            $listId = $this->getListId($campaignId);
            
            if (!$listId) {
                return $this->response(false, 'No list found for campaign');
            }
            
            // Get numbers
            $numbers = $this->getNumbers($listId, $limit);
            
            if (empty($numbers)) {
                return $this->response(false, 'No numbers found');
            }
            
            $results = [
                'total' => count($numbers),
                'success' => 0,
                'failed' => 0,
                'details' => []
            ];
            
            foreach ($numbers as $number) {
                try {
                    // METHOD 1: Try SIP direct dial (most reliable)
                    $response = $this->makeSipCall($number['phone_number'], $voiceFile, $campaignId, $callerId);
                    
                    // METHOD 2: If fails, try Local channel
                    if (strpos($response, 'Success') === false) {
                        $response = $this->makeLocalCall($number['phone_number'], $voiceFile, $campaignId, $callerId);
                    }
                    
                    if (strpos($response, 'Success') !== false) {
                        $results['success']++;
                        $this->updateLeadStatus($number['lead_id'], 'CALLING');
                        $results['details'][] = [
                            'lead_id' => $number['lead_id'],
                            'number' => $number['phone_number'],
                            'status' => 'success',
                            'message' => 'Call initiated via SIP'
                        ];
                    } else {
                        $results['failed']++;
                        $this->updateLeadStatus($number['lead_id'], 'FAILED');
                        $results['details'][] = [
                            'lead_id' => $number['lead_id'],
                            'number' => $number['phone_number'],
                            'status' => 'failed',
                            'message' => 'Call failed: ' . substr($response, 0, 100)
                        ];
                    }
                    
                    // Small delay
                    usleep(500000);
                    
                } catch (Exception $e) {
                    $results['failed']++;
                    $results['details'][] = [
                        'lead_id' => $number['lead_id'],
                        'number' => $number['phone_number'],
                        'status' => 'error',
                        'message' => $e->getMessage()
                    ];
                }
            }
            
            $this->asterisk->disconnect();
            
            return $this->response(true, 'Voice blast completed', $results);
            
        } catch (Exception $e) {
            return $this->response(false, 'Voice blast failed: ' . $e->getMessage());
        }
    }
    
    private function makeSipCall($number, $voiceFile, $campaignId, $callerId) {
        // Direct SIP call: SIP/017XXXXXXXX@trunkname
        $channel = "SIP/$number";
        $context = "from-internal";
        $extension = "s";
        $priority = 1;
        
        $agiScript = "agi://127.0.0.1/playvoice.php?file=" . urlencode($voiceFile) . "&campaign=" . urlencode($campaignId);
        
        $cmd = "Action: Originate\r\n";
        $cmd .= "Channel: $channel\r\n";
        $cmd .= "Context: $context\r\n";
        $cmd .= "Extension: $extension\r\n";
        $cmd .= "Priority: $priority\r\n";
        $cmd .= "CallerID: \"$callerId\" <$number>\r\n";
        $cmd .= "Async: yes\r\n";
        $cmd .= "Variable: AGI_SCRIPT=$agiScript\r\n";
        $cmd .= "\r\n";
        
        $this->asterisk->sendCommand($cmd);
        return $this->asterisk->readResponse();
    }
    
    private function makeLocalCall($number, $voiceFile, $campaignId, $callerId) {
        // Fallback: Local channel
        $channel = "Local/$number@from-agidial";
        $context = "from-agidial";
        $extension = "s";
        $priority = 1;
        
        $agiScript = "agi://127.0.0.1/playvoice.php?file=" . urlencode($voiceFile) . "&campaign=" . urlencode($campaignId);
        
        $cmd = "Action: Originate\r\n";
        $cmd .= "Channel: $channel\r\n";
        $cmd .= "Context: $context\r\n";
        $cmd .= "Extension: $extension\r\n";
        $cmd .= "Priority: $priority\r\n";
        $cmd .= "CallerID: \"$callerId\" <$number>\r\n";
        $cmd .= "Async: yes\r\n";
        $cmd .= "Variable: AGI_SCRIPT=$agiScript\r\n";
        $cmd .= "\r\n";
        
        $this->asterisk->sendCommand($cmd);
        return $this->asterisk->readResponse();
    }
    
    private function getListId($campaignId) {
        $conn = $this->db->getConnection();
        $result = $conn->query("SELECT list_id FROM vicidial_lists WHERE campaign_id = '$campaignId' LIMIT 1");
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return $row['list_id'];
        }
        return null;
    }
    
    private function getNumbers($listId, $limit) {
        $conn = $this->db->getConnection();
        $result = $conn->query("
            SELECT lead_id, phone_number 
            FROM vicidial_list 
            WHERE list_id = $listId 
            AND status = 'NEW' 
            LIMIT $limit
        ");
        
        $numbers = [];
        while ($row = $result->fetch_assoc()) {
            $numbers[] = $row;
        }
        
        return $numbers;
    }
    
    private function updateLeadStatus($leadId, $status) {
        $conn = $this->db->getConnection();
        $conn->query("UPDATE vicidial_list SET status = '$status' WHERE lead_id = $leadId");
    }
    
    private function response($success, $message, $data = []) {
        return json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data
        ], JSON_PRETTY_PRINT);
    }
}

// API Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $campaignId = $_POST['campaign_id'] ?? '';
    $voiceFile = $_POST['voice_file'] ?? '';
    $limit = $_POST['limit'] ?? 10;
    $callerId = $_POST['caller_id'] ?? 'VoiceBlast';
    
    if (empty($campaignId) || empty($voiceFile)) {
        echo json_encode(['success' => false, 'message' => 'campaign_id and voice_file required']);
        exit;
    }
    
    $blaster = new VoiceBlastFixed();
    echo $blaster->startBlast($campaignId, $voiceFile, $limit, $callerId);
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>

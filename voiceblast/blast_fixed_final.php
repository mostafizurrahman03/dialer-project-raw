<?php
require_once 'Database.php';
require_once 'AsteriskManager.php';

header('Content-Type: application/json');

class VoiceBlast {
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
                    // CONVERT NUMBER FOR YOUR DIALPLAN
                    // From: 01927666222 → To: 501927666222 (add 50 prefix)
                    $dialNumber = $this->formatNumberForDialplan($number['phone_number']);
                    
                    // Use your dialplan format: _50XXXXXXXXXX
                    $response = $this->makeCall($dialNumber, $voiceFile, $campaignId, $callerId);
                    
                    if (strpos($response, 'Success') !== false || 
                        strpos($response, 'Originate successfully queued') !== false ||
                        strpos($response, 'message: Originate successfully queued') !== false) {
                        $results['success']++;
                        $this->updateLeadStatus($number['lead_id'], 'CALLING');
                        $results['details'][] = [
                            'lead_id' => $number['lead_id'],
                            'number' => $number['phone_number'],
                            'dial_number' => $dialNumber,
                            'status' => 'success',
                            'message' => 'Call queued successfully'
                        ];
                    } else {
                        $results['failed']++;
                        $this->updateLeadStatus($number['lead_id'], 'FAILED');
                        $results['details'][] = [
                            'lead_id' => $number['lead_id'],
                            'number' => $number['phone_number'],
                            'dial_number' => $dialNumber,
                            'status' => 'failed',
                            'message' => 'Failed: ' . substr($response, 0, 100)
                        ];
                    }
                    
                    usleep(500000); // 0.5 second delay between calls
                    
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
    
    private function formatNumberForDialplan($phoneNumber) {
        // Remove any non-digit characters
        $clean = preg_replace('/[^0-9]/', '', $phoneNumber);
        
        // Bangladesh numbers: 017XXXXXXXX → 5017XXXXXXXX
        // Your dialplan expects: _50XXXXXXXXXX (11 digits after 50)
        
        if (strlen($clean) == 11 && preg_match('/^01/', $clean)) {
            // Remove leading 0, add 50 prefix
            return '50' . substr($clean, 1);
        } elseif (strlen($clean) == 10 && preg_match('/^1/', $clean)) {
            // Already without 0, just add 50
            return '50' . $clean;
        }
        
        // Return as is if can't format
        return $clean;
    }
    
    private function makeCall($dialNumber, $voiceFile, $campaignId, $callerId) {
        // Use Local channel with your dialplan context
        $channel = "Local/$dialNumber@from-internal";
        $application = "AGI";
        
        // Create AGI script URL
        $data = "agi://127.0.0.1/playvoice.php?file=" . urlencode($voiceFile) . "&campaign=" . urlencode($campaignId);
        
        // CallerID format from your dialplan
        $callerIdNumber = "09640181218"; // From your dialplan
        
        return $this->asterisk->originateCall(
            $channel, 
            'from-internal', 
            $dialNumber,  // Extension (your dialplan expects this)
            1, 
            '"' . $callerId . '" <' . $callerIdNumber . '>',
            $application,
            $data
        );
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
    
    $blaster = new VoiceBlast();
    echo $blaster->startBlast($campaignId, $voiceFile, $limit, $callerId);
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>

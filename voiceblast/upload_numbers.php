<?php
require_once 'Database.php';

header('Content-Type: application/json');

class NumberUpload {
    private $db;
    
    public function __construct() {
        $this->db = new Database();
    }
    
    public function handleUpload() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return $this->response(false, 'Invalid request method');
        }
        
        $campaignId = $_POST['campaign_id'] ?? '';
        if (empty($campaignId)) {
            return $this->response(false, 'campaign_id is required');
        }
        
        // Get or create list for this campaign
        $listId = $this->getListForCampaign($campaignId);
        
        $numbers = [];
        
        if (isset($_POST['numbers'])) {
            $numbers = $this->parseNumbers($_POST['numbers']);
        } elseif (isset($_FILES['numbers_file'])) {
            $numbers = $this->parseFile($_FILES['numbers_file']);
        } else {
            return $this->response(false, 'No numbers provided');
        }
        
        if (empty($numbers)) {
            return $this->response(false, 'No valid numbers found');
        }
        
        // Process numbers
        $results = $this->processNumbers($numbers, $listId, $campaignId);
        
        return $this->response(true, 'Numbers processed', $results);
    }
    
    private function getListForCampaign($campaignId) {
        $conn = $this->db->getConnection();
        
        // Check if list already exists for this campaign
        $result = $conn->query("
            SELECT list_id 
            FROM vicidial_lists 
            WHERE campaign_id = '" . $conn->real_escape_string($campaignId) . "' 
            LIMIT 1
        ");
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return $row['list_id'];
        }
        
        // Create new list - need to find next available BIGINT ID
        $listId = $this->getNextListId();
        $listName = $campaignId . ' API List';
        
        $stmt = $conn->prepare("
            INSERT INTO vicidial_lists 
            (list_id, list_name, campaign_id, active) 
            VALUES (?, ?, ?, 'Y')
        ");
        $stmt->bind_param("iss", $listId, $listName, $campaignId);
        
        if ($stmt->execute()) {
            return $listId;
        } else {
            // If failed, try with another ID
            $listId = $listId + 1;
            $stmt->bind_param("iss", $listId, $listName, $campaignId);
            $stmt->execute();
            return $listId;
        }
    }
    
    private function getNextListId() {
        $conn = $this->db->getConnection();
        
        // Get max list_id and add 1
        $result = $conn->query("SELECT MAX(list_id) as max_id FROM vicidial_lists");
        $row = $result->fetch_assoc();
        
        return ($row['max_id'] ?? 100) + 1;
    }
    
    private function parseNumbers($text) {
        $numbers = preg_split('/[\s,]+/', $text);
        return array_filter(array_map('trim', $numbers));
    }
    
    private function parseFile($file) {
        $content = file_get_contents($file['tmp_name']);
        return $this->parseNumbers($content);
    }
    
    private function processNumbers($numbers, $listId, $campaignId) {
        $validNumbers = [];
        $invalidNumbers = [];
        $duplicateNumbers = [];
        
        $conn = $this->db->getConnection();
        
        foreach ($numbers as $number) {
            $clean = preg_replace('/[^0-9]/', '', $number);
            
            // Validate number (Bangladesh: 11 digits starting with 01)
            if (!$this->validateNumber($clean)) {
                $invalidNumbers[] = $number;
                continue;
            }
            
            // Check for duplicate in this list
            $check = $conn->query("
                SELECT lead_id 
                FROM vicidial_list 
                WHERE phone_number = '$clean' 
                AND list_id = $listId
            ");
            
            if ($check->num_rows > 0) {
                $duplicateNumbers[] = $number;
                continue;
            }
            
            // Add to vicidial_list
            if ($this->addLead($clean, $listId)) {
                $validNumbers[] = $number;
            } else {
                $invalidNumbers[] = $number;
            }
        }
        
        return [
            'total' => count($numbers),
            'valid' => count($validNumbers),
            'invalid' => count($invalidNumbers),
            'duplicate' => count($duplicateNumbers),
            'campaign_id' => $campaignId,
            'list_id' => $listId,
            'valid_numbers' => $validNumbers,
            'invalid_numbers' => $invalidNumbers,
            'duplicate_numbers' => $duplicateNumbers
        ];
    }
    
    private function validateNumber($number) {
        $clean = preg_replace('/[^0-9]/', '', $number);
        // Bangladesh mobile: 11 digits starting with 01
        return strlen($clean) == 11 && preg_match('/^01/', $clean);
    }
    
    private function addLead($phone, $listId) {
        $conn = $this->db->getConnection();
        
        // lead_id is auto_increment, so we don't need to specify it
        $stmt = $conn->prepare("
            INSERT INTO vicidial_list 
            (phone_number, list_id, status, entry_date, user) 
            VALUES (?, ?, 'NEW', NOW(), 'API')
        ");
        $stmt->bind_param("si", $phone, $listId);
        return $stmt->execute();
    }
    
    private function response($success, $message, $data = []) {
        return json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data
        ], JSON_PRETTY_PRINT);
    }
}

$uploader = new NumberUpload();
echo $uploader->handleUpload();
?>

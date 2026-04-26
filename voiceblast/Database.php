<?php
class Database {
    private $connection;
    
    public function __construct() {
        require_once 'config.php';
        
        $this->connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($this->connection->connect_error) {
            die(json_encode([
                'success' => false,
                'message' => 'Database connection failed: ' . $this->connection->connect_error
            ]));
        }
    }
    
    public function createCampaign($campaignId, $campaignName) {
        try {
            // Check if campaign exists in vicidial_campaigns
            $check = $this->connection->query("
                SELECT campaign_id 
                FROM vicidial_campaigns 
                WHERE campaign_id = '" . $this->connection->real_escape_string($campaignId) . "'
            ");
            
            if ($check->num_rows > 0) {
                return ['exists' => true, 'campaign_id' => $campaignId];
            }
            
            // Create campaign
            $stmt = $this->connection->prepare("
                INSERT INTO vicidial_campaigns 
                (campaign_id, campaign_name, active, dial_method, campaign_description) 
                VALUES (?, ?, 'Y', 'MANUAL', 'Voice Blasting Campaign')
            ");
            $stmt->bind_param("ss", $campaignId, $campaignName);
            $result = $stmt->execute();
            
            if ($result) {
                // Create list for this campaign
                $listId = $campaignId . '_LIST';
                $this->createList($listId, $campaignId . ' List', $campaignId);
                
                return ['success' => true, 'campaign_id' => $campaignId, 'list_id' => $listId];
            }
            
            return ['success' => false, 'error' => $stmt->error];
            
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    private function createList($listId, $listName, $campaignId) {
        $stmt = $this->connection->prepare("
            INSERT INTO vicidial_lists 
            (list_id, list_name, campaign_id, active) 
            VALUES (?, ?, ?, 'Y')
            ON DUPLICATE KEY UPDATE list_name = ?
        ");
        $stmt->bind_param("ssss", $listId, $listName, $campaignId, $listName);
        $stmt->execute();
        return $listId;
    }
    
    public function addLead($phone, $listId, $firstName = '', $lastName = '') {
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        
        $stmt = $this->connection->prepare("
            INSERT INTO vicidial_list 
            (phone_number, list_id, first_name, last_name, status, entry_date, user) 
            VALUES (?, ?, ?, ?, 'NEW', NOW(), 'API')
        ");
        $stmt->bind_param("ssss", $cleanPhone, $listId, $firstName, $lastName);
        return $stmt->execute();
    }
    
    public function saveVoiceFile($filename, $originalName, $size, $campaignId) {
        $stmt = $this->connection->prepare("
            INSERT INTO voice_files 
            (filename, original_name, file_size, campaign_id, uploaded_at) 
            VALUES (?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE original_name = ?
        ");
        $stmt->bind_param("ssiss", $filename, $originalName, $size, $campaignId, $originalName);
        return $stmt->execute();
    }
    
    public function getListForCampaign($campaignId) {
        $result = $this->connection->query("
            SELECT list_id 
            FROM vicidial_lists 
            WHERE campaign_id = '" . $this->connection->real_escape_string($campaignId) . "' 
            LIMIT 1
        ");
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return $row['list_id'];
        }
        
        // Create if not exists
        $listId = $campaignId . '_LIST';
        $this->createList($listId, $campaignId . ' List', $campaignId);
        return $listId;
    }
    
    public function getConnection() {
        return $this->connection;
    }
}
?>

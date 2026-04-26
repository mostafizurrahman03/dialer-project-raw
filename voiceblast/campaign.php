<?php
// campaign.php - Campaign Create/Management API
require_once 'config.php';
require_once 'Database.php';

header('Content-Type: application/json');

class CampaignManager {
    private $db;
    
    public function __construct() {
        $this->db = new Database();
    }
    
    public function createCampaign($campaignId, $campaignName, $dialMethod = 'MANUAL') {
        try {
            $conn = $this->db->getConnection();
            
            // Check if campaign already exists
            $check = $conn->query("SELECT campaign_id FROM vicidial_campaigns WHERE campaign_id = '" . $conn->real_escape_string($campaignId) . "'");
            
            if ($check->num_rows > 0) {
                return $this->response(true, 'Campaign already exists', ['campaign_id' => $campaignId]);
            }
            
            // Create new campaign
            $stmt = $conn->prepare("
                INSERT INTO vicidial_campaigns 
                (campaign_id, campaign_name, active, dial_method, campaign_description) 
                VALUES (?, ?, 'Y', ?, 'Voice Blasting Campaign')
            ");
            $stmt->bind_param("sss", $campaignId, $campaignName, $dialMethod);
            
            if ($stmt->execute()) {
                // Create default list for this campaign
                $listId = $campaignId . '_LIST';
                $this->createList($listId, $campaignId . ' List', $campaignId);
                
                return $this->response(true, 'Campaign created successfully', [
                    'campaign_id' => $campaignId,
                    'campaign_name' => $campaignName,
                    'list_id' => $listId
                ]);
            } else {
                return $this->response(false, 'Failed to create campaign');
            }
            
        } catch (Exception $e) {
            return $this->response(false, 'Error: ' . $e->getMessage());
        }
    }
    
    private function createList($listId, $listName, $campaignId) {
        $conn = $this->db->getConnection();
        
        $stmt = $conn->prepare("
            INSERT INTO vicidial_lists 
            (list_id, list_name, campaign_id, active) 
            VALUES (?, ?, ?, 'Y')
            ON DUPLICATE KEY UPDATE list_name = ?
        ");
        $stmt->bind_param("ssss", $listId, $listName, $campaignId, $listName);
        $stmt->execute();
        
        return $listId;
    }
    
    public function getCampaigns() {
        $conn = $this->db->getConnection();
        $result = $conn->query("
            SELECT campaign_id, campaign_name, active 
            FROM vicidial_campaigns 
            WHERE campaign_id LIKE '%VOICE%' 
            OR campaign_description LIKE '%Voice%'
            ORDER BY campaign_id
        ");
        
        $campaigns = [];
        while ($row = $result->fetch_assoc()) {
            $campaigns[] = $row;
        }
        
        return $this->response(true, 'Campaigns retrieved', $campaigns);
    }
    
    private function response($success, $message, $data = []) {
        return json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data
        ], JSON_PRETTY_PRINT);
    }
}

// API Router
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

$manager = new CampaignManager();

switch ($action) {
    case 'create':
        if ($method === 'POST') {
            $campaignId = $_POST['campaign_id'] ?? '';
            $campaignName = $_POST['campaign_name'] ?? $campaignId;
            
            if (empty($campaignId)) {
                echo json_encode(['success' => false, 'message' => 'campaign_id is required']);
                exit;
            }
            
            echo $manager->createCampaign($campaignId, $campaignName);
        }
        break;
        
    case 'list':
        echo $manager->getCampaigns();
        break;
        
    default:
        echo json_encode([
            'success' => false, 
            'message' => 'Invalid action',
            'available_actions' => ['create', 'list']
        ]);
}
?>
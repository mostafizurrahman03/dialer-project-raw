<?php
require_once 'Database.php';

header('Content-Type: application/json');

class VoiceUpload {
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
        
        if (!isset($_FILES['voice_file'])) {
            return $this->response(false, 'No file uploaded');
        }
        
        $file = $_FILES['voice_file'];
        
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return $this->response(false, 'Upload error: ' . $file['error']);
        }
        
        if ($file['size'] > MAX_FILE_SIZE) {
            return $this->response(false, 'File too large. Max: ' . (MAX_FILE_SIZE/1024/1024) . 'MB');
        }
        
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ALLOWED_EXTENSIONS)) {
            return $this->response(false, 'Invalid file type. Allowed: ' . implode(', ', ALLOWED_EXTENSIONS));
        }
        
        // Create campaign directory inside the public folder
        $campaignDir = UPLOAD_DIR . $campaignId . '/';
        if (!file_exists($campaignDir)) {
            mkdir($campaignDir, 0777, true);
        }
        
        // Generate unique filename
        $filename = $campaignId . '_' . uniqid() . '.' . $ext;
        $destination = $campaignDir . $filename;
        
        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            $error = error_get_last();
            return $this->response(false, 'Failed to save file: ' . ($error['message'] ?? 'Unknown error'));
        }
        
        // Set file permissions
        chmod($destination, 0644);
        
        // Convert to GSM if needed (for Asterisk)
        if ($ext !== 'gsm' && $ext !== 'alaw' && $ext !== 'ulaw') {
            $gsmFile = $this->convertToGSM($destination);
            if ($gsmFile) {
                $filename = basename($gsmFile);
                $destination = $gsmFile;
            }
        }
        
        // Save to database
        if ($this->db->saveVoiceFile($filename, $file['name'], $file['size'], $campaignId)) {
            return $this->response(true, 'File uploaded successfully', [
                'filename' => $filename,
                'original_name' => $file['name'],
                'campaign_id' => $campaignId,
                'size' => $file['size'],
                'path' => $destination,
                'url' => BASE_URL . $campaignId . '/' . $filename,
                'web_url' => 'https://voiceblasting.wetechhub.com/ZhdVvjVEFjrrg0DoTdrWKnw4SVhVqVew/' . $campaignId . '/' . $filename
            ]);
        } else {
            return $this->response(false, 'Database save failed');
        }
    }
    
    private function convertToGSM($filepath) {
        $outputFile = preg_replace('/\.[^.]+$/', '', $filepath) . '.gsm';
        $command = "sox \"$filepath\" -r 8000 -c 1 \"$outputFile\" 2>/dev/null";
        exec($command, $output, $returnCode);
        
        if ($returnCode === 0 && file_exists($outputFile)) {
            // Remove original WAV/MP3 file
            unlink($filepath);
            return $outputFile;
        }
        return $filepath; // Return original if conversion failed
    }
    
    private function response($success, $message, $data = []) {
        return json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data
        ], JSON_PRETTY_PRINT);
    }
}

$uploader = new VoiceUpload();
echo $uploader->handleUpload();
?>

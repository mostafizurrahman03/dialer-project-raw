<?php
class AsteriskManager {
    private $socket;
    
    public function connect() {
        require_once 'config.php';
        
        $this->socket = @fsockopen(ASTERISK_HOST, ASTERISK_PORT, $errno, $errstr, 10);
        if (!$this->socket) {
            throw new Exception("Cannot connect to Asterisk: $errstr ($errno)");
        }
        
        // Login to AMI
        $this->sendCommand("Action: Login\r\nUsername: " . ASTERISK_USER . "\r\nSecret: " . ASTERISK_PASS . "\r\n\r\n");
        $response = $this->readResponse();
        
        if (strpos($response, 'Success') === false && strpos($response, 'Message: Authentication accepted') === false) {
            throw new Exception("Asterisk login failed. Response: " . substr($response, 0, 200));
        }
        
        return true;
    }
    
    public function originateCall($channel, $context, $extension, $priority, $callerid, $application, $data) {
        $cmd = "Action: Originate\r\n";
        $cmd .= "Channel: $channel\r\n";
        $cmd .= "Context: $context\r\n";
        $cmd .= "Extension: $extension\r\n";
        $cmd .= "Priority: $priority\r\n";
        $cmd .= "CallerID: $callerid\r\n";
        $cmd .= "Application: $application\r\n";
        $cmd .= "Data: $data\r\n\r\n";
        
        $this->sendCommand($cmd);
        return $this->readResponse();
    }
    
    public function playVoiceFile($number, $voiceFile, $campaignId) {
        // Format: Local/1234567890@from-internal/n,1,AGI(playvoice.php?file=filename&campaign=id)
        $channel = "Local/$number@from-internal/n";
        $application = "AGI";
        $data = "agi://127.0.0.1/playvoice.php?file=" . urlencode($voiceFile) . "&campaign=" . urlencode($campaignId);
        
        return $this->originateCall(
            $channel, 
            'from-internal', 
            's', 
            1, 
            '"Voice Blast" <' . $number . '>',
            $application,
            $data
        );
    }
    
    public function sendCommand($command) {
        fwrite($this->socket, $command);
    }
    
    public function readResponse() {
        $response = '';
        while (!feof($this->socket)) {
            $line = fgets($this->socket, 4096);
            $response .= $line;
            if (trim($line) == '' && strpos($response, "\r\n\r\n") !== false) {
                break;
            }
        }
        return $response;
    }
    
    public function disconnect() {
        if ($this->socket) {
            fclose($this->socket);
        }
    }
}
?>

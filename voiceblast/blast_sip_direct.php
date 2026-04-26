<?php
require_once 'Database.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'POST method required']);
    exit;
}

$campaignId = $_POST['campaign_id'] ?? '';
$voiceFile = $_POST['voice_file'] ?? '';
$limit = $_POST['limit'] ?? 10;

if (empty($campaignId) || empty($voiceFile)) {
    echo json_encode(['success' => false, 'message' => 'campaign_id and voice_file required']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// Get list and numbers
$result = $conn->query("SELECT list_id FROM vicidial_lists WHERE campaign_id = '$campaignId' LIMIT 1");
$row = $result->fetch_assoc();
$listId = $row['list_id'];

$numbers = $conn->query("
    SELECT lead_id, phone_number 
    FROM vicidial_list 
    WHERE list_id = '$listId' 
    AND status = 'NEW' 
    LIMIT $limit
");

$callResults = [];

// Create dialing script
$dialScript = "/tmp/dial_script_".time().".agi";
$scriptContent = "#!/usr/bin/php -q\n<?php\n";
$scriptContent .= "// Play voice then dial\n";
$scriptContent .= "fwrite(STDOUT, \"ANSWER\\n\");\n";
$scriptContent .= "fwrite(STDOUT, \"WAIT 1\\n\");\n";

$voicePath = "/srv/www/htdocs/ZhdVvjVEFjrrg0DoTdrWKnw4SVhVqVew/{$campaignId}/{$voiceFile}";
$voiceName = pathinfo($voiceFile, PATHINFO_FILENAME);
$scriptContent .= "fwrite(STDOUT, \"STREAM FILE \\\"{$voiceName}\\\" \\\"\\\"\\n\");\n";
$scriptContent .= "fwrite(STDOUT, \"WAIT 2\\n\");\n";

file_put_contents($dialScript, $scriptContent . "?>");
chmod($dialScript, 0755);

while ($row = $numbers->fetch_assoc()) {
    $phone = $row['phone_number'];
    $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
    
    // Update status
    $conn->query("UPDATE vicidial_list SET status = 'DIALING' WHERE lead_id = " . $row['lead_id']);
    
    // OPTION A: Direct SIP dial using your dialplan
    // Remove leading 0 (01927666222 → 1927666222)
    $sipNumber = substr($cleanPhone, 1);
    
    $cliCmd = "asterisk -rx 'channel originate Local/{$sipNumber}@from-agidial extension s@from-agidial' 2>&1";
    $output = shell_exec($cliCmd);
    
    // OPTION B: If fails, try different context
    if (strpos($output, 'Extension does not exist') !== false) {
        $cliCmd = "asterisk -rx 'channel originate SIP/{$sipNumber}@VB_RD extension s@from-internal' 2>&1";
        $output = shell_exec($cliCmd);
    }
    
    // OPTION C: Use System command
    if (strpos($output, 'Unable') !== false) {
        $sysCmd = "echo 'Channel: Local/{$sipNumber}@from-internal' > /tmp/call_$cleanPhone.call";
        $sysCmd .= " && echo 'Application: AGI' >> /tmp/call_$cleanPhone.call";
        $sysCmd .= " && echo 'Data: agi://127.0.0.1/playvoice.php?file={$voiceFile}&campaign={$campaignId}' >> /tmp/call_$cleanPhone.call";
        $sysCmd .= " && mv /tmp/call_$cleanPhone.call /var/spool/asterisk/outgoing/";
        shell_exec($sysCmd);
        $output = "Call file created in spool";
    }
    
    if (strpos($output, 'Extension does not exist') === false && 
        strpos($output, 'Unable to create channel') === false) {
        $status = 'queued';
        $message = "Dialing: {$sipNumber}";
    } else {
        $status = 'failed';
        $message = substr($output, 0, 100);
    }
    
    $callResults[] = [
        'lead_id' => $row['lead_id'],
        'number' => $phone,
        'sip_number' => $sipNumber,
        'status' => $status,
        'message' => $message
    ];
    
    usleep(500000); // 0.5s delay
}

unlink($dialScript);

echo json_encode([
    'success' => true,
    'message' => 'Voice blast executed',
    'data' => [
        'campaign_id' => $campaignId,
        'voice_file' => $voiceFile,
        'method' => 'direct_CLI',
        'total_calls' => count($callResults),
        'call_results' => $callResults
    ]
], JSON_PRETTY_PRINT);
?>

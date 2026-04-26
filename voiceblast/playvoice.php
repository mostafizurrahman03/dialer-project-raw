#!/usr/bin/php -q
<?php
// playvoice.php (AGI Script)
// Place in /var/lib/asterisk/agi-bin/

$uploadDir = '/var/spool/asterisk/voice_files/';

// Read AGI parameters
$in = "";
while (!feof(STDIN)) {
    $in .= fread(STDIN, 4096);
}

$lines = explode("\n", $in);
$agi = array();

foreach ($lines as $line) {
    if (preg_match('/^agi_(\w+)\s*:\s*(.*)$/', $line, $matches)) {
        $agi[$matches[1]] = trim($matches[2]);
    }
}

// Parse query string
$query = parse_url($agi['request'], PHP_URL_QUERY);
parse_str($query, $params);

$voiceFile = isset($params['file']) ? $params['file'] : '';
$campaign = isset($params['campaign']) ? $params['campaign'] : '';

// Build full path
if (!empty($campaign)) {
    $voiceFilePath = $campaign . '/' . $voiceFile;
} else {
    $voiceFilePath = $uploadDir . $voiceFile;
}

// Find actual file (with or without extension)
$fileFound = false;
if (file_exists($voiceFilePath)) {
    $fileFound = true;
    $playFile = $voiceFilePath;
} else {
    // Try without path, just filename
    $filename = basename($voiceFilePath);
    $searchDir = dirname($voiceFilePath);
    
    // Search for file with any extension
    $files = glob($searchDir . '/' . pathinfo($filename, PATHINFO_FILENAME) . '.*');
    if (!empty($files)) {
        $fileFound = true;
        $playFile = $files[0];
    }
}

if ($fileFound) {
    // Answer the call
    fwrite(STDOUT, "ANSWER\n");
    fflush(STDOUT);
    
    // Wait for 1 second
    fwrite(STDOUT, "WAIT 1\n");
    fflush(STDOUT);
    
    // Get filename without path and extension
    $fileToPlay = pathinfo($playFile, PATHINFO_FILENAME);
    
    // Play the voice file
    fwrite(STDOUT, "STREAM FILE \"$fileToPlay\" \"\"\n");
    fflush(STDOUT);
    
    // Wait for playback to complete
    fwrite(STDOUT, "WAIT 2\n");
    fflush(STDOUT);
    
    // Hang up
    fwrite(STDOUT, "HANGUP\n");
    fflush(STDOUT);
} else {
    // File not found
    error_log("Voice file not found: $voiceFilePath");
    fwrite(STDOUT, "STREAM FILE \"invalid\" \"\"\n");
    fflush(STDOUT);
    fwrite(STDOUT, "WAIT 1\n");
    fflush(STDOUT);
    fwrite(STDOUT, "HANGUP\n");
    fflush(STDOUT);
}
?>
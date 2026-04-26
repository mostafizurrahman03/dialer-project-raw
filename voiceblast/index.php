<?php
echo '<!DOCTYPE html><html><head><title>Voice Blasting API</title></head><body>';
echo '<h1>🎤 Voice Blasting API Server</h1>';
echo '<p><strong>Server:</strong> ' . $_SERVER['SERVER_NAME'] . '</p>';
echo '<p><strong>HTTPS:</strong> ' . (!empty($_SERVER['HTTPS']) ? 'Yes' : 'No') . '</p>';
echo '<h2>📡 Available API Endpoints:</h2>';
echo '<ul>';
echo '<li><a href="test.php">/test.php</a> - Test connection</li>';
echo '<li><a href="campaign.php?action=create">/campaign.php?action=create</a> - Create campaign</li>';
echo '<li><a href="upload.php">/upload.php</a> - Upload voice file</li>';
echo '<li><a href="upload_numbers.php">/upload_numbers.php</a> - Upload numbers</li>';
echo '<li><a href="blast.php">/blast.php</a> - Start voice blast</li>';
echo '</ul>';
echo '<h2>🔧 Test with cURL:</h2>';
echo '<pre>curl -k https://' . $_SERVER['SERVER_NAME'] . '/voiceblast/test.php</pre>';
echo '</body></html>';
?>

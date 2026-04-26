<?php
echo "UPLOAD_DIR: " . UPLOAD_DIR . "\n";
echo "Campaign dir: " . UPLOAD_DIR . "VOICE001/\n";
echo "Is writable: " . (is_writable(UPLOAD_DIR) ? 'Yes' : 'No') . "\n";
echo "Directory exists: " . (file_exists(UPLOAD_DIR) ? 'Yes' : 'No') . "\n";

// Test creating a file
$testFile = UPLOAD_DIR . 'test_write.txt';
if (file_put_contents($testFile, 'test')) {
    echo "Write test: SUCCESS\n";
    unlink($testFile);
} else {
    echo "Write test: FAILED\n";
    print_r(error_get_last());
}
?>

#!/bin/bash
echo "=== Database Check ==="

mysql -u cron -p1234 asterisk << 'SQL'
-- 1. Campaign check
SELECT '1. Campaigns:' as '';
SELECT campaign_id, campaign_name FROM vicidial_campaigns WHERE campaign_id LIKE 'VOICE%';

-- 2. Lists check
SELECT '\n2. Lists:' as '';
SELECT list_id, list_name, campaign_id FROM vicidial_lists WHERE campaign_id LIKE 'VOICE%';

-- 3. Numbers in list
SELECT '\n3. Numbers in VOICE001 list:' as '';
SELECT 
    vl.lead_id,
    vl.phone_number,
    vl.status,
    DATE(vl.entry_date) as entry_date,
    vls.list_name
FROM vicidial_list vl
JOIN vicidial_lists vls ON vl.list_id = vls.list_id
WHERE vls.campaign_id = 'VOICE001'
ORDER BY vl.lead_id DESC
LIMIT 10;

-- 4. Count by status
SELECT '\n4. Count by status:' as '';
SELECT 
    vl.status,
    COUNT(*) as count
FROM vicidial_list vl
JOIN vicidial_lists vls ON vl.list_id = vls.list_id
WHERE vls.campaign_id = 'VOICE001'
GROUP BY vl.status;
SQL

echo
echo "=== PHP Test ==="
cat > /tmp/test_query.php << 'PHP'
<?php
require_once '/srv/www/htdocs/voiceblast/Database.php';
$db = new Database();
$conn = $db->getConnection();

$result = $conn->query("SELECT list_id FROM vicidial_lists WHERE campaign_id = 'VOICE001' LIMIT 1");
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo "List ID: " . $row['list_id'] . "\n";
    
    $numbers = $conn->query("SELECT COUNT(*) as cnt FROM vicidial_list WHERE list_id = '" . $row['list_id'] . "'");
    $numRow = $numbers->fetch_assoc();
    echo "Numbers in list: " . $numRow['cnt'] . "\n";
} else {
    echo "No list found for VOICE001\n";
}
?>
PHP

php /tmp/test_query.php

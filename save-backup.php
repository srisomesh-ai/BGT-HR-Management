<?php
// ═══════════════════════════════════════════════════════
//  BharatGPS HR — Daily Attendance Backup
//  Upload to public_html/save-backup.php
// ═══════════════════════════════════════════════════════
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { echo json_encode(['ok'=>false,'error'=>'POST only']); exit; }

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!$data) { echo json_encode(['ok'=>false,'error'=>'Invalid JSON']); exit; }

$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

$today  = date('Y-m-d');
$saved  = [];
$failed = [];

// Save each key as separate dated file
foreach ($data as $key => $value) {
    if($key === '_savedBy') continue;
    $filename = $backupDir . '/' . $key . '-' . $today . '.json';
    $content  = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (file_put_contents($filename, $content) !== false) {
        $saved[] = $key;
    } else {
        $failed[] = $key;
    }
}

// Save full backup as single file
$fullBackup  = $backupDir . '/full-backup-' . $today . '.json';
$fullContent = json_encode([
    '_meta' => ['savedAt' => date('Y-m-d H:i:s'), 'totalKeys' => count($data)],
    'data'  => $data
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
if (file_put_contents($fullBackup, $fullContent) !== false) $saved[] = 'full-backup';

// Delete files older than 30 days
$files = glob($backupDir . '/*.json');
if ($files) {
    foreach ($files as $file) {
        if (filemtime($file) < strtotime('-30 days')) unlink($file);
    }
}

echo json_encode(['ok'=>count($failed)===0,'saved'=>$saved,'failed'=>$failed,'date'=>$today]);
?>

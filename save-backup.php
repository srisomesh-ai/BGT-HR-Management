<?php
// ═══════════════════════════════════════════════════════
//  BharatGPS HR — Daily Attendance Backup
//  Upload to public_html/save-backup.php
//
//  SETUP (once): create public_html/backup-key.php on the server
//  (NOT in git) containing:
//      <?php define('BACKUP_KEY', 'some-long-random-secret');
//  Then in the HR app: Admin Tools → Backup Now → enter the same key.
//  Requests without the right key are refused.
// ═══════════════════════════════════════════════════════
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Backup-Key');

function out($code, $arr) { http_response_code($code); echo json_encode($arr); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    out(405, ['ok'=>false,'error'=>'POST only']);

// ── 1. Key check ──
$keyFile = __DIR__ . '/backup-key.php';
if (file_exists($keyFile)) require $keyFile;
if (!defined('BACKUP_KEY') || strlen(BACKUP_KEY) < 12) {
    out(503, ['ok'=>false,'error'=>'Backup not configured on server (backup-key.php missing or key too short)']);
}
$given = $_SERVER['HTTP_X_BACKUP_KEY'] ?? '';
if (!is_string($given) || !hash_equals(BACKUP_KEY, $given)) {
    out(401, ['ok'=>false,'error'=>'Wrong or missing backup key']);
}

// ── 2. Input ──
$raw = file_get_contents('php://input');
if (strlen($raw) > 20 * 1024 * 1024) out(413, ['ok'=>false,'error'=>'Backup too large']);
$data = json_decode($raw, true);
if (!is_array($data)) out(400, ['ok'=>false,'error'=>'Invalid JSON']);

// Only these data names may be saved — nothing else can become a file name.
$ALLOWED = ['employees','attendance','attComments','salaryAdvances','approvals',
  'commissions','deductions','fieldWork','amendHistory','backDateRequests','leaveRequests',
  'docApprovals','userPasswords','adminActionLog','empPasswords','empClaims','payslipStatus'];

// ── 3. Backup folder: outside the public website if possible ──
$outside = dirname(__DIR__) . '/hr-backups';
if (is_dir($outside) || @mkdir($outside, 0750, true)) {
    $backupDir = $outside;
} else {
    // Fallback: inside the site, but locked against web access
    $backupDir = __DIR__ . '/backups';
    if (!is_dir($backupDir)) @mkdir($backupDir, 0750, true);
    if (!file_exists($backupDir . '/.htaccess')) {
        @file_put_contents($backupDir . '/.htaccess', "Order deny,allow\nDeny from all\nRequire all denied\n");
    }
    if (!file_exists($backupDir . '/index.html')) @file_put_contents($backupDir . '/index.html', '');
}
if (!is_dir($backupDir) || !is_writable($backupDir)) out(500, ['ok'=>false,'error'=>'Backup folder not writable']);

$today  = date('Y-m-d');
$saved  = [];
$failed = [];
$clean  = [];

foreach ($data as $key => $value) {
    if ($key === '_savedBy') continue;
    if (!in_array($key, $ALLOWED, true)) { $failed[] = 'ignored:' . substr(preg_replace('/[^A-Za-z0-9_]/', '', (string)$key), 0, 40); continue; }
    $clean[$key] = $value;
    $content = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (file_put_contents($backupDir . '/' . $key . '-' . $today . '.json', $content) !== false) $saved[] = $key;
    else $failed[] = $key;
}

$savedBy = substr(preg_replace('/[^A-Za-z0-9_.@ -]/', '', (string)($data['_savedBy'] ?? '')), 0, 60);
$fullContent = json_encode([
    '_meta' => ['savedAt' => date('Y-m-d H:i:s'), 'savedBy' => $savedBy, 'totalKeys' => count($clean)],
    'data'  => $clean
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
if (file_put_contents($backupDir . '/full-backup-' . $today . '.json', $fullContent) !== false) $saved[] = 'full-backup';
else $failed[] = 'full-backup';

// Delete backups older than 30 days
foreach (glob($backupDir . '/*.json') ?: [] as $file) {
    if (filemtime($file) < strtotime('-30 days')) @unlink($file);
}

$realFailed = array_filter($failed, function($f){ return strpos($f, 'ignored:') !== 0; });
out(200, ['ok'=>count($realFailed)===0,'saved'=>$saved,'failed'=>$failed,'date'=>$today]);

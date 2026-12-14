<?php
/**
 * @filesource modules/saraban/tests/cli-number-worker.php
 *
 * ตัวช่วยของ cli-test.php: ออกเลขหลายครั้งจากกระบวนการแยก เพื่อทดสอบคำขอพร้อมกัน
 * php modules/saraban/tests/cli-number-worker.php <owner_id> <จำนวน> <ปี พ.ศ.> <รหัสหน่วยงาน> [รหัสคำขอ]
 * พิมพ์ลำดับที่ได้และสถานะเป็น JSON (ใส่รหัสคำขอ = ส่งคำขอเดิมซ้ำ)
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */
if (PHP_SAPI !== 'cli' || $argc < 5) {
    http_response_code(404);
    exit(1);
}
$root = dirname(__DIR__, 3);
chdir($root);
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/api.php';
$_SERVER['SCRIPT_NAME'] = '/api.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
include $root.'/load.php';
Kotchasan::createWebApplication('Gcms\Config');

$seqs = [];
$statuses = [];
$errors = [];
$key = isset($argv[5]) ? $argv[5] : '';
for ($i = 0; $i < (int) $argv[2]; $i++) {
    try {
        $result = \Saraban\Numbers\Model::issue((int) $argv[1], 0, 'external', ['doc_no' => $argv[4].'/'], (int) $argv[3], $key);
        $statuses[] = $result['status'];
        if (isset($result['number'])) {
            $seqs[] = $result['number']['seq'];
        } else {
            $errors[] = $result['message'];
        }
    } catch (\Throwable $e) {
        $errors[] = $e->getMessage();
    }
}
echo json_encode(['seqs' => $seqs, 'statuses' => $statuses, 'errors' => $errors], JSON_UNESCAPED_UNICODE);

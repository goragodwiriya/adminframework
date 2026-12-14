<?php
/**
 * @filesource modules/saraban/install/upgrade.php
 *
 * พาฐานเดิมมาถึงนิยามใน modules/saraban/install/database.sql
 * install/upgrade_core.php include ไฟล์นี้ให้เอง ตัวแปรที่ใช้ได้: $db $db_config $prefix $content $config
 * ต้องรันซ้ำได้ (idempotent) และผลต้องเหมือนการติดตั้งใหม่ทุกตัวอักษร
 */

// =============================================================================
// saraban_document — หนังสือที่ผู้ใช้จัดทำ
// =============================================================================
$table_saraban_document = $prefix.'_saraban_document';
if (ensureTable($db, $prefix, $table_saraban_document)) {
    $content[] = '<li class="correct">saraban_document: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_document)) {
        $content[] = '<li class="correct">saraban_document: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_document อัปเกรดสำเร็จ</li>';
}

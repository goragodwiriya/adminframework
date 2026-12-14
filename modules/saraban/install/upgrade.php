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

// =============================================================================
// saraban_directory — ผู้ลงนามและสมุดผู้รับของหน่วยงาน
// =============================================================================
$table_saraban_directory = $prefix.'_saraban_directory';
if (ensureTable($db, $prefix, $table_saraban_directory)) {
    $content[] = '<li class="correct">saraban_directory: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_directory)) {
        $content[] = '<li class="correct">saraban_directory: แปลงเป็น utf8mb4</li>';
    }
    // ช่วงอำนาจลงนามของผู้ลงนาม (เพิ่มในเฟส 2)
    foreach (['valid_from' => 'acting_for', 'valid_to' => 'valid_from'] as $_col => $_after) {
        if (ensureColumn($db, $table_saraban_directory, $_col, 'date', true, null, '', $_after)) {
            $content[] = '<li class="correct">saraban_directory: เพิ่มคอลัมน์ '.$_col.'</li>';
        }
    }
    $content[] = '<li class="correct">saraban_directory อัปเกรดสำเร็จ</li>';
}

// =============================================================================
// saraban_template — ต้นแบบข้อความของผู้ใช้
// =============================================================================
$table_saraban_template = $prefix.'_saraban_template';
if (ensureTable($db, $prefix, $table_saraban_template)) {
    $content[] = '<li class="correct">saraban_template: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_template)) {
        $content[] = '<li class="correct">saraban_template: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_template อัปเกรดสำเร็จ</li>';
}

// =============================================================================
// saraban_template_pin — หมุดต้นแบบของผู้ใช้
// =============================================================================
$table_saraban_template_pin = $prefix.'_saraban_template_pin';
if (ensureTable($db, $prefix, $table_saraban_template_pin)) {
    $content[] = '<li class="correct">saraban_template_pin: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_template_pin)) {
        $content[] = '<li class="correct">saraban_template_pin: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_template_pin อัปเกรดสำเร็จ</li>';
}

// =============================================================================
// saraban_counter — เลขล่าสุดของแต่ละทะเบียน
// =============================================================================
$table_saraban_counter = $prefix.'_saraban_counter';
if (ensureTable($db, $prefix, $table_saraban_counter)) {
    $content[] = '<li class="correct">saraban_counter: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_counter)) {
        $content[] = '<li class="correct">saraban_counter: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_counter อัปเกรดสำเร็จ</li>';
}

// =============================================================================
// saraban_number — ทะเบียนเลขที่ออกแล้ว
// =============================================================================
$table_saraban_number = $prefix.'_saraban_number';
if (ensureTable($db, $prefix, $table_saraban_number)) {
    $content[] = '<li class="correct">saraban_number: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_number)) {
        $content[] = '<li class="correct">saraban_number: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_number อัปเกรดสำเร็จ</li>';
}

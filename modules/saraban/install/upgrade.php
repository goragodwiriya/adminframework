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
    // ขั้นตอนงานขององค์กร (เพิ่มในเฟส 3) ฉบับเดิมเป็นร่างส่วนตัวทั้งหมด
    $_cols = [
        ['status', 'varchar(20)', false, 'draft', 'revision'],
        ['department', 'varchar(10)', false, '', 'status'],
        ['access', 'varchar(10)', false, 'normal', 'department'],
        ['version_no', 'int(11)', false, '1', 'access'],
        ['status_at', 'datetime', true, null, 'version_no']
    ];
    foreach ($_cols as $_col) {
        if (ensureColumn($db, $table_saraban_document, $_col[0], $_col[1], $_col[2], $_col[3], '', $_col[4])) {
            $content[] = '<li class="correct">saraban_document: เพิ่มคอลัมน์ '.$_col[0].'</li>';
        }
    }
    if (ensureIndexes($db, $table_saraban_document, ['status_department' => '`status`, `department`'])) {
        $content[] = '<li class="correct">saraban_document: เพิ่มดัชนี status_department</li>';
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

// =============================================================================
// saraban_event — เหตุการณ์ของหนังสือและหนังสือรับ (เฟส 3)
// =============================================================================
$table_saraban_event = $prefix.'_saraban_event';
if (ensureTable($db, $prefix, $table_saraban_event)) {
    $content[] = '<li class="correct">saraban_event: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_event)) {
        $content[] = '<li class="correct">saraban_event: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_event อัปเกรดสำเร็จ</li>';
}

// =============================================================================
// saraban_version — สำเนาข้อมูลทุกครั้งที่ส่งเข้าขั้นตอน (เฟส 3)
// =============================================================================
$table_saraban_version = $prefix.'_saraban_version';
if (ensureTable($db, $prefix, $table_saraban_version)) {
    $content[] = '<li class="correct">saraban_version: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_version)) {
        $content[] = '<li class="correct">saraban_version: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_version อัปเกรดสำเร็จ</li>';
}

// =============================================================================
// saraban_file — ไฟล์ฉบับจริง สิ่งที่ส่งมาด้วย และไฟล์หนังสือรับ (เฟส 3)
// =============================================================================
$table_saraban_file = $prefix.'_saraban_file';
if (ensureTable($db, $prefix, $table_saraban_file)) {
    $content[] = '<li class="correct">saraban_file: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_file)) {
        $content[] = '<li class="correct">saraban_file: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_file อัปเกรดสำเร็จ</li>';
}

// =============================================================================
// saraban_incoming — ทะเบียนหนังสือรับ (เฟส 3)
// =============================================================================
$table_saraban_incoming = $prefix.'_saraban_incoming';
if (ensureTable($db, $prefix, $table_saraban_incoming)) {
    $content[] = '<li class="correct">saraban_incoming: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_incoming)) {
        $content[] = '<li class="correct">saraban_incoming: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_incoming อัปเกรดสำเร็จ</li>';
}

// =============================================================================
// saraban_dispatch — บันทึกการส่งและการตอบรับ (เฟส 3)
// =============================================================================
$table_saraban_dispatch = $prefix.'_saraban_dispatch';
if (ensureTable($db, $prefix, $table_saraban_dispatch)) {
    $content[] = '<li class="correct">saraban_dispatch: สร้างตารางใหม่</li>';
} else {
    if (convertToUtf8mb4($db, $table_saraban_dispatch)) {
        $content[] = '<li class="correct">saraban_dispatch: แปลงเป็น utf8mb4</li>';
    }
    $content[] = '<li class="correct">saraban_dispatch อัปเกรดสำเร็จ</li>';
}

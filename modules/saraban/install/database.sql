-- ---------------------------------------------------------------------------
-- modules/saraban/install/database.sql — ตารางของโมดูลสารบรรณ
--
-- saraban_document : หนังสือที่ผู้ใช้จัดทำ หนึ่งแถวต่อหนึ่งฉบับ
--   doc_type      ชนิดแบบ ชื่อแบบใน models/forms.php เช่น external, minutes
--   form_version  รุ่นแบบที่ใช้จัดหน้า (ฉบับเดิมเปิดด้วยรุ่นเดิมเสมอ ไม่ปรับตามแบบใหม่เอง)
--   content       ข้อมูลที่กรอก (JSON) — ชื่อเรื่อง เลขที่ และวันที่คัดลอกออกมาไว้ค้นหา
--   revision      รุ่นข้อมูล เพิ่มทีละ 1 ทุกครั้งที่บันทึก ใช้กันการบันทึกทับจากสองหน้าต่าง
--   owner_id      ผู้สร้าง ทุกคำขอตรวจกับคอลัมน์นี้
--   status        draft | returned | review | endorsed | approved | numbered | signed | sent | archived (เฟส 3)
--                 แก้ข้อมูลได้เฉพาะ draft และ returned ขั้นอื่นเปลี่ยนด้วยคำสั่งใน models/workflow.php เท่านั้น
--   department    แผนกของเจ้าของ (user_meta department) ใช้จำกัดผู้ตรวจ ผู้ลงนาม และสารบรรณให้อยู่ในหน่วยเดียวกัน
--   access        normal | restricted (จำกัด: เห็นเฉพาะเจ้าของ ผู้ที่ทำงานกับฉบับนี้ ผู้ตรวจสอบ และผู้ดูแล)
--   version_no    รุ่นของหนังสือ แก้หลังลงนามต้องเปิดรุ่นใหม่และลงนามใหม่ ไฟล์รุ่นเดิมยังเก็บไว้
--
-- saraban_directory : รายชื่อของหน่วยงานที่ผู้ดูแลตั้งไว้ (ข้อมูลหน่วยงานอยู่ที่ datas/saraban/org.json)
--   kind          signer = ผู้ลงนาม | recipient = สมุดผู้รับ
--   name          signer: ชื่อเต็ม | recipient: ชื่อหรือตำแหน่งผู้รับตามที่พิมพ์ในหนังสือ
--   position      signer: ตำแหน่ง (หลายบรรทัด) | recipient: ไม่ใช้
--   acting        signer: รักษาราชการแทน | ปฏิบัติราชการแทน | รักษาการในตำแหน่ง | ว่าง
--   acting_for    signer: ตำแหน่งที่ลงนามแทน
--   valid_from    signer: วันแรกที่มีอำนาจลงนาม (ว่าง = ไม่จำกัด)
--   valid_to      signer: วันสุดท้ายที่มีอำนาจลงนาม (ว่าง = ไม่จำกัด) เช่น ช่วงรักษาราชการแทน
--   salutation    recipient: คำขึ้นต้น
--   หนังสือที่ใช้รายชื่อแล้วคัดลอกค่าไปเก็บในฉบับ แก้รายชื่อทีหลังฉบับเดิมไม่เปลี่ยน
--
-- saraban_template : ต้นแบบข้อความของผู้ใช้ (ต้นแบบของระบบอยู่ในโค้ด models/templates.php)
--   content       เฉพาะช่องเนื้อความเป็น JSON ไม่มีเลขที่ วันที่ ผู้รับ ผู้ลงนาม
--   shared        1 = แชร์ให้ผู้ใช้สารบรรณทุกคนในหน่วยงาน (ล้างข้อมูลเฉพาะรายก่อนแชร์)
-- saraban_template_pin : หมุดของผู้ใช้แต่ละคน template_key = "b-ชื่อ" (ของระบบ) หรือ id
--
-- saraban_counter : เลขล่าสุดของแต่ละทะเบียน แยก register (send | certificate | order) หน่วยงาน (unit) และปี พ.ศ.
--   ออกเลขด้วยการเพิ่ม last_no ในธุรกรรม แถวถูกล็อกจนจบธุรกรรม คำขอพร้อมกันจึงได้เลขไม่ซ้ำ
-- saraban_number : เลขที่ออกแล้วทุกเลข (ทะเบียน) ไม่ลบ และไม่นำเลขที่ยกเลิกกลับมาใช้
--   request_key   รหัสคำขอจากหน้าจอ ส่งซ้ำ (เช่น เครือข่ายขาดแล้วกดใหม่) ได้เลขเดิม
--
-- เฟส 3 สารบรรณองค์กร
-- saraban_event    : ทุกการกระทำในขั้นตอน (ส่งตรวจ เห็นชอบ ตีกลับ ลงนาม ส่ง รับ มอบหมาย ...) ไม่แก้ไม่ลบ
--   content_hash    SHA-256 ของข้อมูลหนังสือขณะนั้น (ใช้ไล่ว่าแต่ละขั้นทำกับข้อมูลชุดใด)
-- saraban_version  : สำเนาข้อมูลหนังสือทุกครั้งที่ส่งเข้าขั้นตอน (document_id + revision ไม่ซ้ำ)
-- saraban_file     : ไฟล์ที่เก็บใน datas/saraban/files พร้อม SHA-256 kind = signed (PDF ฉบับลงนาม)
--                    enclosure (สิ่งที่ส่งมาด้วย) incoming (ไฟล์หนังสือรับ) ลบแล้วเก็บแถวไว้พร้อมผู้ลบ
-- saraban_incoming : ทะเบียนหนังสือรับ เลขรับนับแยกแผนกและปี พ.ศ. ผ่าน saraban_counter (register = receive)
--   status          received | assigned | done | cancelled
-- saraban_dispatch : การส่งหนังสือที่ลงนามแล้วแต่ละครั้ง ช่องทาง ผู้รับ หลักฐาน และการตอบรับ
--   status        used | cancelled พร้อมเหตุผล ผู้ยกเลิก และเวลา
--
-- ⚠️ แก้ไฟล์นี้แล้วต้องแก้ database.sqlite.sql database.pgsql.sql และ upgrade.php ด้วย
-- ---------------------------------------------------------------------------

CREATE TABLE `{prefix}_saraban_document` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `owner_id` int(11) NOT NULL,
  `doc_type` varchar(20) NOT NULL,
  `form_version` smallint(5) NOT NULL DEFAULT 1,
  `title` varchar(255) NOT NULL DEFAULT '',
  `doc_no` varchar(100) NOT NULL DEFAULT '',
  `doc_date` date DEFAULT NULL,
  `content` mediumtext DEFAULT NULL,
  `revision` int(11) NOT NULL DEFAULT 1,
  `status` varchar(20) NOT NULL DEFAULT 'draft',
  `department` varchar(10) NOT NULL DEFAULT '',
  `access` varchar(10) NOT NULL DEFAULT 'normal',
  `version_no` int(11) NOT NULL DEFAULT 1,
  `status_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `owner_updated` (`owner_id`,`updated_at`),
  KEY `owner_type` (`owner_id`,`doc_type`),
  KEY `status_department` (`status`,`department`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_directory` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kind` varchar(10) NOT NULL,
  `name` varchar(255) NOT NULL DEFAULT '',
  `position` text DEFAULT NULL,
  `acting` varchar(30) NOT NULL DEFAULT '',
  `acting_for` varchar(255) NOT NULL DEFAULT '',
  `valid_from` date DEFAULT NULL,
  `valid_to` date DEFAULT NULL,
  `salutation` varchar(100) NOT NULL DEFAULT '',
  `sort` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `kind_sort` (`kind`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_template` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `owner_id` int(11) NOT NULL,
  `doc_type` varchar(20) NOT NULL,
  `name` varchar(150) NOT NULL DEFAULT '',
  `content` mediumtext DEFAULT NULL,
  `shared` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `owner_type` (`owner_id`,`doc_type`),
  KEY `shared_type` (`shared`,`doc_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_template_pin` (
  `user_id` int(11) NOT NULL,
  `template_key` varchar(32) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`user_id`,`template_key`),
  KEY `template_key` (`template_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_counter` (
  `register` varchar(20) NOT NULL,
  `unit` varchar(100) NOT NULL DEFAULT '',
  `year` smallint(5) NOT NULL,
  `last_no` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`register`,`unit`,`year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_number` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `register` varchar(20) NOT NULL,
  `unit` varchar(100) NOT NULL DEFAULT '',
  `year` smallint(5) NOT NULL,
  `seq` int(11) NOT NULL,
  `doc_no` varchar(100) NOT NULL,
  `document_id` int(11) DEFAULT NULL,
  `owner_id` int(11) NOT NULL,
  `request_key` varchar(64) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'used',
  `cancel_reason` varchar(255) NOT NULL DEFAULT '',
  `cancelled_by` int(11) DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `register_seq` (`register`,`unit`,`year`,`seq`),
  UNIQUE KEY `request_key` (`request_key`),
  KEY `document_id` (`document_id`),
  KEY `owner_id` (`owner_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_event` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `document_id` int(11) DEFAULT NULL,
  `incoming_id` int(11) DEFAULT NULL,
  `action` varchar(20) NOT NULL,
  `from_status` varchar(20) NOT NULL DEFAULT '',
  `to_status` varchar(20) NOT NULL DEFAULT '',
  `version_no` int(11) NOT NULL DEFAULT 1,
  `revision` int(11) NOT NULL DEFAULT 0,
  `content_hash` varchar(64) NOT NULL DEFAULT '',
  `actor_id` int(11) NOT NULL,
  `reason` varchar(500) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `document_id` (`document_id`,`id`),
  KEY `incoming_id` (`incoming_id`,`id`),
  KEY `actor_id` (`actor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_version` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `document_id` int(11) NOT NULL,
  `version_no` int(11) NOT NULL DEFAULT 1,
  `revision` int(11) NOT NULL,
  `content` mediumtext DEFAULT NULL,
  `content_hash` varchar(64) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_revision` (`document_id`,`revision`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_file` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `document_id` int(11) DEFAULT NULL,
  `incoming_id` int(11) DEFAULT NULL,
  `kind` varchar(20) NOT NULL,
  `version_no` int(11) NOT NULL DEFAULT 1,
  `name` varchar(255) NOT NULL DEFAULT '',
  `mime` varchar(100) NOT NULL DEFAULT '',
  `size` int(11) NOT NULL DEFAULT 0,
  `sha256` varchar(64) NOT NULL,
  `path` varchar(255) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  `removed_by` int(11) DEFAULT NULL,
  `removed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `document_id` (`document_id`,`kind`),
  KEY `incoming_id` (`incoming_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_incoming` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `department` varchar(10) NOT NULL DEFAULT '',
  `year` smallint(5) NOT NULL,
  `seq` int(11) NOT NULL,
  `receive_no` varchar(30) NOT NULL,
  `received_at` datetime NOT NULL,
  `channel` varchar(20) NOT NULL DEFAULT '',
  `sender` varchar(255) NOT NULL DEFAULT '',
  `ref_no` varchar(100) NOT NULL DEFAULT '',
  `ref_date` date DEFAULT NULL,
  `subject` varchar(255) NOT NULL DEFAULT '',
  `recipient` varchar(255) NOT NULL DEFAULT '',
  `urgency` varchar(10) NOT NULL DEFAULT 'normal',
  `access` varchar(10) NOT NULL DEFAULT 'normal',
  `assigned_to` int(11) DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'received',
  `reply_document_id` int(11) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `request_key` varchar(64) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `department_seq` (`department`,`year`,`seq`),
  UNIQUE KEY `request_key` (`request_key`),
  KEY `assigned_status` (`assigned_to`,`status`),
  KEY `sender_ref` (`ref_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `{prefix}_saraban_dispatch` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `document_id` int(11) NOT NULL,
  `version_no` int(11) NOT NULL DEFAULT 1,
  `sent_at` datetime NOT NULL,
  `channel` varchar(20) NOT NULL DEFAULT '',
  `recipient` varchar(255) NOT NULL DEFAULT '',
  `reference` varchar(255) NOT NULL DEFAULT '',
  `acknowledged_at` datetime DEFAULT NULL,
  `ack_note` varchar(255) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `document_id` (`document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

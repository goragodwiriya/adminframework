-- ---------------------------------------------------------------------------
-- modules/saraban/install/database.sql — ตารางของโมดูลสารบรรณ
--
-- saraban_document : หนังสือที่ผู้ใช้จัดทำ หนึ่งแถวต่อหนึ่งฉบับ
--   doc_type      ชนิดแบบ ชื่อแบบใน models/forms.php เช่น external, minutes
--   form_version  รุ่นแบบที่ใช้จัดหน้า (ฉบับเดิมเปิดด้วยรุ่นเดิมเสมอ ไม่ปรับตามแบบใหม่เอง)
--   content       ข้อมูลที่กรอก (JSON) — ชื่อเรื่อง เลขที่ และวันที่คัดลอกออกมาไว้ค้นหา
--   revision      รุ่นข้อมูล เพิ่มทีละ 1 ทุกครั้งที่บันทึก ใช้กันการบันทึกทับจากสองหน้าต่าง
--   owner_id      ผู้สร้าง ทุกคำขอตรวจกับคอลัมน์นี้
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
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `owner_updated` (`owner_id`,`updated_at`),
  KEY `owner_type` (`owner_id`,`doc_type`)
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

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
--   salutation    recipient: คำขึ้นต้น
--   หนังสือที่ใช้รายชื่อแล้วคัดลอกค่าไปเก็บในฉบับ แก้รายชื่อทีหลังฉบับเดิมไม่เปลี่ยน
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
  `salutation` varchar(100) NOT NULL DEFAULT '',
  `sort` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `kind_sort` (`kind`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

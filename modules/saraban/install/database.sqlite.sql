-- ---------------------------------------------------------------------------
-- modules/saraban/install/database.sqlite.sql — คู่ของ database.sql สำหรับ SQLite
-- (ดูคำอธิบายคอลัมน์ใน database.sql)
-- ---------------------------------------------------------------------------

CREATE TABLE "{prefix}_saraban_document" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "owner_id" int(11) NOT NULL,
  "doc_type" varchar(20) NOT NULL,
  "form_version" smallint(5) NOT NULL DEFAULT 1,
  "title" varchar(255) NOT NULL DEFAULT '',
  "doc_no" varchar(100) NOT NULL DEFAULT '',
  "doc_date" date DEFAULT NULL,
  "content" mediumtext DEFAULT NULL,
  "revision" int(11) NOT NULL DEFAULT 1,
  "created_at" datetime NOT NULL,
  "updated_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_saraban_document_owner_updated" ON "{prefix}_saraban_document" ("owner_id", "updated_at");
CREATE INDEX "{prefix}_saraban_document_owner_type" ON "{prefix}_saraban_document" ("owner_id", "doc_type");

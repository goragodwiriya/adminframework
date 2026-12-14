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

CREATE TABLE "{prefix}_saraban_directory" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "kind" varchar(10) NOT NULL,
  "name" varchar(255) NOT NULL DEFAULT '',
  "position" text DEFAULT NULL,
  "acting" varchar(30) NOT NULL DEFAULT '',
  "acting_for" varchar(255) NOT NULL DEFAULT '',
  "salutation" varchar(100) NOT NULL DEFAULT '',
  "sort" int(11) NOT NULL DEFAULT 0,
  "created_at" datetime NOT NULL,
  "updated_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_saraban_directory_kind_sort" ON "{prefix}_saraban_directory" ("kind", "sort");

CREATE TABLE "{prefix}_saraban_template" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "owner_id" int(11) NOT NULL,
  "doc_type" varchar(20) NOT NULL,
  "name" varchar(150) NOT NULL DEFAULT '',
  "content" text DEFAULT NULL,
  "shared" tinyint(1) NOT NULL DEFAULT 0,
  "created_at" datetime NOT NULL,
  "updated_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_saraban_template_owner_type" ON "{prefix}_saraban_template" ("owner_id", "doc_type");
CREATE INDEX "{prefix}_saraban_template_shared_type" ON "{prefix}_saraban_template" ("shared", "doc_type");

CREATE TABLE "{prefix}_saraban_template_pin" (
  "user_id" int(11) NOT NULL,
  "template_key" varchar(32) NOT NULL,
  "created_at" datetime NOT NULL,
  PRIMARY KEY ("user_id", "template_key")
);
CREATE INDEX "{prefix}_saraban_template_pin_template_key" ON "{prefix}_saraban_template_pin" ("template_key");

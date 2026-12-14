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
  "status" varchar(20) NOT NULL DEFAULT 'draft',
  "department" varchar(10) NOT NULL DEFAULT '',
  "access" varchar(10) NOT NULL DEFAULT 'normal',
  "version_no" int(11) NOT NULL DEFAULT 1,
  "status_at" datetime DEFAULT NULL,
  "created_at" datetime NOT NULL,
  "updated_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_saraban_document_owner_updated" ON "{prefix}_saraban_document" ("owner_id", "updated_at");
CREATE INDEX "{prefix}_saraban_document_owner_type" ON "{prefix}_saraban_document" ("owner_id", "doc_type");
CREATE INDEX "{prefix}_saraban_document_status_department" ON "{prefix}_saraban_document" ("status", "department");

CREATE TABLE "{prefix}_saraban_directory" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "kind" varchar(10) NOT NULL,
  "name" varchar(255) NOT NULL DEFAULT '',
  "position" text DEFAULT NULL,
  "acting" varchar(30) NOT NULL DEFAULT '',
  "acting_for" varchar(255) NOT NULL DEFAULT '',
  "valid_from" date DEFAULT NULL,
  "valid_to" date DEFAULT NULL,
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

CREATE TABLE "{prefix}_saraban_counter" (
  "register" varchar(20) NOT NULL,
  "unit" varchar(100) NOT NULL DEFAULT '',
  "year" smallint(5) NOT NULL,
  "last_no" int(11) NOT NULL DEFAULT 0,
  "updated_at" datetime NOT NULL,
  PRIMARY KEY ("register", "unit", "year")
);
CREATE TABLE "{prefix}_saraban_number" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "register" varchar(20) NOT NULL,
  "unit" varchar(100) NOT NULL DEFAULT '',
  "year" smallint(5) NOT NULL,
  "seq" int(11) NOT NULL,
  "doc_no" varchar(100) NOT NULL,
  "document_id" int(11) DEFAULT NULL,
  "owner_id" int(11) NOT NULL,
  "request_key" varchar(64) NOT NULL,
  "status" varchar(10) NOT NULL DEFAULT 'used',
  "cancel_reason" varchar(255) NOT NULL DEFAULT '',
  "cancelled_by" int(11) DEFAULT NULL,
  "cancelled_at" datetime DEFAULT NULL,
  "created_at" datetime NOT NULL
);
CREATE UNIQUE INDEX "{prefix}_saraban_number_register_seq" ON "{prefix}_saraban_number" ("register", "unit", "year", "seq");
CREATE UNIQUE INDEX "{prefix}_saraban_number_request_key" ON "{prefix}_saraban_number" ("request_key");
CREATE INDEX "{prefix}_saraban_number_document_id" ON "{prefix}_saraban_number" ("document_id");
CREATE INDEX "{prefix}_saraban_number_owner_id" ON "{prefix}_saraban_number" ("owner_id");

CREATE TABLE "{prefix}_saraban_event" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "document_id" int(11) DEFAULT NULL,
  "incoming_id" int(11) DEFAULT NULL,
  "action" varchar(20) NOT NULL,
  "from_status" varchar(20) NOT NULL DEFAULT '',
  "to_status" varchar(20) NOT NULL DEFAULT '',
  "version_no" int(11) NOT NULL DEFAULT 1,
  "revision" int(11) NOT NULL DEFAULT 0,
  "content_hash" varchar(64) NOT NULL DEFAULT '',
  "actor_id" int(11) NOT NULL,
  "reason" varchar(500) NOT NULL DEFAULT '',
  "created_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_saraban_event_document_id" ON "{prefix}_saraban_event" ("document_id", "id");
CREATE INDEX "{prefix}_saraban_event_incoming_id" ON "{prefix}_saraban_event" ("incoming_id", "id");
CREATE INDEX "{prefix}_saraban_event_actor_id" ON "{prefix}_saraban_event" ("actor_id");

CREATE TABLE "{prefix}_saraban_version" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "document_id" int(11) NOT NULL,
  "version_no" int(11) NOT NULL DEFAULT 1,
  "revision" int(11) NOT NULL,
  "content" mediumtext DEFAULT NULL,
  "content_hash" varchar(64) NOT NULL,
  "created_by" int(11) NOT NULL,
  "created_at" datetime NOT NULL
);
CREATE UNIQUE INDEX "{prefix}_saraban_version_document_revision" ON "{prefix}_saraban_version" ("document_id", "revision");

CREATE TABLE "{prefix}_saraban_file" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "document_id" int(11) DEFAULT NULL,
  "incoming_id" int(11) DEFAULT NULL,
  "kind" varchar(20) NOT NULL,
  "version_no" int(11) NOT NULL DEFAULT 1,
  "name" varchar(255) NOT NULL DEFAULT '',
  "mime" varchar(100) NOT NULL DEFAULT '',
  "size" int(11) NOT NULL DEFAULT 0,
  "sha256" varchar(64) NOT NULL,
  "path" varchar(255) NOT NULL,
  "created_by" int(11) NOT NULL,
  "created_at" datetime NOT NULL,
  "removed_by" int(11) DEFAULT NULL,
  "removed_at" datetime DEFAULT NULL
);
CREATE INDEX "{prefix}_saraban_file_document_id" ON "{prefix}_saraban_file" ("document_id", "kind");
CREATE INDEX "{prefix}_saraban_file_incoming_id" ON "{prefix}_saraban_file" ("incoming_id");

CREATE TABLE "{prefix}_saraban_incoming" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "department" varchar(10) NOT NULL DEFAULT '',
  "year" smallint(5) NOT NULL,
  "seq" int(11) NOT NULL,
  "receive_no" varchar(30) NOT NULL,
  "received_at" datetime NOT NULL,
  "channel" varchar(20) NOT NULL DEFAULT '',
  "sender" varchar(255) NOT NULL DEFAULT '',
  "ref_no" varchar(100) NOT NULL DEFAULT '',
  "ref_date" date DEFAULT NULL,
  "subject" varchar(255) NOT NULL DEFAULT '',
  "recipient" varchar(255) NOT NULL DEFAULT '',
  "urgency" varchar(10) NOT NULL DEFAULT 'normal',
  "access" varchar(10) NOT NULL DEFAULT 'normal',
  "assigned_to" int(11) DEFAULT NULL,
  "due_date" date DEFAULT NULL,
  "status" varchar(20) NOT NULL DEFAULT 'received',
  "reply_document_id" int(11) DEFAULT NULL,
  "note" text DEFAULT NULL,
  "request_key" varchar(64) NOT NULL,
  "created_by" int(11) NOT NULL,
  "created_at" datetime NOT NULL,
  "updated_at" datetime NOT NULL
);
CREATE UNIQUE INDEX "{prefix}_saraban_incoming_department_seq" ON "{prefix}_saraban_incoming" ("department", "year", "seq");
CREATE UNIQUE INDEX "{prefix}_saraban_incoming_request_key" ON "{prefix}_saraban_incoming" ("request_key");
CREATE INDEX "{prefix}_saraban_incoming_assigned_status" ON "{prefix}_saraban_incoming" ("assigned_to", "status");
CREATE INDEX "{prefix}_saraban_incoming_sender_ref" ON "{prefix}_saraban_incoming" ("ref_no");

CREATE TABLE "{prefix}_saraban_dispatch" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "document_id" int(11) NOT NULL,
  "version_no" int(11) NOT NULL DEFAULT 1,
  "sent_at" datetime NOT NULL,
  "channel" varchar(20) NOT NULL DEFAULT '',
  "recipient" varchar(255) NOT NULL DEFAULT '',
  "reference" varchar(255) NOT NULL DEFAULT '',
  "acknowledged_at" datetime DEFAULT NULL,
  "ack_note" varchar(255) NOT NULL DEFAULT '',
  "created_by" int(11) NOT NULL,
  "created_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_saraban_dispatch_document_id" ON "{prefix}_saraban_dispatch" ("document_id");

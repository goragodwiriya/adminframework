<?php
/**
 * @filesource modules/saraban/models/files.php
 *
 * ไฟล์ของระบบสารบรรณ (เฟส 3)
 *
 * - เก็บที่ datas/saraban/files/<ปี>/<ชื่อสุ่ม>.bin ชื่อจริงอยู่ในฐานข้อมูลเท่านั้น
 *   โฟลเดอร์มี .htaccess ห้ามเปิดตรง ทุกไฟล์ดาวน์โหลดผ่าน API ที่ตรวจสิทธิ์
 * - บันทึก SHA-256 ตอนเก็บ ตรวจซ้ำได้ทุกเมื่อว่าไฟล์ถูกเปลี่ยนหรือหายหรือไม่
 * - ลบไฟล์แนบ = ลบไฟล์จริง แต่เก็บแถวไว้พร้อมผู้ลบและเวลา (ไล่ประวัติได้)
 *   ไฟล์ฉบับลงนามลบไม่ได้
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Files;

/**
 * ไฟล์
 */
class Model
{
    /**
     * นามสกุลที่รับ => ชนิดที่ตรวจด้วย finfo
     */
    const TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip']
    ];

    /**
     * ขนาดสูงสุดต่อไฟล์ (ตั้งได้ที่ settings/config.php : saraban_max_upload_mb)
     *
     * @return int ไบต์
     */
    public static function maxSize()
    {
        $mb = isset(\Kotchasan::$cfg->saraban_max_upload_mb) ? (int) \Kotchasan::$cfg->saraban_max_upload_mb : 20;

        return max(1, $mb) * 1024 * 1024;
    }

    /**
     * โฟลเดอร์เก็บไฟล์ (สร้างพร้อม .htaccess ห้ามเปิดตรง)
     *
     * @throws \RuntimeException
     *
     * @return string
     */
    public static function dir()
    {
        $dir = \Saraban\Assets\Model::dir().'files/';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new \RuntimeException('สร้างโฟลเดอร์ '.DATA_FOLDER.'saraban/files/ ไม่ได้');
        }
        if (!is_file($dir.'.htaccess')) {
            @file_put_contents($dir.'.htaccess', "Require all denied\nDeny from all\n");
        }
        if (!is_file($dir.'index.php')) {
            @file_put_contents($dir.'index.php', "<?php\nhttp_response_code(404);\n");
        }

        return $dir;
    }

    /**
     * เก็บเนื้อไฟล์ที่ระบบสร้าง (เช่น PDF ฉบับลงนาม)
     *
     * @param string $content
     * @param array $meta document_id|incoming_id, kind, version_no, name, mime
     * @param int $userId
     *
     * @throws \RuntimeException
     *
     * @return array แถวไฟล์
     */
    public static function storeContent($content, $meta, $userId)
    {
        $relative = self::newPath();
        $target = self::dir().$relative;
        if (@file_put_contents($target, $content) === false) {
            throw new \RuntimeException('บันทึกไฟล์ไม่ได้ ตรวจสิทธิ์เขียนโฟลเดอร์ '.DATA_FOLDER.'saraban/files/');
        }

        return self::insert($relative, $meta, $userId);
    }

    /**
     * เก็บไฟล์ที่อัปโหลด
     *
     * @param \Kotchasan\Http\UploadedFile $file
     * @param array $meta document_id|incoming_id, kind, version_no
     * @param int $userId
     *
     * @throws \RuntimeException ข้อความภาษาไทย
     *
     * @return array แถวไฟล์
     */
    public static function storeUpload($file, $meta, $userId)
    {
        $name = self::cleanName((string) $file->getClientFilename());
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            throw new \RuntimeException('รับเฉพาะไฟล์ '.implode(' ', array_keys(self::TYPES)));
        }
        if ($file->getSize() <= 0) {
            throw new \RuntimeException('ไฟล์ว่าง');
        }
        if ($file->getSize() > self::maxSize()) {
            throw new \RuntimeException('ไฟล์ใหญ่เกิน '.(self::maxSize() / 1048576).' MB');
        }
        $mime = self::detect($file->getTempFileName());
        if ($mime !== '' && !in_array($mime, self::TYPES[$ext], true)) {
            throw new \RuntimeException('เนื้อไฟล์ไม่ตรงกับนามสกุล .'.$ext);
        }
        $relative = self::newPath();
        $file->moveTo(self::dir().$relative);
        $meta['name'] = $name;
        $meta['mime'] = $mime !== '' ? $mime : 'application/octet-stream';

        return self::insert($relative, $meta, $userId);
    }

    /**
     * @param string $relative
     * @param array $meta
     * @param int $userId
     *
     * @return array
     */
    private static function insert($relative, $meta, $userId)
    {
        $path = self::dir().$relative;
        $id = \Kotchasan\DB::create()->insert('saraban_file', [
            'document_id' => isset($meta['document_id']) ? (int) $meta['document_id'] : null,
            'incoming_id' => isset($meta['incoming_id']) ? (int) $meta['incoming_id'] : null,
            'kind' => (string) $meta['kind'],
            'version_no' => isset($meta['version_no']) ? (int) $meta['version_no'] : 1,
            'name' => mb_substr((string) $meta['name'], 0, 255),
            'mime' => mb_substr((string) $meta['mime'], 0, 100),
            'size' => (int) filesize($path),
            'sha256' => hash_file('sha256', $path),
            'path' => $relative,
            'created_by' => (int) $userId,
            'created_at' => date('Y-m-d H:i:s')
        ]);

        return self::find($id);
    }

    /**
     * ไฟล์ตาม id
     *
     * @param int $id
     *
     * @return array|null
     */
    public static function find($id)
    {
        $row = \Kotchasan\DB::create()->first('saraban_file', [['id', (int) $id]]);

        return $row ? self::row($row) : null;
    }

    /**
     * ไฟล์ของหนังสือหรือหนังสือรับ
     *
     * @param string $column document_id | incoming_id
     * @param int $id
     * @param bool $withRemoved
     *
     * @return array
     */
    public static function listFor($column, $id, $withRemoved = false)
    {
        $where = [[$column === 'incoming_id' ? 'F.incoming_id' : 'F.document_id', (int) $id]];
        if (!$withRemoved) {
            $where[] = ['F.removed_at', null];
        }
        $rows = \Kotchasan\Model::createQuery()
            ->select('F.*', 'U.name creator_name')
            ->from('saraban_file F')
            ->join('user U', ['U.id', 'F.created_by'], 'LEFT')
            ->where($where)
            ->orderBy('F.id')
            ->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $item = self::row($row);
            $item['by'] = (string) $row->creator_name;
            $result[] = $item;
        }

        return $result;
    }

    /**
     * ตรวจว่าไฟล์ยังตรงกับ SHA-256 ที่บันทึก
     *
     * @param int $id
     *
     * @return array ['ok' => bool, 'message' => string]
     */
    public static function verify($id)
    {
        $file = self::find($id);
        if (!$file) {
            return ['ok' => false, 'message' => 'ไม่พบไฟล์ในทะเบียน'];
        }
        if ($file['removed_at'] !== null) {
            return ['ok' => true, 'message' => 'ลบแล้วเมื่อ '.$file['removed_at']];
        }
        $path = self::path($file);
        if ($path === null || !is_file($path)) {
            return ['ok' => false, 'message' => 'ไฟล์หายจากที่เก็บ'];
        }
        if (!hash_equals($file['sha256'], hash_file('sha256', $path))) {
            return ['ok' => false, 'message' => 'ไฟล์ถูกเปลี่ยน (SHA-256 ไม่ตรงกับที่บันทึก)'];
        }

        return ['ok' => true, 'message' => 'ตรงกับ SHA-256 ที่บันทึก'];
    }

    /**
     * ลบไฟล์แนบ (เก็บแถวไว้)
     *
     * @param int $id
     * @param int $userId
     *
     * @return bool
     */
    public static function remove($id, $userId)
    {
        $file = self::find($id);
        if (!$file || $file['removed_at'] !== null || $file['kind'] === 'signed') {
            return false;
        }
        $path = self::path($file);
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
        \Kotchasan\DB::create()->update('saraban_file', [['id', (int) $id]], [
            'removed_by' => (int) $userId,
            'removed_at' => date('Y-m-d H:i:s')
        ]);

        return true;
    }

    /**
     * id ของไฟล์แนบที่หนังสือของมันถูกลบไปแล้ว (ร่างที่ลบ)
     *
     * @return array
     */
    public static function orphans()
    {
        $rows = \Kotchasan\Model::createQuery()
            ->select('F.id')
            ->from('saraban_file F')
            ->join('saraban_document D', ['D.id', 'F.document_id'], 'LEFT')
            ->where([['F.incoming_id', null], ['D.id', null]])
            ->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $result[] = (int) $row->id;
        }

        return $result;
    }

    /**
     * ทิ้งไฟล์ที่เพิ่งสร้างแต่ไม่ได้ใช้ (ลบทั้งไฟล์และแถว)
     *
     * @param int $id
     */
    public static function discard($id)
    {
        $file = self::find($id);
        if (!$file) {
            return;
        }
        $path = self::path($file);
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
        \Kotchasan\DB::create()->delete('saraban_file', [['id', (int) $id]]);
    }

    /**
     * พาธจริงของไฟล์ (null = พาธในฐานข้อมูลไม่ปลอดภัย)
     *
     * @param array $file
     *
     * @return string|null
     */
    public static function path($file)
    {
        if (!preg_match('#^[0-9]{4}/[a-f0-9]{32}\.bin$#', (string) $file['path'])) {
            return null;
        }

        return self::dir().$file['path'];
    }

    /**
     * @return string ปี/ชื่อสุ่ม.bin (สร้างโฟลเดอร์ปีให้)
     */
    private static function newPath()
    {
        $year = date('Y');
        $dir = self::dir().$year;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new \RuntimeException('สร้างโฟลเดอร์ '.DATA_FOLDER.'saraban/files/'.$year.' ไม่ได้');
        }

        return $year.'/'.bin2hex(random_bytes(16)).'.bin';
    }

    /**
     * ชนิดไฟล์จากเนื้อไฟล์ ('' = ตรวจไม่ได้)
     *
     * @param string $path
     *
     * @return string
     */
    private static function detect($path)
    {
        if (!function_exists('finfo_open')) {
            return '';
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) finfo_file($finfo, $path) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        return $mime;
    }

    /**
     * ชื่อไฟล์ที่ปลอดภัย (ใช้แสดงและตอนดาวน์โหลดเท่านั้น)
     *
     * @param string $name
     *
     * @return string
     */
    public static function cleanName($name)
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"<>|:*?]+/u', '', $name);
        $name = trim(preg_replace('/\s+/u', ' ', $name));

        return $name === '' ? 'file' : mb_substr($name, 0, 200);
    }

    /**
     * @param object $row
     *
     * @return array
     */
    private static function row($row)
    {
        return [
            'id' => (int) $row->id,
            'document_id' => $row->document_id === null ? null : (int) $row->document_id,
            'incoming_id' => $row->incoming_id === null ? null : (int) $row->incoming_id,
            'kind' => $row->kind,
            'version_no' => (int) $row->version_no,
            'name' => $row->name,
            'mime' => $row->mime,
            'size' => (int) $row->size,
            'sha256' => $row->sha256,
            'path' => $row->path,
            'created_by' => (int) $row->created_by,
            'created_at' => $row->created_at,
            'removed_at' => $row->removed_at
        ];
    }
}

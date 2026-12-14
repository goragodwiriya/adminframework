<?php
/**
 * @filesource modules/saraban/models/org.php
 *
 * ข้อมูลหน่วยงาน ผู้ลงนาม และสมุดผู้รับ ที่ผู้ดูแลตั้งไว้ให้ทุกคนใช้
 *
 * ข้อมูลหน่วยงานเก็บที่ datas/saraban/org.json ส่วนรายชื่อเก็บในตาราง saraban_directory
 * หนังสือที่ใช้ค่าเหล่านี้คัดลอกค่าไปเก็บในฉบับตอนกรอก แก้ค่าที่นี่ทีหลังฉบับเดิมไม่เปลี่ยน
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Org;

use Saraban\Forms\Model as Forms;

/**
 * ค่าของหน่วยงาน
 */
class Model extends \Kotchasan\Model
{
    /**
     * ช่องของข้อมูลหน่วยงาน => ความยาวสูงสุด
     */
    const PROFILE = [
        'agency' => 255,
        'address' => 500,
        'code' => 50,
        'unit' => 255,
        'phone' => 100,
        'fax' => 100,
        'email' => 255,
        'digits' => 10,
        'signer_id' => 11,
        'number_first' => 1
    ];

    /**
     * คำที่ใช้เมื่อลงนามแทน
     */
    const ACTING = ['', 'รักษาราชการแทน', 'ปฏิบัติราชการแทน', 'รักษาการในตำแหน่ง'];

    /**
     * แบบที่ใช้รหัสหนังสือนำหน้าเลขที่ (ที่ นร 0105/...)
     */
    const CODED_TYPES = ['external', 'internal', 'stamped', 'certificate'];

    /**
     * @return string
     */
    public static function file()
    {
        return \Saraban\Assets\Model::dir().'org.json';
    }

    /**
     * ข้อมูลหน่วยงาน (ช่องที่ยังไม่ตั้งเป็นค่าว่าง)
     *
     * @return array
     */
    public static function profile()
    {
        $profile = array_fill_keys(array_keys(self::PROFILE), '');
        $profile['digits'] = 'arabic';
        $profile['signer_id'] = 0;
        $profile['number_first'] = 0;
        $file = self::file();
        if (is_file($file)) {
            $saved = json_decode((string) file_get_contents($file), true);
            if (is_array($saved)) {
                $profile = array_merge($profile, self::cleanProfile($saved));
            }
        }

        return $profile;
    }

    /**
     * บันทึกข้อมูลหน่วยงาน
     *
     * @param array $input
     *
     * @throws \RuntimeException
     *
     * @return array ข้อมูลที่บันทึก
     */
    public static function saveProfile($input)
    {
        $profile = array_merge(self::profile(), self::cleanProfile($input));
        $dir = \Saraban\Assets\Model::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new \RuntimeException('สร้างโฟลเดอร์ '.DATA_FOLDER.'saraban/ ไม่ได้');
        }
        $tmp = self::file().'.'.bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false || !@rename($tmp, self::file())) {
            @unlink($tmp);
            throw new \RuntimeException('บันทึกข้อมูลหน่วยงานไม่ได้ ตรวจสิทธิ์เขียนโฟลเดอร์ '.DATA_FOLDER.'saraban/');
        }

        return $profile;
    }

    /**
     * @param array $input
     *
     * @return array เฉพาะช่องที่รู้จัก
     */
    private static function cleanProfile($input)
    {
        $result = [];
        foreach (self::PROFILE as $name => $max) {
            if (!array_key_exists($name, $input)) {
                continue;
            }
            if ($name === 'signer_id') {
                $result[$name] = max(0, (int) $input[$name]);
            } elseif ($name === 'number_first') {
                // เฟส 3: ออกเลขก่อนผู้มีอำนาจอนุมัติ (ผู้อนุมัติเห็นเลขจริง)
                $result[$name] = empty($input[$name]) ? 0 : 1;
            } elseif ($name === 'digits') {
                $result[$name] = $input[$name] === 'thai' ? 'thai' : 'arabic';
            } else {
                $result[$name] = mb_substr(self::text($input[$name], $name === 'address'), 0, $max);
            }
        }
        if (isset($result['code'])) {
            // รหัสพิมพ์ต่อด้วย "/" เอง
            $result['code'] = rtrim(preg_replace('/^ที่\s*/u', '', $result['code']), '/ ');
        }

        return $result;
    }

    /**
     * ข้อความล้วน ตัดตัวควบคุม
     *
     * @param mixed $value
     * @param bool $multiline
     *
     * @return string
     */
    private static function text($value, $multiline = false)
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = str_replace(["\r\n", "\r"], "\n", (string) $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        if ($multiline) {
            return implode("\n", Forms::lines($value));
        }

        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * รายชื่อตามชนิด
     *
     * @param string $kind signer | recipient
     *
     * @return array
     */
    public static function entries($kind)
    {
        $rows = static::createQuery()
            ->select('id', 'kind', 'name', 'position', 'acting', 'acting_for', 'valid_from', 'valid_to', 'salutation', 'sort')
            ->from('saraban_directory')
            ->where([['kind', $kind]])
            ->orderBy('sort', 'ASC')
            ->orderBy('id', 'ASC')
            ->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $result[] = self::entry($row);
        }

        return $result;
    }

    /**
     * @param int $id
     *
     * @return array|null
     */
    public static function find($id)
    {
        $row = static::createQuery()
            ->select('id', 'kind', 'name', 'position', 'acting', 'acting_for', 'valid_from', 'valid_to', 'salutation', 'sort')
            ->from('saraban_directory')
            ->where([['id', (int) $id]])
            ->first();

        return $row ? self::entry($row) : null;
    }

    /**
     * @param object $row
     *
     * @return array
     */
    private static function entry($row)
    {
        $entry = [
            'id' => (int) $row->id,
            'kind' => $row->kind,
            'name' => $row->name,
            'position' => (string) $row->position,
            'acting' => $row->acting,
            'acting_for' => $row->acting_for,
            'valid_from' => self::dateOrBlank($row->valid_from),
            'valid_to' => self::dateOrBlank($row->valid_to),
            'salutation' => $row->salutation,
            'sort' => (int) $row->sort
        ];
        if ($row->kind === 'signer') {
            $entry['lines'] = self::signerPosition($entry);
            $entry['period'] = self::periodText($entry);
            $entry['active'] = self::activeOn($entry, date('Y-m-d'));
        }

        return $entry;
    }

    /**
     * ตำแหน่งที่พิมพ์ใต้ชื่อ: ตำแหน่ง แล้วตามด้วยคำลงนามแทนและตำแหน่งที่ลงนามแทน (ข้อ 12 ภาคผนวก)
     *
     * @param array $entry
     *
     * @return string
     */
    public static function signerPosition($entry)
    {
        $lines = Forms::lines($entry['position']);
        if ($entry['acting'] !== '') {
            $lines[] = trim($entry['acting'].($entry['acting'] === 'ปฏิบัติราชการแทน' ? '' : ' '.$entry['acting_for']));
            if ($entry['acting'] === 'ปฏิบัติราชการแทน' && $entry['acting_for'] !== '') {
                $lines[] = $entry['acting_for'];
            }
        }

        return implode("\n", $lines);
    }

    /**
     * ตรวจและทำความสะอาดรายชื่อที่ส่งมา
     *
     * @param array $input
     *
     * @return array [data, errors]
     */
    public static function cleanEntry($input)
    {
        $kind = isset($input['kind']) && $input['kind'] === 'recipient' ? 'recipient' : 'signer';
        $data = [
            'kind' => $kind,
            'name' => mb_substr(self::text(isset($input['name']) ? $input['name'] : ''), 0, 255),
            'position' => '',
            'acting' => '',
            'acting_for' => '',
            'valid_from' => null,
            'valid_to' => null,
            'salutation' => '',
            'sort' => isset($input['sort']) ? (int) $input['sort'] : 0
        ];
        $errors = [];
        if ($kind === 'signer') {
            $data['name'] = trim(preg_replace('/^\((.*)\)$/u', '$1', $data['name']));
            $data['position'] = mb_substr(self::text(isset($input['position']) ? $input['position'] : '', true), 0, 1000);
            $acting = isset($input['acting']) ? (string) $input['acting'] : '';
            $data['acting'] = in_array($acting, self::ACTING, true) ? $acting : '';
            $data['acting_for'] = $data['acting'] === '' ? '' : mb_substr(self::text(isset($input['acting_for']) ? $input['acting_for'] : ''), 0, 255);
            if ($data['name'] === '') {
                $errors['name'] = 'กรุณากรอกชื่อเต็มผู้ลงนาม';
            }
            if ($data['position'] === '') {
                $errors['position'] = 'กรุณากรอกตำแหน่ง';
            }
            if ($data['acting'] !== '' && $data['acting'] !== 'ปฏิบัติราชการแทน' && $data['acting_for'] === '') {
                $errors['acting_for'] = 'กรุณากรอกตำแหน่งที่'.$data['acting'];
            }
            // ช่วงอำนาจลงนาม: ว่างได้ทั้งสองด้าน (ไม่จำกัด)
            foreach (['valid_from' => 'วันเริ่มมีอำนาจ', 'valid_to' => 'วันสิ้นสุดอำนาจ'] as $name => $label) {
                $value = isset($input[$name]) && is_scalar($input[$name]) ? trim((string) $input[$name]) : '';
                if ($value === '') {
                    continue;
                }
                if (Forms::isDate($value)) {
                    $data[$name] = $value;
                } else {
                    $errors[$name] = $label.' ไม่ใช่วันที่ที่ถูกต้อง';
                }
            }
            if ($data['valid_from'] !== null && $data['valid_to'] !== null && $data['valid_from'] > $data['valid_to']) {
                $errors['valid_to'] = 'วันสิ้นสุดอำนาจต้องไม่อยู่ก่อนวันเริ่ม';
            }
        } else {
            $data['salutation'] = mb_substr(self::text(isset($input['salutation']) ? $input['salutation'] : ''), 0, 100);
            if ($data['name'] === '') {
                $errors['name'] = 'กรุณากรอกชื่อหรือตำแหน่งผู้รับ';
            }
            if ($data['salutation'] === '') {
                $data['salutation'] = 'เรียน';
            }
        }

        return [$data, $errors];
    }

    /**
     * เพิ่มหรือแก้รายชื่อ
     *
     * @param int $id 0 = เพิ่ม
     * @param array $data ผ่าน cleanEntry แล้ว
     *
     * @return int id (0 = ไม่พบรายการที่จะแก้)
     */
    public static function saveEntry($id, $data)
    {
        $db = \Kotchasan\DB::create();
        $data['updated_at'] = date('Y-m-d H:i:s');
        if ($id > 0) {
            $affected = $db->update('saraban_directory', [['id', (int) $id], ['kind', $data['kind']]], $data);
            if ($affected > 0 || self::find($id)) {
                return (int) $id;
            }

            return 0;
        }
        $data['created_at'] = $data['updated_at'];

        return (int) $db->insert('saraban_directory', $data);
    }

    /**
     * @param int $id
     *
     * @return int จำนวนที่ลบ
     */
    public static function removeEntry($id)
    {
        return \Kotchasan\DB::create()->delete('saraban_directory', [['id', (int) $id]], 1);
    }

    /**
     * เติมค่าหน่วยงานลงช่องที่ยังว่างของฉบับใหม่
     *
     * @param string $type
     * @param array $data
     * @param array|null $profile null = อ่านจากไฟล์
     *
     * @return array
     */
    public static function fill($type, $data, $profile = null)
    {
        $profile = $profile === null ? self::profile() : $profile;
        $map = [
            'agency' => $type === 'internal' && $profile['unit'] !== '' ? $profile['unit'] : $profile['agency'],
            'address' => $profile['address'],
            'owner_unit' => $profile['unit'],
            'phone' => $profile['phone'],
            'fax' => $profile['fax'],
            'email' => $profile['email'],
            'issuer' => $profile['agency']
        ];
        if (in_array($type, self::CODED_TYPES, true) && $profile['code'] !== '') {
            $map['doc_no'] = $profile['code'].'/';
        }
        foreach ($map as $name => $value) {
            if (array_key_exists($name, $data) && $data[$name] === '' && $value !== '') {
                $data[$name] = $value;
            }
        }
        if (array_key_exists('digits', $data)) {
            $data['digits'] = $profile['digits'];
        }
        // รายงานการประชุมลงชื่อผู้จดรายงาน ไม่ใช่ผู้ลงนามของหน่วยงาน
        // ผู้ลงนามประจำที่หมดหรือยังไม่ถึงช่วงอำนาจไม่ถูกเติมให้
        if ($type !== 'minutes' && array_key_exists('signer_name', $data) && $data['signer_name'] === '' && $profile['signer_id'] > 0) {
            $signer = self::find($profile['signer_id']);
            if ($signer && $signer['kind'] === 'signer' && $signer['active']) {
                $data['signer_name'] = $signer['name'];
                if (array_key_exists('signer_position', $data)) {
                    $data['signer_position'] = $signer['lines'];
                }
            }
        }

        return $data;
    }

    /**
     * @param mixed $value
     *
     * @return string Y-m-d หรือ ''
     */
    private static function dateOrBlank($value)
    {
        $value = $value === null ? '' : substr((string) $value, 0, 10);

        return Forms::isDate($value) ? $value : '';
    }

    /**
     * ผู้ลงนามมีอำนาจในวันนั้นหรือไม่ (ขอบเขตรวมวันแรกและวันสุดท้าย ค่าว่าง = ไม่จำกัด)
     *
     * @param array $entry
     * @param string $date Y-m-d
     *
     * @return bool
     */
    public static function activeOn($entry, $date)
    {
        if (!Forms::isDate($date)) {
            return true;
        }
        if (!empty($entry['valid_from']) && $date < $entry['valid_from']) {
            return false;
        }
        if (!empty($entry['valid_to']) && $date > $entry['valid_to']) {
            return false;
        }

        return true;
    }

    /**
     * ช่วงอำนาจเป็นข้อความ เช่น "1 ตุลาคม 2569 ถึง 31 ธันวาคม 2569" ว่าง = ไม่จำกัด
     *
     * @param array $entry
     *
     * @return string
     */
    public static function periodText($entry)
    {
        $from = empty($entry['valid_from']) ? '' : Forms::thaiDate($entry['valid_from']);
        $to = empty($entry['valid_to']) ? '' : Forms::thaiDate($entry['valid_to']);
        if ($from !== '' && $to !== '') {
            return $from.' ถึง '.$to;
        }
        if ($from !== '') {
            return 'ตั้งแต่ '.$from;
        }

        return $to === '' ? '' : 'ถึง '.$to;
    }

    /**
     * เทียบผู้ลงนามในหนังสือกับรายชื่อผู้ลงนามของหน่วยงาน แล้วเตือนเมื่อวันที่หนังสืออยู่นอกช่วงอำนาจ
     * ตรวจเฉพาะชื่อที่อยู่ในรายชื่อ ชื่อที่พิมพ์เองไม่มีข้อมูลช่วงอำนาจให้เทียบ
     * ถ้าชื่อเดียวกันมีหลายรายการ (เช่น ตำแหน่งจริงและช่วงรักษาราชการแทน) ใช้รายการที่ตำแหน่งตรงกับในหนังสือก่อน
     *
     * @param string $type
     * @param array $data
     * @param array|null $signers null = อ่านจากฐานข้อมูล
     *
     * @return array คำเตือนแบบเดียวกับ Forms::validate
     */
    public static function authorityWarnings($type, $data, $signers = null)
    {
        if ($type === 'minutes' || empty($data['signer_name']) || !is_string($data['signer_name'])) {
            return [];
        }
        $signers = $signers === null ? self::entries('signer') : $signers;
        $name = self::compact($data['signer_name']);
        $position = self::compact(isset($data['signer_position']) && is_string($data['signer_position']) ? $data['signer_position'] : '');
        $named = [];
        foreach ($signers as $entry) {
            if (self::compact($entry['name']) === $name) {
                $named[] = $entry;
            }
        }
        if (empty($named)) {
            return [];
        }
        $samePosition = array_values(array_filter($named, function ($entry) use ($position) {
            return self::compact($entry['lines']) === $position;
        }));
        $candidates = empty($samePosition) ? $named : $samePosition;
        $dated = isset($data['doc_date']) && Forms::isDate($data['doc_date']);
        $date = $dated ? $data['doc_date'] : date('Y-m-d');
        foreach ($candidates as $entry) {
            if (self::activeOn($entry, $date)) {
                return [];
            }
        }
        $entry = $candidates[0];
        $when = $dated ? 'วันที่ของหนังสือ ('.Forms::thaiDate($date).')' : 'วันนี้ ('.Forms::thaiDate($date).')';

        return [[
            'field' => 'signer_name',
            'message' => $data['signer_name'].' มีอำนาจลงนามในตำแหน่งนี้'.(self::periodText($entry) === '' ? '' : ' '.self::periodText($entry)).' '.$when.'อยู่นอกช่วงนี้ กรุณาตรวจผู้ลงนาม'
        ]];
    }

    /**
     * @param string $text
     *
     * @return string
     */
    private static function compact($text)
    {
        return preg_replace('/[\s()]+/u', '', (string) $text);
    }
}

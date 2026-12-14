<?php
/**
 * @filesource modules/saraban/models/templates.php
 *
 * คลังต้นแบบข้อความ
 *
 * "แบบ" (models/forms.php) คือรูปหนังสือตามระเบียบ ส่วน "ต้นแบบ" คือข้อความที่ใช้ซ้ำบนแบบนั้น
 * ต้นแบบเก็บเฉพาะช่องเนื้อความ (CONTENT_FIELDS) ไม่เก็บเลขที่ วันที่ ผู้รับ ผู้ลงนาม
 * ข้อมูลหน่วยงาน และรายชื่อบุคคล เมื่อนำไปใช้ ช่องเหล่านั้นจึงมาจากฉบับใหม่ของผู้ใช้เสมอ
 *
 * ต้นแบบมี 3 แหล่ง
 *   ต้นแบบของระบบ (BUILTIN)  key = "b-ชื่อ"   ทุกคนใช้และคัดลอกได้ แก้ไม่ได้
 *   ต้นแบบของฉัน              key = "เลข id"  เจ้าของแก้ ลบ แชร์ได้
 *   ต้นแบบที่แชร์ในหน่วยงาน    key = "เลข id"  ผู้ใช้สารบรรณทุกคนใช้และคัดลอกได้
 * ก่อนแชร์ ระบบล้างเลขที่หนังสือ วันที่ เลขประจำตัวประชาชน โทรศัพท์ อีเมล และชื่อบุคคลในเนื้อความ
 * เป็น "……" แล้วแจ้งผู้แชร์ว่าล้างอะไรไปบ้าง
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Templates;

use Saraban\Forms\Model as Forms;

/**
 * ต้นแบบข้อความ
 */
class Model extends \Kotchasan\Model
{
    /**
     * ช่องที่ต้นแบบเก็บได้ ช่องอื่นทั้งหมดถูกตัดทิ้ง
     */
    const CONTENT_FIELDS = [
        'subject', 'salutation', 'closing', 'enclosures',
        'body_cause', 'body_purpose', 'body_conclusion', 'body',
        'preamble', 'clauses', 'caretaker', 'category', 'photo', 'meeting'
    ];

    /**
     * ต้นแบบต่อผู้ใช้ไม่เกิน
     */
    const LIMIT = 200;

    /**
     * ช่องว่างที่ใช้แทนข้อมูลที่ถูกล้าง
     */
    const BLANK = '……………';

    /**
     * ต้นแบบเริ่มต้นของระบบ
     *
     * @return array key => [type, name, data]
     */
    public static function builtins()
    {
        $b = self::BLANK;

        return [
            'b-assist' => [
                'type' => 'external',
                'name' => 'ขอความอนุเคราะห์',
                'data' => [
                    'subject' => 'ขอความอนุเคราะห์'.$b,
                    'salutation' => 'เรียน',
                    'closing' => 'ขอแสดงความนับถือ',
                    'body_cause' => 'ด้วย'.$b.'มีกำหนดจัด'.$b.' ในวันที่ '.$b.' ณ '.$b,
                    'body_purpose' => 'ในการนี้ '.$b.' จึงขอความอนุเคราะห์จากท่าน'.$b,
                    'body_conclusion' => 'จึงเรียนมาเพื่อโปรดพิจารณาให้ความอนุเคราะห์ด้วย จะขอบคุณยิ่ง'
                ]
            ],
            'b-meeting' => [
                'type' => 'external',
                'name' => 'เชิญประชุม',
                'data' => [
                    'subject' => 'ขอเชิญประชุม'.$b,
                    'salutation' => 'เรียน',
                    'closing' => 'ขอแสดงความนับถือ',
                    'enclosures' => 'ระเบียบวาระการประชุม',
                    'body_cause' => 'ด้วย'.$b.'กำหนดจัดประชุม'.$b.' ครั้งที่ '.$b.' เพื่อพิจารณา'.$b,
                    'body_purpose' => 'ในการนี้ จึงขอเชิญท่านหรือผู้แทนเข้าร่วมประชุม ในวันที่ '.$b.' เวลา '.$b.' น. ณ '.$b.' รายละเอียดปรากฏตามสิ่งที่ส่งมาด้วย',
                    'body_conclusion' => 'จึงเรียนมาเพื่อโปรดเข้าร่วมประชุมตามวัน เวลา และสถานที่ดังกล่าว จะขอบคุณยิ่ง'
                ]
            ],
            'b-project' => [
                'type' => 'internal',
                'name' => 'ขออนุมัติโครงการ',
                'data' => [
                    'subject' => 'ขออนุมัติโครงการ'.$b,
                    'salutation' => 'เรียน',
                    'body_cause' => 'ด้วย'.$b.'มีความประสงค์จะดำเนินโครงการ'.$b.' เพื่อ'.$b.' ระหว่างวันที่ '.$b.' ณ '.$b.' โดยใช้งบประมาณจาก'.$b.' จำนวน '.$b.' บาท ('.$b.')',
                    'body_purpose' => 'ในการนี้ จึงขออนุมัติดำเนินโครงการดังกล่าว รายละเอียดตามโครงการที่แนบมาพร้อมนี้',
                    'body_conclusion' => 'จึงเรียนมาเพื่อโปรดพิจารณาอนุมัติ'
                ]
            ],
            'b-travel' => [
                'type' => 'internal',
                'name' => 'ขออนุญาตเดินทางไปราชการ',
                'data' => [
                    'subject' => 'ขออนุญาตเดินทางไปราชการ',
                    'salutation' => 'เรียน',
                    'body_cause' => 'ตามที่ '.$b.' ได้มีหนังสือ ที่ '.$b.' ลงวันที่ '.$b.' เรื่อง '.$b.' เชิญ'.$b.'เข้าร่วม'.$b.' ระหว่างวันที่ '.$b.' ณ '.$b.' ความละเอียดแจ้งแล้ว นั้น',
                    'body_purpose' => 'ในการนี้ ข้าพเจ้าพร้อมด้วย'.$b.' จึงขออนุญาตเดินทางไปราชการ ระหว่างวันที่ '.$b.' โดย'.$b.' และขอเบิกค่าใช้จ่ายในการเดินทางไปราชการจาก'.$b,
                    'body_conclusion' => 'จึงเรียนมาเพื่อโปรดพิจารณาอนุญาต'
                ]
            ],
            'b-send' => [
                'type' => 'external',
                'name' => 'นำส่งเอกสาร',
                'data' => [
                    'subject' => 'ส่ง'.$b,
                    'salutation' => 'เรียน',
                    'closing' => 'ขอแสดงความนับถือ',
                    'enclosures' => $b.' จำนวน '.$b.' ชุด',
                    'body_cause' => 'ตามที่ท่านได้ขอให้'.$b.'จัดส่ง'.$b.' ความละเอียดแจ้งแล้ว นั้น',
                    'body_purpose' => $b.' ขอส่ง'.$b.' มาเพื่อ'.$b.' รายละเอียดปรากฏตามสิ่งที่ส่งมาด้วย',
                    'body_conclusion' => 'จึงเรียนมาเพื่อโปรดทราบ'
                ]
            ],
            'b-committee' => [
                'type' => 'order',
                'name' => 'แต่งตั้งคณะกรรมการ',
                'data' => [
                    'subject' => 'แต่งตั้งคณะกรรมการ'.$b,
                    'body' => implode("\n", [
                        'เพื่อให้การดำเนินงาน'.$b.' เป็นไปด้วยความเรียบร้อยและมีประสิทธิภาพ อาศัยอำนาจตามความใน'.$b.' จึงแต่งตั้งคณะกรรมการ'.$b.' ประกอบด้วย',
                        '1. '.$b.' ประธานกรรมการ',
                        '2. '.$b.' กรรมการ',
                        '3. '.$b.' กรรมการและเลขานุการ',
                        'ให้คณะกรรมการมีหน้าที่'.$b
                    ])
                ]
            ],
            'b-recruit' => [
                'type' => 'announcement',
                'name' => 'รับสมัครบุคคล',
                'data' => [
                    'subject' => 'รับสมัครบุคคลเพื่อ'.$b.' ตำแหน่ง'.$b,
                    'body' => implode("\n", [
                        'ด้วย'.$b.' ประสงค์จะรับสมัครบุคคลเพื่อ'.$b.' ในตำแหน่ง'.$b.' จำนวน '.$b.' อัตรา อัตราค่าตอบแทน '.$b.' บาทต่อเดือน จึงประกาศรับสมัคร โดยมีรายละเอียดดังนี้',
                        '1. คุณสมบัติของผู้สมัคร '.$b,
                        '2. การรับสมัคร ผู้ประสงค์จะสมัครขอและยื่นใบสมัครได้ที่ '.$b.' ระหว่างวันที่ '.$b.' ในวันและเวลาราชการ',
                        '3. หลักฐานที่ต้องยื่นพร้อมใบสมัคร '.$b,
                        '4. การประกาศรายชื่อผู้มีสิทธิ์เข้ารับการเลือกสรร และกำหนดวัน เวลา สถานที่เลือกสรร '.$b,
                        '5. หลักเกณฑ์และวิธีการเลือกสรร '.$b
                    ])
                ]
            ]
        ];
    }

    /**
     * ตัดเหลือเฉพาะช่องเนื้อความที่แบบนี้มี
     *
     * @param string $type
     * @param array $data
     *
     * @return array
     */
    public static function content($type, $data)
    {
        $data = Forms::sanitize($type, is_array($data) ? $data : []);
        $result = [];
        foreach (self::CONTENT_FIELDS as $name) {
            if (array_key_exists($name, $data) && is_string($data[$name]) && $data[$name] !== '') {
                $result[$name] = $data[$name];
            }
        }

        return $result;
    }

    /**
     * ล้างข้อมูลเฉพาะรายในเนื้อความก่อนแชร์
     *
     * @param array $content ผลจาก content()
     *
     * @return array [content, found] found = [['field' => ชื่อช่อง, 'kind' => ชนิด, 'text' => ข้อความที่ล้าง]]
     */
    public static function scrub($content)
    {
        $months = 'มกราคม|กุมภาพันธ์|มีนาคม|เมษายน|พฤษภาคม|มิถุนายน|กรกฎาคม|สิงหาคม|กันยายน|ตุลาคม|พฤศจิกายน|ธันวาคม'
            .'|ม\.ค\.|ก\.พ\.|มี\.ค\.|เม\.ย\.|พ\.ค\.|มิ\.ย\.|ก\.ค\.|ส\.ค\.|ก\.ย\.|ต\.ค\.|พ\.ย\.|ธ\.ค\.';
        $d = '[0-9๐-๙]';
        $patterns = [
            'อีเมล' => '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u',
            'เลขประจำตัวประชาชน' => '/(?<!'.$d.')'.$d.'[\s\-]?'.$d.'{4}[\s\-]?'.$d.'{5}[\s\-]?'.$d.'{2}[\s\-]?'.$d.'(?!'.$d.')/u',
            'เลขที่หนังสือ' => '/[ก-ฮ]{1,3}\.?\s?'.$d.'{4}(?:[\.\/]'.$d.'+)*\/(?:ว\.?\s?)?'.$d.'+/u',
            'วันที่' => '/'.$d.'{1,2}\s*(?:'.$months.')\s*(?:พ\.ศ\.\s*)?'.$d.'{2,4}/u',
            'โทรศัพท์' => '/(?<!'.$d.')0'.$d.'{1,2}[\s\-]?'.$d.'{3}[\s\-]?'.$d.'{3,4}(?!'.$d.')/u',
            'ชื่อบุคคล' => '/(?:นางสาว|นาย|นาง|ด\.ช\.|ด\.ญ\.|เด็กชาย|เด็กหญิง)\s?[ก-๏]{2,}\s+[ก-๏]{2,}/u'
        ];
        $found = [];
        foreach ($content as $field => $text) {
            foreach ($patterns as $kind => $pattern) {
                $text = preg_replace_callback($pattern, function ($m) use (&$found, $field, $kind) {
                    $found[] = ['field' => $field, 'kind' => $kind, 'text' => $m[0]];

                    return self::BLANK;
                }, $text);
            }
            $content[$field] = $text;
        }

        return [$content, $found];
    }

    /**
     * ต้นแบบที่ผู้ใช้นี้เห็น
     *
     * @param int $userId
     * @param string $type '' = ทุกแบบ
     *
     * @return array
     */
    public static function visible($userId, $type = '')
    {
        $pins = self::pins($userId);
        $forms = [];
        foreach (Forms::summaries() as $form) {
            $forms[$form['type']] = $form['label'];
        }
        $result = [];
        foreach (self::builtins() as $key => $item) {
            if ($type !== '' && $item['type'] !== $type) {
                continue;
            }
            $result[] = [
                'key' => $key,
                'type' => $item['type'],
                'type_label' => isset($forms[$item['type']]) ? $forms[$item['type']] : $item['type'],
                'name' => $item['name'],
                'source' => 'builtin',
                'own' => false,
                'shared' => true,
                'owner' => '',
                'pinned' => isset($pins[$key]),
                'subject' => isset($item['data']['subject']) ? $item['data']['subject'] : '',
                'updated_at' => null
            ];
        }
        $query = static::createQuery()
            ->select('T.id', 'T.owner_id', 'T.doc_type', 'T.name', 'T.content', 'T.shared', 'T.updated_at', 'U.name owner_name')
            ->from('saraban_template T')
            ->join('user U', [['U.id', \Kotchasan\Database\Sql::column('T.owner_id')]], 'LEFT')
            ->where([['T.owner_id', (int) $userId], ['T.shared', 1]], 'OR');
        if ($type !== '') {
            $query->where([['T.doc_type', $type]]);
        }
        foreach ($query->orderBy('T.name')->fetchAll() as $row) {
            if (!Forms::get($row->doc_type)) {
                continue;
            }
            $content = json_decode((string) $row->content, true);
            $own = (int) $row->owner_id === (int) $userId;
            $result[] = [
                'key' => (string) $row->id,
                'type' => $row->doc_type,
                'type_label' => isset($forms[$row->doc_type]) ? $forms[$row->doc_type] : $row->doc_type,
                'name' => $row->name,
                'source' => $own ? 'own' : 'shared',
                'own' => $own,
                'shared' => (int) $row->shared === 1,
                'owner' => $own ? '' : (string) $row->owner_name,
                'pinned' => isset($pins[(string) $row->id]),
                'subject' => is_array($content) && isset($content['subject']) ? $content['subject'] : '',
                'updated_at' => $row->updated_at
            ];
        }
        // ปักหมุดก่อน แล้วของระบบ ของฉัน ที่แชร์ ตามลำดับ
        $order = ['builtin' => 0, 'own' => 1, 'shared' => 2];
        usort($result, function ($a, $b) use ($order) {
            if ($a['pinned'] !== $b['pinned']) {
                return $a['pinned'] ? -1 : 1;
            }
            if ($order[$a['source']] !== $order[$b['source']]) {
                return $order[$a['source']] - $order[$b['source']];
            }

            return strcmp($a['name'], $b['name']);
        });

        return $result;
    }

    /**
     * อ่านต้นแบบหนึ่งรายการที่ผู้ใช้นี้มีสิทธิ์เห็น
     *
     * @param string $key
     * @param int $userId
     *
     * @return array|null ['key','type','name','data','own','shared','owner_id','builtin']
     */
    public static function find($key, $userId)
    {
        $key = (string) $key;
        $builtins = self::builtins();
        if (isset($builtins[$key])) {
            $item = $builtins[$key];

            return [
                'key' => $key,
                'type' => $item['type'],
                'name' => $item['name'],
                'data' => $item['data'],
                'own' => false,
                'shared' => true,
                'owner_id' => 0,
                'builtin' => true
            ];
        }
        if (!preg_match('/^[1-9][0-9]{0,9}$/', $key)) {
            return null;
        }
        $row = static::createQuery()
            ->select('id', 'owner_id', 'doc_type', 'name', 'content', 'shared')
            ->from('saraban_template')
            ->where([['id', (int) $key]])
            ->first();
        if (!$row || ((int) $row->owner_id !== (int) $userId && (int) $row->shared !== 1) || !Forms::get($row->doc_type)) {
            return null;
        }
        $content = json_decode((string) $row->content, true);

        return [
            'key' => (string) $row->id,
            'type' => $row->doc_type,
            'name' => $row->name,
            'data' => self::content($row->doc_type, is_array($content) ? $content : []),
            'own' => (int) $row->owner_id === (int) $userId,
            'shared' => (int) $row->shared === 1,
            'owner_id' => (int) $row->owner_id,
            'builtin' => false
        ];
    }

    /**
     * ทำความสะอาดชื่อต้นแบบ
     *
     * @param string $name
     *
     * @return string
     */
    public static function cleanName($name)
    {
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $name);
        $name = trim(preg_replace('/\s+/u', ' ', $name));

        return mb_substr($name, 0, 150);
    }

    /**
     * บันทึกต้นแบบของผู้ใช้
     *
     * @param int $userId
     * @param int $id 0 = สร้างใหม่ (ต้องเป็นของผู้ใช้นี้เมื่อแก้)
     * @param string $type
     * @param string $name
     * @param array $content ผลจาก content() (และ scrub() ถ้าแชร์)
     * @param bool $shared
     *
     * @return int id ที่บันทึก, 0 = ไม่พบหรือไม่ใช่เจ้าของ, -1 = เกินจำนวน
     */
    public static function save($userId, $id, $type, $name, $content, $shared)
    {
        $db = \Kotchasan\DB::create();
        $now = date('Y-m-d H:i:s');
        $row = [
            'doc_type' => $type,
            'name' => $name,
            'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
            'shared' => $shared ? 1 : 0,
            'updated_at' => $now
        ];
        if ($id > 0) {
            $exists = $db->count('saraban_template', [['id', (int) $id], ['owner_id', (int) $userId]]);
            if (!$exists) {
                return 0;
            }
            $db->update('saraban_template', [['id', (int) $id], ['owner_id', (int) $userId]], $row);

            return (int) $id;
        }
        if ($db->count('saraban_template', [['owner_id', (int) $userId]]) >= self::LIMIT) {
            return -1;
        }
        $row['owner_id'] = (int) $userId;
        $row['created_at'] = $now;

        return (int) $db->insert('saraban_template', $row);
    }

    /**
     * เปลี่ยนชื่อหรือสถานะแชร์ของต้นแบบของผู้ใช้ (ไม่แตะเนื้อความ ยกเว้นการล้างก่อนแชร์)
     *
     * @param int $userId
     * @param int $id
     * @param array $changes ['name' => ..., 'shared' => bool, 'content' => array]
     *
     * @return bool
     */
    public static function change($userId, $id, $changes)
    {
        $row = ['updated_at' => date('Y-m-d H:i:s')];
        if (isset($changes['name'])) {
            $row['name'] = $changes['name'];
        }
        if (isset($changes['shared'])) {
            $row['shared'] = $changes['shared'] ? 1 : 0;
        }
        if (isset($changes['content'])) {
            $row['content'] = json_encode($changes['content'], JSON_UNESCAPED_UNICODE);
        }
        $db = \Kotchasan\DB::create();
        if (!$db->count('saraban_template', [['id', (int) $id], ['owner_id', (int) $userId]])) {
            return false;
        }
        $db->update('saraban_template', [['id', (int) $id], ['owner_id', (int) $userId]], $row);

        return true;
    }

    /**
     * ลบต้นแบบ และหมุดของทุกคนที่ชี้มา
     *
     * @param int $id
     *
     * @return int
     */
    public static function remove($id)
    {
        $db = \Kotchasan\DB::create();
        $db->delete('saraban_template_pin', [['template_key', (string) (int) $id]], 0);

        return $db->delete('saraban_template', [['id', (int) $id]], 1);
    }

    /**
     * หมุดของผู้ใช้
     *
     * @param int $userId
     *
     * @return array key => true
     */
    public static function pins($userId)
    {
        $result = [];
        $rows = static::createQuery()
            ->select('template_key')
            ->from('saraban_template_pin')
            ->where([['user_id', (int) $userId]])
            ->fetchAll();
        foreach ($rows as $row) {
            $result[(string) $row->template_key] = true;
        }

        return $result;
    }

    /**
     * ปักหรือถอนหมุด (ต้องเห็นต้นแบบนั้นก่อน ตรวจที่ controller)
     *
     * @param int $userId
     * @param string $key
     * @param bool $pinned
     */
    public static function pin($userId, $key, $pinned)
    {
        $db = \Kotchasan\DB::create();
        $where = [['user_id', (int) $userId], ['template_key', (string) $key]];
        if (!$pinned) {
            $db->delete('saraban_template_pin', $where, 0);
        } elseif (!$db->count('saraban_template_pin', $where)) {
            $db->insert('saraban_template_pin', [
                'user_id' => (int) $userId,
                'template_key' => (string) $key,
                'created_at' => date('Y-m-d H:i:s')
            ]);
        }
    }

    /**
     * ใส่เนื้อความของต้นแบบลงฉบับใหม่ ช่องอื่นคงค่าของฉบับใหม่ไว้
     *
     * @param array $data ฉบับใหม่ (Document::newData)
     * @param array $template ผลจาก find()
     *
     * @return array
     */
    public static function apply($data, $template)
    {
        foreach (self::content($template['type'], $template['data']) as $name => $value) {
            if (array_key_exists($name, $data)) {
                $data[$name] = $value;
            }
        }

        return $data;
    }
}

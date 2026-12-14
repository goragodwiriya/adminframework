<?php
/**
 * @filesource modules/saraban/models/forms.php
 *
 * ทะเบียนแบบหนังสือของเฟส 1 — นิยามเดียวที่ทั้งหน้ากรอก การตรวจข้อมูล
 * การจัดหน้า (Layout) และการสร้าง Word/PDF อ่านร่วมกัน
 *
 * แต่ละแบบมีรุ่น (version) เอกสารที่บันทึกไว้เก็บรุ่นที่ใช้ตอนสร้าง
 * เมื่อปรับรูปแบบในอนาคตให้เพิ่มรุ่นใหม่ ห้ามแก้รุ่นเดิม ฉบับที่ออกไปแล้วจึงเปิดได้เหมือนเดิม
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Forms;

/**
 * ทะเบียนแบบ + การตรวจข้อมูล
 */
class Model
{
    /**
     * คำขึ้นต้นกับคำลงท้ายที่ใช้คู่กัน (ภาคผนวก 2 สามกลุ่มเริ่มต้น)
     * กลุ่มพิเศษ (ราชาศัพท์ ฯลฯ) อยู่ในเฟส 2
     *
     * @var array
     */
    const SALUTATIONS = [
        'เรียน' => 'ขอแสดงความนับถือ',
        'กราบเรียน' => 'ขอแสดงความนับถืออย่างยิ่ง',
        'นมัสการ' => 'ขอนมัสการด้วยความเคารพ'
    ];

    /**
     * ทะเบียนแบบ
     *
     * code   เลขแบบท้ายระเบียบ · clause ข้อของระเบียบ · version รุ่นแบบปัจจุบัน
     * fields กลุ่มช่องกรอกตามลำดับบนหน้าจอ
     *   kind: text | textarea | date | salutation | closing | effective
     *   lines: textarea ที่ "หนึ่งบรรทัด = หนึ่งรายการ/ย่อหน้า"
     *
     * @return array
     */
    public static function all()
    {
        $signer = [
            'key' => 'signer',
            'title' => 'ผู้ลงนาม',
            'fields' => [
                ['name' => 'signer_name', 'label' => 'ชื่อเต็มผู้ลงนาม', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น นายสมชาย ใจดี (ระบบใส่วงเล็บให้)'],
                ['name' => 'signer_position', 'label' => 'ตำแหน่ง', 'kind' => 'textarea', 'required' => true, 'rows' => 3, 'hint' => 'ตำแหน่งยาวให้ขึ้นบรรทัดใหม่ เช่น ปฏิบัติราชการแทน']
            ]
        ];

        return [
            'external' => [
                'code' => 1,
                'clause' => 11,
                'version' => 1,
                'label' => 'หนังสือภายนอก',
                'short' => 'ภายนอก',
                'description' => 'ติดต่อระหว่างส่วนราชการ หรือกับหน่วยงานและบุคคลภายนอก',
                'icon' => 'icon-email',
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'ข้อมูลส่วนหัว',
                        'fields' => [
                            ['name' => 'doc_no', 'label' => 'ที่', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น นร 0105/123', 'hint' => 'พิมพ์เฉพาะรหัสและเลข ระบบใส่คำว่า "ที่" ให้'],
                            ['name' => 'agency', 'label' => 'ส่วนราชการเจ้าของหนังสือ', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น สำนักงานปลัดสำนักนายกรัฐมนตรี'],
                            ['name' => 'address', 'label' => 'ที่ตั้ง', 'kind' => 'textarea', 'required' => true, 'rows' => 3, 'hint' => 'หนึ่งบรรทัดต่อหนึ่งบรรทัดในหนังสือ'],
                            ['name' => 'doc_date', 'label' => 'วันที่', 'kind' => 'date', 'required' => true]
                        ]
                    ],
                    [
                        'key' => 'recipient',
                        'title' => 'ผู้รับ',
                        'fields' => [
                            ['name' => 'subject', 'label' => 'เรื่อง', 'kind' => 'text', 'required' => true],
                            ['name' => 'salutation', 'label' => 'คำขึ้นต้น', 'kind' => 'salutation', 'required' => true],
                            ['name' => 'recipient', 'label' => 'ผู้รับ', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น ผู้ว่าราชการจังหวัดเชียงใหม่'],
                            ['name' => 'references', 'label' => 'อ้างถึง', 'kind' => 'textarea', 'lines' => true, 'rows' => 2, 'hint' => 'ถ้ามี หนึ่งบรรทัดต่อหนึ่งรายการ ไม่มีให้เว้นว่าง'],
                            ['name' => 'enclosures', 'label' => 'สิ่งที่ส่งมาด้วย', 'kind' => 'textarea', 'lines' => true, 'rows' => 2, 'hint' => 'ถ้ามี หนึ่งบรรทัดต่อหนึ่งรายการ ไม่มีให้เว้นว่าง']
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'เนื้อหา',
                        'fields' => [
                            ['name' => 'body_cause', 'label' => 'ภาคเหตุ', 'kind' => 'textarea', 'lines' => true, 'rows' => 4, 'starters' => ['ด้วย', 'ตามที่', 'เนื่องจาก'], 'hint' => 'ขึ้นบรรทัดใหม่เพื่อเริ่มย่อหน้าใหม่'],
                            ['name' => 'body_purpose', 'label' => 'ภาคความประสงค์', 'kind' => 'textarea', 'lines' => true, 'rows' => 4, 'starters' => ['ในการนี้', 'จึงขอ']],
                            ['name' => 'body_conclusion', 'label' => 'ภาคสรุป', 'kind' => 'textarea', 'lines' => true, 'rows' => 2, 'starters' => ['จึงเรียนมาเพื่อโปรดพิจารณา', 'จึงเรียนมาเพื่อโปรดทราบ', 'จึงเรียนมาเพื่อโปรดพิจารณาอนุเคราะห์']]
                        ]
                    ],
                    [
                        'key' => 'signer',
                        'title' => 'ผู้ลงนาม',
                        'fields' => array_merge(
                            [['name' => 'closing', 'label' => 'คำลงท้าย', 'kind' => 'closing', 'required' => true, 'hint' => 'ตั้งตามคำขึ้นต้นให้เอง']],
                            $signer['fields']
                        )
                    ],
                    [
                        'key' => 'footer',
                        'title' => 'ท้ายเรื่อง',
                        'fields' => [
                            ['name' => 'owner_unit', 'label' => 'ส่วนราชการเจ้าของเรื่อง', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น กองกลาง'],
                            ['name' => 'phone', 'label' => 'โทร.', 'kind' => 'text', 'required' => true],
                            ['name' => 'fax', 'label' => 'โทรสาร', 'kind' => 'text'],
                            ['name' => 'email', 'label' => 'ไปรษณีย์อิเล็กทรอนิกส์', 'kind' => 'text'],
                            ['name' => 'copy_to', 'label' => 'สำเนาส่ง', 'kind' => 'textarea', 'lines' => true, 'rows' => 2, 'hint' => 'ถ้ามี หนึ่งบรรทัดต่อหนึ่งรายการ']
                        ]
                    ]
                ]
            ],
            'internal' => [
                'code' => 2,
                'clause' => 12,
                'version' => 1,
                'label' => 'หนังสือภายใน (บันทึกข้อความ)',
                'short' => 'ภายใน',
                'description' => 'ติดต่อภายในกระทรวง ทบวง กรม หรือจังหวัดเดียวกัน',
                'icon' => 'icon-file',
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'ข้อมูลส่วนหัว',
                        'fields' => [
                            ['name' => 'agency', 'label' => 'ส่วนราชการ', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น กองกลาง สำนักงานปลัดกระทรวง'],
                            ['name' => 'phone', 'label' => 'โทร.', 'kind' => 'text'],
                            ['name' => 'doc_no', 'label' => 'ที่', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น ศธ 0201/45'],
                            ['name' => 'doc_date', 'label' => 'วันที่', 'kind' => 'date', 'required' => true],
                            ['name' => 'subject', 'label' => 'เรื่อง', 'kind' => 'text', 'required' => true]
                        ]
                    ],
                    [
                        'key' => 'recipient',
                        'title' => 'ผู้รับ',
                        'fields' => [
                            ['name' => 'salutation', 'label' => 'คำขึ้นต้น', 'kind' => 'salutation', 'required' => true],
                            ['name' => 'recipient', 'label' => 'ผู้รับ', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น ผู้อำนวยการกองกลาง']
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'เนื้อหา',
                        'fields' => [
                            ['name' => 'body_cause', 'label' => 'ภาคเหตุ', 'kind' => 'textarea', 'lines' => true, 'rows' => 4, 'starters' => ['ด้วย', 'ตามที่', 'ตามบันทึกที่'], 'hint' => 'การอ้างถึงให้เขียนไว้ในเนื้อหา ขึ้นบรรทัดใหม่เพื่อเริ่มย่อหน้าใหม่'],
                            ['name' => 'body_purpose', 'label' => 'ภาคความประสงค์', 'kind' => 'textarea', 'lines' => true, 'rows' => 4, 'starters' => ['ในการนี้', 'จึงขอ']],
                            ['name' => 'body_conclusion', 'label' => 'ภาคสรุป', 'kind' => 'textarea', 'lines' => true, 'rows' => 2, 'starters' => ['จึงเรียนมาเพื่อโปรดพิจารณา', 'จึงเรียนมาเพื่อโปรดทราบ', 'จึงเรียนมาเพื่อโปรดพิจารณาอนุมัติ']]
                        ]
                    ],
                    $signer
                ]
            ],
            'order' => [
                'code' => 4,
                'clause' => 16,
                'version' => 1,
                'label' => 'คำสั่ง',
                'short' => 'คำสั่ง',
                'description' => 'บรรดาข้อความที่ผู้บังคับบัญชาสั่งการให้ปฏิบัติโดยชอบด้วยกฎหมาย',
                'icon' => 'icon-documents',
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'ข้อมูลส่วนหัว',
                        'fields' => [
                            ['name' => 'agency', 'label' => 'คำสั่ง (ชื่อส่วนราชการ)', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น กรมการปกครอง', 'hint' => 'ระบบใส่คำว่า "คำสั่ง" ให้'],
                            ['name' => 'doc_no', 'label' => 'ที่ (เลขที่/ปี พ.ศ.)', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น 15/2569'],
                            ['name' => 'subject', 'label' => 'เรื่อง', 'kind' => 'text', 'required' => true]
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'เนื้อหา',
                        'fields' => [
                            ['name' => 'body', 'label' => 'เหตุผล ฐานอำนาจ และข้อความที่สั่ง', 'kind' => 'textarea', 'lines' => true, 'rows' => 8, 'required' => true, 'starters' => ['อาศัยอำนาจตามความใน', 'เพื่อให้การปฏิบัติราชการ'], 'hint' => 'ขึ้นบรรทัดใหม่เพื่อเริ่มย่อหน้าหรือข้อใหม่'],
                            ['name' => 'effective', 'label' => 'วันที่มีผล', 'kind' => 'effective']
                        ]
                    ],
                    [
                        'key' => 'signer',
                        'title' => 'วันสั่งและผู้ลงนาม',
                        'fields' => array_merge(
                            [['name' => 'doc_date', 'label' => 'สั่ง ณ วันที่', 'kind' => 'date', 'required' => true]],
                            $signer['fields']
                        )
                    ]
                ]
            ],
            'announcement' => [
                'code' => 7,
                'clause' => 20,
                'version' => 1,
                'label' => 'ประกาศ',
                'short' => 'ประกาศ',
                'description' => 'ประกาศหรือชี้แจงให้ทราบ หรือแนะแนวทางปฏิบัติ',
                'icon' => 'icon-bell',
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'ข้อมูลส่วนหัว',
                        'fields' => [
                            ['name' => 'agency', 'label' => 'ประกาศ (ชื่อส่วนราชการ)', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น สำนักงานจังหวัดเชียงใหม่', 'hint' => 'ระบบใส่คำว่า "ประกาศ" ให้'],
                            ['name' => 'subject', 'label' => 'เรื่อง', 'kind' => 'text', 'required' => true]
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'เนื้อหา',
                        'fields' => [
                            ['name' => 'body', 'label' => 'ข้อความ', 'kind' => 'textarea', 'lines' => true, 'rows' => 8, 'required' => true, 'starters' => ['ด้วย', 'อาศัยอำนาจตามความใน'], 'hint' => 'ขึ้นบรรทัดใหม่เพื่อเริ่มย่อหน้าหรือข้อใหม่']
                        ]
                    ],
                    [
                        'key' => 'signer',
                        'title' => 'วันประกาศและผู้ลงนาม',
                        'fields' => array_merge(
                            [['name' => 'doc_date', 'label' => 'ประกาศ ณ วันที่', 'kind' => 'date', 'required' => true]],
                            $signer['fields']
                        )
                    ]
                ]
            ]
        ];
    }

    /**
     * นิยามของแบบหนึ่ง (null = ไม่รู้จัก)
     *
     * @param string $type
     *
     * @return array|null
     */
    public static function get($type)
    {
        $all = self::all();

        return isset($all[$type]) ? $all[$type] : null;
    }

    /**
     * รุ่นแบบที่ระบบนี้จัดหน้าได้
     *
     * @param string $type
     * @param int $version
     *
     * @return bool
     */
    public static function supportsVersion($type, $version)
    {
        $form = self::get($type);

        return $form !== null && (int) $version >= 1 && (int) $version <= $form['version'];
    }

    /**
     * ชื่อช่องทั้งหมดของแบบ (ลำดับตามหน้าจอ)
     *
     * @param string $type
     *
     * @return array name => field
     */
    public static function fields($type)
    {
        $form = self::get($type);
        $result = [];
        if ($form) {
            foreach ($form['fields'] as $group) {
                foreach ($group['fields'] as $field) {
                    $result[$field['name']] = $field;
                }
            }
        }

        return $result;
    }

    /**
     * ตัวเลือกแบบสำหรับหน้าจอ (ไม่รวมนิยามช่อง)
     *
     * @return array
     */
    public static function summaries()
    {
        $result = [];
        foreach (self::all() as $type => $form) {
            $result[] = [
                'type' => $type,
                'label' => $form['label'],
                'short' => $form['short'],
                'code' => $form['code'],
                'description' => $form['description'],
                'icon' => $form['icon']
            ];
        }

        return $result;
    }

    /**
     * ทำความสะอาดข้อมูลที่ส่งมา — รับเฉพาะช่องของแบบนั้น เก็บเป็นข้อความล้วน
     *
     * ข้อความเก็บตามที่พิมพ์ (ไม่แปลงเป็น HTML entity) เพราะปลายทางคือ XML ของ Word
     * และ textContent บนหน้าจอ ซึ่ง escape เองทุกจุด
     *
     * @param string $type
     * @param array $input
     *
     * @return array
     */
    public static function sanitize($type, $input)
    {
        $data = [];
        foreach (self::fields($type) as $name => $field) {
            $value = isset($input[$name]) ? $input[$name] : '';
            if ($field['kind'] === 'effective') {
                $value = is_array($value) ? $value : [];
                $mode = isset($value['mode']) && $value['mode'] === 'date' ? 'date' : 'now';
                $date = isset($value['date']) ? self::cleanDate($value['date']) : '';
                $data[$name] = ['mode' => $mode, 'date' => $date];
                continue;
            }
            $value = is_scalar($value) ? (string) $value : '';
            // ตัดอักขระควบคุมที่ XML ไม่รับ (คง \n ไว้) และจำกัดความยาวต่อช่อง
            $value = str_replace(["\r\n", "\r"], "\n", $value);
            $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
            if ($value === null) {
                // UTF-8 ที่เสีย — ทิ้งทั้งช่องดีกว่าเก็บไบต์ที่ Word เปิดไม่ได้
                $value = '';
            }
            $max = $field['kind'] === 'textarea' ? 20000 : 500;
            $value = mb_substr($value, 0, $max);
            if ($field['kind'] === 'date') {
                $value = self::cleanDate($value);
            } elseif ($field['kind'] !== 'textarea') {
                $value = trim(preg_replace('/\s+/u', ' ', $value));
            } else {
                $value = rtrim($value);
            }
            $data[$name] = $value;
        }
        // เลขที่ผู้ใช้พิมพ์คำว่า "ที่" มาด้วย ระบบใส่ป้ายให้เองอยู่แล้ว
        if (isset($data['doc_no'])) {
            $data['doc_no'] = trim(preg_replace('/^ที่\s*/u', '', $data['doc_no']));
        }
        if (isset($data['agency']) && in_array($type, ['order', 'announcement'], true)) {
            $prefix = $type === 'order' ? 'คำสั่ง' : 'ประกาศ';
            $data['agency'] = trim(preg_replace('/^'.$prefix.'\s*/u', '', $data['agency']));
        }
        if (isset($data['signer_name'])) {
            // วงเล็บเป็นรูปแบบของหนังสือ ไม่ใช่ข้อมูล
            $data['signer_name'] = trim(preg_replace('/^\((.*)\)$/u', '$1', $data['signer_name']));
        }

        return $data;
    }

    /**
     * ค่าตั้งต้นของเอกสารใหม่
     *
     * @param string $type
     *
     * @return array
     */
    public static function defaults($type)
    {
        $data = [];
        foreach (self::fields($type) as $name => $field) {
            if ($field['kind'] === 'effective') {
                $data[$name] = ['mode' => 'now', 'date' => ''];
            } elseif ($field['kind'] === 'date') {
                $data[$name] = date('Y-m-d');
            } elseif ($field['kind'] === 'salutation') {
                $data[$name] = 'เรียน';
            } elseif ($field['kind'] === 'closing') {
                $data[$name] = self::SALUTATIONS['เรียน'];
            } else {
                $data[$name] = '';
            }
        }

        return $data;
    }

    /**
     * ตรวจข้อมูล
     *
     * errors   ขวางการส่งออก Word/PDF (บันทึกร่างได้เสมอ)
     * warnings ส่งออกได้ แต่ควรตรวจ
     * แต่ละรายการบอกชื่อช่อง (field) ให้หน้าจอชี้กลับไปที่ช่องนั้น
     *
     * @param string $type
     * @param array $data ผ่าน sanitize() แล้ว
     *
     * @return array ['errors' => [], 'warnings' => []]
     */
    public static function validate($type, $data)
    {
        $errors = [];
        $warnings = [];
        $fields = self::fields($type);
        foreach ($fields as $name => $field) {
            if (!empty($field['required'])) {
                $value = isset($data[$name]) ? $data[$name] : '';
                if ((is_string($value) && trim($value) === '') || $value === null) {
                    $errors[] = ['field' => $name, 'message' => 'กรุณากรอก '.$field['label']];
                }
            }
        }
        // วันที่ต้องเป็นวันที่จริง
        foreach ($fields as $name => $field) {
            if ($field['kind'] === 'date' && !empty($data[$name]) && !self::isDate($data[$name])) {
                $errors[] = ['field' => $name, 'message' => $field['label'].' ไม่ใช่วันที่ที่ถูกต้อง'];
            }
        }
        // หนังสือภายนอกและภายในต้องมีเนื้อหาอย่างน้อยหนึ่งภาค
        if (isset($fields['body_cause'])) {
            $body = trim($data['body_cause'].$data['body_purpose'].$data['body_conclusion']);
            if ($body === '') {
                $errors[] = ['field' => 'body_cause', 'message' => 'กรุณากรอกเนื้อหาอย่างน้อยหนึ่งภาค'];
            } elseif (trim($data['body_conclusion']) === '') {
                $warnings[] = ['field' => 'body_conclusion', 'message' => 'ยังไม่มีภาคสรุป เช่น "จึงเรียนมาเพื่อโปรดพิจารณา"'];
            }
        }
        // คำขึ้นต้นกับคำลงท้ายต้องเป็นคู่เดียวกัน
        if (isset($data['salutation']) && $data['salutation'] !== '') {
            if (!isset(self::SALUTATIONS[$data['salutation']])) {
                $warnings[] = ['field' => 'salutation', 'message' => 'คำขึ้นต้น "'.$data['salutation'].'" ไม่อยู่ในกลุ่มเริ่มต้น กรุณาตรวจคำลงท้ายกับภาคผนวก 2 เอง'];
            } elseif (isset($data['closing']) && $data['closing'] !== '' && self::SALUTATIONS[$data['salutation']] !== $data['closing']) {
                $warnings[] = ['field' => 'closing', 'message' => 'คำขึ้นต้น "'.$data['salutation'].'" ใช้คู่กับคำลงท้าย "'.self::SALUTATIONS[$data['salutation']].'"'];
            }
        }
        // เลขคำสั่งเป็น ลำดับ/ปี พ.ศ. และปีต้องตรงกับวันสั่ง
        if ($type === 'order' && !empty($data['doc_no'])) {
            if (!preg_match('/^([0-9๐-๙]+)\s*\/\s*([0-9๐-๙]{4})$/u', $data['doc_no'], $match)) {
                $errors[] = ['field' => 'doc_no', 'message' => 'เลขคำสั่งต้องเป็น ลำดับ/ปี พ.ศ. เช่น 15/2569'];
            } elseif (self::isDate($data['doc_date'])) {
                $year = (int) self::arabicDigits($match[2]);
                $be = (int) substr($data['doc_date'], 0, 4) + 543;
                if ($year !== $be) {
                    $warnings[] = ['field' => 'doc_no', 'message' => 'ปีในเลขคำสั่ง ('.$year.') ไม่ตรงกับปีของวันสั่ง ('.$be.')'];
                }
            }
        }
        if (isset($data['effective']) && $data['effective']['mode'] === 'date') {
            if (!self::isDate($data['effective']['date'])) {
                $errors[] = ['field' => 'effective', 'message' => 'กรุณาเลือกวันที่มีผล'];
            } elseif (self::isDate($data['doc_date']) && $data['effective']['date'] < $data['doc_date']) {
                $warnings[] = ['field' => 'effective', 'message' => 'วันที่มีผลอยู่ก่อนวันสั่ง กรุณาตรวจว่าตั้งใจให้มีผลย้อนหลัง'];
            }
        }
        // เบอร์ติดต่อหรืออีเมลที่ดูผิดรูป เป็นคำเตือนเท่านั้น
        if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $warnings[] = ['field' => 'email', 'message' => 'รูปแบบไปรษณีย์อิเล็กทรอนิกส์ดูไม่ถูกต้อง'];
        }
        if (isset($fields['signer_name']) && !empty($data['signer_name']) && preg_match('/^(นาย|นาง|นางสาว)\s*$/u', $data['signer_name'])) {
            $errors[] = ['field' => 'signer_name', 'message' => 'กรุณากรอกชื่อเต็มผู้ลงนาม'];
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * วันที่ภาษาไทย เช่น 14 ธันวาคม 2569 (ปีพุทธศักราช)
     *
     * @param string $date Y-m-d
     * @param bool $withEra ใส่ "พ.ศ." หน้าปี (คำสั่ง ประกาศ)
     *
     * @return string
     */
    public static function thaiDate($date, $withEra = false)
    {
        if (!self::isDate($date)) {
            return '';
        }
        $months = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
        list($y, $m, $d) = array_map('intval', explode('-', $date));

        return $d.' '.$months[$m - 1].' '.($withEra ? 'พ.ศ. ' : '').($y + 543);
    }

    /**
     * @param mixed $value
     *
     * @return bool
     */
    public static function isDate($value)
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * @param mixed $value
     *
     * @return string Y-m-d หรือ ''
     */
    private static function cleanDate($value)
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return self::isDate($value) ? $value : '';
    }

    /**
     * เลขไทยเป็นเลขอารบิก
     *
     * @param string $text
     *
     * @return string
     */
    public static function arabicDigits($text)
    {
        return str_replace(['๐', '๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $text);
    }

    /**
     * แยกข้อความหลายบรรทัดเป็นรายการ (ตัดบรรทัดว่าง)
     *
     * @param string $text
     *
     * @return array
     */
    public static function lines($text)
    {
        $result = [];
        foreach (explode("\n", (string) $text) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $result[] = $line;
            }
        }

        return $result;
    }
}

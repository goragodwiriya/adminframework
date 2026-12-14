<?php
/**
 * @filesource modules/saraban/models/forms.php
 *
 * ทะเบียนแบบหนังสือ — นิยามเดียวที่ทั้งหน้ากรอก การตรวจข้อมูล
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
     * คำลงท้ายตั้งต้นของคำขึ้นต้นแต่ละคำ (ใช้เติมให้อัตโนมัติในหน้าจอ)
     * ตารางเต็มและการตรวจกับผู้รับอยู่ที่ Saraban\Salutations\Model
     *
     * @var array
     */
    const SALUTATIONS = [
        'เรียน' => 'ขอแสดงความนับถือ',
        'กราบเรียน' => 'ขอแสดงความนับถืออย่างยิ่ง',
        'นมัสการ' => 'ขอนมัสการด้วยความเคารพ'
    ];

    /**
     * ตัวเลือกตัวเลขในหนังสือ
     */
    const DIGIT_OPTIONS = [['value' => 'arabic', 'label' => 'เลขอารบิก (1 2 3)'], ['value' => 'thai', 'label' => 'เลขไทย (๑ ๒ ๓)']];

    /**
     * ทะเบียนแบบ
     *
     * code   เลขแบบท้ายระเบียบ · clause ข้อของระเบียบ · version รุ่นแบบปัจจุบัน
     * fields กลุ่มช่องกรอกตามลำดับบนหน้าจอ
     *   kind: text | textarea | date | salutation | closing | effective | select (options [{value,label}], default)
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

        $forms = [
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
        ] + self::phase2($signer);
        // ทุกแบบเลือกเลขไทยหรืออารบิกได้ ค่าเริ่มต้นมาจากตั้งค่าหน่วยงาน และเก็บไว้กับฉบับ
        foreach ($forms as $type => $form) {
            $forms[$type]['fields'][] = [
                'key' => 'print',
                'title' => 'การพิมพ์',
                'fields' => [
                    ['name' => 'digits', 'label' => 'ตัวเลขในหนังสือ', 'kind' => 'select', 'default' => 'arabic', 'options' => self::DIGIT_OPTIONS, 'hint' => 'เลือกเลขไทยแล้วตัวเลขทุกตัวในหนังสือ รวมเลขหน้า จะพิมพ์เป็นเลขไทย']
                ]
            ];
        }

        return $forms;
    }

    /**
     * ประเภทเรื่องที่ใช้หนังสือประทับตราได้ (ระเบียบ ข้อ 15)
     *
     * @var array
     */
    const STAMPED_CATEGORIES = [
        '1' => 'ขอรายละเอียดเพิ่มเติม',
        '2' => 'ส่งสำเนาหนังสือ สิ่งของ เอกสาร หรือบรรณสาร',
        '3' => 'ตอบรับทราบที่ไม่เกี่ยวกับราชการสำคัญหรือการเงิน',
        '4' => 'แจ้งผลงานที่ได้ดำเนินการไปแล้วให้ส่วนราชการที่เกี่ยวข้องทราบ',
        '5' => 'เตือนเรื่องที่ค้าง',
        '6' => 'เรื่องที่หัวหน้าส่วนราชการระดับกรมขึ้นไปกำหนดโดยทำเป็นคำสั่งให้ใช้หนังสือประทับตรา'
    ];

    /**
     * คำนำหน้าชื่อเอกสารที่ระบบใส่ให้ (ผู้ใช้พิมพ์มาซ้ำจะถูกตัดออก)
     *
     * @var array
     */
    const TITLE_WORDS = [
        'order' => 'คำสั่ง',
        'announcement' => 'ประกาศ',
        'regulation' => 'ระเบียบ',
        'bylaw' => 'ข้อบังคับ',
        'statement' => 'แถลงการณ์',
        'news' => 'ข่าว'
    ];

    /**
     * แบบที่เพิ่มในเฟส 2
     *
     * @param array $signer กลุ่มผู้ลงนามที่ใช้ร่วมกัน
     *
     * @return array
     */
    private static function phase2($signer)
    {
        $categories = [];
        foreach (self::STAMPED_CATEGORIES as $value => $text) {
            $categories[] = ['value' => (string) $value, 'label' => '15.'.$value.' '.$text];
        }
        // ระเบียบ (แบบ 5) และข้อบังคับ (แบบ 6) ใช้ช่องชุดเดียวกัน ต่างกันที่คำ
        $rules = function ($word, $code, $label, $description, $icon) use ($signer) {
            return [
                'code' => $code,
                'clause' => 16,
                'version' => 1,
                'label' => $label,
                'short' => $label,
                'description' => $description,
                'icon' => $icon,
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'ชื่อ'.$word,
                        'fields' => [
                            ['name' => 'agency', 'label' => $word.' (ชื่อส่วนราชการ)', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น กรมการปกครอง', 'hint' => 'ระบบใส่คำว่า "'.$word.'" ให้'],
                            ['name' => 'subject', 'label' => 'ว่าด้วย', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น การใช้ห้องประชุม', 'hint' => 'ระบบใส่คำว่า "ว่าด้วย" ให้'],
                            ['name' => 'issue_no', 'label' => 'ฉบับที่', 'kind' => 'text', 'placeholder' => 'เว้นว่างถ้าเป็นฉบับแรก', 'hint' => 'ใส่เมื่อเป็นฉบับแก้ไขเพิ่มเติม เช่น 2'],
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'เนื้อหา',
                        'fields' => [
                            ['name' => 'preamble', 'label' => 'เหตุผลและฐานอำนาจ', 'kind' => 'textarea', 'lines' => true, 'rows' => 4, 'required' => true, 'starters' => ['โดยที่เป็นการสมควร', 'อาศัยอำนาจตามความใน'], 'hint' => 'ระบบต่อท้ายด้วย "จึงวาง'.$word.'ไว้ ดังต่อไปนี้" ให้'],
                            ['name' => 'effective', 'label' => 'ใช้บังคับ', 'kind' => 'effective', 'nowLabel' => 'ตั้งแต่วันถัดจากวันประกาศเป็นต้นไป'],
                            ['name' => 'clauses', 'label' => 'ข้อ', 'kind' => 'textarea', 'lines' => true, 'rows' => 8, 'required' => true, 'hint' => 'หนึ่งบรรทัดต่อหนึ่งข้อ ระบบใส่เลขข้อให้ (ข้อ 1 ชื่อ'.$word.' และข้อ 2 วันใช้บังคับ ระบบสร้างให้) บรรทัดที่ขึ้นต้นด้วย ( หรือ - เป็นข้อย่อยของข้อก่อนหน้า'],
                            ['name' => 'caretaker', 'label' => 'ผู้รักษาการ', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น ปลัดกระทรวงมหาดไทย', 'hint' => 'ระบบสร้างข้อสุดท้าย "ให้... รักษาการตาม'.$word.'นี้"']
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
            ];
        };
        // แถลงการณ์ (แบบ 8) และข่าว (แบบ 9)
        $publicity = function ($word, $code, $clause, $description, $icon) {
            return [
                'code' => $code,
                'clause' => $clause,
                'version' => 1,
                'label' => $word,
                'short' => $word,
                'description' => $description,
                'icon' => $icon,
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'ข้อมูลส่วนหัว',
                        'fields' => [
                            ['name' => 'agency', 'label' => $word.' (ชื่อส่วนราชการ)', 'kind' => 'text', 'required' => true, 'hint' => 'ระบบใส่คำว่า "'.$word.'" ให้'],
                            ['name' => 'subject', 'label' => 'เรื่อง', 'kind' => 'text', 'required' => true],
                            ['name' => 'issue_no', 'label' => 'ฉบับที่', 'kind' => 'text', 'hint' => 'ใส่เมื่อออก'.$word.'เรื่องเดียวกันหลายฉบับ']
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'เนื้อหา',
                        'fields' => [
                            ['name' => 'body', 'label' => 'ข้อความ', 'kind' => 'textarea', 'lines' => true, 'rows' => 8, 'required' => true, 'hint' => 'ขึ้นบรรทัดใหม่เพื่อเริ่มย่อหน้าใหม่']
                        ]
                    ],
                    [
                        'key' => 'footer',
                        'title' => 'ท้าย'.$word,
                        'fields' => [
                            ['name' => 'issuer', 'label' => 'ส่วนราชการที่ออก'.$word, 'kind' => 'text', 'required' => true, 'hint' => 'พิมพ์ไว้ท้าย'.$word.' เหนือวันที่'],
                            ['name' => 'doc_date', 'label' => 'วันที่', 'kind' => 'date', 'required' => true]
                        ]
                    ]
                ]
            ];
        };

        return [
            'stamped' => [
                'code' => 3,
                'clause' => 14,
                'version' => 1,
                'label' => 'หนังสือประทับตรา',
                'short' => 'ประทับตรา',
                'description' => 'ใช้ประทับตราแทนการลงชื่อ เฉพาะเรื่องที่ไม่สำคัญตามข้อ 15',
                'icon' => 'icon-outbox',
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'ข้อมูลส่วนหัว',
                        'fields' => [
                            ['name' => 'category', 'label' => 'ประเภทเรื่อง (ข้อ 15)', 'kind' => 'select', 'required' => true, 'options' => $categories, 'hint' => 'หนังสือประทับตราใช้ได้เฉพาะเรื่องเหล่านี้ เรื่องอื่นให้ใช้หนังสือภายนอก'],
                            ['name' => 'doc_no', 'label' => 'ที่', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น นร 0105/123'],
                            ['name' => 'recipient', 'label' => 'ถึง', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น กรมบัญชีกลาง']
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'เนื้อหา',
                        'fields' => [
                            ['name' => 'body', 'label' => 'ข้อความ', 'kind' => 'textarea', 'lines' => true, 'rows' => 5, 'required' => true, 'starters' => ['ด้วย', 'ตามที่', 'จึงเรียนมาเพื่อทราบ']]
                        ]
                    ],
                    [
                        'key' => 'stamp',
                        'title' => 'ตราและวันที่',
                        'fields' => [
                            ['name' => 'agency', 'label' => 'ส่วนราชการที่ส่งหนังสือออก', 'kind' => 'text', 'required' => true, 'hint' => 'ประทับตราชื่อส่วนราชการทับ และผู้รับผิดชอบลงชื่อย่อกำกับตรา'],
                            ['name' => 'doc_date', 'label' => 'วันที่', 'kind' => 'date', 'required' => true]
                        ]
                    ],
                    [
                        'key' => 'footer',
                        'title' => 'ท้ายเรื่อง',
                        'fields' => [
                            ['name' => 'owner_unit', 'label' => 'ส่วนราชการเจ้าของเรื่อง', 'kind' => 'text', 'required' => true],
                            ['name' => 'phone', 'label' => 'โทร. หรือที่ตั้ง', 'kind' => 'text', 'required' => true],
                            ['name' => 'fax', 'label' => 'โทรสาร', 'kind' => 'text'],
                            ['name' => 'email', 'label' => 'ไปรษณีย์อิเล็กทรอนิกส์', 'kind' => 'text']
                        ]
                    ]
                ]
            ],
            'regulation' => $rules('ระเบียบ', 5, 'ระเบียบ', 'บรรดาข้อความที่ผู้มีอำนาจวางไว้เพื่อถือเป็นหลักปฏิบัติงานเป็นการประจำ', 'icon-book'),
            'bylaw' => $rules('ข้อบังคับ', 6, 'ข้อบังคับ', 'บรรดาข้อความที่ผู้มีอำนาจกำหนดให้ใช้โดยอาศัยอำนาจของกฎหมายที่บัญญัติให้กระทำได้', 'icon-contract'),
            'statement' => $publicity('แถลงการณ์', 8, 20, 'แถลงเพื่อทำความเข้าใจในกิจการของทางราชการ หรือเหตุการณ์ที่ควรทราบ', 'icon-quote'),
            'news' => $publicity('ข่าว', 9, 20, 'บรรดาข้อความที่ทางราชการเห็นสมควรเผยแพร่ให้ทราบ', 'icon-news'),
            'certificate' => [
                'code' => 10,
                'clause' => 24,
                'version' => 1,
                'label' => 'หนังสือรับรอง',
                'short' => 'รับรอง',
                'description' => 'รับรองแก่บุคคล นิติบุคคล หรือหน่วยงาน เพื่อวัตถุประสงค์อย่างหนึ่ง',
                'icon' => 'icon-valid',
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'ข้อมูลส่วนหัว',
                        'fields' => [
                            ['name' => 'doc_no', 'label' => 'ที่', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น นร 0105/1', 'hint' => 'เลขที่หนังสือรับรองเริ่ม 1 ใหม่ทุกปีปฏิทิน'],
                            ['name' => 'agency', 'label' => 'ส่วนราชการเจ้าของหนังสือ', 'kind' => 'text', 'required' => true],
                            ['name' => 'address', 'label' => 'ที่ตั้ง', 'kind' => 'textarea', 'rows' => 2, 'hint' => 'ถ้ามี หนึ่งบรรทัดต่อหนึ่งบรรทัดในหนังสือ']
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'ข้อความรับรอง',
                        'fields' => [
                            ['name' => 'person', 'label' => 'ผู้ได้รับการรับรอง', 'kind' => 'text', 'required' => true, 'placeholder' => 'ชื่อบุคคล นิติบุคคล หรือหน่วยงาน', 'hint' => 'ต่อจาก "หนังสือฉบับนี้ให้ไว้เพื่อรับรองว่า"'],
                            ['name' => 'body', 'label' => 'ข้อความที่รับรอง', 'kind' => 'textarea', 'lines' => true, 'rows' => 5, 'required' => true, 'hint' => 'ต่อจากชื่อผู้ได้รับการรับรอง เช่น ตำแหน่ง สังกัด และสิ่งที่รับรอง'],
                            ['name' => 'photo', 'label' => 'รูปถ่ายและลายมือชื่อผู้ได้รับการรับรอง', 'kind' => 'select', 'default' => 'no', 'options' => [['value' => 'no', 'label' => 'ไม่มี'], ['value' => 'yes', 'label' => 'มี (เรื่องสำคัญ)']], 'hint' => 'เรื่องสำคัญให้ติดรูปถ่าย 4 x 6 ซม. ประทับตราชื่อส่วนราชการ และให้ผู้ได้รับการรับรองลงลายมือชื่อใต้รูป']
                        ]
                    ],
                    [
                        'key' => 'signer',
                        'title' => 'วันที่และผู้ลงนาม',
                        'fields' => array_merge(
                            [['name' => 'doc_date', 'label' => 'ให้ไว้ ณ วันที่', 'kind' => 'date', 'required' => true]],
                            $signer['fields']
                        )
                    ]
                ]
            ],
            'minutes' => [
                'code' => 11,
                'clause' => 25,
                'version' => 1,
                'label' => 'รายงานการประชุม',
                'short' => 'รายงานการประชุม',
                'description' => 'บันทึกความคิดเห็นของผู้มาประชุม และมติของที่ประชุม',
                'icon' => 'icon-group',
                'fields' => [
                    [
                        'key' => 'head',
                        'title' => 'การประชุม',
                        'fields' => [
                            ['name' => 'meeting', 'label' => 'รายงานการประชุม (ชื่อคณะหรือการประชุม)', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น คณะกรรมการบริหารสำนักงาน', 'hint' => 'ระบบใส่คำว่า "รายงานการประชุม" ให้'],
                            ['name' => 'session_no', 'label' => 'ครั้งที่', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น 1/2569'],
                            ['name' => 'doc_date', 'label' => 'ประชุมเมื่อวันที่', 'kind' => 'date', 'required' => true],
                            ['name' => 'place', 'label' => 'ณ (สถานที่)', 'kind' => 'text', 'required' => true]
                        ]
                    ],
                    [
                        'key' => 'people',
                        'title' => 'ผู้ประชุม',
                        'fields' => [
                            ['name' => 'attendees', 'label' => 'ผู้มาประชุม', 'kind' => 'textarea', 'lines' => true, 'rows' => 5, 'required' => true, 'hint' => 'หนึ่งบรรทัดต่อหนึ่งคน: ชื่อ ตามด้วยตำแหน่ง ระบบใส่ลำดับให้'],
                            ['name' => 'absentees', 'label' => 'ผู้ไม่มาประชุม', 'kind' => 'textarea', 'lines' => true, 'rows' => 2, 'hint' => 'ถ้ามี ระบุเหตุผลท้ายชื่อได้'],
                            ['name' => 'participants', 'label' => 'ผู้เข้าร่วมประชุม', 'kind' => 'textarea', 'lines' => true, 'rows' => 2, 'hint' => 'ถ้ามี ผู้ที่ไม่ใช่องค์ประชุมแต่เข้าร่วม']
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'การประชุม',
                        'fields' => [
                            ['name' => 'start_time', 'label' => 'เริ่มประชุมเวลา', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น 09.00'],
                            ['name' => 'body', 'label' => 'ข้อความ (ระเบียบวาระและมติ)', 'kind' => 'textarea', 'lines' => true, 'rows' => 10, 'required' => true, 'starters' => ['ระเบียบวาระที่', 'มติที่ประชุม']],
                            ['name' => 'end_time', 'label' => 'เลิกประชุมเวลา', 'kind' => 'text', 'required' => true, 'placeholder' => 'เช่น 12.00']
                        ]
                    ],
                    [
                        'key' => 'signer',
                        'title' => 'ผู้จดรายงานการประชุม',
                        'fields' => [
                            ['name' => 'signer_name', 'label' => 'ชื่อเต็มผู้จดรายงาน', 'kind' => 'text', 'required' => true],
                            ['name' => 'signer_position', 'label' => 'ตำแหน่ง', 'kind' => 'textarea', 'rows' => 2, 'hint' => 'ระบบพิมพ์ "ผู้จดรายงานการประชุม" ต่อท้ายให้']
                        ]
                    ]
                ]
            ],
            'memo' => [
                'code' => 0,
                'clause' => 26,
                'version' => 1,
                'label' => 'บันทึก',
                'short' => 'บันทึก',
                'description' => 'ผู้ใต้บังคับบัญชาเสนอต่อผู้บังคับบัญชา หรือผู้บังคับบัญชาสั่งการ (ไม่มีแบบท้ายระเบียบ)',
                'icon' => 'icon-edit',
                'fields' => [
                    [
                        'key' => 'recipient',
                        'title' => 'บันทึกถึง',
                        'fields' => [
                            ['name' => 'salutation', 'label' => 'คำขึ้นต้น', 'kind' => 'salutation', 'required' => true],
                            ['name' => 'recipient', 'label' => 'ชื่อหรือตำแหน่งที่บันทึกถึง', 'kind' => 'text', 'required' => true]
                        ]
                    ],
                    [
                        'key' => 'body',
                        'title' => 'สาระสำคัญ',
                        'fields' => [
                            ['name' => 'subject', 'label' => 'เรื่อง', 'kind' => 'text', 'hint' => 'ถ้ามี'],
                            ['name' => 'body', 'label' => 'ข้อความ', 'kind' => 'textarea', 'lines' => true, 'rows' => 6, 'required' => true]
                        ]
                    ],
                    [
                        'key' => 'signer',
                        'title' => 'ผู้บันทึก',
                        'fields' => array_merge($signer['fields'], [
                            ['name' => 'doc_date', 'label' => 'วันที่ (กำกับใต้ลายมือชื่อ)', 'kind' => 'date', 'required' => true]
                        ])
                    ]
                ]
            ]
        ];
    }

    /**
     * ชื่อที่แสดงในรายการเอกสาร: เรื่อง หรือข้อมูลที่ใช้แทนเรื่องของแบบที่ไม่มีช่องเรื่อง
     *
     * @param array $data
     *
     * @return string
     */
    public static function title($data)
    {
        if (!empty($data['subject'])) {
            return $data['subject'];
        }
        if (!empty($data['meeting'])) {
            return 'รายงานการประชุม'.$data['meeting'].(empty($data['session_no']) ? '' : ' ครั้งที่ '.$data['session_no']);
        }
        if (!empty($data['person'])) {
            return 'รับรอง '.$data['person'];
        }
        if (!empty($data['recipient'])) {
            return 'ถึง '.$data['recipient'];
        }

        return '';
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
                'clause' => $form['clause'],
                'description' => $form['description'],
                'icon' => $form['icon']
            ];
        }
        // เรียงตามเลขแบบท้ายระเบียบ แบบที่ไม่มีเลข (บันทึก) อยู่ท้าย
        usort($result, function ($a, $b) {
            return ($a['code'] ?: 99) - ($b['code'] ?: 99);
        });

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
            if ($field['kind'] === 'select') {
                $value = is_scalar($value) ? (string) $value : '';
                $allowed = array_column($field['options'], 'value');
                $data[$name] = in_array($value, $allowed, true) ? $value : (isset($field['default']) ? $field['default'] : '');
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
        if (isset($data['agency'], self::TITLE_WORDS[$type])) {
            $data['agency'] = trim(preg_replace('/^'.self::TITLE_WORDS[$type].'\s*/u', '', $data['agency']));
        }
        // คำที่ระบบใส่ให้เองในหัวเอกสาร
        $strip = ['subject' => in_array($type, ['regulation', 'bylaw'], true) ? 'ว่าด้วย' : null, 'issue_no' => 'ฉบับที่', 'session_no' => 'ครั้งที่', 'meeting' => 'รายงานการประชุม'];
        foreach ($strip as $name => $word) {
            if ($word !== null && isset($data[$name])) {
                $data[$name] = trim(preg_replace('/^\(?'.$word.'\s*/u', '', $data[$name]));
                if ($name === 'issue_no') {
                    $data[$name] = trim($data[$name], '() ');
                }
            }
        }
        foreach (['start_time', 'end_time'] as $name) {
            if (isset($data[$name])) {
                // "9:30" "9.30 น." → "09.30"
                $time = trim(preg_replace('/\s*น\.?$/u', '', self::arabicDigits($data[$name])));
                if (preg_match('/^(\d{1,2})[.:](\d{2})$/', $time, $m)) {
                    $time = sprintf('%02d.%s', $m[1], $m[2]);
                }
                $data[$name] = $time;
            }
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
            } elseif (isset($field['default'])) {
                $data[$name] = $field['default'];
            } else {
                $data[$name] = '';
            }
        }

        return $data;
    }

    /**
     * ข้อความยังมีช่องว่างแบบจุดไข่ปลาของต้นแบบหรือไม่ ("……" หรือจุดตั้งแต่ 4 ตัว)
     *
     * @param string $text
     *
     * @return bool
     */
    public static function hasBlank($text)
    {
        return (bool) preg_match('/\x{2026}{2,}|\.{4,}/u', $text);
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
        // คำขึ้นต้น คำลงท้าย และผู้รับ ตามภาคผนวก 2
        if (isset($fields['salutation'])) {
            $warnings = array_merge($warnings, \Saraban\Salutations\Model::check(
                isset($data['recipient']) ? $data['recipient'] : '',
                isset($data['salutation']) ? $data['salutation'] : '',
                isset($data['closing']) ? $data['closing'] : ''
            ));
        }
        // สิ่งที่ส่งมาด้วยกับเนื้อหา
        if (isset($fields['enclosures'])) {
            $body = '';
            foreach (['body_cause', 'body_purpose', 'body_conclusion', 'body'] as $name) {
                $body .= isset($data[$name]) && is_string($data[$name]) ? $data[$name]."\n" : '';
            }
            $warnings = array_merge($warnings, \Saraban\Salutations\Model::checkEnclosures($body, isset($data['enclosures']) ? $data['enclosures'] : ''));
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
        // ฉบับที่ / ครั้งที่ ต้องเป็นเลข
        if (!empty($data['issue_no']) && !preg_match('/^[0-9๐-๙]+$/u', $data['issue_no'])) {
            $errors[] = ['field' => 'issue_no', 'message' => 'ฉบับที่ต้องเป็นตัวเลข เช่น 2'];
        }
        if (in_array($type, ['regulation', 'bylaw'], true) && $data['issue_no'] === '1') {
            $warnings[] = ['field' => 'issue_no', 'message' => 'ฉบับแรกไม่ต้องใส่ฉบับที่'];
        }
        if (!empty($data['session_no']) && !preg_match('/^[0-9๐-๙]+(\s*\/\s*[0-9๐-๙]{4})?$/u', $data['session_no'])) {
            $warnings[] = ['field' => 'session_no', 'message' => 'ครั้งที่ประชุมมักเขียนเป็น ลำดับ/ปี พ.ศ. เช่น 1/2569'];
        }
        // เวลาประชุม
        foreach (['start_time', 'end_time'] as $name) {
            if (!empty($data[$name]) && !preg_match('/^([01]\d|2[0-3])\.[0-5]\d$/', $data[$name])) {
                $errors[] = ['field' => $name, 'message' => $fields[$name]['label'].' ต้องเป็นเวลา เช่น 09.30'];
            }
        }
        if (!empty($data['start_time']) && !empty($data['end_time']) && $data['end_time'] <= $data['start_time']
            && preg_match('/^\d{2}\.\d{2}$/', $data['start_time'].'') && preg_match('/^\d{2}\.\d{2}$/', $data['end_time'])) {
            $warnings[] = ['field' => 'end_time', 'message' => 'เวลาเลิกประชุมไม่ช้ากว่าเวลาเริ่มประชุม'];
        }
        // ระเบียบ ข้อบังคับ: บรรทัดแรกของข้อต้องไม่ใช่ข้อย่อย
        if (!empty($data['clauses'])) {
            $lines = self::lines($data['clauses']);
            if (!empty($lines) && self::isSubClause($lines[0])) {
                $errors[] = ['field' => 'clauses', 'message' => 'บรรทัดแรกของข้อต้องเป็นข้อหลัก ไม่ใช่ข้อย่อย'];
            }
            if (preg_match('/^ข้อ\s*[0-9๐-๙]+/mu', $data['clauses'])) {
                $warnings[] = ['field' => 'clauses', 'message' => 'ระบบใส่เลขข้อให้เอง ไม่ต้องพิมพ์ "ข้อ 1" นำหน้า'];
            }
        }
        // เบอร์ติดต่อหรืออีเมลที่ดูผิดรูป เป็นคำเตือนเท่านั้น
        if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $warnings[] = ['field' => 'email', 'message' => 'รูปแบบไปรษณีย์อิเล็กทรอนิกส์ดูไม่ถูกต้อง'];
        }
        if (isset($fields['signer_name']) && !empty($data['signer_name']) && preg_match('/^(นาย|นาง|นางสาว)\s*$/u', $data['signer_name'])) {
            $errors[] = ['field' => 'signer_name', 'message' => 'กรุณากรอกชื่อเต็มผู้ลงนาม'];
        }

        // ช่องว่างจากต้นแบบที่ยังไม่ได้เติม
        foreach ($fields as $name => $field) {
            if (isset($data[$name]) && is_string($data[$name]) && self::hasBlank($data[$name])) {
                $warnings[] = ['field' => $name, 'message' => $field['label'].' ยังมีช่องว่าง "……" ที่ต้องเติม'];
            }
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
     * แปลงเลขอารบิกเป็นเลขไทย
     *
     * @param string $text
     *
     * @return string
     */
    public static function thaiDigits($text)
    {
        return str_replace(['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], ['๐', '๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙'], $text);
    }

    /**
     * บรรทัดที่เป็นข้อย่อยของข้อก่อนหน้า เช่น (1) ... หรือ - ...
     *
     * @param string $line
     *
     * @return bool
     */
    public static function isSubClause($line)
    {
        return (bool) preg_match('/^(\(|-|•|[0-9๐-๙]+\.[0-9๐-๙]+)/u', $line);
    }

    /**
     * ชื่อวันในสัปดาห์ภาษาไทย (ไม่มีคำว่า "วัน")
     *
     * @param string $date Y-m-d
     *
     * @return string
     */
    public static function thaiWeekday($date)
    {
        if (!self::isDate($date)) {
            return '';
        }
        $days = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];

        return $days[(int) date('w', strtotime($date.' 12:00:00'))];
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

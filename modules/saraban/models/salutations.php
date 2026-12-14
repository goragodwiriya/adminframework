<?php
/**
 * @filesource modules/saraban/models/salutations.php
 *
 * ตารางคำขึ้นต้น สรรพนาม และคำลงท้าย (ระเบียบงานสารบรรณ ภาคผนวก 2) กลุ่มที่ไม่ใช่ราชาศัพท์
 * และการตรวจว่าคำขึ้นต้นกับคำลงท้ายเข้ากับผู้รับหรือไม่
 *
 * ทุกข้อเป็นคำเตือน ไม่ขวางการส่งออก เพราะการเทียบชื่อผู้รับเป็นการเดาจากข้อความ
 * กลุ่มพระบรมวงศานุวงศ์และสมเด็จพระสังฆราชใช้ราชาศัพท์ ระบบยังไม่ตรวจ (เฟส 5) จึงเตือนให้ตรวจเอง
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Salutations;

/**
 * ตารางและการตรวจ
 */
class Model
{
    /**
     * กลุ่มผู้รับ
     * salutation คำขึ้นต้น, pronoun สรรพนาม, closing คำลงท้าย
     *
     * @var array
     */
    const GROUPS = [
        'high' => [
            'label' => 'ประธานองคมนตรี นายกรัฐมนตรี ประธานรัฐสภา และตำแหน่งตามรายการ',
            'salutation' => 'กราบเรียน',
            'pronoun' => 'ท่าน',
            'closing' => 'ขอแสดงความนับถืออย่างยิ่ง'
        ],
        'general' => [
            'label' => 'บุคคลธรรมดานอกจากนี้',
            'salutation' => 'เรียน',
            'pronoun' => 'ท่าน',
            'closing' => 'ขอแสดงความนับถือ'
        ],
        'senior_monk' => [
            'label' => 'สมเด็จพระราชาคณะ รองสมเด็จพระราชาคณะ พระราชาคณะ',
            'salutation' => 'นมัสการ',
            'pronoun' => 'พระคุณเจ้า / พระคุณท่าน',
            'closing' => 'ขอนมัสการด้วยความเคารพอย่างยิ่ง'
        ],
        'monk' => [
            'label' => 'พระภิกษุสงฆ์ทั่วไป',
            'salutation' => 'นมัสการ',
            'pronoun' => 'ท่าน',
            'closing' => 'ขอนมัสการด้วยความเคารพ'
        ]
    ];

    /**
     * ตำแหน่งที่ใช้ "กราบเรียน" (เทียบทั้งข้อความ ตำแหน่ง "รอง..." จึงไม่เข้า)
     * รวมชื่อที่เขียนต่างกันของตำแหน่งเดียวกัน
     *
     * @var array
     */
    const HIGH_POSITIONS = [
        'ประธานองคมนตรี',
        'นายกรัฐมนตรี',
        'ประธานรัฐสภา',
        'ประธานสภาผู้แทนราษฎร',
        'ประธานวุฒิสภา',
        'ประธานศาลฎีกา',
        'ประธานศาลรัฐธรรมนูญ',
        'ประธานศาลปกครองสูงสุด',
        'รัฐบุรุษ',
        'ประธานกรรมการการเลือกตั้ง',
        'ประธานกรรมการเลือกตั้ง',
        'ประธานกรรมการสิทธิมนุษยชนแห่งชาติ',
        'ประธานกรรมการป้องกันและปราบปรามการทุจริตแห่งชาติ',
        'ประธานกรรมการตรวจเงินแผ่นดิน',
        'ผู้ตรวจการแผ่นดินของรัฐสภา',
        'ผู้ตรวจการแผ่นดิน'
    ];

    /**
     * คำนำหน้าหรือคำในชื่อที่บอกว่าเป็นพระภิกษุ
     *
     * @var array
     */
    const MONK_WORDS = [
        'พระครู', 'พระมหา', 'พระอธิการ', 'พระปลัด', 'พระสมุห์', 'พระใบฎีกา', 'พระวินัยธร', 'พระธรรมธร',
        'พระภิกษุ', 'พระอาจารย์', 'เจ้าอาวาส', 'เจ้าคณะ', 'รองเจ้าคณะ', 'ผู้ช่วยเจ้าอาวาส', 'พระราชาคณะ', 'พระสังฆาธิการ'
    ];

    /**
     * คำที่บอกว่าเป็นพระราชาคณะขึ้นไป
     *
     * @var array
     */
    const SENIOR_MONK_WORDS = ['สมเด็จพระราชาคณะ', 'รองสมเด็จพระราชาคณะ', 'พระราชาคณะ', 'เจ้าคณะใหญ่', 'เจ้าประคุณสมเด็จ'];

    /**
     * คำที่บอกว่าน่าจะต้องใช้ราชาศัพท์
     *
     * @var array
     */
    const ROYAL_WORDS = [
        'พระบาทสมเด็จพระ', 'สมเด็จพระนางเจ้า', 'สมเด็จพระบรม', 'สมเด็จพระเจ้า', 'สมเด็จพระสังฆราช', 'สมเด็จพระมหาสมณเจ้า',
        'สมเด็จพระเทพ', 'เจ้าฟ้า', 'พระองค์เจ้า', 'หม่อมเจ้า', 'สมเด็จพระกนิษฐา', 'กรมหลวง', 'กรมพระ'
    ];

    /**
     * คำลงท้ายที่ใช้ได้กับคำขึ้นต้นแต่ละคำ
     *
     * @var array
     */
    const CLOSINGS = [
        'เรียน' => ['ขอแสดงความนับถือ'],
        'กราบเรียน' => ['ขอแสดงความนับถืออย่างยิ่ง'],
        'นมัสการ' => ['ขอนมัสการด้วยความเคารพ', 'ขอนมัสการด้วยความเคารพอย่างยิ่ง']
    ];

    /**
     * คำลงท้ายทั้งหมดในตาราง (ใช้เป็นตัวเลือกในหน้าจอ)
     *
     * @return array
     */
    public static function closings()
    {
        $result = [];
        foreach (self::CLOSINGS as $items) {
            foreach ($items as $item) {
                $result[$item] = $item;
            }
        }

        return array_values($result);
    }

    /**
     * ทำให้ชื่อผู้รับเทียบได้ ตัดช่องว่างซ้ำและคำว่า "ท่าน" ข้างหน้า
     *
     * @param string $recipient
     *
     * @return string
     */
    public static function normalize($recipient)
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $recipient));

        return preg_replace('/^ท่าน\s*/u', '', $text);
    }

    /**
     * จัดกลุ่มผู้รับจากข้อความ
     *
     * @param string $recipient
     *
     * @return string|null royal | high | senior_monk | monk | general, null ถ้าว่าง
     */
    public static function group($recipient)
    {
        $text = self::normalize($recipient);
        if ($text === '') {
            return null;
        }
        foreach (self::ROYAL_WORDS as $word) {
            if (mb_strpos($text, $word) !== false) {
                return 'royal';
            }
        }
        $compact = str_replace(' ', '', $text);
        foreach (self::HIGH_POSITIONS as $position) {
            // ตรงทั้งคำ หรือมีวงเล็บ/ข้อความต่อท้ายหลังเว้นวรรค เช่น "นายกรัฐมนตรี (ผ่านเลขาธิการ...)"
            if ($compact === str_replace(' ', '', $position) || preg_match('/^'.preg_quote($position, '/').'(\s|\()/u', $text)) {
                return 'high';
            }
        }
        foreach (self::SENIOR_MONK_WORDS as $word) {
            if (mb_strpos($text, $word) !== false) {
                return 'senior_monk';
            }
        }
        // สมเด็จพระ... ที่ไม่ใช่ราชาศัพท์ เช่น สมเด็จพระพุทธโฆษาจารย์ เป็นสมเด็จพระราชาคณะ
        if (mb_strpos($text, 'สมเด็จพระ') === 0) {
            return 'senior_monk';
        }
        foreach (self::MONK_WORDS as $word) {
            if (mb_strpos($text, $word) !== false) {
                return 'monk';
            }
        }

        return 'general';
    }

    /**
     * คำขึ้นต้นและคำลงท้ายที่แนะนำสำหรับผู้รับ
     *
     * @param string $recipient
     *
     * @return array|null ['group','salutation','closing'] หรือ null ถ้าเป็นราชาศัพท์หรือว่าง
     */
    public static function suggest($recipient)
    {
        $group = self::group($recipient);
        if ($group === null || $group === 'royal') {
            return null;
        }

        return [
            'group' => $group,
            'salutation' => self::GROUPS[$group]['salutation'],
            'closing' => self::GROUPS[$group]['closing']
        ];
    }

    /**
     * ตรวจคำขึ้นต้น คำลงท้าย และผู้รับ
     *
     * @param string $recipient
     * @param string $salutation
     * @param string $closing
     *
     * @return array รายการ ['field','message']
     */
    public static function check($recipient, $salutation, $closing)
    {
        $warnings = [];
        $salutation = trim((string) $salutation);
        $closing = trim((string) $closing);
        $group = self::group($recipient);
        $name = self::normalize($recipient);

        if ($group === 'royal') {
            $warnings[] = [
                'field' => 'recipient',
                'message' => 'ผู้รับ "'.$name.'" น่าจะต้องใช้ราชาศัพท์ ระบบยังไม่ตรวจกลุ่มนี้ กรุณาตรวจคำขึ้นต้น สรรพนาม และคำลงท้ายกับภาคผนวก 2 เอง'
            ];
        } elseif ($group !== null && $salutation !== '') {
            $expect = self::GROUPS[$group];
            if ($group === 'high' && $salutation !== 'กราบเรียน') {
                $warnings[] = ['field' => 'salutation', 'message' => $name.' ใช้คำขึ้นต้น "กราบเรียน" และคำลงท้าย "ขอแสดงความนับถืออย่างยิ่ง"'];
            } elseif (($group === 'monk' || $group === 'senior_monk') && $salutation !== 'นมัสการ') {
                $warnings[] = ['field' => 'salutation', 'message' => 'ผู้รับดูเป็นพระภิกษุ ใช้คำขึ้นต้น "นมัสการ" และคำลงท้าย "'.$expect['closing'].'"'];
            } elseif ($group === 'general' && $salutation === 'กราบเรียน') {
                $warnings[] = ['field' => 'salutation', 'message' => '"กราบเรียน" ใช้กับประธานองคมนตรี นายกรัฐมนตรี และตำแหน่งตามภาคผนวก 2 เท่านั้น ผู้รับ "'.$name.'" ไม่อยู่ในรายการ ถ้าไม่ใช่ตำแหน่งดังกล่าวให้ใช้ "เรียน"'];
            } elseif ($group === 'general' && $salutation === 'นมัสการ') {
                $warnings[] = ['field' => 'salutation', 'message' => '"นมัสการ" ใช้กับพระภิกษุ ผู้รับ "'.$name.'" ไม่ได้ดูเป็นพระภิกษุ กรุณาตรวจอีกครั้ง'];
            } elseif ($group === 'senior_monk' && $closing === 'ขอนมัสการด้วยความเคารพ') {
                $warnings[] = ['field' => 'closing', 'message' => 'พระราชาคณะขึ้นไปใช้คำลงท้าย "ขอนมัสการด้วยความเคารพอย่างยิ่ง"'];
            }
        }

        // คำลงท้ายต้องเข้าคู่กับคำขึ้นต้น
        if ($salutation !== '' && $closing !== '') {
            if (!isset(self::CLOSINGS[$salutation])) {
                $warnings[] = ['field' => 'salutation', 'message' => 'คำขึ้นต้น "'.$salutation.'" ไม่อยู่ในตาราง กรุณาตรวจคำลงท้ายกับภาคผนวก 2 เอง'];
            } elseif (!in_array($closing, self::CLOSINGS[$salutation], true)) {
                $warnings[] = ['field' => 'closing', 'message' => 'คำขึ้นต้น "'.$salutation.'" ใช้คู่กับคำลงท้าย "'.implode('" หรือ "', self::CLOSINGS[$salutation]).'"'];
            }
        } elseif ($salutation !== '' && !isset(self::CLOSINGS[$salutation])) {
            $warnings[] = ['field' => 'salutation', 'message' => 'คำขึ้นต้น "'.$salutation.'" ไม่อยู่ในตาราง กรุณาตรวจคำลงท้ายกับภาคผนวก 2 เอง'];
        }

        return $warnings;
    }

    /**
     * เนื้อหาอ้างถึงสิ่งที่ส่งมาด้วยแต่ช่องสิ่งที่ส่งมาด้วยว่าง หรือมีสิ่งที่ส่งมาด้วยแต่เนื้อหาไม่อ้างถึง
     *
     * @param string $body เนื้อหาทุกภาครวมกัน
     * @param string $enclosures
     *
     * @return array รายการ ['field','message']
     */
    public static function checkEnclosures($body, $enclosures)
    {
        $mentions = (bool) preg_match('/สิ่งที่ส่งมาด้วย|ที่แนบมา|ตามที่แนบ|ดังแนบ|รายละเอียดแนบ|แนบท้าย/u', $body);
        $has = trim((string) $enclosures) !== '';
        if ($mentions && !$has) {
            return [['field' => 'enclosures', 'message' => 'เนื้อหากล่าวถึงเอกสารแนบหรือสิ่งที่ส่งมาด้วย แต่ยังไม่ได้กรอกช่องสิ่งที่ส่งมาด้วย']];
        }
        if ($has && !$mentions) {
            return [['field' => 'body_purpose', 'message' => 'มีสิ่งที่ส่งมาด้วย แต่เนื้อหายังไม่ได้อ้างถึง เช่น "รายละเอียดปรากฏตามสิ่งที่ส่งมาด้วย"']];
        }

        return [];
    }
}

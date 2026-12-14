<?php
/**
 * @filesource modules/saraban/models/pages.php
 *
 * ตรวจการจัดหน้าจาก PDF จริง (ตรวจล้นหน้า)
 *
 * ตัวอย่างบนจอใช้ฟอนต์ในเครื่องของผู้ใช้ จุดตัดหน้าจึงเป็นค่าโดยประมาณ
 * การตรวจนี้แปลงเป็น PDF ด้วยเครื่องแปลงเดียวกับไฟล์ที่ดาวน์โหลด แล้วดูว่า
 * - หนังสือมีกี่หน้า และแบบที่ปกติจบในหน้าเดียวล้นไปหน้า 2 หรือไม่
 * - กลุ่มลงนามขึ้นหน้าใหม่โดยไม่มีเนื้อหาติดไปด้วยหรือไม่ (ต้องมี pdftotext)
 * - ส่วนราชการเจ้าของเรื่องและช่องทางติดต่อแยกไปหน้าใหม่หรือไม่ (ต้องมี pdftotext)
 *
 * ผลแต่ละรายการมี level (warning | info) field (ช่องที่ควรแก้) และ message
 */

namespace Saraban\Pages;

use Saraban\Forms\Model as Forms;

class Model
{
    /**
     * แบบที่ปกติจบในหน้าเดียว ล้นแล้วเตือนระดับ warning
     */
    const ONE_PAGE = ['stamped', 'certificate'];

    /**
     * ช่องเนื้อความตามลำดับที่พิมพ์ (ช่องหลังสุดที่มีข้อความคือท้ายเนื้อหา)
     */
    const BODY_FIELDS = ['body_cause', 'body_purpose', 'body_conclusion', 'preamble', 'body', 'clauses'];

    /**
     * @param string $type
     * @param array $data ผ่าน Forms::sanitize แล้ว
     * @param int $pages จำนวนหน้าของ PDF
     * @param array|null $texts ข้อความทีละหน้า (null = ไม่มี pdftotext)
     *
     * @return array ['pages' => int, 'textChecked' => bool, 'issues' => [...]]
     */
    public static function analyze($type, $data, $pages, $texts)
    {
        $issues = [];
        $bodyField = self::lastBodyField($data);
        if ($pages > 1 && in_array($type, self::ONE_PAGE, true)) {
            $issues[] = [
                'level' => 'warning',
                'field' => $bodyField,
                'message' => Forms::get($type)['label'].'ปกติจบในหน้าเดียว แต่ PDF มี '.$pages.' หน้า กรุณาย่อเนื้อความ'
            ];
        } elseif ($pages > 1) {
            $issues[] = [
                'level' => 'info',
                'field' => '',
                'message' => 'PDF มี '.$pages.' หน้า หน้า 2 เป็นต้นไปมีเลขหน้ากลางบน กรุณาเปิดดูทุกหน้าก่อนพิมพ์'
            ];
        }
        if ($texts === null || $pages < 2) {
            return ['pages' => $pages, 'textChecked' => $texts !== null, 'issues' => $issues];
        }
        $squashed = array_map([self::class, 'squash'], $texts);

        // กลุ่มลงนาม: หน้าสุดท้ายที่มีชื่อผู้ลงนาม
        $signerPage = 0;
        $name = isset($data['signer_name']) && is_string($data['signer_name']) ? self::squash($data['signer_name']) : '';
        if ($name !== '') {
            foreach ($squashed as $i => $text) {
                if (strpos($text, $name) !== false) {
                    $signerPage = $i + 1;
                }
            }
        }
        if ($signerPage > 1 && !self::hasContent($squashed[$signerPage - 1], self::markers($type, $data))) {
            $issues[] = [
                'level' => 'warning',
                'field' => $bodyField,
                'message' => 'กลุ่มลงนามขึ้นหน้า '.$signerPage.' โดยไม่มีเนื้อหาติดไปด้วย กรุณาย่อหรือเพิ่มเนื้อความให้ท้ายเนื้อหาอยู่หน้าเดียวกับผู้ลงนาม'
            ];
        }

        // ส่วนราชการเจ้าของเรื่องและช่องทางติดต่อ (หนังสือภายนอก) อยู่ถัดจากกลุ่มลงนาม
        if ($signerPage > 0 && $signerPage < count($squashed) && !empty($data['owner_unit']) && is_string($data['owner_unit'])) {
            $unit = self::squash($data['owner_unit']);
            for ($i = $signerPage; $i < count($squashed); ++$i) {
                if ($unit !== '' && strpos($squashed[$i], $unit) !== false) {
                    $issues[] = [
                        'level' => 'info',
                        'field' => $bodyField,
                        'message' => 'ส่วนราชการเจ้าของเรื่องและช่องทางติดต่อขึ้นหน้า '.($i + 1).' แยกจากผู้ลงนาม ถ้าต้องการให้จบในหน้าเดียวกรุณาย่อเนื้อความ'
                    ];
                    break;
                }
            }
        }

        return ['pages' => $pages, 'textChecked' => true, 'issues' => $issues];
    }

    /**
     * ช่องเนื้อความช่องสุดท้ายที่มีข้อความ (ใช้เป็นลิงก์ไปแก้)
     *
     * @param array $data
     *
     * @return string
     */
    public static function lastBodyField($data)
    {
        $last = '';
        foreach (self::BODY_FIELDS as $name) {
            if (isset($data[$name]) && is_string($data[$name]) && trim($data[$name]) !== '') {
                $last = $name;
            }
        }

        return $last;
    }

    /**
     * ข้อความที่ถ้าพบในหน้าของผู้ลงนามแปลว่ามีเนื้อหาติดไปด้วย
     * ใช้ท้ายของทุกบรรทัดในช่องเนื้อความ (บรรทัดยาวที่ตัดข้ามหน้าจะมีท้ายบรรทัดอยู่หน้าถัดไป)
     *
     * @param string $type
     * @param array $data
     *
     * @return array
     */
    public static function markers($type, $data)
    {
        $markers = [];
        foreach (self::BODY_FIELDS as $name) {
            if (!isset($data[$name]) || !is_string($data[$name])) {
                continue;
            }
            foreach (Forms::lines($data[$name]) as $line) {
                $line = self::squash($line);
                if ($line !== '') {
                    $markers[] = mb_substr($line, -12);
                }
            }
        }
        // ระเบียบและข้อบังคับมีข้อผู้รักษาการที่ระบบสร้างต่อท้ายเนื้อหาเสมอ
        if (in_array($type, ['regulation', 'bylaw'], true)) {
            $markers[] = self::squash('รักษาการตาม');
        }
        // คำสั่งมีบรรทัด "ทั้งนี้ ตั้งแต่..." ต่อท้ายเนื้อหา
        if ($type === 'order') {
            $markers[] = self::squash('ทั้งนี้ ตั้งแต่');
        }

        return $markers;
    }

    /**
     * @param string $page
     * @param array $markers
     *
     * @return bool
     */
    private static function hasContent($page, $markers)
    {
        foreach ($markers as $marker) {
            if ($marker !== '' && strpos($page, $marker) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * ตัดช่องว่างทั้งหมดและแปลงเลขไทยเป็นอารบิก เพื่อเทียบข้อความจาก PDF กับข้อมูลที่กรอก
     *
     * @param string $text
     *
     * @return string
     */
    public static function squash($text)
    {
        return preg_replace('/\s+/u', '', Forms::arabicDigits((string) $text));
    }
}

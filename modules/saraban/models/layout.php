<?php
/**
 * @filesource modules/saraban/models/layout.php
 *
 * การจัดหน้าหนังสือ — แหล่งเดียวที่ทั้งตัวอย่างบนจอ ไฟล์ Word และ PDF ใช้ร่วมกัน
 *
 * ผลลัพธ์เป็นรายการ "บล็อก" ที่ไม่ผูกกับรูปแบบไฟล์ใด
 *   page   ขนาดกระดาษ ขอบ และเลขหน้า (หน่วย มม.)
 *   blocks ย่อหน้าเรียงตามลำดับ แต่ละย่อหน้ามี
 *     runs     [{text, bold?, size?(pt), placeholder?}] | {tab:true} | {image:'garuda', height, x, y}
 *     align    left | center | right | both | thaiDistribute
 *     ind      left / right / firstLine / hanging (มม.)
 *     before   ระยะก่อนย่อหน้า (pt)
 *     line     ความสูงบรรทัดแบบตายตัว (pt) หรือ null = ตามตัวอักษร
 *     tabs     [{pos (มม. จากขอบซ้าย), align left|right, leader none|dot}]
 *     keepNext อยู่หน้าเดียวกับย่อหน้าถัดไป (ใช้รวบกลุ่มลงนาม)
 *     border   'bottom' = เส้นใต้ย่อหน้า (เส้นคั่นของคำสั่งและประกาศ)
 *
 * ตัวสร้าง Word (models/docx.php) และตัวอย่างบนจอ (admin.js) แปลบล็อกชุดเดียวกันนี้
 * PDF แปลงจากไฟล์ Word อีกทอดหนึ่ง ทั้งสามจึงไม่มีทางจัดหน้าคนละแบบ
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Layout;

use Saraban\Forms\Model as Forms;

/**
 * ตัวจัดหน้า
 */
class Model
{
    /**
     * ขนาดตัวอักษรเนื้อหา (pt)
     */
    const SIZE = 16;

    /**
     * ย่อหน้าเนื้อหา (มม.)
     */
    const PARA_INDENT = 25;

    /**
     * ตำแหน่งเริ่มคำลงท้ายและวันที่ = กึ่งกลางตราครุฑ (มม. จากขอบซ้าย)
     * ครุฑอยู่กึ่งกลางหน้ากระดาษ 105 มม. ลบขอบซ้าย 30 มม.
     */
    const CENTER_COLUMN = 75;

    /**
     * ตำแหน่งเนื้อความหลังป้าย "เรื่อง" และ "เรียน" (มม. จากขอบซ้าย)
     * ป้ายกว้างราว 10–11 มม. ที่ 16pt จึงเว้นอีกราว 2 มม.
     */
    const LABEL_COLUMN = 13;

    /**
     * ตำแหน่งที่ตั้งส่วนราชการทางขวา (มม. จากขอบซ้าย)
     */
    const ADDRESS_COLUMN = 95;

    /**
     * จัดหน้าหนังสือ
     *
     * @param string $type
     * @param array $data ผ่าน Forms::sanitize() แล้ว
     *
     * @return array ['page' => [...], 'blocks' => [...]]
     */
    public static function build($type, $data)
    {
        $data = array_merge(Forms::defaults($type), $data);
        switch ($type) {
            case 'external':
                $blocks = self::external($data);
                break;
            case 'internal':
                $blocks = self::internal($data);
                break;
            case 'order':
                $blocks = self::proclamation($data, 'order');
                break;
            case 'announcement':
                $blocks = self::proclamation($data, 'announcement');
                break;
            case 'stamped':
                $blocks = self::stamped($data);
                break;
            case 'regulation':
                $blocks = self::rules($data, 'ระเบียบ');
                break;
            case 'bylaw':
                $blocks = self::rules($data, 'ข้อบังคับ');
                break;
            case 'statement':
                $blocks = self::publicity($data, 'แถลงการณ์', true);
                break;
            case 'news':
                $blocks = self::publicity($data, 'ข่าว', false);
                break;
            case 'certificate':
                $blocks = self::certificate($data);
                break;
            case 'minutes':
                $blocks = self::minutes($data);
                break;
            case 'memo':
                $blocks = self::memo($data);
                break;
            default:
                $blocks = [];
        }

        $page = self::page();
        if ($data['digits'] === 'thai') {
            $page['pageNumber']['digits'] = 'thai';
            foreach ($blocks as $b => $block) {
                foreach ($block['runs'] as $r => $run) {
                    if (isset($run['text']) && empty($run['placeholder'])) {
                        $blocks[$b]['runs'][$r]['text'] = Forms::thaiDigits($run['text']);
                    }
                }
            }
        }

        return [
            'page' => $page,
            'blocks' => $blocks
        ];
    }

    /**
     * ขนาดกระดาษและขอบ (A4 ซ้าย 30 ขวา 20 ล่าง 20 มม.)
     *
     * ขอบบน 20 มม. ใช้กับหน้า 2 เป็นต้นไป ส่วนหน้าแรกเลื่อนข้อความลงด้วยย่อหน้าเว้นระยะ
     * เลขหน้าอยู่กึ่งกลางด้านบน หน้าแรกไม่มีเลขหน้า
     *
     * @return array
     */
    public static function page()
    {
        return [
            'width' => 210,
            'height' => 297,
            'margin' => ['top' => 20, 'right' => 20, 'bottom' => 20, 'left' => 30],
            'header' => 10,
            'font' => 'TH SarabunPSK',
            'size' => self::SIZE,
            'pageNumber' => ['prefix' => '- ', 'suffix' => ' -', 'firstPage' => false, 'digits' => 'arabic']
        ];
    }

    /**
     * หนังสือภายนอก (แบบที่ 1)
     *
     * @param array $d
     *
     * @return array
     */
    private static function external($d)
    {
        $blocks = [];
        // ครุฑสูง 3 ซม. กึ่งกลางหน้า ห่างขอบบน 1.5 ซม. — ข้อความเริ่มที่ 3.5 ซม.
        $blocks[] = self::spacer(15, [self::garuda(30, 'center', 15)]);

        // ที่ ... (ซ้าย) และที่ตั้งส่วนราชการ (ขวา) อยู่ระดับเดียวกับเท้าครุฑ
        $address = Forms::lines($d['address']);
        $first = array_shift($address);
        $blocks[] = self::p(
            [self::t('ที่ '), self::value($d, 'doc_no', 'เลขที่หนังสือ'), self::tab(), $first === null ? self::hole('ที่ตั้ง') : self::t($first)],
            ['tabs' => [self::tabStop(self::ADDRESS_COLUMN)]]
        );
        foreach ($address as $line) {
            $blocks[] = self::p([self::t($line)], ['ind' => ['left' => self::ADDRESS_COLUMN]]);
        }

        // วันที่ เริ่มที่กึ่งกลางครุฑ
        $blocks[] = self::p([self::date($d, 'doc_date')], ['ind' => ['left' => self::CENTER_COLUMN], 'before' => 6]);

        $blocks[] = self::label('เรื่อง', self::LABEL_COLUMN, [self::value($d, 'subject', 'เรื่อง')], 6);
        $blocks[] = self::salutation($d, 6);
        $blocks = array_merge($blocks, self::itemList('อ้างถึง', 17, Forms::lines($d['references'])));
        $blocks = array_merge($blocks, self::itemList('สิ่งที่ส่งมาด้วย', 33, Forms::lines($d['enclosures'])));

        $blocks = array_merge($blocks, self::body($d, ['body_cause', 'body_purpose', 'body_conclusion']));

        // คำลงท้าย ห่างเนื้อหา 12pt เริ่มที่กึ่งกลางครุฑ แล้วรวบกลุ่มลงนามไว้หน้าเดียวกัน
        $blocks[] = self::p([self::value($d, 'closing', 'คำลงท้าย')], [
            'ind' => ['left' => self::CENTER_COLUMN],
            'before' => 12,
            'keepNext' => true
        ]);
        $blocks = array_merge($blocks, self::signature($d));

        // ส่วนราชการเจ้าของเรื่องและช่องทางติดต่อ — เว้น 3 บรรทัดหลังตำแหน่ง
        $blocks = array_merge($blocks, self::contact($d));
        $copies = Forms::lines($d['copy_to']);
        if (!empty($copies)) {
            $list = self::itemList('สำเนาส่ง', 23, $copies);
            $list[0]['before'] = 12;
            $blocks = array_merge($blocks, $list);
        }

        return $blocks;
    }

    /**
     * หนังสือภายใน / บันทึกข้อความ (แบบที่ 2)
     *
     * @param array $d
     *
     * @return array
     */
    private static function internal($d)
    {
        $blocks = [];
        $dots = ['leader' => 'dot'];
        // ครุฑสูง 1.5 ซม. ชิดขอบซ้าย คู่กับคำว่า "บันทึกข้อความ" ตัวหนา 29pt
        $blocks[] = self::p(
            [self::garuda(15, 'margin', 15), self::t('บันทึกข้อความ', ['bold' => true, 'size' => 29])],
            ['align' => 'center', 'line' => 35]
        );

        // ส่วนหัวใช้ป้ายตัวหนา 20pt ตามด้วยเส้นประถึงตำแหน่งถัดไป ไม่มีเส้นทึบคั่น
        $runs = [self::t('ส่วนราชการ', ['bold' => true, 'size' => 20]), self::t(' '), self::value($d, 'agency', 'ส่วนราชการ')];
        $tabs = [];
        if ($d['phone'] !== '') {
            $runs[] = self::tab();
            $runs[] = self::t('โทร.', ['bold' => true, 'size' => 20]);
            $runs[] = self::t(' '.$d['phone']);
            $tabs[] = self::tabStop(105, $dots);
        }
        $runs[] = self::tab();
        $tabs[] = self::tabStop(160, $dots + ['align' => 'right']);
        $blocks[] = self::p($runs, ['tabs' => $tabs]);

        $blocks[] = self::p([
            self::t('ที่', ['bold' => true, 'size' => 20]), self::t(' '), self::value($d, 'doc_no', 'เลขที่หนังสือ'),
            self::tab(),
            self::t('วันที่', ['bold' => true, 'size' => 20]), self::t(' '), self::date($d, 'doc_date'),
            self::tab()
        ], ['tabs' => [self::tabStop(self::CENTER_COLUMN, $dots), self::tabStop(160, $dots + ['align' => 'right'])]]);

        $blocks[] = self::p([
            self::t('เรื่อง', ['bold' => true, 'size' => 20]), self::t(' '), self::value($d, 'subject', 'เรื่อง'),
            self::tab()
        ], ['tabs' => [self::tabStop(160, $dots + ['align' => 'right'])]]);

        $blocks[] = self::salutation($d, 6);
        $blocks = array_merge($blocks, self::body($d, ['body_cause', 'body_purpose', 'body_conclusion']));

        // ไม่มีคำลงท้าย — เว้น 3 บรรทัดหลังเนื้อหาแล้วลงชื่อ
        $last = count($blocks) - 1;
        $blocks[$last]['keepNext'] = true;

        return array_merge($blocks, self::signature($d));
    }

    /**
     * คำสั่ง (แบบที่ 4) และประกาศ (แบบที่ 7) — โครงเดียวกัน
     *
     * @param array $d
     * @param string $type order | announcement
     *
     * @return array
     */
    private static function proclamation($d, $type)
    {
        $word = $type === 'order' ? 'คำสั่ง' : 'ประกาศ';
        $blocks = [];
        // ครุฑ 3 ซม. กึ่งกลาง ห่างขอบบน 1.5 ซม. ชื่อเรื่องเริ่มใต้เท้าครุฑ
        $blocks[] = self::spacer(27, [self::garuda(30, 'center', 15)]);
        $blocks[] = self::p([self::t($word), self::value($d, 'agency', 'ชื่อส่วนราชการ')], ['align' => 'center']);
        if ($type === 'order') {
            $blocks[] = self::p([self::t('ที่ '), self::value($d, 'doc_no', 'เลขที่คำสั่ง')], ['align' => 'center']);
        }
        $blocks[] = self::p([self::t('เรื่อง '), self::value($d, 'subject', 'เรื่อง')], ['align' => 'center']);
        $blocks[] = self::separator();

        $body = self::body($d, ['body']);
        if (!empty($body)) {
            $body[0]['before'] = 12;
        }
        $blocks = array_merge($blocks, $body);

        if ($type === 'order') {
            // วันที่มีผลแยกจากวันสั่ง
            $effective = isset($d['effective']) ? $d['effective'] : ['mode' => 'now', 'date' => ''];
            if ($effective['mode'] === 'date') {
                $text = Forms::thaiDate($effective['date'], true);
                $runs = [self::t('ทั้งนี้ ตั้งแต่วันที่ '), $text === '' ? self::hole('วันที่มีผล') : self::t($text), self::t(' เป็นต้นไป')];
            } else {
                $runs = [self::t('ทั้งนี้ ตั้งแต่บัดนี้เป็นต้นไป')];
            }
            $blocks[] = self::p($runs, ['ind' => ['firstLine' => self::PARA_INDENT], 'before' => 6, 'align' => 'thaiDistribute', 'keepNext' => true]);
        }

        $date = Forms::thaiDate($d['doc_date'], true);
        $blocks[] = self::p(
            [self::t(($type === 'order' ? 'สั่ง' : 'ประกาศ').' ณ วันที่ '), $date === '' ? self::hole('วันที่') : self::t($date)],
            ['ind' => ['left' => 60], 'before' => 12, 'keepNext' => true]
        );

        return array_merge($blocks, self::signature($d));
    }

    /**
     * ส่วนราชการเจ้าของเรื่อง โทร. โทรสาร อีเมล — เว้น 3 บรรทัดก่อน
     *
     * @param array $d
     *
     * @return array
     */
    private static function contact($d)
    {
        $blocks = [];
        for ($i = 0; $i < 3; ++$i) {
            $blocks[] = self::p([]);
        }
        $contact = [];
        $contact[] = [self::value($d, 'owner_unit', 'ส่วนราชการเจ้าของเรื่อง')];
        $contact[] = [self::t('โทร. '), self::value($d, 'phone', 'หมายเลขโทรศัพท์')];
        if (isset($d['fax']) && $d['fax'] !== '') {
            $contact[] = [self::t('โทรสาร '.$d['fax'])];
        }
        if (isset($d['email']) && $d['email'] !== '') {
            $contact[] = [self::t('ไปรษณีย์อิเล็กทรอนิกส์ '.$d['email'])];
        }
        foreach ($contact as $i => $runs) {
            $blocks[] = self::p($runs, ['keepNext' => $i < count($contact) - 1]);
        }

        return $blocks;
    }

    /**
     * หนังสือประทับตรา (แบบที่ 3) — ไม่มีคำขึ้นต้น คำลงท้าย และการลงชื่อเต็ม
     * ส่วนราชการที่ส่งเริ่มที่กึ่งกลางครุฑ เว้นที่ให้ประทับตราและลงชื่อย่อกำกับตรา แล้วตามด้วยวันที่
     *
     * @param array $d
     *
     * @return array
     */
    private static function stamped($d)
    {
        $blocks = [];
        $blocks[] = self::spacer(15, [self::garuda(30, 'center', 15)]);
        $blocks[] = self::p([self::t('ที่ '), self::value($d, 'doc_no', 'เลขที่หนังสือ')]);
        $blocks[] = self::p([self::t('ถึง '), self::value($d, 'recipient', 'ผู้รับ')], ['before' => 6]);
        $blocks = array_merge($blocks, self::body($d, ['body']));
        $blocks[] = self::p([self::value($d, 'agency', 'ส่วนราชการที่ส่งหนังสือออก')], [
            'ind' => ['left' => self::CENTER_COLUMN],
            'before' => 24,
            'keepNext' => true
        ]);
        // ที่ประทับตราชื่อส่วนราชการและลงชื่อย่อกำกับตรา
        for ($i = 0; $i < 2; ++$i) {
            $blocks[] = self::p([], ['keepNext' => true]);
        }
        $blocks[] = self::p([self::date($d, 'doc_date')], ['ind' => ['left' => self::CENTER_COLUMN]]);

        return array_merge($blocks, self::contact($d));
    }

    /**
     * ระเบียบ (แบบที่ 5) และข้อบังคับ (แบบที่ 6)
     *
     * ข้อ 1 ชื่อ ข้อ 2 วันใช้บังคับ ข้อถัดไปตามที่ผู้ใช้พิมพ์ ข้อสุดท้ายผู้รักษาการ ระบบเรียงเลขให้
     *
     * @param array $d
     * @param string $word ระเบียบ | ข้อบังคับ
     *
     * @return array
     */
    private static function rules($d, $word)
    {
        $year = Forms::isDate($d['doc_date']) ? (string) ((int) substr($d['doc_date'], 0, 4) + 543) : '';
        $blocks = [];
        $blocks[] = self::spacer(27, [self::garuda(30, 'center', 15)]);
        $blocks[] = self::p([self::t($word), self::value($d, 'agency', 'ชื่อส่วนราชการ')], ['align' => 'center']);
        $blocks[] = self::p([self::t('ว่าด้วย'), self::value($d, 'subject', 'ชื่อเรื่อง')], ['align' => 'center']);
        if ($d['issue_no'] !== '') {
            $blocks[] = self::p([self::t('(ฉบับที่ '.$d['issue_no'].')')], ['align' => 'center']);
        }
        $blocks[] = self::p([self::t('พ.ศ. '), $year === '' ? self::hole('ปี') : self::t($year)], ['align' => 'center']);
        $blocks[] = self::separator();

        // เหตุผลและฐานอำนาจ ปิดท้ายด้วย "จึงวาง...ไว้ ดังต่อไปนี้"
        $preamble = Forms::lines($d['preamble']);
        if (empty($preamble)) {
            $blocks[] = self::p([self::hole('เหตุผลและฐานอำนาจ')], ['ind' => ['firstLine' => self::PARA_INDENT], 'before' => 12]);
        } else {
            $last = count($preamble) - 1;
            if (!preg_match('/ดังต่อไปนี้\s*$/u', $preamble[$last])) {
                $preamble[$last] .= ' จึงวาง'.$word.'ไว้ ดังต่อไปนี้';
            }
            foreach ($preamble as $i => $line) {
                $blocks[] = self::para([self::t($line)], $i === 0 ? 12 : 0);
            }
        }

        $name = $word.($d['agency'] === '' ? '[ชื่อส่วนราชการ]' : $d['agency']).'ว่าด้วย'.($d['subject'] === '' ? '[ชื่อเรื่อง]' : $d['subject'])
            .($d['issue_no'] !== '' ? ' (ฉบับที่ '.$d['issue_no'].')' : '').' พ.ศ. '.($year === '' ? '[ปี]' : $year);
        $clauses = [];
        $clauses[] = [[self::t($word.'นี้เรียกว่า “'.$name.'”')]];
        $effective = isset($d['effective']) ? $d['effective'] : ['mode' => 'now', 'date' => ''];
        if ($effective['mode'] === 'date') {
            $date = Forms::thaiDate($effective['date'], true);
            $clauses[] = [[self::t($word.'นี้ให้ใช้บังคับตั้งแต่วันที่ '), $date === '' ? self::hole('วันใช้บังคับ') : self::t($date), self::t(' เป็นต้นไป')]];
        } else {
            $clauses[] = [[self::t($word.'นี้ให้ใช้บังคับตั้งแต่วันถัดจากวันประกาศเป็นต้นไป')]];
        }
        $lines = Forms::lines($d['clauses']);
        if (empty($lines)) {
            $clauses[] = [[self::hole('ข้อความของ'.$word)]];
        }
        foreach ($lines as $line) {
            if (Forms::isSubClause($line) && count($clauses) > 2) {
                // ข้อย่อยต่อท้ายข้อหลักก่อนหน้า
                $clauses[count($clauses) - 1][] = [self::t($line)];
            } else {
                $clauses[] = [[self::t($line)]];
            }
        }
        $clauses[] = [[self::t('ให้'), self::value($d, 'caretaker', 'ผู้รักษาการ'), self::t('รักษาการตาม'.$word.'นี้')]];
        foreach ($clauses as $n => $parts) {
            foreach ($parts as $i => $runs) {
                if ($i === 0) {
                    $blocks[] = self::para(array_merge([self::t('ข้อ '.($n + 1).' ')], $runs), $n === 0 ? 6 : 0);
                } else {
                    $blocks[] = self::p($runs, ['align' => 'thaiDistribute', 'ind' => ['firstLine' => self::PARA_INDENT + 10]]);
                }
            }
        }

        // ข้อผู้รักษาการอยู่หน้าเดียวกับวันประกาศและผู้ลงนาม หน้าลงนามจึงไม่มีแต่ลายมือชื่อ
        $blocks[count($blocks) - 1]['keepNext'] = true;
        $date = Forms::thaiDate($d['doc_date'], true);
        $blocks[] = self::p(
            [self::t('ประกาศ ณ วันที่ '), $date === '' ? self::hole('วันที่') : self::t($date)],
            ['ind' => ['left' => 60], 'before' => 12, 'keepNext' => true]
        );

        return array_merge($blocks, self::signature($d));
    }

    /**
     * แถลงการณ์ (แบบที่ 8) และข่าว (แบบที่ 9) — ไม่มีการลงชื่อ ปิดท้ายด้วยส่วนราชการที่ออกและวันที่
     * ข่าวไม่ใช้ตราครุฑ
     *
     * @param array $d
     * @param string $word
     * @param bool $garuda
     *
     * @return array
     */
    private static function publicity($d, $word, $garuda)
    {
        $blocks = [];
        if ($garuda) {
            $blocks[] = self::spacer(27, [self::garuda(30, 'center', 15)]);
        }
        $blocks[] = self::p([self::t($word), self::value($d, 'agency', 'ชื่อส่วนราชการ')], ['align' => 'center']);
        $blocks[] = self::p([self::t('เรื่อง '), self::value($d, 'subject', 'เรื่อง')], ['align' => 'center']);
        if ($d['issue_no'] !== '') {
            $blocks[] = self::p([self::t('ฉบับที่ '.$d['issue_no'])], ['align' => 'center']);
        }
        $blocks[] = self::separator();
        $body = self::body($d, ['body']);
        $body[0]['before'] = 12;
        $blocks = array_merge($blocks, $body);
        $blocks[] = self::p([self::value($d, 'issuer', 'ส่วนราชการที่ออก'.$word)], [
            'align' => 'center',
            'ind' => ['left' => 20],
            'before' => 24,
            'keepNext' => true
        ]);
        $blocks[] = self::p([self::date($d, 'doc_date')], ['align' => 'center', 'ind' => ['left' => 20]]);

        return $blocks;
    }

    /**
     * หนังสือรับรอง (แบบที่ 10)
     *
     * @param array $d
     *
     * @return array
     */
    private static function certificate($d)
    {
        $blocks = [];
        $blocks[] = self::spacer(15, [self::garuda(30, 'center', 15)]);
        $address = Forms::lines($d['address']);
        $blocks[] = self::p(
            [self::t('ที่ '), self::value($d, 'doc_no', 'เลขที่หนังสือ'), self::tab(), self::value($d, 'agency', 'ส่วนราชการ')],
            ['tabs' => [self::tabStop(self::ADDRESS_COLUMN)]]
        );
        foreach ($address as $line) {
            $blocks[] = self::p([self::t($line)], ['ind' => ['left' => self::ADDRESS_COLUMN]]);
        }
        $blocks[] = self::p([self::t('หนังสือรับรอง')], ['align' => 'center', 'before' => 12]);

        $lines = Forms::lines($d['body']);
        $first = array_shift($lines);
        $runs = [self::t('หนังสือฉบับนี้ให้ไว้เพื่อรับรองว่า '), self::value($d, 'person', 'ผู้ได้รับการรับรอง'), self::t(' ')];
        $runs[] = $first === null ? self::hole('ข้อความที่รับรอง') : self::t($first);
        $blocks[] = self::para($runs, 12);
        foreach ($lines as $line) {
            $blocks[] = self::para([self::t($line)], 0);
        }

        $date = Forms::thaiDate($d['doc_date'], true);
        $blocks[] = self::p(
            [self::t('ให้ไว้ ณ วันที่ '), $date === '' ? self::hole('วันที่') : self::t($date)],
            ['ind' => ['left' => 60], 'before' => 12, 'keepNext' => true]
        );
        $blocks = array_merge($blocks, self::signature($d));

        if ($d['photo'] === 'yes') {
            // ที่ติดรูปถ่ายและลายมือชื่อผู้ได้รับการรับรอง (มุมล่างซ้าย)
            $blocks[] = self::p([self::t('(รูปถ่ายขนาด 4 x 6 ซม.')], ['before' => 12, 'keepNext' => true]);
            $blocks[] = self::p([self::t('ประทับตราชื่อส่วนราชการ)')], ['keepNext' => true]);
            for ($i = 0; $i < 2; ++$i) {
                $blocks[] = self::p([], ['keepNext' => true]);
            }
            $blocks[] = self::p([self::t('ลายมือชื่อ'), self::tab()], ['tabs' => [self::tabStop(60, ['leader' => 'dot'])], 'keepNext' => true]);
            $blocks[] = self::p([self::t('ผู้ได้รับการรับรอง')]);
        }

        return $blocks;
    }

    /**
     * รายงานการประชุม (แบบที่ 11) — ไม่ใช้ตราครุฑ
     *
     * @param array $d
     *
     * @return array
     */
    private static function minutes($d)
    {
        $blocks = [];
        $blocks[] = self::p([self::t('รายงานการประชุม'), self::value($d, 'meeting', 'ชื่อการประชุม')], ['align' => 'center']);
        $blocks[] = self::p([self::t('ครั้งที่ '), self::value($d, 'session_no', 'ครั้งที่')], ['align' => 'center']);
        $date = Forms::thaiDate($d['doc_date']);
        $blocks[] = self::p(
            $date === '' ? [self::t('เมื่อ'), self::hole('วันที่ประชุม')] : [self::t('เมื่อวัน'.Forms::thaiWeekday($d['doc_date']).'ที่ '.$date)],
            ['align' => 'center']
        );
        $blocks[] = self::p([self::t('ณ '), self::value($d, 'place', 'สถานที่')], ['align' => 'center']);
        $blocks[] = self::separator();

        $groups = [
            'attendees' => 'ผู้มาประชุม',
            'absentees' => 'ผู้ไม่มาประชุม',
            'participants' => 'ผู้เข้าร่วมประชุม'
        ];
        foreach ($groups as $name => $title) {
            $people = Forms::lines($d[$name]);
            if (empty($people) && $name !== 'attendees') {
                continue;
            }
            $blocks[] = self::p([self::t($title)], ['before' => 12, 'keepNext' => true]);
            if (empty($people)) {
                $blocks[] = self::p([self::hole('รายชื่อผู้มาประชุม')], ['ind' => ['left' => 20]]);
            }
            foreach ($people as $i => $person) {
                $blocks[] = self::p([self::t(($i + 1).'.'), self::tab(), self::t($person)], [
                    'ind' => ['left' => 20, 'hanging' => 10],
                    'tabs' => [self::tabStop(20)]
                ]);
            }
        }

        $blocks[] = self::p([self::t('เริ่มประชุมเวลา '), self::value($d, 'start_time', 'เวลา'), self::t(' น.')], ['before' => 12]);
        foreach (Forms::lines($d['body']) as $line) {
            if (preg_match('/^ระเบียบวาระที่/u', $line)) {
                // หัวข้อวาระ ชิดซ้าย ตัวหนา ผูกกับย่อหน้าถัดไป
                $blocks[] = self::p([self::t($line, ['bold' => true])], ['before' => 12, 'keepNext' => true]);
            } else {
                $blocks[] = self::para([self::t($line)], 0);
            }
        }
        if (trim($d['body']) === '') {
            $blocks[] = self::para([self::hole('ระเบียบวาระและมติ')], 6);
        }
        $blocks[] = self::p([self::t('เลิกประชุมเวลา '), self::value($d, 'end_time', 'เวลา'), self::t(' น.')], ['before' => 12, 'keepNext' => true]);

        $signer = $d;
        $signer['signer_position'] = trim($d['signer_position']."\nผู้จดรายงานการประชุม");

        return array_merge($blocks, self::signature($signer));
    }

    /**
     * บันทึก (ข้อ 26) — ชื่อหรือตำแหน่งที่บันทึกถึง สาระสำคัญ ชื่อและตำแหน่ง วันที่ใต้ลายมือชื่อ
     *
     * @param array $d
     *
     * @return array
     */
    private static function memo($d)
    {
        $blocks = [];
        $blocks[] = self::salutation($d, 0);
        if ($d['subject'] !== '') {
            $blocks[] = self::label('เรื่อง', self::LABEL_COLUMN, [self::t($d['subject'])], 6);
        }
        $blocks = array_merge($blocks, self::body($d, ['body']));
        $blocks = array_merge($blocks, self::signature($d));
        $blocks[count($blocks) - 1]['keepNext'] = true;
        $blocks[] = self::p([self::date($d, 'doc_date')], ['align' => 'center', 'ind' => ['left' => 20]]);

        return $blocks;
    }

    /**
     * เส้นคั่นสั้นกึ่งกลาง (กว้าง 40 มม.)
     *
     * @return array
     */
    private static function separator()
    {
        return self::p([], ['border' => 'bottom', 'ind' => ['left' => 60, 'right' => 60], 'line' => 8]);
    }

    /**
     * ย่อหน้าเนื้อหา: ย่อ 2.5 ซม. กระจายแบบไทย
     *
     * @param array $runs
     * @param float $before
     *
     * @return array
     */
    private static function para($runs, $before)
    {
        return self::p($runs, ['align' => 'thaiDistribute', 'ind' => ['firstLine' => self::PARA_INDENT], 'before' => $before]);
    }

    /**
     * กลุ่มลงนาม: เว้น 3 บรรทัด ชื่อในวงเล็บ และตำแหน่งต่อกันทันที
     * ทุกบรรทัดยกเว้นบรรทัดสุดท้ายผูก keepNext ไว้ จึงไม่ถูกตัดข้ามหน้า
     *
     * แนวกึ่งกลางของชื่อ ≈ 90 มม. จากขอบซ้าย (ใต้คำลงท้ายที่เริ่ม 75 มม.)
     *
     * @param array $d
     *
     * @return array
     */
    private static function signature($d)
    {
        $blocks = [];
        for ($i = 0; $i < 3; ++$i) {
            $blocks[] = self::p([], ['keepNext' => true]);
        }
        $name = $d['signer_name'] === '' ? self::hole('ชื่อผู้ลงนาม') : self::t($d['signer_name']);
        $positions = Forms::lines($d['signer_position']);
        $blocks[] = self::p([self::t('('), $name, self::t(')')], [
            'align' => 'center',
            'ind' => ['left' => 20],
            'keepNext' => !empty($positions) || $d['signer_position'] === ''
        ]);
        if (empty($positions)) {
            $blocks[] = self::p([self::hole('ตำแหน่ง')], ['align' => 'center', 'ind' => ['left' => 20]]);
        }
        foreach ($positions as $i => $line) {
            $blocks[] = self::p([self::t($line)], [
                'align' => 'center',
                'ind' => ['left' => 20],
                'keepNext' => $i < count($positions) - 1
            ]);
        }

        return $blocks;
    }

    /**
     * เนื้อหา: หนึ่งบรรทัดที่ผู้ใช้พิมพ์ = หนึ่งย่อหน้า ย่อหน้า 2.5 ซม. กระจายแบบไทย
     * ภาคถัดไปเว้น 6pt
     *
     * @param array $d
     * @param array $sections ชื่อช่อง
     *
     * @return array
     */
    private static function body($d, $sections)
    {
        $blocks = [];
        foreach ($sections as $s => $name) {
            foreach (Forms::lines($d[$name]) as $i => $line) {
                $blocks[] = self::p([self::t($line)], [
                    'align' => 'thaiDistribute',
                    'ind' => ['firstLine' => self::PARA_INDENT],
                    'before' => $i === 0 ? 6 : 0
                ]);
            }
        }
        if (empty($blocks)) {
            $blocks[] = self::p([self::hole('เนื้อหา')], ['ind' => ['firstLine' => self::PARA_INDENT], 'before' => 6]);
        }
        // ย่อหน้าสุดท้ายไปกับส่วนที่ตามมา (คำลงท้าย วันที่ หรือกลุ่มลงนาม)
        // กันไม่ให้กลุ่มลงนามขึ้นหน้าใหม่โดยไม่มีเนื้อหาติดไปด้วย
        $blocks[count($blocks) - 1]['keepNext'] = true;

        return $blocks;
    }

    /**
     * คำขึ้นต้น + ผู้รับ
     *
     * @param array $d
     * @param int $before
     *
     * @return array
     */
    private static function salutation($d, $before)
    {
        $word = $d['salutation'] === '' ? 'เรียน' : $d['salutation'];
        // "เรียน" ใช้แท็บให้ตรงกับเนื้อของ "เรื่อง" ส่วนคำที่ยาวกว่าใช้วรรค
        if ($word === 'เรียน') {
            return self::label($word, self::LABEL_COLUMN, [self::value($d, 'recipient', 'ผู้รับ')], $before);
        }

        return self::p([self::t($word.' '), self::value($d, 'recipient', 'ผู้รับ')], ['before' => $before]);
    }

    /**
     * ป้ายนำหน้า + เนื้อความ โดยบรรทัดที่ล้นตรงกับเนื้อความ (hanging indent)
     *
     * @param string $label
     * @param float $width มม.
     * @param array $runs
     * @param float $before
     *
     * @return array
     */
    private static function label($label, $width, $runs, $before = 0)
    {
        return self::p(array_merge([self::t($label), self::tab()], $runs), [
            'ind' => ['left' => $width, 'hanging' => $width],
            'tabs' => [self::tabStop($width)],
            'before' => $before
        ]);
    }

    /**
     * รายการหลายข้อ เช่น อ้างถึง สิ่งที่ส่งมาด้วย — มีข้อเดียวไม่ใส่เลข
     *
     * @param string $label
     * @param float $width
     * @param array $items
     *
     * @return array
     */
    private static function itemList($label, $width, $items)
    {
        $blocks = [];
        $count = count($items);
        foreach ($items as $i => $item) {
            $text = $count > 1 ? ($i + 1).'. '.$item : $item;
            if ($i === 0) {
                $blocks[] = self::label($label, $width, [self::t($text)], 6);
            } else {
                $blocks[] = self::p([self::t($text)], ['ind' => ['left' => $width]]);
            }
        }

        return $blocks;
    }

    /**
     * ย่อหน้าเว้นระยะความสูงตายตัว ใช้ดันข้อความลงและเป็นที่ยึดตราครุฑ
     *
     * @param float $mm
     * @param array $runs
     *
     * @return array
     */
    private static function spacer($mm, $runs = [])
    {
        return self::p($runs, ['line' => round($mm * 72 / 25.4, 2)]);
    }

    /**
     * ตราครุฑ ยึดกับหน้ากระดาษ
     *
     * @param float $height มม.
     * @param string $x center = กึ่งกลางหน้า | margin = ชิดขอบซ้าย
     * @param float $y มม. จากขอบบนกระดาษ
     *
     * @return array
     */
    private static function garuda($height, $x, $y)
    {
        return ['image' => 'garuda', 'height' => $height, 'x' => $x, 'y' => $y];
    }

    /**
     * @param array $runs
     * @param array $options
     *
     * @return array
     */
    private static function p($runs, $options = [])
    {
        return array_merge([
            'runs' => $runs,
            'align' => 'left',
            'ind' => [],
            'before' => 0,
            'line' => null,
            'tabs' => [],
            'keepNext' => false,
            'border' => null
        ], $options);
    }

    /**
     * @param string $text
     * @param array $options bold, size
     *
     * @return array
     */
    private static function t($text, $options = [])
    {
        return array_merge(['text' => (string) $text], $options);
    }

    /**
     * @return array
     */
    private static function tab()
    {
        return ['tab' => true];
    }

    /**
     * @param float $pos
     * @param array $options
     *
     * @return array
     */
    private static function tabStop($pos, $options = [])
    {
        return array_merge(['pos' => $pos, 'align' => 'left', 'leader' => 'none'], $options);
    }

    /**
     * ช่องที่ยังว่าง — ตัวอย่างบนจอแสดงเป็นตัวจาง (ไฟล์ที่ส่งออกไม่มี เพราะช่องบังคับว่างจะส่งออกไม่ได้)
     *
     * @param string $label
     *
     * @return array
     */
    private static function hole($label)
    {
        return ['text' => '['.$label.']', 'placeholder' => true];
    }

    /**
     * @param array $d
     * @param string $name
     * @param string $label
     *
     * @return array
     */
    private static function value($d, $name, $label)
    {
        return isset($d[$name]) && $d[$name] !== '' ? self::t($d[$name]) : self::hole($label);
    }

    /**
     * @param array $d
     * @param string $name
     *
     * @return array
     */
    private static function date($d, $name)
    {
        $text = Forms::thaiDate($d[$name]);

        return $text === '' ? self::hole('วันที่') : self::t($text);
    }
}

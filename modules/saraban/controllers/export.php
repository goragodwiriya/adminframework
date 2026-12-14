<?php
/**
 * @filesource modules/saraban/controllers/export.php
 *
 * api/saraban/export — ดาวน์โหลดหนังสือที่บันทึกไว้
 *
 *   GET api/saraban/export/docx?id=N   ไฟล์ Word ที่แก้ต่อได้
 *   GET api/saraban/export/pdf?id=N    PDF ที่แปลงจากไฟล์ Word ฉบับเดียวกัน
 *
 * ฉบับที่ลงนามแล้ว ใช้ไฟล์ PDF ที่เก็บไว้ตอนลงนาม (api/saraban/files/download)
 * ส่งออกจากฉบับที่บันทึกแล้วเท่านั้น (หน้าร่างบันทึกก่อนเปิดลิงก์ทุกครั้ง)
 * ถ้าช่องบังคับยังไม่ครบจะตอบเป็นหน้า HTML บอกว่าขาดอะไร แทนไฟล์ที่ไม่สมบูรณ์
 * ไฟล์ทุกชนิดตอบ Cache-Control: private, no-store เพื่อไม่ให้ค้างในพร็อกซีหรือเบราว์เซอร์
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Export;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Kotchasan\Http\Response;
use Saraban\Forms\Model as Forms;
use Saraban\Init\Controller as Init;

/**
 * ส่งออกไฟล์
 */
class Controller extends ApiController
{
    /**
     * @param Request $request
     *
     * @return Response
     */
    public function docx(Request $request)
    {
        return $this->export($request, 'docx');
    }

    /**
     * @param Request $request
     *
     * @return Response
     */
    public function pdf(Request $request)
    {
        return $this->export($request, 'pdf');
    }

    /**
     * @param Request $request
     * @param string $format docx | pdf
     *
     * @return Response
     */
    private function export(Request $request, $format)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->authenticateRequest($request);
            if (!$login) {
                return self::page('กรุณาเข้าสู่ระบบ', ['หมดเวลาการเข้าสู่ระบบ กรุณาเข้าสู่ระบบใหม่แล้วลองอีกครั้ง'], 401);
            }
            if (!Init::canUse($login)) {
                return self::page('ไม่มีสิทธิ์', ['บัญชีนี้ไม่มีสิทธิ์ใช้งานระบบสารบรรณ'], 403);
            }
            // เจ้าของ และผู้ที่ขั้นตอนงานให้เห็นหนังสือนี้ (ผู้ตรวจ ผู้ลงนาม งานสารบรรณ ผู้ตรวจสอบ)
            $row = \Saraban\Workflow\Model::load($request->get('id')->toInt());
            if (!$row || !\Saraban\Workflow\Model::canView($login, $row)) {
                return self::page('ไม่พบเอกสาร', ['ไม่พบเอกสาร หรือคุณไม่มีสิทธิ์เห็นหนังสือนี้'], 404);
            }
            if (!Forms::supportsVersion($row->doc_type, $row->form_version)) {
                return self::page('เปิดเอกสารไม่ได้', ['เอกสารนี้สร้างจากแบบรุ่นที่ระบบนี้ยังไม่รู้จัก'], 409);
            }
            $data = Forms::sanitize($row->doc_type, array_merge(Forms::defaults($row->doc_type), $row->data));
            $check = Forms::validate($row->doc_type, $data);
            if (!empty($check['errors'])) {
                return self::page('ยังส่งออกไม่ได้', array_map(function ($item) {
                    return $item['message'];
                }, $check['errors']), 422);
            }
            $layout = \Saraban\Layout\Model::build($row->doc_type, $data);
            $docx = \Saraban\Docx\Model::render($layout, [
                'title' => $row->title,
                'author' => isset($login->name) ? $login->name : ''
            ], \Saraban\Assets\Model::garudaPath());
            $name = self::filename($row);
            if ($format === 'docx') {
                \Index\Log\Model::add($row->id, 'saraban', 'Export', 'ส่งออก Word: '.$row->title, $login->id);

                return self::file($docx, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $name.'.docx', 'attachment');
            }
            try {
                $pdf = \Saraban\Pdf\Model::convert($docx);
            } catch (\RuntimeException $e) {
                return self::page('สร้าง PDF ไม่สำเร็จ', [$e->getMessage()], 503);
            }
            \Index\Log\Model::add($row->id, 'saraban', 'Export', 'ส่งออก PDF: '.$row->title, $login->id);

            return self::file($pdf, 'application/pdf', $name.'.pdf', 'inline');
        } catch (\Throwable $e) {
            return self::page('เกิดข้อผิดพลาด', ['ส่งออกไม่สำเร็จ กรุณาลองใหม่'], 500);
        }
    }

    /**
     * ชื่อไฟล์: ชนิด-เลขที่ (หรือ id) — ตัดอักขระที่ใช้ในชื่อไฟล์ไม่ได้
     *
     * @param object $row
     *
     * @return string
     */
    private static function filename($row)
    {
        $form = Forms::get($row->doc_type);
        $label = $form ? $form['short'] : 'หนังสือ';
        $no = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '-', $row->doc_no), '- ');

        return $label.'-'.($no === '' ? $row->id : $no);
    }

    /**
     * @param string $content
     * @param string $type
     * @param string $name
     * @param string $disposition
     *
     * @return Response
     */
    private static function file($content, $type, $name, $disposition)
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
        if (trim($ascii, '_.') === '' || strpos($ascii, '_') === 0) {
            $ascii = 'saraban'.strrchr($name, '.');
        }

        return (new Response())
            ->withHeader('Content-Type', $type)
            ->withHeader('Content-Disposition', $disposition.'; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($name))
            ->withHeader('Content-Length', (string) strlen($content))
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withContent($content);
    }

    /**
     * หน้าแจ้งผล (ลิงก์ส่งออกเปิดในแท็บใหม่ จึงตอบเป็น HTML ที่อ่านได้)
     *
     * @param string $title
     * @param array $lines
     * @param int $code
     *
     * @return Response
     */
    private static function page($title, $lines, $code)
    {
        $items = '';
        foreach ($lines as $line) {
            $items .= '<li>'.htmlspecialchars($line, ENT_QUOTES, 'UTF-8').'</li>';
        }
        $html = '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</title>'
            .'<style>body{font-family:sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem;line-height:1.6}h1{font-size:1.4rem}</style></head>'
            .'<body><h1>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</h1><ul>'.$items.'</ul>'
            .'<p>ปิดแท็บนี้แล้วกลับไปแก้ที่หน้าร่างหนังสือ</p></body></html>';

        return (new Response())
            ->withStatus($code)
            ->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Cache-Control', 'private, no-store')
            ->withContent($html);
    }
}

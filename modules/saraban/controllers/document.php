<?php
/**
 * @filesource modules/saraban/controllers/document.php
 *
 * api/saraban/document — เปิด บันทึก และดูตัวอย่างหนังสือ
 *
 *   GET  api/saraban/document?id=N          เปิดฉบับที่บันทึกไว้ (เฉพาะของเจ้าของ)
 *   GET  api/saraban/document?type=external เริ่มฉบับใหม่
 *   GET  api/saraban/document?type=external&template=b-assist  เริ่มฉบับใหม่จากต้นแบบ
 *   POST api/saraban/document/save          บันทึก (กันบันทึกทับด้วย revision)
 *   POST api/saraban/document/preview       จัดหน้า + ตรวจข้อมูล (ไม่บันทึก)
 *   GET  api/saraban/document/summary       ภาพรวมของผู้ใช้ (หน้าเอกสารของฉัน)
 *   GET  api/saraban/document/garuda        ภาพครุฑสำหรับตัวอย่างบนจอ
 *
 * ทุกเส้นทางต้องล็อกอินและมีสิทธิ์ can_use_saraban ทุกคำขอตรวจเจ้าของซ้ำในคำสั่ง SQL
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Document;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Saraban\Forms\Model as Forms;
use Saraban\Init\Controller as Init;

/**
 * API เอกสาร
 */
class Controller extends ApiController
{
    /**
     * GET — เปิดเอกสาร หรือเริ่มเอกสารใหม่
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function index(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->authenticateRequest($request);
            if (!$login) {
                return $this->errorResponse('Unauthorized', 401);
            }
            if (!Init::canUse($login)) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            $id = $request->get('id')->toInt();
            if ($id > 0) {
                $row = Model::get($id, $login->id);
                if (!$row) {
                    return $this->errorResponse('ไม่พบเอกสาร หรือคุณไม่ใช่เจ้าของเอกสารนี้', 404);
                }
                if (!Forms::supportsVersion($row->doc_type, $row->form_version)) {
                    return $this->errorResponse('เอกสารนี้สร้างจากแบบรุ่นที่ระบบนี้ยังไม่รู้จัก', 409);
                }
                $type = $row->doc_type;
                $document = [
                    'id' => $row->id,
                    'type' => $type,
                    'form_version' => $row->form_version,
                    'revision' => $row->revision,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    // เติมช่องที่แบบรุ่นนี้มีแต่ข้อมูลเก่าไม่มี และตัดช่องแปลกปลอม
                    'data' => Forms::sanitize($type, array_merge(Forms::defaults($type), $row->data)),
                    'number' => \Saraban\Numbers\Model::forDocument($row->id),
                    'status' => $row->status,
                    'status_label' => \Saraban\Workflow\Model::STATUS[$row->status] ?? $row->status,
                    'editable' => in_array($row->status, \Saraban\Workflow\Model::EDITABLE, true),
                    'version_no' => $row->version_no,
                    'access' => $row->access,
                    'actions' => \Saraban\Workflow\Model::allowed($login, \Saraban\Workflow\Model::load($row->id)),
                    'files' => \Saraban\Files\Model::listFor('document_id', $row->id),
                    'last_return' => \Saraban\Workflow\Model::lastReturn($row->id)
                ];
            } else {
                $type = $request->get('type')->filter('a-z');
                if (!Forms::get($type)) {
                    return $this->errorResponse('ไม่รู้จักแบบหนังสือนี้', 400);
                }
                $data = Model::newData($type, $login->id);
                $key = $request->get('template')->filter('a-z0-9\\-');
                if ($key !== '') {
                    $template = \Saraban\Templates\Model::find($key, $login->id);
                    if (!$template || $template['type'] !== $type) {
                        return $this->errorResponse('ไม่พบต้นแบบนี้สำหรับแบบหนังสือที่เลือก', 404);
                    }
                    $data = \Saraban\Templates\Model::apply($data, $template);
                }
                $document = [
                    'id' => 0,
                    'type' => $type,
                    'form_version' => Forms::get($type)['version'],
                    'revision' => 0,
                    'created_at' => null,
                    'updated_at' => null,
                    'data' => $data,
                    'template' => $key !== '' ? ['key' => $template['key'], 'name' => $template['name']] : null,
                    'number' => null,
                    'status' => 'draft',
                    'status_label' => \Saraban\Workflow\Model::STATUS['draft'],
                    'editable' => true,
                    'version_no' => 1,
                    'access' => 'normal',
                    'actions' => [],
                    'files' => [],
                    'last_return' => null
                ];
            }

            return $this->noStore($this->successResponse([
                'document' => $document,
                'form' => Forms::get($type),
                'salutations' => Forms::SALUTATIONS,
                'closings' => \Saraban\Salutations\Model::closings(),
                'salutationGroups' => array_values(\Saraban\Salutations\Model::GROUPS),
                'register' => \Saraban\Numbers\Model::registerFor($type),
                'garuda' => self::garuda(),
                'converter' => \Saraban\Pdf\Model::status(),
                'ai' => \Saraban\Ai\Model::status($login)
            ]));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — บันทึก
     *
     * รับ {id, type, revision, data:{...}} บันทึกร่างได้เสมอแม้ข้อมูลยังไม่ครบ
     * (การส่งออกเป็นด่านที่บังคับให้ครบ) ถ้ามีหน้าต่างอื่นบันทึกรุ่นใหม่กว่าไปแล้ว
     * จะตอบ status=conflict และไม่เขียนทับ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->authenticateRequest($request);
            if (!$login) {
                return $this->errorResponse('Unauthorized', 401);
            }
            if (!Init::canUse($login)) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            list($type, $data) = self::readInput($request);
            if ($type === null) {
                return $this->errorResponse('ไม่รู้จักแบบหนังสือนี้', 400);
            }
            $id = $request->post('id')->toInt();
            $revision = $request->post('revision')->toInt();
            // หนังสือที่ออกเลขจากทะเบียนแล้ว ช่อง "ที่" เป็นเลขทะเบียนเสมอ (แก้ได้ด้วยการยกเลิกเลข)
            $number = $id > 0 ? \Saraban\Numbers\Model::forDocument($id) : null;
            if ($number && $number['owner_id'] === (int) $login->id && isset($data['doc_no'])) {
                $data['doc_no'] = $number['doc_no'];
            }
            $result = Model::save($login->id, $id, $type, $data, $revision);
            $result['number'] = $number;
            if ($result['status'] === 'notfound') {
                return $this->errorResponse('ไม่พบเอกสาร หรือคุณไม่ใช่เจ้าของเอกสารนี้', 404);
            }
            if ($result['status'] === 'locked') {
                return $this->errorResponse('หนังสือนี้อยู่ในขั้นตอน "'.(\Saraban\Workflow\Model::STATUS[$result['doc_status']] ?? $result['doc_status']).'" แก้ไขไม่ได้ ถ้าต้องแก้ให้ขอคืนหรือขอแก้เป็นรุ่นใหม่', 409);
            }
            if ($result['status'] === 'saved') {
                \Index\Log\Model::add($result['id'], 'saraban', $id === 0 ? 'Create' : 'Save', 'บันทึกหนังสือ: '.mb_substr($data['subject'] ?? '', 0, 100), $login->id);
            }
            $check = self::check($type, $data);
            $result['errors'] = $check['errors'];
            $result['warnings'] = $check['warnings'];
            $message = $result['status'] === 'conflict'
                ? 'มีการบันทึกเอกสารนี้จากหน้าต่างอื่นหลังจากที่คุณเปิดมา ระบบจึงไม่บันทึกทับ'
                : 'บันทึกแล้ว';

            return $this->noStore($this->successResponse($result, $message));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — จัดหน้าและตรวจข้อมูลโดยไม่บันทึก (ตัวอย่างบนจอ)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function preview(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->authenticateRequest($request);
            if (!$login) {
                return $this->errorResponse('Unauthorized', 401);
            }
            if (!Init::canUse($login)) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            list($type, $data) = self::readInput($request);
            if ($type === null) {
                return $this->errorResponse('ไม่รู้จักแบบหนังสือนี้', 400);
            }
            $check = self::check($type, $data);

            return $this->noStore($this->successResponse([
                'layout' => \Saraban\Layout\Model::build($type, $data),
                'errors' => $check['errors'],
                'warnings' => $check['warnings']
            ]));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — ตรวจการจัดหน้าจาก PDF จริง (จำนวนหน้า กลุ่มลงนามอยู่โดด ๆ ส่วนติดต่อแยกหน้า)
     * รับข้อมูลแบบเดียวกับ preview จึงตรวจร่างที่ยังไม่บันทึกได้
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function pages(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->authenticateRequest($request);
            if (!$login) {
                return $this->errorResponse('Unauthorized', 401);
            }
            if (!Init::canUse($login)) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            list($type, $data) = self::readInput($request);
            if ($type === null) {
                return $this->errorResponse('ไม่รู้จักแบบหนังสือนี้', 400);
            }
            $layout = \Saraban\Layout\Model::build($type, $data);
            $docx = \Saraban\Docx\Model::render($layout, ['title' => Forms::title($data), 'author' => ''], \Saraban\Assets\Model::garudaPath());
            try {
                $pdf = \Saraban\Pdf\Model::convert($docx);
            } catch (\RuntimeException $e) {
                return $this->errorResponse($e->getMessage(), 503);
            }
            $result = \Saraban\Pages\Model::analyze($type, $data, \Saraban\Pdf\Model::pageCount($pdf), \Saraban\Pdf\Model::pageTexts($pdf));

            return $this->noStore($this->successResponse($result));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET — ภาพรวมของผู้ใช้: แบบที่เลือกได้ จำนวนเอกสาร และความพร้อมของระบบ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function summary(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->authenticateRequest($request);
            if (!$login) {
                return $this->errorResponse('Unauthorized', 401);
            }
            if (!Init::canUse($login)) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            $counts = Model::counts($login->id);
            $forms = [];
            foreach (Forms::summaries() as $form) {
                $form['count'] = isset($counts[$form['type']]) ? $counts[$form['type']] : 0;
                $forms[] = $form;
            }
            $converter = \Saraban\Pdf\Model::status();
            $notices = $converter['messages'];
            if (self::garuda() === null) {
                $notices[] = ApiController::hasPermission($login, 'can_config')
                    ? 'ยังไม่ได้ตั้งตราครุฑ หนังสือที่ส่งออกจะไม่มีครุฑ อัปโหลดได้ที่ ตั้งค่า > ตั้งค่าสารบรรณ'
                    : 'ยังไม่ได้ตั้งตราครุฑ หนังสือที่ส่งออกจะไม่มีครุฑ กรุณาแจ้งผู้ดูแลระบบ';
            }

            return $this->noStore($this->successResponse([
                'forms' => $forms,
                'total' => array_sum($counts),
                'empty' => array_sum($counts) === 0,
                'notices' => array_map(function ($text) {
                    return ['text' => $text];
                }, $notices),
                'hasNotices' => !empty($notices)
            ]));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET — ภาพครุฑ (ให้เฉพาะผู้ที่ใช้ระบบได้)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function garudaImage(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->authenticateRequest($request);
            if (!Init::canUse($login)) {
                return $this->errorResponse('Forbidden', 403);
            }
            $path = \Saraban\Assets\Model::garudaPath();
            if ($path === null) {
                return $this->errorResponse('Not found', 404);
            }
            $content = file_get_contents($path);

            return (new \Kotchasan\Http\Response())
                ->withHeader('Content-Type', substr($path, -3) === 'png' ? 'image/png' : 'image/jpeg')
                ->withHeader('Cache-Control', 'private, max-age=3600')
                ->withHeader('X-Content-Type-Options', 'nosniff')
                ->withHeader('Content-Length', (string) strlen($content))
                ->withContent($content);
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * ข้อมูลครุฑสำหรับหน้าจอ
     *
     * @return array|null
     */
    public static function garuda()
    {
        $info = \Saraban\Assets\Model::garudaInfo();
        if ($info === null) {
            return null;
        }

        return [
            'ratio' => $info['ratio'],
            'uploaded' => $info['uploaded'],
            'url' => WEB_URL.'api/saraban/document/garudaImage?v='.$info['version'].($info['uploaded'] ? 'u' : 'b')
        ];
    }

    /**
     * อ่าน type + data จากคำขอ แล้วทำความสะอาดตามนิยามของแบบ
     *
     * @param Request $request
     *
     * @return array [type|null, data]
     */
    private static function readInput(Request $request)
    {
        $body = $request->getParsedBody();
        $type = is_array($body) && isset($body['type']) && is_string($body['type']) ? $body['type'] : '';
        if (!Forms::get($type)) {
            return [null, []];
        }
        $data = is_array($body) && isset($body['data']) && is_array($body['data']) ? $body['data'] : [];

        return [$type, Forms::sanitize($type, $data)];
    }

    /**
     * ตรวจรูปแบบ (Forms::validate) และช่วงอำนาจผู้ลงนามจากรายชื่อของหน่วยงาน
     *
     * @param string $type
     * @param array $data
     *
     * @return array ['errors' => [], 'warnings' => []]
     */
    public static function check($type, $data)
    {
        $check = Forms::validate($type, $data);
        $check['warnings'] = array_merge($check['warnings'], \Saraban\Org\Model::authorityWarnings($type, $data));

        return $check;
    }

    /**
     * ข้อมูลเอกสารห้ามค้างใน cache ใด ๆ
     *
     * @param \Kotchasan\Http\Response $response
     *
     * @return \Kotchasan\Http\Response
     */
    private function noStore($response)
    {
        return $response->withHeader('Cache-Control', 'private, no-store');
    }
}

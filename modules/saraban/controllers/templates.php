<?php
/**
 * @filesource modules/saraban/controllers/templates.php
 *
 * api/saraban/templates — คลังต้นแบบข้อความ
 *
 *   GET  api/saraban/templates?type=&pinned=1   รายการต้นแบบที่ผู้ใช้เห็น (ของระบบ ของฉัน ที่แชร์)
 *   POST api/saraban/templates/save    {id, type, name, data, shared}  สร้างหรือแทนที่ต้นแบบของฉันจากข้อมูลในหน้าร่าง
 *   POST api/saraban/templates/update  {key, name?, shared?}            เปลี่ยนชื่อ แชร์ หรือเลิกแชร์ (เจ้าของ)
 *   POST api/saraban/templates/pin     {key, pinned}                    ปักหมุด/ถอนหมุดของตัวเอง
 *   POST api/saraban/templates/copy    {key}                            คัดลอกเป็นต้นแบบของฉัน
 *   POST api/saraban/templates/remove  {key}                            ลบ (เจ้าของ หรือ can_config สำหรับต้นแบบที่แชร์)
 *
 * ทุกเส้นทางต้องมีสิทธิ์ can_use_saraban และ POST ต้องมี CSRF
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Templates;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Saraban\Forms\Model as Forms;
use Saraban\Init\Controller as Init;

/**
 * API คลังต้นแบบ
 */
class Controller extends ApiController
{
    /**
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
            $type = $request->get('type')->filter('a-z');
            if ($type !== '' && !Forms::get($type)) {
                return $this->errorResponse('ไม่รู้จักแบบหนังสือนี้', 400);
            }
            $list = Model::visible($login->id, $type);
            if ($request->get('pinned')->toInt() === 1) {
                $list = array_values(array_filter($list, function ($item) {
                    return $item['pinned'];
                }));
            }
            $forms = array_map(function ($form) {
                return ['type' => $form['type'], 'label' => $form['label']];
            }, Forms::summaries());

            return $this->successResponse([
                'templates' => $list,
                'forms' => $forms,
                'contentFields' => Model::CONTENT_FIELDS,
                'canModerate' => ApiController::hasPermission($login, 'can_config')
            ])->withHeader('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * บันทึกข้อมูลในหน้าร่างเป็นต้นแบบ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        try {
            $login = $this->user($request);
            if (!$login) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            $input = $this->body($request);
            $type = isset($input['type']) && is_string($input['type']) ? $input['type'] : '';
            if (!Forms::get($type)) {
                return $this->errorResponse('ไม่รู้จักแบบหนังสือนี้', 400);
            }
            $name = Model::cleanName(isset($input['name']) ? $input['name'] : '');
            if ($name === '') {
                return $this->formErrorResponse(['name' => 'กรุณาตั้งชื่อต้นแบบ'], 400);
            }
            $content = Model::content($type, isset($input['data']) ? $input['data'] : []);
            if (empty($content)) {
                return $this->formErrorResponse(['data' => 'ยังไม่มีเนื้อความให้เก็บเป็นต้นแบบ'], 400);
            }
            $shared = !empty($input['shared']);
            $found = [];
            if ($shared) {
                list($content, $found) = Model::scrub($content);
            }
            $id = Model::save($login->id, isset($input['id']) ? (int) $input['id'] : 0, $type, $name, $content, $shared);
            if ($id === -1) {
                return $this->errorResponse('มีต้นแบบครบ '.Model::LIMIT.' รายการแล้ว ลบรายการที่ไม่ใช้ก่อน', 400);
            }
            if ($id === 0) {
                return $this->errorResponse('ไม่พบต้นแบบ หรือคุณไม่ใช่เจ้าของ', 404);
            }
            \Index\Log\Model::add($id, 'saraban', 'Save', 'ต้นแบบ '.$name.($shared ? ' (แชร์)' : ''), $login->id);

            return $this->successResponse([
                'key' => (string) $id,
                'scrubbed' => $found,
                'kept' => array_keys($content)
            ], $shared ? 'บันทึกและแชร์ต้นแบบแล้ว' : 'บันทึกต้นแบบแล้ว');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * เปลี่ยนชื่อ หรือแชร์/เลิกแชร์
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function update(Request $request)
    {
        try {
            $login = $this->user($request);
            if (!$login) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            $input = $this->body($request);
            $template = Model::find(isset($input['key']) ? $input['key'] : '', $login->id);
            if (!$template || !$template['own']) {
                return $this->errorResponse('ไม่พบต้นแบบ หรือคุณไม่ใช่เจ้าของ', 404);
            }
            $changes = [];
            if (isset($input['name'])) {
                $changes['name'] = Model::cleanName($input['name']);
                if ($changes['name'] === '') {
                    return $this->formErrorResponse(['name' => 'กรุณาตั้งชื่อต้นแบบ'], 400);
                }
            }
            $found = [];
            if (isset($input['shared'])) {
                $changes['shared'] = !empty($input['shared']);
                if ($changes['shared'] && !$template['shared']) {
                    list($changes['content'], $found) = Model::scrub($template['data']);
                }
            }
            Model::change($login->id, (int) $template['key'], $changes);
            \Index\Log\Model::add((int) $template['key'], 'saraban', 'Save', 'ต้นแบบ '.(isset($changes['name']) ? $changes['name'] : $template['name']).(isset($changes['shared']) ? ($changes['shared'] ? ' (แชร์)' : ' (เลิกแชร์)') : ''), $login->id);

            return $this->successResponse(['key' => $template['key'], 'scrubbed' => $found], 'บันทึกแล้ว');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function pin(Request $request)
    {
        try {
            $login = $this->user($request);
            if (!$login) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            $input = $this->body($request);
            $template = Model::find(isset($input['key']) ? $input['key'] : '', $login->id);
            if (!$template) {
                return $this->errorResponse('ไม่พบต้นแบบ', 404);
            }
            $pinned = !empty($input['pinned']);
            Model::pin($login->id, $template['key'], $pinned);

            return $this->successResponse(['key' => $template['key'], 'pinned' => $pinned], $pinned ? 'ปักหมุดแล้ว' : 'ถอนหมุดแล้ว');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * คัดลอกเป็นต้นแบบส่วนตัว (ไม่แชร์)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function copy(Request $request)
    {
        try {
            $login = $this->user($request);
            if (!$login) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            $input = $this->body($request);
            $template = Model::find(isset($input['key']) ? $input['key'] : '', $login->id);
            if (!$template) {
                return $this->errorResponse('ไม่พบต้นแบบ', 404);
            }
            $name = Model::cleanName('สำเนา '.$template['name']);
            $id = Model::save($login->id, 0, $template['type'], $name, Model::content($template['type'], $template['data']), false);
            if ($id === -1) {
                return $this->errorResponse('มีต้นแบบครบ '.Model::LIMIT.' รายการแล้ว ลบรายการที่ไม่ใช้ก่อน', 400);
            }
            \Index\Log\Model::add($id, 'saraban', 'Save', 'คัดลอกต้นแบบ '.$template['name'], $login->id);

            return $this->successResponse(['key' => (string) $id, 'name' => $name], 'คัดลอกเป็นต้นแบบของคุณแล้ว');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function remove(Request $request)
    {
        try {
            $login = $this->user($request);
            if (!$login) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }
            $input = $this->body($request);
            $template = Model::find(isset($input['key']) ? $input['key'] : '', $login->id);
            if (!$template || $template['builtin']) {
                return $this->errorResponse('ไม่พบต้นแบบ หรือลบต้นแบบของระบบไม่ได้', 404);
            }
            // ผู้ดูแลลบต้นแบบที่ผู้อื่นแชร์ได้ (เช่น แชร์ข้อมูลที่ไม่ควรเผยแพร่)
            if (!$template['own'] && !ApiController::hasPermission($login, 'can_config')) {
                return $this->errorResponse('ลบได้เฉพาะต้นแบบของคุณ', 403);
            }
            Model::remove((int) $template['key']);
            \Index\Log\Model::add((int) $template['key'], 'saraban', 'Delete', 'ลบต้นแบบ '.$template['name'], $login->id);

            return $this->successResponse(['key' => $template['key']], 'ลบต้นแบบแล้ว');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * ตรวจ POST, CSRF และสิทธิ์ผู้ใช้สารบรรณ
     *
     * @param Request $request
     *
     * @return object|null
     */
    private function user(Request $request)
    {
        ApiController::validateMethod($request, 'POST');
        $this->validateCsrfToken($request);
        $login = $this->authenticateRequest($request);

        return Init::canUse($login) ? $login : null;
    }

    /**
     * @param Request $request
     *
     * @return array
     */
    private function body(Request $request)
    {
        $input = $request->getParsedBody();

        return is_array($input) ? $input : [];
    }
}

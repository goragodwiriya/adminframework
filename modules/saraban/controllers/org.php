<?php
/**
 * @filesource modules/saraban/controllers/org.php
 *
 * api/saraban/org — ข้อมูลหน่วยงาน ผู้ลงนาม และสมุดผู้รับ
 *
 *   GET  api/saraban/org          อ่านทั้งหมด (ผู้ใช้สารบรรณ ใช้เลือกในหน้าร่างหนังสือ)
 *   POST api/saraban/org/profile  บันทึกข้อมูลหน่วยงาน (can_config)
 *   POST api/saraban/org/entry    เพิ่ม/แก้ผู้ลงนามหรือผู้รับ {id, kind, ...} (can_config)
 *   POST api/saraban/org/remove   ลบรายชื่อ {id} (can_config)
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Org;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Saraban\Init\Controller as Init;

/**
 * ค่าของหน่วยงาน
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
            if (!Init::canUse($login) && !ApiController::hasPermission($login, 'can_config')) {
                return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
            }

            return $this->successResponse(self::state($login))->withHeader('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function profile(Request $request)
    {
        try {
            $login = $this->admin($request);
            if (!$login) {
                return $this->errorResponse('Forbidden', 403);
            }
            $input = $request->getParsedBody();
            $input = is_array($input) && isset($input['profile']) && is_array($input['profile']) ? $input['profile'] : [];
            if (!empty($input['signer_id'])) {
                $signer = Model::find((int) $input['signer_id']);
                if (!$signer || $signer['kind'] !== 'signer') {
                    return $this->formErrorResponse(['signer_id' => 'ไม่พบผู้ลงนามที่เลือก'], 400);
                }
            }
            if (!empty($input['email']) && !filter_var(trim((string) $input['email']), FILTER_VALIDATE_EMAIL)) {
                return $this->formErrorResponse(['email' => 'รูปแบบไปรษณีย์อิเล็กทรอนิกส์ไม่ถูกต้อง'], 400);
            }
            try {
                Model::saveProfile($input);
            } catch (\RuntimeException $e) {
                return $this->errorResponse($e->getMessage(), 500);
            }
            \Index\Log\Model::add(0, 'saraban', 'Save', 'บันทึกข้อมูลหน่วยงาน', $login->id);

            return $this->successResponse(self::state($login), 'บันทึกข้อมูลหน่วยงานแล้ว');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function entry(Request $request)
    {
        try {
            $login = $this->admin($request);
            if (!$login) {
                return $this->errorResponse('Forbidden', 403);
            }
            $input = $request->getParsedBody();
            $input = is_array($input) ? $input : [];
            list($data, $errors) = Model::cleanEntry($input);
            if (!empty($errors)) {
                return $this->formErrorResponse($errors, 400);
            }
            $id = Model::saveEntry(isset($input['id']) ? (int) $input['id'] : 0, $data);
            if ($id === 0) {
                return $this->errorResponse('ไม่พบรายชื่อที่จะแก้', 404);
            }
            \Index\Log\Model::add($id, 'saraban', 'Save', ($data['kind'] === 'signer' ? 'ผู้ลงนาม ' : 'ผู้รับ ').$data['name'], $login->id);

            return $this->successResponse(self::state($login) + ['id' => $id], 'บันทึกแล้ว');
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
            $login = $this->admin($request);
            if (!$login) {
                return $this->errorResponse('Forbidden', 403);
            }
            $input = $request->getParsedBody();
            $id = is_array($input) && isset($input['id']) ? (int) $input['id'] : 0;
            $entry = $id > 0 ? Model::find($id) : null;
            if (!$entry) {
                return $this->errorResponse('ไม่พบรายชื่อ', 404);
            }
            Model::removeEntry($id);
            $profile = Model::profile();
            if ($profile['signer_id'] === $id) {
                Model::saveProfile(['signer_id' => 0]);
            }
            \Index\Log\Model::add($id, 'saraban', 'Delete', 'ลบรายชื่อ '.$entry['name'], $login->id);

            return $this->successResponse(self::state($login), 'ลบแล้ว');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * ตรวจ POST, CSRF และสิทธิ์ผู้ดูแล
     *
     * @param Request $request
     *
     * @return object|null
     */
    private function admin(Request $request)
    {
        ApiController::validateMethod($request, 'POST');
        $this->validateCsrfToken($request);
        $login = $this->authenticateRequest($request);

        return $login && ApiController::hasPermission($login, 'can_config') ? $login : null;
    }

    /**
     * @param object $login
     *
     * @return array
     */
    private static function state($login)
    {
        return [
            'profile' => Model::profile(),
            'signers' => Model::entries('signer'),
            'recipients' => Model::entries('recipient'),
            'acting' => Model::ACTING,
            'salutations' => array_keys(\Saraban\Forms\Model::SALUTATIONS),
            'canEdit' => ApiController::hasPermission($login, 'can_config')
        ];
    }
}

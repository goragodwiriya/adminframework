<?php
/**
 * @filesource modules/saraban/controllers/workflow.php
 *
 * api/saraban/workflow — ขั้นตอนงานของหนังสือ (เฟส 3)
 *
 *   GET  api/saraban/workflow/queue            งานที่รอผู้ใช้ แยกตามกลุ่ม
 *   GET  api/saraban/workflow/view?id=N        แฟ้มหนังสือ: ข้อมูล ตัวอย่าง ประวัติ ไฟล์ การส่ง คำสั่งที่ทำได้
 *   POST api/saraban/workflow/act              สั่งงาน {id, action, expected_status, reason, content_hash, request_key, dispatch}
 *   POST api/saraban/workflow/acknowledge      บันทึกการตอบรับของผู้รับ {dispatch_id, note, at}
 *   POST api/saraban/workflow/access           ตั้งชั้นการเข้าถึง {id, access}
 *   GET  api/saraban/workflow/verify?id=N      ไล่ประวัติและตรวจ SHA-256 ของไฟล์
 *   GET  api/saraban/workflow/archive          ทะเบียนส่งและคลัง {status, year, search}
 *
 * ทุกเส้นทางต้องมีสิทธิ์ can_use_saraban สิทธิ์ของแต่ละคำสั่งตรวจใน Workflow\Model
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Workflow;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Saraban\Forms\Model as Forms;
use Saraban\Init\Controller as Init;

/**
 * API ขั้นตอนงาน
 */
class Controller extends ApiController
{
    /**
     * GET — งานที่รอผู้ใช้
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function queue(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $queue = Model::queue($login);
            $labels = [];
            foreach ($queue['roles'] as $role) {
                $labels[] = Model::ROLES[$role]['label'];
            }
            $queue['role_labels'] = $labels;
            $queue['total'] = array_sum($queue['counts']);

            return $this->noStore($this->successResponse($queue));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET — แฟ้มหนังสือหนึ่งฉบับ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function view(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $row = Model::load($request->get('id')->toInt());
            if (!$row || !Model::canView($login, $row)) {
                return $this->errorResponse('ไม่พบหนังสือ หรือคุณไม่มีสิทธิ์เห็นหนังสือนี้', 404);
            }
            if (!Forms::supportsVersion($row->doc_type, $row->form_version)) {
                return $this->errorResponse('เอกสารนี้สร้างจากแบบรุ่นที่ระบบนี้ยังไม่รู้จัก', 409);
            }

            return $this->noStore($this->successResponse(self::caseData($login, $row)));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — สั่งงาน
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function act(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $body = self::body($request);
            $id = isset($body['id']) ? (int) $body['id'] : 0;
            $action = isset($body['action']) && is_string($body['action']) ? $body['action'] : '';
            $input = [];
            foreach (['expected_status', 'reason', 'content_hash', 'request_key'] as $name) {
                if (isset($body[$name]) && is_scalar($body[$name])) {
                    $input[$name] = (string) $body[$name];
                }
            }
            if (isset($body['dispatch']) && is_array($body['dispatch'])) {
                $input['dispatch'] = $body['dispatch'];
            }
            $result = Model::act($login, $id, $action, $input);
            if ($result['status'] !== 'ok') {
                return $this->errorResponse($result['message'], $result['code']);
            }
            $row = Model::load($id);
            $data = ['case' => Model::canView($login, $row) ? self::caseData($login, $row) : null];
            if (isset($result['dispatch_id'])) {
                $data['dispatch_id'] = $result['dispatch_id'];
            }

            return $this->noStore($this->successResponse($data, $result['message']));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — บันทึกการตอบรับ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function acknowledge(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $body = self::body($request);
            $result = Model::acknowledge(
                $login,
                isset($body['dispatch_id']) ? (int) $body['dispatch_id'] : 0,
                isset($body['note']) && is_scalar($body['note']) ? (string) $body['note'] : '',
                isset($body['at']) && is_scalar($body['at']) ? (string) $body['at'] : ''
            );
            if ($result['status'] !== 'ok') {
                return $this->errorResponse($result['message'], $result['code']);
            }

            return $this->noStore($this->successResponse($result, $result['message']));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — ตั้งชั้นการเข้าถึง
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function access(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $body = self::body($request);
            $result = Model::setAccess(
                $login,
                isset($body['id']) ? (int) $body['id'] : 0,
                isset($body['access']) && is_string($body['access']) ? $body['access'] : ''
            );
            if ($result['status'] !== 'ok') {
                return $this->errorResponse($result['message'], $result['code']);
            }

            return $this->noStore($this->successResponse(['access' => $result['access']], $result['message']));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET — ตรวจความครบถ้วนของประวัติและไฟล์
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function verify(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $row = Model::load($request->get('id')->toInt());
            if (!$row || !Model::canView($login, $row)) {
                return $this->errorResponse('ไม่พบหนังสือ หรือคุณไม่มีสิทธิ์เห็นหนังสือนี้', 404);
            }
            $result = Model::verify($row);

            return $this->noStore($this->successResponse($result, $result['ok'] ? 'ประวัติครบและไฟล์ตรงกับที่บันทึก' : 'พบปัญหา '.count($result['problems']).' รายการ'));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET — ทะเบียนส่งและคลัง
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function archive(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $status = $request->get('status')->filter('a-z');
            $filter = [
                'status' => $status !== '' && isset(Model::STATUS[$status]) && $status !== 'draft' ? [$status] : ['signed', 'sent', 'archived'],
                'year' => $request->get('year')->toInt(),
                'search' => trim($request->get('search')->oneLine(100)),
                'limit' => 500
            ];
            if ($status === 'all') {
                $filter['status'] = array_values(array_diff(array_keys(Model::STATUS), ['draft']));
            }
            $items = Model::documents($login, $filter);
            $statuses = [['value' => '', 'text' => 'ลงนามแล้วขึ้นไป'], ['value' => 'all', 'text' => 'ทุกขั้นตอน']];
            foreach (Model::STATUS as $key => $label) {
                if ($key !== 'draft') {
                    $statuses[] = ['value' => $key, 'text' => $label];
                }
            }

            return $this->noStore($this->successResponse([
                'items' => $items,
                'total' => count($items),
                'statuses' => $statuses,
                'roles' => Model::roles($login)
            ]));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * ข้อมูลแฟ้มหนังสือสำหรับหน้าจอ
     *
     * @param object $login
     * @param object $row
     *
     * @return array
     */
    public static function caseData($login, $row)
    {
        $type = $row->doc_type;
        $data = Forms::sanitize($type, array_merge(Forms::defaults($type), $row->data));
        $form = Forms::get($type);
        $owner = \Kotchasan\DB::create()->first('user', [['id', $row->owner_id]], ['name']);
        $actions = [];
        foreach (Model::allowed($login, $row) as $action) {
            $actions[] = ['action' => $action, 'label' => Model::ACTIONS[$action], 'needs_reason' => in_array($action, ['return', 'revise'], true)];
        }
        $check = Forms::validate($type, $data);
        $register = \Saraban\Numbers\Model::registerFor($type);

        return [
            'document' => [
                'id' => $row->id,
                'type' => $type,
                'type_label' => $form ? $form['label'] : $type,
                'title' => $row->title,
                'doc_no' => $row->doc_no,
                'doc_date' => $row->doc_date,
                'status' => $row->status,
                'status_label' => Model::STATUS[$row->status] ?? $row->status,
                'status_at' => $row->status_at,
                'department' => $row->department,
                'access' => $row->access,
                'version_no' => $row->version_no,
                'revision' => $row->revision,
                'owner' => $owner ? $owner->name : '',
                'is_owner' => (int) $row->owner_id === (int) $login->id,
                'editable' => in_array($row->status, Model::EDITABLE, true),
                'content_hash' => Model::contentHash($row),
                'has_register' => $register !== null,
                'next' => Model::next($row->status, $type),
                'next_label' => Model::next($row->status, $type) !== null ? Model::STATUS[Model::next($row->status, $type)] : ''
            ],
            'layout' => \Saraban\Layout\Model::build($type, $data),
            'errors' => $check['errors'],
            'actions' => $actions,
            'history' => Model::history($row->id),
            'files' => \Saraban\Files\Model::listFor('document_id', $row->id),
            'dispatches' => Model::dispatches($row->id),
            'channels' => self::options(Model::CHANNELS),
            'order' => array_map(function ($status) {
                return ['status' => $status, 'label' => Model::STATUS[$status]];
            }, Model::order()),
            'can_acknowledge' => Model::covers($login, 'clerk', $row->department),
            'last_return' => Model::lastReturn($row->id),
            'garuda' => \Saraban\Document\Controller::garuda()
        ];
    }

    /**
     * @param array $map
     *
     * @return array
     */
    public static function options($map)
    {
        $result = [];
        foreach ($map as $value => $text) {
            $result[] = ['value' => $value, 'text' => $text];
        }

        return $result;
    }

    /**
     * ผู้ใช้ที่เข้าระบบและมีสิทธิ์สารบรรณ หรือคำตอบผิดพลาด
     *
     * @param Request $request
     *
     * @return object|\Kotchasan\Http\Response
     */
    private function user(Request $request)
    {
        $login = $this->authenticateRequest($request);
        if (!$login) {
            return $this->errorResponse('Unauthorized', 401);
        }
        if (!Init::canUse($login)) {
            return $this->errorResponse('ไม่มีสิทธิ์ใช้งานระบบสารบรรณ', 403);
        }

        return $login;
    }

    /**
     * @param Request $request
     *
     * @return array
     */
    private static function body(Request $request)
    {
        $input = $request->getParsedBody();

        return is_array($input) ? $input : [];
    }

    /**
     * @param \Kotchasan\Http\Response $response
     *
     * @return \Kotchasan\Http\Response
     */
    private function noStore($response)
    {
        return $response->withHeader('Cache-Control', 'private, no-store');
    }
}

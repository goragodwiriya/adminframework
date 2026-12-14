<?php
/**
 * @filesource modules/saraban/controllers/incoming.php
 *
 * api/saraban/incoming — ทะเบียนหนังสือรับ (เฟส 3)
 *
 *   GET  api/saraban/incoming              ทะเบียนรับที่ผู้ใช้เห็น {year, status, search}
 *   GET  api/saraban/incoming/view?id=N    หนังสือรับหนึ่งฉบับ พร้อมประวัติและไฟล์
 *   POST api/saraban/incoming/receive      ลงรับ (งานสารบรรณ)
 *   POST api/saraban/incoming/assign       มอบหมาย {id, user_id, due_date, note}
 *   POST api/saraban/incoming/close        ปิดงาน {id, reply_document_id, note}
 *   POST api/saraban/incoming/cancel       ยกเลิกเลขรับ {id, reason}
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Incoming;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Kotchasan\Http\Response;
use Saraban\Init\Controller as Init;
use Saraban\Workflow\Model as Workflow;

/**
 * API ทะเบียนรับ
 */
class Controller extends ApiController
{
    /**
     * GET — ทะเบียนรับ
     *
     * @param Request $request
     *
     * @return Response
     */
    public function index(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            $items = Model::listing($login, [
                'year' => $request->get('year')->toInt(),
                'status' => $request->get('status')->filter('a-z_'),
                'search' => trim($request->get('search')->oneLine(100))
            ]);
            $clerk = Workflow::hasRole($login, 'clerk');

            return $this->noStore($this->successResponse([
                'items' => $items,
                'total' => count($items),
                'can_receive' => $clerk,
                'assignees' => $clerk ? Model::assignees($login) : [],
                'channels' => \Saraban\Workflow\Controller::options(Workflow::CHANNELS),
                'urgencies' => \Saraban\Workflow\Controller::options(Model::URGENCY),
                'statuses' => \Saraban\Workflow\Controller::options(Model::STATUS),
                'now' => date('Y-m-d\TH:i')
            ]));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET — หนังสือรับหนึ่งฉบับ
     *
     * @param Request $request
     *
     * @return Response
     */
    public function view(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            $item = Model::find($request->get('id')->toInt());
            if (!$item || !Model::canView($login, $item)) {
                return $this->errorResponse('ไม่พบหนังสือรับ', 404);
            }

            return $this->noStore($this->successResponse(self::detail($login, $item)));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — ลงรับ
     *
     * @param Request $request
     *
     * @return Response
     */
    public function receive(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            $result = Model::receive($login, self::body($request));
            if ($result['status'] === 'duplicate') {
                return $this->noStore($this->successResponse(['duplicate' => true, 'duplicates' => $result['duplicates']], $result['message']));
            }
            if ($result['status'] !== 'ok') {
                return $this->errorResponse($result['message'], $result['code']);
            }
            if (empty($result['existing'])) {
                \Index\Log\Model::add($result['item']['id'], 'saraban', 'Create', 'ลงรับ '.$result['item']['receive_no'].': '.mb_substr($result['item']['subject'], 0, 100), $login->id);
            }

            return $this->noStore($this->successResponse(['duplicate' => false, 'item' => $result['item']], $result['message']));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — มอบหมาย
     *
     * @param Request $request
     *
     * @return Response
     */
    public function assign(Request $request)
    {
        return $this->change($request, function ($login, $body) {
            return Model::assign(
                $login,
                isset($body['id']) ? (int) $body['id'] : 0,
                isset($body['user_id']) ? (int) $body['user_id'] : 0,
                isset($body['due_date']) && is_scalar($body['due_date']) ? (string) $body['due_date'] : '',
                isset($body['note']) && is_scalar($body['note']) ? (string) $body['note'] : ''
            );
        });
    }

    /**
     * POST — ปิดงาน
     *
     * @param Request $request
     *
     * @return Response
     */
    public function close(Request $request)
    {
        return $this->change($request, function ($login, $body) {
            return Model::close(
                $login,
                isset($body['id']) ? (int) $body['id'] : 0,
                isset($body['reply_document_id']) ? (int) $body['reply_document_id'] : 0,
                isset($body['note']) && is_scalar($body['note']) ? (string) $body['note'] : ''
            );
        });
    }

    /**
     * POST — ยกเลิก
     *
     * @param Request $request
     *
     * @return Response
     */
    public function cancel(Request $request)
    {
        return $this->change($request, function ($login, $body) {
            return Model::cancel(
                $login,
                isset($body['id']) ? (int) $body['id'] : 0,
                isset($body['reason']) && is_scalar($body['reason']) ? (string) $body['reason'] : ''
            );
        });
    }

    /**
     * ขั้นตอนร่วมของคำสั่งที่เปลี่ยนหนังสือรับ
     *
     * @param Request $request
     * @param callable $run
     *
     * @return Response
     */
    private function change(Request $request, $run)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            $result = $run($login, self::body($request));
            if ($result['status'] !== 'ok') {
                return $this->errorResponse($result['message'], $result['code']);
            }

            return $this->noStore($this->successResponse(self::detail($login, $result['item']), $result['message']));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param object $login
     * @param array $item
     *
     * @return array
     */
    private static function detail($login, $item)
    {
        $clerk = Workflow::covers($login, 'clerk', $item['department']);
        $open = in_array($item['status'], ['received', 'assigned'], true);
        $reply = null;
        if ($item['reply_document_id'] !== null) {
            $doc = Workflow::load($item['reply_document_id']);
            if ($doc && Workflow::canView($login, $doc)) {
                $reply = ['id' => $doc->id, 'title' => $doc->title, 'doc_no' => $doc->doc_no, 'status_label' => Workflow::STATUS[$doc->status]];
            }
        }

        return [
            'item' => $item,
            'history' => Model::history($item['id']),
            'files' => \Saraban\Files\Model::listFor('incoming_id', $item['id']),
            'reply' => $reply,
            'can_assign' => $clerk && $open,
            'can_close' => $open && ($clerk || $item['assigned_to'] === (int) $login->id),
            'can_cancel' => $clerk && $item['status'] !== 'cancelled',
            'can_attach' => $open && ($clerk || $item['assigned_to'] === (int) $login->id),
            'assignees' => $clerk && $open ? Model::assignees($login) : [],
            'ai' => ($clerk || $item['assigned_to'] === (int) $login->id) ? \Saraban\Ai\Model::status($login) : ['available' => false, 'reason' => '']
        ];
    }

    /**
     * @param Request $request
     *
     * @return object|Response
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
     * @param Response $response
     *
     * @return Response
     */
    private function noStore($response)
    {
        return $response->withHeader('Cache-Control', 'private, no-store');
    }
}

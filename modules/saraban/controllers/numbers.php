<?php
/**
 * @filesource modules/saraban/controllers/numbers.php
 *
 * ทะเบียนเลขหนังสือ
 *   GET  api/saraban/numbers          {register, year}           รายการ (ผู้ใช้เห็นของตัวเอง can_config เห็นทั้งหมด)
 *   POST api/saraban/numbers/issue    {id, request_key}          ออกเลขให้หนังสือที่บันทึกแล้ว แล้วใส่เลขในช่อง "ที่"
 *   POST api/saraban/numbers/cancel   {number_id, reason}        ยกเลิกเลข (เจ้าของ หรือ can_config)
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Numbers;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Saraban\Document\Model as Document;
use Saraban\Init\Controller as Init;

/**
 * API ทะเบียนเลข
 */
class Controller extends ApiController
{
    /**
     * GET — รายการในทะเบียน
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function index(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $register = $request->get('register')->filter('a-z');
            if ($register !== '' && !isset(Model::REGISTERS[$register])) {
                return $this->errorResponse('ไม่รู้จักทะเบียนนี้', 400);
            }
            $year = $request->get('year')->toInt();
            $all = ApiController::hasPermission($login, 'can_config');
            $registers = [];
            foreach (Model::REGISTERS as $key => $item) {
                $registers[] = ['key' => $key, 'label' => $item['label']];
            }

            return $this->noStore($this->successResponse([
                'numbers' => Model::listing($register, $year, $all ? null : (int) $login->id),
                'registers' => $registers,
                'years' => Model::years(),
                'currentYear' => Model::currentYear(),
                'canModerate' => $all
            ]));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — ออกเลขให้หนังสือ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function issue(Request $request)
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
            $document = $id > 0 ? Document::get($id, $login->id) : null;
            if (!$document) {
                return $this->errorResponse('บันทึกหนังสือก่อน แล้วจึงออกเลข', 404);
            }
            // หนังสือที่ส่งตรวจแล้ว งานสารบรรณเป็นผู้ออกเลขในขั้นตอน "ออกเลข"
            if (!in_array($document->status, \Saraban\Workflow\Model::EDITABLE, true)) {
                return $this->errorResponse('หนังสือนี้ส่งเข้าขั้นตอนงานแล้ว งานสารบรรณจะออกเลขให้ในขั้นตอนออกเลข', 409);
            }
            $result = Model::issue($login->id, $id, $document->doc_type, $document->data, Model::currentYear(), isset($body['request_key']) && is_string($body['request_key']) ? $body['request_key'] : '');
            if ($result['status'] === 'error') {
                return $this->errorResponse($result['message'], 422);
            }
            $number = $result['number'];
            $saved = self::writeDocNo($login->id, $document, $number['doc_no']);
            if ($result['status'] === 'issued') {
                \Index\Log\Model::add($id, 'saraban', 'Save', 'ออกเลข '.$number['doc_no'].' ('.$number['register_label'].')', $login->id);
            }

            return $this->noStore($this->successResponse([
                'number' => $number,
                'status' => $result['status'],
                'revision' => $saved['revision'],
                'doc_no' => $number['doc_no']
            ], $result['status'] === 'issued' ? 'ออกเลข '.$number['doc_no'].' แล้ว' : 'หนังสือนี้ได้เลข '.$number['doc_no'].' แล้ว'));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — ยกเลิกเลข
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function cancel(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof \Kotchasan\Http\Response) {
                return $login;
            }
            $body = self::body($request);
            $number = Model::find(isset($body['number_id']) ? (int) $body['number_id'] : 0);
            if (!$number || ($number['owner_id'] !== (int) $login->id && !ApiController::hasPermission($login, 'can_config'))) {
                return $this->errorResponse('ไม่พบเลขนี้ หรือคุณไม่มีสิทธิ์ยกเลิก', 404);
            }
            if ($number['document_id'] !== null) {
                $current = \Saraban\Workflow\Model::load($number['document_id']);
                if ($current && !in_array($current->status, \Saraban\Workflow\Model::EDITABLE, true)) {
                    return $this->errorResponse('หนังสือที่ใช้เลขนี้อยู่ในขั้นตอน "'.\Saraban\Workflow\Model::STATUS[$current->status].'" ต้องส่งคืนก่อนจึงยกเลิกเลขได้', 409);
                }
            }
            $result = Model::cancel($number['id'], $login->id, isset($body['reason']) && is_string($body['reason']) ? $body['reason'] : '');
            if ($result['status'] === 'error') {
                return $this->errorResponse($result['message'], 422);
            }
            // เอาเลขที่ยกเลิกออกจากหนังสือ ไม่ให้ส่งออกด้วยเลขนี้
            $revision = null;
            if ($number['document_id'] !== null) {
                $document = Document::get($number['document_id'], $number['owner_id']);
                if ($document && isset($document->data['doc_no']) && $document->data['doc_no'] === $number['doc_no']) {
                    $revision = self::writeDocNo($number['owner_id'], $document, Model::blankDocNo($number))['revision'];
                }
            }
            \Index\Log\Model::add((int) $number['document_id'], 'saraban', 'Delete', 'ยกเลิกเลข '.$number['doc_no'].': '.mb_substr($result['number']['cancel_reason'], 0, 100), $login->id);

            return $this->noStore($this->successResponse([
                'number' => $result['number'],
                'revision' => $revision,
                'doc_no' => Model::blankDocNo($number)
            ], 'ยกเลิกเลข '.$number['doc_no'].' แล้ว เลขนี้จะไม่ถูกนำกลับมาใช้'));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * ใส่เลขในช่อง "ที่" ของหนังสือ ถ้ามีคนบันทึกรุ่นใหม่แทรกเข้ามา อ่านรุ่นล่าสุดแล้วลองอีกครั้ง
     *
     * @param int $ownerId
     * @param object $document
     * @param string $docNo
     *
     * @return array ผลของ Document::save
     */
    private static function writeDocNo($ownerId, $document, $docNo)
    {
        for ($i = 0; $i < 3; $i++) {
            if (isset($document->data['doc_no']) && $document->data['doc_no'] === $docNo) {
                return ['status' => 'saved', 'revision' => $document->revision];
            }
            $data = $document->data;
            $data['doc_no'] = $docNo;
            $saved = Document::save($ownerId, $document->id, $document->doc_type, $data, $document->revision);
            if ($saved['status'] !== 'conflict') {
                return $saved;
            }
            $document = Document::get($document->id, $ownerId);
            if (!$document) {
                break;
            }
        }

        return ['status' => 'conflict', 'revision' => $document ? $document->revision : 0];
    }

    /**
     * ข้อมูลทะเบียนห้ามค้างใน cache
     *
     * @param \Kotchasan\Http\Response $response
     *
     * @return \Kotchasan\Http\Response
     */
    private function noStore($response)
    {
        return $response->withHeader('Cache-Control', 'private, no-store');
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
}

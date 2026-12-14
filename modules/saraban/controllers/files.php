<?php
/**
 * @filesource modules/saraban/controllers/files.php
 *
 * api/saraban/files — ไฟล์แนบและไฟล์ฉบับลงนาม (เฟส 3)
 *
 *   POST api/saraban/files/upload     แนบไฟล์ (multipart: file + document_id หรือ incoming_id)
 *   GET  api/saraban/files/download?id=N
 *   POST api/saraban/files/remove     {id, reason}
 *   GET  api/saraban/files/verify?id=N
 *
 * - แนบกับหนังสือ: เจ้าของ ขณะยังเป็นร่างหรือถูกส่งคืน
 * - แนบกับหนังสือรับ: งานสารบรรณของแผนก หรือผู้รับมอบหมาย ขณะงานยังไม่ปิด
 * - ดาวน์โหลด: ผู้ที่เห็นหนังสือหรือหนังสือรับนั้น
 * - ไฟล์ฉบับลงนามลบไม่ได้ ไฟล์แนบที่ลบเก็บแถวและประวัติไว้
 *
 * ไฟล์เก็บนอกส่วนที่เว็บเปิดตรงได้ (datas/saraban/files ห้ามเข้าถึง) ชื่อไฟล์บนดิสก์สุ่ม
 * ตรวจนามสกุล ขนาด และชนิดจากเนื้อไฟล์ ดาวน์โหลดผ่าน API ที่ตรวจสิทธิ์ทุกครั้ง
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Files;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Kotchasan\Http\Response;
use Saraban\Incoming\Model as Incoming;
use Saraban\Init\Controller as Init;
use Saraban\Workflow\Model as Workflow;

/**
 * API ไฟล์
 */
class Controller extends ApiController
{
    /**
     * POST — แนบไฟล์
     *
     * @param Request $request
     *
     * @return Response
     */
    public function upload(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            $body = $request->getParsedBody();
            $body = is_array($body) ? $body : [];
            $target = self::target($login, isset($body['document_id']) ? (int) $body['document_id'] : 0, isset($body['incoming_id']) ? (int) $body['incoming_id'] : 0, true);
            if (isset($target['error'])) {
                return $this->errorResponse($target['error'], $target['code']);
            }
            $files = $request->getUploadedFiles();
            $file = isset($files['file']) ? $files['file'] : null;
            if (!$file || !$file->hasUploadFile()) {
                return $this->errorResponse($file && $file->getErrorMessage() ? $file->getErrorMessage() : 'กรุณาเลือกไฟล์', 400);
            }
            try {
                $stored = Model::storeUpload($file, [
                    $target['column'] => $target['id'],
                    'kind' => $target['column'] === 'incoming_id' ? 'incoming' : 'enclosure',
                    'version_no' => $target['version_no']
                ], $login->id);
            } catch (\RuntimeException $e) {
                return $this->errorResponse($e->getMessage(), 422);
            }
            self::log($target, 'attach', $login->id, 'แนบไฟล์ '.$stored['name'].' SHA-256 '.$stored['sha256']);

            return $this->noStore($this->successResponse([
                'file' => $stored,
                'files' => Model::listFor($target['column'], $target['id'])
            ], 'แนบไฟล์ '.$stored['name'].' แล้ว'));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET — ดาวน์โหลด
     *
     * @param Request $request
     *
     * @return Response
     */
    public function download(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            $file = Model::find($request->get('id')->toInt());
            if (!$file || $file['removed_at'] !== null) {
                return $this->errorResponse('ไม่พบไฟล์', 404);
            }
            $target = self::target($login, (int) $file['document_id'], (int) $file['incoming_id'], false);
            if (isset($target['error'])) {
                return $this->errorResponse('ไม่พบไฟล์', 404);
            }
            $path = Model::path($file);
            if ($path === null || !is_file($path)) {
                return $this->errorResponse('ไฟล์หายจากที่เก็บ กรุณาแจ้งผู้ดูแลระบบ', 410);
            }
            $content = file_get_contents($path);
            if (!hash_equals($file['sha256'], hash('sha256', $content))) {
                return $this->errorResponse('ไฟล์ถูกเปลี่ยนหลังบันทึก (SHA-256 ไม่ตรง) ระบบจึงไม่ส่งไฟล์นี้ กรุณาแจ้งผู้ดูแลระบบ', 409);
            }
            $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file['name']);
            if (trim($ascii, '_.') === '' || strpos($ascii, '_') === 0) {
                $ascii = 'saraban-file'.(strrchr($file['name'], '.') ?: '');
            }
            $inline = in_array($file['mime'], ['application/pdf', 'image/png', 'image/jpeg'], true);

            return (new Response())
                ->withHeader('Content-Type', $file['mime'])
                ->withHeader('Content-Disposition', ($inline ? 'inline' : 'attachment').'; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($file['name']))
                ->withHeader('Content-Length', (string) strlen($content))
                ->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('X-Content-Type-Options', 'nosniff')
                ->withHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox")
                ->withContent($content);
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — ลบไฟล์แนบ
     *
     * @param Request $request
     *
     * @return Response
     */
    public function remove(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            $body = $request->getParsedBody();
            $body = is_array($body) ? $body : [];
            $file = Model::find(isset($body['id']) ? (int) $body['id'] : 0);
            if (!$file || $file['removed_at'] !== null) {
                return $this->errorResponse('ไม่พบไฟล์', 404);
            }
            if ($file['kind'] === 'signed') {
                return $this->errorResponse('ไฟล์ฉบับลงนามเป็นหลักฐาน ลบไม่ได้', 409);
            }
            $target = self::target($login, (int) $file['document_id'], (int) $file['incoming_id'], true);
            if (isset($target['error'])) {
                return $this->errorResponse($target['error'], $target['code']);
            }
            $reason = isset($body['reason']) && is_scalar($body['reason']) ? mb_substr(trim((string) $body['reason']), 0, 200) : '';
            Model::remove($file['id'], $login->id);
            self::log($target, 'detach', $login->id, 'ลบไฟล์ '.$file['name'].($reason !== '' ? ': '.$reason : ''));

            return $this->noStore($this->successResponse([
                'files' => Model::listFor($target['column'], $target['id'])
            ], 'ลบไฟล์ '.$file['name'].' แล้ว'));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET — ตรวจ SHA-256 ของไฟล์
     *
     * @param Request $request
     *
     * @return Response
     */
    public function verify(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            $file = Model::find($request->get('id')->toInt());
            if (!$file) {
                return $this->errorResponse('ไม่พบไฟล์', 404);
            }
            $target = self::target($login, (int) $file['document_id'], (int) $file['incoming_id'], false);
            if (isset($target['error'])) {
                return $this->errorResponse('ไม่พบไฟล์', 404);
            }
            $check = Model::verify($file['id']);

            return $this->noStore($this->successResponse($check + ['sha256' => $file['sha256']], $check['message']));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * หนังสือหรือหนังสือรับที่ไฟล์ผูกอยู่ พร้อมตรวจสิทธิ์
     *
     * @param object $login
     * @param int $documentId
     * @param int $incomingId
     * @param bool $write true = แนบหรือลบ
     *
     * @return array ['column', 'id', 'version_no', 'row'] หรือ ['error', 'code']
     */
    public static function target($login, $documentId, $incomingId, $write)
    {
        if ($documentId > 0) {
            $row = Workflow::load($documentId);
            if (!$row || !Workflow::canView($login, $row)) {
                return ['error' => 'ไม่พบหนังสือ หรือคุณไม่มีสิทธิ์เห็นหนังสือนี้', 'code' => 404];
            }
            if ($write) {
                if ((int) $row->owner_id !== (int) $login->id) {
                    return ['error' => 'แนบหรือลบไฟล์ได้เฉพาะเจ้าของหนังสือ', 'code' => 403];
                }
                if (!in_array($row->status, Workflow::EDITABLE, true)) {
                    return ['error' => 'หนังสือนี้ส่งตรวจแล้ว แนบหรือลบไฟล์ไม่ได้', 'code' => 409];
                }
            }

            return ['column' => 'document_id', 'id' => $row->id, 'version_no' => $row->version_no, 'row' => $row];
        }
        if ($incomingId > 0) {
            $item = Incoming::find($incomingId);
            if (!$item || !Incoming::canView($login, $item)) {
                return ['error' => 'ไม่พบหนังสือรับ', 'code' => 404];
            }
            if ($write) {
                if ($item['assigned_to'] !== (int) $login->id && !Workflow::covers($login, 'clerk', $item['department'])) {
                    return ['error' => 'แนบไฟล์ได้เฉพาะงานสารบรรณหรือผู้รับมอบหมาย', 'code' => 403];
                }
                if (!in_array($item['status'], ['received', 'assigned'], true)) {
                    return ['error' => 'หนังสือรับนี้ปิดงานแล้ว', 'code' => 409];
                }
            }

            return ['column' => 'incoming_id', 'id' => $item['id'], 'version_no' => 1, 'row' => $item];
        }

        return ['error' => 'ไม่ระบุว่าไฟล์เป็นของหนังสือใด', 'code' => 400];
    }

    /**
     * บันทึกเหตุการณ์ของไฟล์
     *
     * @param array $target
     * @param string $action
     * @param int $userId
     * @param string $reason
     */
    private static function log($target, $action, $userId, $reason)
    {
        if ($target['column'] === 'incoming_id') {
            Incoming::event($target['id'], $action, $target['row']['status'], $target['row']['status'], $userId, $reason);
        } else {
            Workflow::event($target['row'], $action, $target['row']->status, $target['row']->status, $userId, $reason);
        }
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
     * @param Response $response
     *
     * @return Response
     */
    private function noStore($response)
    {
        return $response->withHeader('Cache-Control', 'private, no-store');
    }
}

<?php
/**
 * @filesource modules/saraban/controllers/settings.php
 *
 * api/saraban/settings — ตั้งค่าสารบรรณ (ผู้มีสิทธิ์ can_config)
 *
 *   GET  api/saraban/settings          สถานะตราครุฑ ตัวแปลง PDF และฟอนต์
 *   POST api/saraban/settings/upload   อัปโหลดตราครุฑ (ช่อง garuda)
 *   POST api/saraban/settings/remove   ลบตราครุฑ
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Settings;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Saraban\Assets\Model as Assets;

/**
 * ตั้งค่า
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
            if (!$login || !ApiController::hasPermission($login, 'can_config')) {
                return $this->errorResponse('Forbidden', 403);
            }

            return $this->successResponse(self::state());
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function upload(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->authenticateRequest($request);
            if (!$login || !ApiController::hasPermission($login, 'can_config')) {
                return $this->errorResponse('Forbidden', 403);
            }
            $files = $request->getUploadedFiles();
            $file = isset($files['garuda']) ? $files['garuda'] : null;
            if (!$file || !$file->hasUploadFile()) {
                $message = $file && $file->getErrorMessage() ? $file->getErrorMessage() : 'กรุณาเลือกไฟล์ภาพ';

                return $this->formErrorResponse(['garuda' => $message], 400);
            }
            try {
                Assets::saveGaruda($file);
            } catch (\RuntimeException $e) {
                return $this->formErrorResponse(['garuda' => $e->getMessage()], 400);
            }
            \Index\Log\Model::add(0, 'saraban', 'Save', 'อัปโหลดตราครุฑ', $login->id);

            return $this->successResponse(self::state(), 'บันทึกตราครุฑแล้ว');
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
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->authenticateRequest($request);
            if (!$login || !ApiController::hasPermission($login, 'can_config')) {
                return $this->errorResponse('Forbidden', 403);
            }
            Assets::removeGaruda();
            \Index\Log\Model::add(0, 'saraban', 'Delete', 'ลบตราครุฑ', $login->id);

            return $this->successResponse(self::state(), 'ลบตราครุฑแล้ว');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @return array
     */
    private static function state()
    {
        $pdf = \Saraban\Pdf\Model::status();
        $garuda = \Saraban\Document\Controller::garuda();

        return [
            'garuda' => $garuda,
            'hasGaruda' => $garuda !== null && $garuda['uploaded'],
            'converterReady' => $pdf['ready'],
            'converter' => $pdf['converter'] === null ? 'ไม่พบ' : $pdf['converter'],
            'font' => $pdf['font']['used'] === null ? 'ไม่ทราบ' : $pdf['font']['used'],
            'fontExact' => $pdf['font']['exact'],
            'messages' => array_map(function ($text) {
                return ['text' => $text];
            }, $pdf['messages']),
            'hasMessages' => !empty($pdf['messages'])
        ];
    }
}

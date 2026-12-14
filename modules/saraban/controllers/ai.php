<?php
/**
 * @filesource modules/saraban/controllers/ai.php
 *
 * api/saraban/ai — ผู้ช่วยงานเขียน (เฟส 4)
 *
 *   GET  api/saraban/ai/status     ใช้ได้หรือไม่ และเพราะอะไร
 *   GET  api/saraban/ai/settings   ค่าตั้ง (can_config)
 *   POST api/saraban/ai/settings   บันทึกค่าตั้ง (can_config)
 *   POST api/saraban/ai/prepare    ดูข้อความที่จะส่ง (ปกปิดข้อมูลแล้ว) และรับโทเค็นยืนยัน
 *   POST api/saraban/ai/run        ส่งให้ผู้ช่วยเมื่อยืนยันแล้ว ได้ข้อเสนอรายช่อง
 *
 * ผู้ช่วยคืนข้อเสนอเท่านั้น ไม่บันทึกหนังสือ ไม่ออกเลข ไม่ส่ง ไม่ลงนาม และไม่อนุมัติ
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Ai;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Kotchasan\Http\Response;
use Saraban\Init\Controller as Init;

/**
 * API ผู้ช่วยงานเขียน
 */
class Controller extends ApiController
{
    /**
     * GET — สถานะของผู้ช่วยสำหรับผู้ใช้นี้
     *
     * @param Request $request
     *
     * @return Response
     */
    public function status(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'GET');
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }

            return $this->noStore($this->successResponse(Model::status($login)));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET/POST — ค่าตั้งของผู้ช่วย (ผู้ดูแล)
     *
     * @param Request $request
     *
     * @return Response
     */
    public function settings(Request $request)
    {
        try {
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            if (!ApiController::hasPermission($login, 'can_config')) {
                return $this->errorResponse('เฉพาะผู้ดูแลระบบ', 403);
            }
            if ($request->getMethod() === 'POST') {
                $this->validateCsrfToken($request);
                $settings = Model::saveSettings(self::body($request));
                \Index\Log\Model::add(0, 'saraban', 'Save', 'ตั้งค่าผู้ช่วยงานเขียน: '.($settings['enabled'] ? 'เปิด' : 'ปิด').($settings['allow_external'] ? ' อนุญาตบริการภายนอก' : ''), $login->id);

                return $this->noStore($this->successResponse($this->settingsData($login), 'บันทึกแล้ว'));
            }
            ApiController::validateMethod($request, 'GET');

            return $this->noStore($this->successResponse($this->settingsData($login)));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * POST — ดูข้อความที่จะส่ง
     *
     * @param Request $request
     *
     * @return Response
     */
    public function prepare(Request $request)
    {
        return $this->step($request, 'prepare');
    }

    /**
     * POST — ส่งให้ผู้ช่วย
     *
     * @param Request $request
     *
     * @return Response
     */
    public function run(Request $request)
    {
        return $this->step($request, 'run');
    }

    /**
     * @param Request $request
     * @param string $method
     *
     * @return Response
     */
    private function step(Request $request, $method)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);
            $login = $this->user($request);
            if ($login instanceof Response) {
                return $login;
            }
            if ($method === 'run') {
                // ป้องกันการกดซ้ำรัว ๆ: ผู้ใช้หนึ่งคนส่งได้ครั้งละหนึ่งงาน
                $lock = sys_get_temp_dir().'/saraban-ai-'.(int) $login->id.'.lock';
                $handle = @fopen($lock, 'c');
                if ($handle && !flock($handle, LOCK_EX | LOCK_NB)) {
                    fclose($handle);

                    return $this->errorResponse('ผู้ช่วยกำลังทำงานก่อนหน้าอยู่ รอให้เสร็จก่อน', 429);
                }
                @set_time_limit(120);
            }
            $result = Model::$method($login, self::body($request));
            if (isset($handle) && $handle) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
            if ($result['status'] !== 'ok') {
                return $this->errorResponse($result['message'], $result['code']);
            }
            unset($result['status'], $result['code']);

            return $this->noStore($this->successResponse($result));
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param object $login
     *
     * @return array
     */
    private function settingsData($login)
    {
        $provider = Model::provider();

        return [
            'settings' => Model::settings(),
            'connector' => [
                'enabled' => $provider['enabled'],
                'label' => $provider['label'].($provider['model'] !== '' ? ' · '.$provider['model'] : ''),
                'local' => $provider['local']
            ],
            'departments' => \Gcms\Category::init()->toOptions('department'),
            'status' => Model::status($login)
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

<?php
/**
 * @filesource modules/saraban/models/workflow.php
 *
 * ขั้นตอนสารบรรณองค์กร (เฟส 3)
 *
 * ลำดับเริ่มต้น: ร่าง → ส่งตรวจ → เห็นชอบ → อนุมัติ → ออกเลข → ลงนาม → ส่ง → เก็บ
 * ตั้ง "ออกเลขก่อนอนุมัติ" ได้ที่ข้อมูลหน่วยงาน: เห็นชอบ → ออกเลข → อนุมัติ → ลงนาม
 * ทุกขั้นตีกลับให้เจ้าของแก้ได้ (ต้องมีเหตุผล) จนกว่าจะลงนาม หลังลงนามแก้ได้ด้วยการเปิดรุ่นใหม่เท่านั้น
 *
 * สิทธิ์
 * - ผู้ร่าง (can_use_saraban) แก้และส่งได้เฉพาะหนังสือของตัวเองที่เป็นร่างหรือถูกตีกลับ
 * - ผู้ตรวจ ผู้มีอำนาจ สารบรรณ ทำได้เฉพาะหนังสือของแผนกตัวเอง (user_meta department)
 *   ผู้ที่ไม่ได้ระบุแผนกทำได้ทุกแผนก (หน่วยงานเล็กที่ไม่แบ่งแผนก)
 * - ผู้ตรวจเห็นชอบหนังสือของตัวเองไม่ได้ (แยกหน้าที่ผู้ร่างกับผู้ตรวจ)
 * - ผู้ตรวจสอบอ่านได้ทุกฉบับ ไม่มีคำสั่งให้ใช้
 * - หนังสือ "จำกัด" เห็นเฉพาะเจ้าของ ผู้ที่เคยทำงานกับฉบับนั้น ผู้ตรวจสอบ และผู้ดูแล
 * - ร่างที่ยังไม่เคยส่ง เห็นเฉพาะเจ้าของ
 *
 * ทุกการเปลี่ยนขั้นเขียนด้วยเงื่อนไขสถานะเดิม (UPDATE ... WHERE status = <เดิม>)
 * กดซ้ำหรือสองคนกดพร้อมกันจึงเปลี่ยนได้ครั้งเดียว และทุกขั้นบันทึกเหตุการณ์พร้อม SHA-256 ของข้อมูล
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Workflow;

use Gcms\Api as ApiController;
use Saraban\Forms\Model as Forms;

/**
 * ขั้นตอนงาน
 */
class Model
{
    /**
     * บทบาท => สิทธิ์
     */
    const ROLES = [
        'review' => ['permission' => 'saraban_review', 'label' => 'ผู้ตรวจ (เห็นชอบหรือตีกลับ)'],
        'sign' => ['permission' => 'saraban_sign', 'label' => 'ผู้มีอำนาจ (อนุมัติและลงนาม)'],
        'clerk' => ['permission' => 'saraban_clerk', 'label' => 'งานสารบรรณ (ออกเลข ส่ง รับ เก็บ)'],
        'audit' => ['permission' => 'saraban_audit', 'label' => 'ผู้ตรวจสอบ (อ่านอย่างเดียว)']
    ];

    /**
     * สถานะ
     */
    const STATUS = [
        'draft' => 'ร่าง',
        'returned' => 'ตีกลับให้แก้',
        'review' => 'รอผู้ตรวจ',
        'endorsed' => 'เห็นชอบแล้ว',
        'approved' => 'อนุมัติแล้ว',
        'numbered' => 'ออกเลขแล้ว',
        'signed' => 'ลงนามแล้ว',
        'sent' => 'ส่งแล้ว',
        'archived' => 'เก็บแล้ว'
    ];

    /**
     * สถานะที่เจ้าของแก้ข้อมูลได้
     */
    const EDITABLE = ['draft', 'returned'];

    /**
     * สถานะที่ตีกลับได้
     */
    const RETURNABLE = ['review', 'endorsed', 'approved', 'numbered'];

    /**
     * ชื่อคำสั่ง
     */
    const ACTIONS = [
        'submit' => 'ส่งตรวจ',
        'withdraw' => 'ดึงกลับมาแก้',
        'endorse' => 'เห็นชอบ',
        'approve' => 'อนุมัติ',
        'number' => 'ออกเลข',
        'sign' => 'ลงนาม',
        'send' => 'บันทึกการส่ง',
        'archive' => 'เก็บเข้าคลัง',
        'return' => 'ตีกลับ',
        'revise' => 'เปิดรุ่นใหม่เพื่อแก้'
    ];

    /**
     * ช่องทางส่งและรับ
     */
    const CHANNELS = [
        'paper' => 'หนังสือ (ไปรษณีย์หรือนำส่ง)',
        'hand' => 'ส่งด้วยตนเอง',
        'email' => 'ไปรษณีย์อิเล็กทรอนิกส์',
        'esaraban' => 'ระบบสารบรรณอิเล็กทรอนิกส์',
        'fax' => 'โทรสาร',
        'other' => 'อื่น ๆ'
    ];

    /**
     * ลำดับขั้นหลังเห็นชอบ ตามที่หน่วยงานตั้ง
     *
     * @return array
     */
    public static function order()
    {
        $profile = \Saraban\Org\Model::profile();

        return empty($profile['number_first'])
            ? ['review', 'endorsed', 'approved', 'numbered', 'signed', 'sent', 'archived']
            : ['review', 'endorsed', 'numbered', 'approved', 'signed', 'sent', 'archived'];
    }

    /**
     * คำสั่งที่พาไปแต่ละขั้น และบทบาทที่สั่งได้
     */
    const STEP_ACTION = [
        'endorsed' => ['action' => 'endorse', 'role' => 'review'],
        'approved' => ['action' => 'approve', 'role' => 'sign'],
        'numbered' => ['action' => 'number', 'role' => 'clerk'],
        'signed' => ['action' => 'sign', 'role' => 'sign'],
        'sent' => ['action' => 'send', 'role' => 'clerk'],
        'archived' => ['action' => 'archive', 'role' => 'clerk']
    ];

    /**
     * แผนกของผู้ใช้ ('' = ไม่ได้ระบุ)
     *
     * @param object $login
     *
     * @return string
     */
    public static function department($login)
    {
        $metas = isset($login->metas) && is_array($login->metas) ? $login->metas : [];
        $values = isset($metas['department']) ? array_values((array) $metas['department']) : [];

        return isset($values[0]) ? (string) $values[0] : '';
    }

    /**
     * ผู้ดูแลระบบ
     *
     * @param object|null $login
     *
     * @return bool
     */
    public static function isAdmin($login)
    {
        return $login && isset($login->status) && (int) $login->status === 1;
    }

    /**
     * ผู้ใช้มีบทบาทนี้หรือไม่ (ผู้ดูแลมีทุกบทบาท)
     *
     * @param object|null $login
     * @param string $role
     *
     * @return bool
     */
    public static function hasRole($login, $role)
    {
        return $login && isset(self::ROLES[$role]) && ApiController::hasPermission($login, self::ROLES[$role]['permission']);
    }

    /**
     * บทบาทของผู้ใช้
     *
     * @param object|null $login
     *
     * @return array
     */
    public static function roles($login)
    {
        $result = [];
        foreach (array_keys(self::ROLES) as $role) {
            if (self::hasRole($login, $role)) {
                $result[] = $role;
            }
        }

        return $result;
    }

    /**
     * ผู้ใช้ทำงานกับหนังสือของแผนกนี้ได้ในบทบาทนี้หรือไม่
     *
     * @param object $login
     * @param string $role
     * @param string $department
     *
     * @return bool
     */
    public static function covers($login, $role, $department)
    {
        if (!self::hasRole($login, $role)) {
            return false;
        }
        if (self::isAdmin($login) || $role === 'audit') {
            return true;
        }
        $mine = self::department($login);

        return $mine === '' || $mine === (string) $department;
    }

    /**
     * อ่านหนังสือหนึ่งฉบับ (ไม่จำกัดเจ้าของ — ผู้เรียกต้องตรวจด้วย canView)
     *
     * @param int $id
     *
     * @return object|null
     */
    public static function load($id)
    {
        $row = \Kotchasan\DB::create()->first('saraban_document', [['id', (int) $id]]);
        if (!$row) {
            return null;
        }
        $row = (object) (array) $row;
        foreach (['id', 'owner_id', 'revision', 'form_version', 'version_no'] as $name) {
            $row->$name = (int) $row->$name;
        }
        $content = json_decode((string) $row->content, true);
        $row->data = is_array($content) ? $content : [];
        $row->department = (string) $row->department;

        return $row;
    }

    /**
     * ผู้ใช้นี้เคยทำงานกับหนังสือนี้
     *
     * @param int $documentId
     * @param int $userId
     *
     * @return bool
     */
    public static function isParticipant($documentId, $userId)
    {
        return (bool) \Kotchasan\DB::create()->first('saraban_event', [
            ['document_id', (int) $documentId],
            ['actor_id', (int) $userId]
        ], ['id']);
    }

    /**
     * ผู้ใช้เห็นหนังสือนี้ได้หรือไม่
     *
     * @param object|null $login
     * @param object $row
     *
     * @return bool
     */
    public static function canView($login, $row)
    {
        if (!$login || !$row) {
            return false;
        }
        if ((int) $row->owner_id === (int) $login->id || self::isAdmin($login) || self::hasRole($login, 'audit')) {
            return true;
        }
        // ร่าง (รวมที่ดึงกลับหรือเปิดรุ่นใหม่) เป็นงานส่วนตัวของเจ้าของ
        if ($row->status === 'draft') {
            return false;
        }
        if ($row->access === 'restricted') {
            // ลับเฉพาะ: ผู้ที่เคยทำงานกับหนังสือ และผู้ที่ต้องทำขั้นถัดไปของแผนกนั้นเท่านั้น
            if (self::isParticipant($row->id, $login->id)) {
                return true;
            }
            $next = self::next($row->status, $row->doc_type);

            return $next !== null && isset(self::STEP_ACTION[$next]) && self::covers($login, self::STEP_ACTION[$next]['role'], $row->department);
        }
        foreach (['review', 'sign', 'clerk'] as $role) {
            if (self::covers($login, $role, $row->department)) {
                return true;
            }
        }

        return self::isParticipant($row->id, $login->id);
    }

    /**
     * ขั้นถัดจากสถานะนี้ (ข้ามขั้นออกเลขเมื่อแบบนี้ไม่มีทะเบียนเลข)
     *
     * @param string $status
     * @param string $type
     *
     * @return string|null
     */
    public static function next($status, $type)
    {
        $order = self::order();
        $index = array_search($status, $order, true);
        if ($index === false || !isset($order[$index + 1])) {
            return null;
        }
        $next = $order[$index + 1];
        if ($next === 'numbered' && \Saraban\Numbers\Model::registerFor($type) === null) {
            return isset($order[$index + 2]) ? $order[$index + 2] : null;
        }

        return $next;
    }

    /**
     * คำสั่งที่ผู้ใช้ทำกับหนังสือนี้ได้ตอนนี้
     *
     * @param object $login
     * @param object $row
     *
     * @return array รายชื่อคำสั่ง
     */
    public static function allowed($login, $row)
    {
        if (!self::canView($login, $row)) {
            return [];
        }
        $owner = (int) $row->owner_id === (int) $login->id;
        $result = [];
        if ($owner && in_array($row->status, self::EDITABLE, true)) {
            $result[] = 'submit';
        }
        if ($owner && $row->status === 'review') {
            $result[] = 'withdraw';
        }
        $next = self::next($row->status, $row->doc_type);
        if ($next !== null && isset(self::STEP_ACTION[$next])) {
            $step = self::STEP_ACTION[$next];
            if (self::covers($login, $step['role'], $row->department)) {
                // ผู้ร่างเห็นชอบหนังสือของตัวเองไม่ได้
                if (!($step['action'] === 'endorse' && $owner && !self::isAdmin($login))) {
                    $result[] = $step['action'];
                }
            }
        }
        if (in_array($row->status, self::RETURNABLE, true)) {
            foreach (['review', 'sign', 'clerk'] as $role) {
                if (self::covers($login, $role, $row->department)) {
                    $result[] = 'return';
                    break;
                }
            }
        }
        if (in_array($row->status, ['signed', 'sent', 'archived'], true) && ($owner || self::covers($login, 'clerk', $row->department))) {
            $result[] = 'revise';
        }
        // บันทึกการส่งเพิ่ม (ส่งหลายผู้รับ) ทำได้ตลอดหลังลงนาม
        if (in_array($row->status, ['sent', 'archived'], true) && self::covers($login, 'clerk', $row->department) && !in_array('send', $result, true)) {
            $result[] = 'send';
        }

        return array_values(array_unique($result));
    }

    /**
     * ตั้งชั้นการเข้าถึง (เจ้าของ ขณะยังแก้ได้)
     * normal = ผู้มีบทบาทของแผนกเห็น, restricted = เฉพาะผู้ทำงานกับหนังสือและผู้ทำขั้นถัดไป
     *
     * @param object $login
     * @param int $id
     * @param string $access
     *
     * @return array
     */
    public static function setAccess($login, $id, $access)
    {
        if (!in_array($access, ['normal', 'restricted'], true)) {
            return self::fail(422, 'ไม่รู้จักชั้นการเข้าถึงนี้');
        }
        $row = self::load($id);
        if (!$row || (int) $row->owner_id !== (int) $login->id) {
            return self::fail(404, 'ไม่พบเอกสาร หรือคุณไม่ใช่เจ้าของเอกสารนี้');
        }
        if (!in_array($row->status, self::EDITABLE, true)) {
            return self::fail(409, 'เปลี่ยนชั้นการเข้าถึงได้เฉพาะตอนเป็นร่างหรือถูกส่งคืน');
        }
        \Kotchasan\DB::create()->update('saraban_document', [['id', $row->id], ['owner_id', (int) $login->id]], ['access' => $access]);

        return ['status' => 'ok', 'code' => 200, 'message' => $access === 'restricted' ? 'ตั้งเป็นลับเฉพาะแล้ว' : 'ตั้งเป็นปกติแล้ว', 'access' => $access];
    }

    /**
     * SHA-256 ของข้อมูลหนังสือ
     *
     * @param object $row
     *
     * @return string
     */
    public static function contentHash($row)
    {
        return hash('sha256', (string) $row->content);
    }

    /**
     * สั่งงาน
     *
     * @param object $login
     * @param int $id
     * @param string $action
     * @param array $input reason, expected_status, content_hash (ลงนาม), dispatch (ส่ง), request_key (ออกเลข)
     *
     * @return array ['status' => ok|error, 'code' => http, 'message' => ..., 'document' => แถวล่าสุด]
     */
    public static function act($login, $id, $action, $input = [])
    {
        $row = self::load($id);
        if (!$row || !self::canView($login, $row)) {
            return self::fail(404, 'ไม่พบหนังสือ หรือคุณไม่มีสิทธิ์เห็นหนังสือนี้');
        }
        if (!isset(self::ACTIONS[$action])) {
            return self::fail(400, 'ไม่รู้จักคำสั่งนี้');
        }
        $expected = isset($input['expected_status']) ? (string) $input['expected_status'] : '';
        if ($expected !== '' && $expected !== $row->status) {
            return self::fail(409, 'หนังสือนี้เปลี่ยนเป็น "'.self::STATUS[$row->status].'" แล้ว กรุณาเปิดใหม่');
        }
        if (!in_array($action, self::allowed($login, $row), true)) {
            return self::fail(403, 'คุณ'.self::ACTIONS[$action].'หนังสือนี้ในขั้น "'.self::STATUS[$row->status].'" ไม่ได้');
        }
        $reason = isset($input['reason']) ? trim(preg_replace('/\s+/u', ' ', (string) $input['reason'])) : '';
        $reason = mb_substr($reason, 0, 500);
        if (in_array($action, ['return', 'revise'], true) && mb_strlen($reason) < 3) {
            return self::fail(422, 'กรุณาระบุเหตุผล');
        }
        switch ($action) {
            case 'submit':
                return self::submit($login, $row, $reason);
            case 'withdraw':
                return self::move($login, $row, 'draft', $action, $reason);
            case 'return':
                return self::move($login, $row, 'returned', $action, $reason);
            case 'endorse':
            case 'approve':
            case 'archive':
                return self::move($login, $row, self::next($row->status, $row->doc_type), $action, $reason);
            case 'number':
                return self::number($login, $row, $reason, isset($input['request_key']) ? (string) $input['request_key'] : '');
            case 'sign':
                return self::sign($login, $row, $reason, isset($input['content_hash']) ? (string) $input['content_hash'] : '');
            case 'send':
                return self::send($login, $row, isset($input['dispatch']) && is_array($input['dispatch']) ? $input['dispatch'] : []);
            case 'revise':
                return self::revise($login, $row, $reason);
        }

        return self::fail(400, 'ไม่รู้จักคำสั่งนี้');
    }

    /**
     * ส่งตรวจ: ข้อมูลต้องครบเท่ากับที่ส่งออกได้ เก็บสำเนาข้อมูลชุดที่ส่ง
     *
     * @param object $login
     * @param object $row
     * @param string $reason
     *
     * @return array
     */
    private static function submit($login, $row, $reason)
    {
        if (!Forms::supportsVersion($row->doc_type, $row->form_version)) {
            return self::fail(409, 'หนังสือนี้สร้างจากแบบรุ่นที่ระบบนี้ยังไม่รู้จัก');
        }
        $data = Forms::sanitize($row->doc_type, array_merge(Forms::defaults($row->doc_type), $row->data));
        $check = Forms::validate($row->doc_type, $data);
        if (!empty($check['errors'])) {
            return self::fail(422, 'ข้อมูลยังไม่ครบ: '.implode(' ', array_map(function ($item) {
                return $item['message'];
            }, $check['errors'])));
        }
        $department = $row->department !== '' ? $row->department : self::department($login);
        $db = \Kotchasan\DB::create();
        $hash = self::contentHash($row);
        if (!$db->first('saraban_version', [['document_id', $row->id], ['revision', $row->revision]], ['id'])) {
            $db->insert('saraban_version', [
                'document_id' => $row->id,
                'version_no' => $row->version_no,
                'revision' => $row->revision,
                'content' => $row->content,
                'content_hash' => $hash,
                'created_by' => (int) $login->id,
                'created_at' => date('Y-m-d H:i:s')
            ]);
        }

        return self::move($login, $row, 'review', 'submit', $reason, ['department' => $department]);
    }

    /**
     * ออกเลขจากทะเบียน (ถ้าเจ้าของออกไว้แล้วใช้เลขเดิม)
     *
     * @param object $login
     * @param object $row
     * @param string $reason
     * @param string $requestKey
     *
     * @return array
     */
    private static function number($login, $row, $reason, $requestKey)
    {
        $number = \Saraban\Numbers\Model::forDocument($row->id);
        $issued = false;
        if (!$number) {
            $data = Forms::sanitize($row->doc_type, array_merge(Forms::defaults($row->doc_type), $row->data));
            $result = \Saraban\Numbers\Model::issue($row->owner_id, $row->id, $row->doc_type, $data, \Saraban\Numbers\Model::currentYear(), $requestKey);
            if ($result['status'] === 'error') {
                return self::fail(422, $result['message']);
            }
            $number = $result['number'];
            $issued = $result['status'] === 'issued';
        }
        $extra = [];
        if (!isset($row->data['doc_no']) || $row->data['doc_no'] !== $number['doc_no']) {
            $data = $row->data;
            $data['doc_no'] = $number['doc_no'];
            $extra = [
                'content' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'doc_no' => mb_substr($number['doc_no'], 0, 100),
                'revision' => $row->revision + 1
            ];
        }
        $reason = trim(($issued ? 'ออกเลข ' : 'ใช้เลข ').$number['doc_no'].' '.$reason);

        return self::move($login, $row, self::next($row->status, $row->doc_type), 'number', $reason, $extra);
    }

    /**
     * ลงนาม: ผู้มีอำนาจยืนยันข้อมูลชุดที่เห็นใน PDF (content_hash ต้องตรง)
     * ระบบสร้าง PDF ฉบับจริง เก็บพร้อม SHA-256 แล้วจึงเปลี่ยนสถานะ
     *
     * @param object $login
     * @param object $row
     * @param string $reason
     * @param string $confirmHash
     *
     * @return array
     */
    private static function sign($login, $row, $reason, $confirmHash)
    {
        $hash = self::contentHash($row);
        if (!hash_equals($hash, $confirmHash)) {
            return self::fail(409, 'ข้อมูลหนังสือเปลี่ยนจากฉบับที่คุณเปิดดู กรุณาเปิด PDF ตรวจอีกครั้งก่อนลงนาม');
        }
        $data = Forms::sanitize($row->doc_type, array_merge(Forms::defaults($row->doc_type), $row->data));
        $check = Forms::validate($row->doc_type, $data);
        if (!empty($check['errors'])) {
            return self::fail(422, 'ข้อมูลยังไม่ครบ ลงนามไม่ได้');
        }
        if (\Saraban\Numbers\Model::registerFor($row->doc_type) !== null && trim((string) ($data['doc_no'] ?? '')) === '') {
            return self::fail(422, 'หนังสือยังไม่มีเลขที่ ต้องออกเลขก่อนลงนาม');
        }
        try {
            $pdf = self::renderPdf($row, $data);
        } catch (\RuntimeException $e) {
            return self::fail(503, $e->getMessage());
        }
        // เก็บไฟล์ก่อนเปลี่ยนสถานะ ถ้าเก็บไม่ได้หนังสือยังรอลงนามเหมือนเดิม
        try {
            $file = \Saraban\Files\Model::storeContent($pdf, [
                'document_id' => $row->id,
                'kind' => 'signed',
                'version_no' => $row->version_no,
                'name' => self::fileBase($row, $data).'.pdf',
                'mime' => 'application/pdf'
            ], (int) $login->id);
        } catch (\RuntimeException $e) {
            return self::fail(503, $e->getMessage());
        }
        $result = self::move($login, $row, 'signed', 'sign', trim('ไฟล์ '.$file['name'].' SHA-256 '.$file['sha256'].' '.$reason));
        if ($result['status'] !== 'ok') {
            // มีผู้อื่นเปลี่ยนสถานะไปก่อน ไฟล์นี้ไม่ใช่ฉบับลงนาม
            \Saraban\Files\Model::discard($file['id']);

            return $result;
        }
        $result['file'] = $file;

        return $result;
    }

    /**
     * PDF ของหนังสือ
     *
     * @param object $row
     * @param array $data
     *
     * @throws \RuntimeException
     *
     * @return string
     */
    public static function renderPdf($row, $data)
    {
        $layout = \Saraban\Layout\Model::build($row->doc_type, $data);
        $docx = \Saraban\Docx\Model::render($layout, ['title' => $row->title, 'author' => ''], \Saraban\Assets\Model::garudaPath());

        return \Saraban\Pdf\Model::convert($docx);
    }

    /**
     * ชื่อไฟล์จากชนิดและเลขที่
     *
     * @param object $row
     * @param array $data
     *
     * @return string
     */
    public static function fileBase($row, $data)
    {
        $no = trim((string) ($data['doc_no'] ?? ''));
        $name = $row->doc_type.'-'.($no !== '' ? $no : $row->id).'-v'.$row->version_no;

        return preg_replace('/[\\\\\/:*?"<>|\s]+/u', '-', $name);
    }

    /**
     * บันทึกการส่ง ครั้งแรกเปลี่ยนสถานะเป็นส่งแล้ว
     *
     * @param object $login
     * @param object $row
     * @param array $input channel, recipient, reference, sent_at
     *
     * @return array
     */
    private static function send($login, $row, $input)
    {
        $channel = isset($input['channel']) && isset(self::CHANNELS[$input['channel']]) ? $input['channel'] : '';
        $recipient = isset($input['recipient']) ? trim(preg_replace('/\s+/u', ' ', (string) $input['recipient'])) : '';
        $reference = isset($input['reference']) ? trim(preg_replace('/\s+/u', ' ', (string) $input['reference'])) : '';
        if ($channel === '') {
            return self::fail(422, 'กรุณาเลือกช่องทางส่ง');
        }
        if ($recipient === '') {
            return self::fail(422, 'กรุณาระบุผู้รับ');
        }
        $sentAt = self::dateTime(isset($input['sent_at']) ? $input['sent_at'] : '');
        if ($sentAt === null) {
            return self::fail(422, 'วันเวลาที่ส่งไม่ถูกต้อง');
        }
        $reason = self::CHANNELS[$channel].' ถึง '.$recipient.($reference !== '' ? ' หลักฐาน '.$reference : '');
        if ($row->status === 'signed') {
            $result = self::move($login, $row, 'sent', 'send', $reason);
            if ($result['status'] !== 'ok') {
                return $result;
            }
        } else {
            self::event($row, 'send', $row->status, $row->status, $login->id, $reason);
            $result = ['status' => 'ok', 'code' => 200, 'message' => 'บันทึกการส่งแล้ว', 'document' => self::load($row->id)];
        }
        $now = date('Y-m-d H:i:s');
        $result['dispatch_id'] = (int) \Kotchasan\DB::create()->insert('saraban_dispatch', [
            'document_id' => $row->id,
            'version_no' => $row->version_no,
            'sent_at' => $sentAt,
            'channel' => $channel,
            'recipient' => mb_substr($recipient, 0, 255),
            'reference' => mb_substr($reference, 0, 255),
            'ack_note' => '',
            'created_by' => (int) $login->id,
            'created_at' => $now
        ]);

        return $result;
    }

    /**
     * บันทึกการตอบรับของการส่งครั้งหนึ่ง
     *
     * @param object $login
     * @param int $dispatchId
     * @param string $note
     * @param string $at
     *
     * @return array
     */
    public static function acknowledge($login, $dispatchId, $note, $at = '')
    {
        $db = \Kotchasan\DB::create();
        $dispatch = $db->first('saraban_dispatch', [['id', (int) $dispatchId]]);
        $row = $dispatch ? self::load($dispatch->document_id) : null;
        if (!$row || !self::canView($login, $row)) {
            return self::fail(404, 'ไม่พบการส่งนี้');
        }
        if (!self::covers($login, 'clerk', $row->department)) {
            return self::fail(403, 'บันทึกการตอบรับได้เฉพาะงานสารบรรณ');
        }
        $when = self::dateTime($at);
        if ($when === null) {
            return self::fail(422, 'วันเวลาที่ตอบรับไม่ถูกต้อง');
        }
        $note = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $note)), 0, 255);
        $db->update('saraban_dispatch', [['id', (int) $dispatchId]], ['acknowledged_at' => $when, 'ack_note' => $note]);
        self::event($row, 'acknowledge', $row->status, $row->status, $login->id, 'ตอบรับจาก '.$dispatch->recipient.($note !== '' ? ': '.$note : ''));

        return ['status' => 'ok', 'code' => 200, 'message' => 'บันทึกการตอบรับแล้ว', 'document' => $row];
    }

    /**
     * เปิดรุ่นใหม่หลังลงนาม ไฟล์และเหตุการณ์ของรุ่นเดิมยังอยู่
     *
     * @param object $login
     * @param object $row
     * @param string $reason
     *
     * @return array
     */
    private static function revise($login, $row, $reason)
    {
        return self::move($login, $row, 'draft', 'revise', $reason, ['version_no' => $row->version_no + 1]);
    }

    /**
     * เปลี่ยนสถานะแบบมีเงื่อนไขสถานะเดิม และบันทึกเหตุการณ์
     *
     * @param object $login
     * @param object $row
     * @param string|null $to
     * @param string $action
     * @param string $reason
     * @param array $extra คอลัมน์อื่นที่เปลี่ยนพร้อมกัน
     *
     * @return array
     */
    private static function move($login, $row, $to, $action, $reason, $extra = [])
    {
        if ($to === null) {
            return self::fail(409, 'หนังสือนี้อยู่ขั้นสุดท้ายแล้ว');
        }
        $now = date('Y-m-d H:i:s');
        $update = array_merge(['status' => $to, 'status_at' => $now], $extra);
        $affected = \Kotchasan\DB::create()->update('saraban_document', [
            ['id', $row->id],
            ['status', $row->status],
            ['revision', $row->revision]
        ], $update);
        if ($affected < 1) {
            $current = self::load($row->id);

            return self::fail(409, $current ? 'หนังสือนี้เปลี่ยนเป็น "'.self::STATUS[$current->status].'" แล้ว กรุณาเปิดใหม่' : 'ไม่พบหนังสือ');
        }
        $after = self::load($row->id);
        self::event($after, $action, $row->status, $to, $login->id, $reason);
        \Index\Log\Model::add($row->id, 'saraban', 'Status', self::ACTIONS[$action].': '.mb_substr($row->title, 0, 100), $login->id);

        return [
            'status' => 'ok',
            'code' => 200,
            'message' => self::ACTIONS[$action].'แล้ว',
            'document' => $after
        ];
    }

    /**
     * บันทึกเหตุการณ์ของหนังสือ
     *
     * @param object $row
     * @param string $action
     * @param string $from
     * @param string $to
     * @param int $actorId
     * @param string $reason
     */
    public static function event($row, $action, $from, $to, $actorId, $reason = '')
    {
        \Kotchasan\DB::create()->insert('saraban_event', [
            'document_id' => (int) $row->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'version_no' => (int) $row->version_no,
            'revision' => (int) $row->revision,
            'content_hash' => self::contentHash($row),
            'actor_id' => (int) $actorId,
            'reason' => mb_substr((string) $reason, 0, 500),
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * ประวัติของหนังสือ
     *
     * @param int $documentId
     *
     * @return array
     */
    public static function history($documentId)
    {
        $rows = \Kotchasan\Model::createQuery()
            ->select('E.id', 'E.action', 'E.from_status', 'E.to_status', 'E.version_no', 'E.revision', 'E.content_hash', 'E.reason', 'E.created_at', 'E.actor_id', 'U.name actor_name')
            ->from('saraban_event E')
            ->join('user U', ['U.id', 'E.actor_id'], 'LEFT')
            ->where([['E.document_id', (int) $documentId]])
            ->orderBy('E.id')
            ->fetchAll();
        $labels = self::ACTIONS + ['acknowledge' => 'บันทึกการตอบรับ', 'attach' => 'แนบไฟล์', 'detach' => 'ลบไฟล์แนบ'];
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => (int) $row->id,
                'action' => $row->action,
                'label' => isset($labels[$row->action]) ? $labels[$row->action] : $row->action,
                'from' => $row->from_status,
                'to' => $row->to_status,
                'to_label' => isset(self::STATUS[$row->to_status]) ? self::STATUS[$row->to_status] : '',
                'version_no' => (int) $row->version_no,
                'revision' => (int) $row->revision,
                'content_hash' => $row->content_hash,
                'reason' => $row->reason,
                'actor' => (string) $row->actor_name,
                'at' => $row->created_at
            ];
        }

        return $result;
    }

    /**
     * เหตุผลการส่งคืนครั้งล่าสุด (เฉพาะเมื่อหนังสืออยู่ในสถานะส่งคืน)
     *
     * @param int $documentId
     *
     * @return array|null ['reason', 'actor', 'at']
     */
    public static function lastReturn($documentId)
    {
        $row = self::load($documentId);
        if (!$row || $row->status !== 'returned') {
            return null;
        }
        foreach (array_reverse(self::history($documentId)) as $event) {
            if ($event['action'] === 'return') {
                return ['reason' => $event['reason'], 'actor' => $event['actor'], 'at' => $event['at']];
            }
        }

        return null;
    }

    /**
     * การส่งของหนังสือ
     *
     * @param int $documentId
     *
     * @return array
     */
    public static function dispatches($documentId)
    {
        $rows = \Kotchasan\Model::createQuery()
            ->select('D.*', 'U.name sender_name')
            ->from('saraban_dispatch D')
            ->join('user U', ['U.id', 'D.created_by'], 'LEFT')
            ->where([['D.document_id', (int) $documentId]])
            ->orderBy('D.id')
            ->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => (int) $row->id,
                'version_no' => (int) $row->version_no,
                'sent_at' => $row->sent_at,
                'channel' => $row->channel,
                'channel_label' => isset(self::CHANNELS[$row->channel]) ? self::CHANNELS[$row->channel] : $row->channel,
                'recipient' => $row->recipient,
                'reference' => $row->reference,
                'acknowledged_at' => $row->acknowledged_at,
                'ack_note' => $row->ack_note,
                'by' => (string) $row->sender_name
            ];
        }

        return $result;
    }

    /**
     * ไล่ประวัติว่าครบและต่อเนื่องหรือไม่
     * - ทุกเหตุการณ์ที่เปลี่ยนขั้น from ต้องตรงกับ to ของเหตุการณ์ก่อนหน้า (เริ่มจาก draft)
     * - สถานะสุดท้ายต้องตรงกับสถานะปัจจุบันของหนังสือ
     * - ไฟล์ฉบับลงนามทุกไฟล์ต้องตรงกับ SHA-256 ที่บันทึก
     *
     * @param object $row
     *
     * @return array ['ok' => bool, 'problems' => [...], 'files' => [...]]
     */
    public static function verify($row)
    {
        $problems = [];
        $status = 'draft';
        foreach (self::history($row->id) as $event) {
            if ($event['from'] === $event['to']) {
                continue;
            }
            if ($event['from'] !== $status) {
                $problems[] = 'เหตุการณ์ '.$event['label'].' วันที่ '.$event['at'].' เริ่มจาก "'.(self::STATUS[$event['from']] ?? $event['from']).'" แต่ขั้นก่อนหน้าคือ "'.(self::STATUS[$status] ?? $status).'"';
            }
            $status = $event['to'];
        }
        if ($status !== $row->status) {
            $problems[] = 'สถานะปัจจุบัน "'.self::STATUS[$row->status].'" ไม่ตรงกับประวัติ "'.(self::STATUS[$status] ?? $status).'"';
        }
        $files = [];
        foreach (\Saraban\Files\Model::listFor('document_id', $row->id, true) as $file) {
            $check = \Saraban\Files\Model::verify($file['id']);
            $files[] = ['id' => $file['id'], 'name' => $file['name'], 'kind' => $file['kind'], 'ok' => $check['ok'], 'message' => $check['message']];
            if (!$check['ok'] && $file['removed_at'] === null) {
                $problems[] = $file['name'].': '.$check['message'];
            }
        }

        return ['ok' => empty($problems), 'problems' => $problems, 'files' => $files];
    }

    /**
     * งานที่รอผู้ใช้ แยกตามกลุ่ม
     *
     * @param object $login
     *
     * @return array
     */
    public static function queue($login)
    {
        $groups = [];
        $mine = self::documents($login, ['owner' => true, 'status' => ['returned', 'review', 'endorsed', 'approved', 'numbered']]);
        $groups[] = ['key' => 'mine', 'label' => 'หนังสือของฉันที่อยู่ในขั้นตอน', 'items' => $mine];
        $active = self::documents($login, ['status' => ['review', 'endorsed', 'approved', 'numbered', 'signed', 'sent']]);
        foreach (self::STEP_ACTION as $step) {
            if (!self::hasRole($login, $step['role'])) {
                continue;
            }
            $items = array_values(array_filter($active, function ($item) use ($step) {
                // หลังส่งแล้วบันทึกการส่งเพิ่มได้ แต่ไม่ใช่งานค้าง
                return in_array($step['action'], $item['actions'], true) && ($step['action'] !== 'send' || $item['status'] === 'signed');
            }));
            $groups[] = ['key' => $step['action'], 'label' => 'รอ'.self::ACTIONS[$step['action']], 'items' => $items];
        }
        if (self::hasRole($login, 'clerk') || \Saraban\Init\Controller::canUse($login)) {
            $groups[] = ['key' => 'incoming', 'label' => 'หนังสือรับที่มอบหมายให้ฉัน', 'items' => \Saraban\Incoming\Model::assignedTo($login)];
        }
        $counts = [];
        foreach ($groups as $group) {
            $counts[$group['key']] = count($group['items']);
        }

        return ['groups' => $groups, 'counts' => $counts, 'roles' => self::roles($login)];
    }

    /**
     * รายการหนังสือที่ผู้ใช้เห็นได้ พร้อมคำสั่งที่ทำได้
     *
     * @param object $login
     * @param array $filter owner (bool) status (array) search (string) year (int พ.ศ.) limit (int)
     *
     * @return array
     */
    public static function documents($login, $filter = [])
    {
        $where = [];
        if (!empty($filter['owner'])) {
            $where[] = ['D.owner_id', (int) $login->id];
        }
        if (!empty($filter['status'])) {
            $where[] = ['D.status', (array) $filter['status']];
        } else {
            $where[] = ['D.status', '!=', 'draft'];
        }
        $wide = self::isAdmin($login) || self::hasRole($login, 'audit');
        if (empty($filter['owner']) && !$wide) {
            $dept = self::department($login);
            $staff = self::hasRole($login, 'review') || self::hasRole($login, 'sign') || self::hasRole($login, 'clerk');
            if (!$staff) {
                $where[] = ['D.owner_id', (int) $login->id];
            } elseif ($dept !== '') {
                $where[] = ['D.department', $dept];
            }
        }
        if (!empty($filter['year'])) {
            $year = (int) $filter['year'] - 543;
            $where[] = ['D.doc_date', '>=', $year.'-01-01'];
            $where[] = ['D.doc_date', '<=', $year.'-12-31'];
        }
        $query = \Kotchasan\Model::createQuery()
            ->select('D.id', 'D.owner_id', 'D.doc_type', 'D.title', 'D.doc_no', 'D.doc_date', 'D.status', 'D.status_at', 'D.department', 'D.access', 'D.version_no', 'D.revision', 'D.form_version', 'D.content', 'D.updated_at', 'U.name owner_name')
            ->from('saraban_document D')
            ->join('user U', ['U.id', 'D.owner_id'], 'LEFT')
            ->where($where)
            ->orderBy('D.status_at', 'DESC')
            ->orderBy('D.id', 'DESC')
            ->limit(isset($filter['limit']) ? max(1, (int) $filter['limit']) : 200);
        if (!empty($filter['search'])) {
            $search = '%'.$filter['search'].'%';
            $query->where([['D.title', 'LIKE', $search], ['D.doc_no', 'LIKE', $search]], 'OR');
        }
        $result = [];
        foreach ($query->fetchAll() as $row) {
            $row = (object) (array) $row;
            foreach (['id', 'owner_id', 'revision', 'form_version', 'version_no'] as $name) {
                $row->$name = (int) $row->$name;
            }
            $row->department = (string) $row->department;
            $row->data = [];
            if (!self::canView($login, $row)) {
                continue;
            }
            $form = Forms::get($row->doc_type);
            $result[] = [
                'id' => $row->id,
                'type' => $row->doc_type,
                'type_label' => $form ? $form['label'] : $row->doc_type,
                'title' => $row->title,
                'doc_no' => $row->doc_no,
                'doc_date' => $row->doc_date,
                'status' => $row->status,
                'status_label' => self::STATUS[$row->status] ?? $row->status,
                'status_at' => $row->status_at,
                'owner' => (string) $row->owner_name,
                'version_no' => $row->version_no,
                'access' => $row->access,
                'actions' => self::allowed($login, $row)
            ];
        }

        return $result;
    }

    /**
     * วันเวลาที่ผู้ใช้ส่งมา ('' = ตอนนี้)
     *
     * @param mixed $value
     *
     * @return string|null
     */
    public static function dateTime($value)
    {
        $value = trim(str_replace('T', ' ', (string) $value));
        if ($value === '') {
            return date('Y-m-d H:i:s');
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /**
     * @param int $code
     * @param string $message
     *
     * @return array
     */
    private static function fail($code, $message)
    {
        return ['status' => 'error', 'code' => $code, 'message' => $message];
    }
}

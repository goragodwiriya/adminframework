<?php
/**
 * @filesource modules/saraban/models/incoming.php
 *
 * ทะเบียนหนังสือรับ (เฟส 3)
 *
 * - งานสารบรรณลงรับ: วันเวลารับ ช่องทาง ผู้ส่ง ที่ของหนังสือ ลงวันที่ เรื่อง ความเร่งด่วน
 * - เลขรับนับแยกแผนกและปี พ.ศ. ของวันที่รับ (saraban_counter register = receive) ในธุรกรรมเดียวกับการบันทึก
 * - กันรับซ้ำ: ผู้ส่งและที่ของหนังสือ (และลงวันที่ถ้ามี) ตรงกับฉบับที่รับแล้ว ต้องยืนยันก่อนจึงรับซ้ำได้
 *   ส่งคำขอซ้ำด้วย request_key เดิม (เครือข่ายขาดแล้วกดใหม่) ได้เลขรับเดิม
 * - มอบหมายผู้รับผิดชอบพร้อมกำหนดตอบ ผู้รับมอบหมายปิดงานโดยผูกหนังสือตอบกลับได้
 * - ทุกการกระทำบันทึกใน saraban_event (incoming_id)
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Incoming;

use Saraban\Workflow\Model as Workflow;

/**
 * ทะเบียนรับ
 */
class Model
{
    /**
     * ความเร่งด่วน
     */
    const URGENCY = [
        'normal' => 'ปกติ',
        'urgent' => 'ด่วน',
        'very_urgent' => 'ด่วนมาก',
        'most_urgent' => 'ด่วนที่สุด'
    ];

    /**
     * สถานะ
     */
    const STATUS = [
        'received' => 'รับแล้ว รอมอบหมาย',
        'assigned' => 'มอบหมายแล้ว',
        'done' => 'ดำเนินการแล้ว',
        'cancelled' => 'ยกเลิก'
    ];

    /**
     * ลงรับ
     *
     * @param object $login
     * @param array $input
     *
     * @return array ['status' => ok|duplicate|error, 'code', 'message', 'item', 'duplicates']
     */
    public static function receive($login, $input)
    {
        if (!Workflow::hasRole($login, 'clerk')) {
            return self::fail(403, 'ลงรับได้เฉพาะงานสารบรรณ');
        }
        $key = isset($input['request_key']) ? preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $input['request_key']) : '';
        $key = substr($key, 0, 64);
        if ($key !== '') {
            $existing = \Kotchasan\DB::create()->first('saraban_incoming', [['request_key', $key]]);
            if ($existing) {
                if ((int) $existing->created_by !== (int) $login->id) {
                    return self::fail(409, 'รหัสคำขอนี้ถูกใช้แล้ว');
                }

                return ['status' => 'ok', 'code' => 200, 'message' => 'ลงรับไว้แล้ว เลขรับ '.$existing->receive_no, 'item' => self::item($existing), 'existing' => true];
            }
        } else {
            $key = bin2hex(random_bytes(16));
        }
        $clean = self::clean($input);
        if (isset($clean['error'])) {
            return self::fail(422, $clean['error']);
        }
        $department = Workflow::department($login);
        $duplicates = self::duplicates($clean, $department);
        if (!empty($duplicates) && empty($input['allow_duplicate'])) {
            return [
                'status' => 'duplicate',
                'code' => 409,
                'message' => 'หนังสือนี้อาจรับไว้แล้ว: '.implode(', ', array_map(function ($item) {
                    return 'เลขรับ '.$item['receive_no'].' ('.$item['received_at'].')';
                }, $duplicates)).' ถ้าเป็นคนละฉบับให้ยืนยันรับซ้ำ',
                'duplicates' => $duplicates
            ];
        }
        $year = (int) substr($clean['received_at'], 0, 4) + 543;
        $db = \Kotchasan\DB::create();
        $where = [['register', 'receive'], ['unit', $department], ['year', $year]];
        $now = date('Y-m-d H:i:s');
        if (!$db->first('saraban_counter', $where, ['last_no'])) {
            try {
                $db->insert('saraban_counter', ['register' => 'receive', 'unit' => $department, 'year' => $year, 'last_no' => 0, 'updated_at' => $now]);
            } catch (\Throwable $e) {
                if (!$db->first('saraban_counter', $where, ['last_no'])) {
                    throw $e;
                }
            }
        }
        $db->beginTransaction();
        try {
            $db->update('saraban_counter', $where, [
                'last_no' => \Kotchasan\Database\Sql::raw('last_no + 1'),
                'updated_at' => $now
            ]);
            $seq = (int) $db->value('saraban_counter', 'last_no', $where);
            $row = $clean + [
                'department' => $department,
                'year' => $year,
                'seq' => $seq,
                'receive_no' => $seq.'/'.$year,
                'status' => 'received',
                'request_key' => $key,
                'created_by' => (int) $login->id,
                'created_at' => $now,
                'updated_at' => $now
            ];
            $id = (int) $db->insert('saraban_incoming', $row);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            $existing = $db->first('saraban_incoming', [['request_key', $key]]);
            if ($existing && (int) $existing->created_by === (int) $login->id) {
                return ['status' => 'ok', 'code' => 200, 'message' => 'ลงรับไว้แล้ว เลขรับ '.$existing->receive_no, 'item' => self::item($existing), 'existing' => true];
            }
            throw $e;
        }
        $item = self::find($id);
        self::event($id, 'receive', '', 'received', $login->id, 'ลงรับเลข '.$item['receive_no'].(empty($duplicates) ? '' : ' (ยืนยันรับซ้ำกับเลขรับ '.implode(', ', array_column($duplicates, 'receive_no')).')'));

        return ['status' => 'ok', 'code' => 200, 'message' => 'ลงรับแล้ว เลขรับ '.$item['receive_no'], 'item' => $item];
    }

    /**
     * ตรวจและจัดข้อมูลที่กรอก
     *
     * @param array $input
     *
     * @return array
     */
    private static function clean($input)
    {
        $text = function ($name, $max) use ($input) {
            $value = isset($input[$name]) && is_scalar($input[$name]) ? (string) $input[$name] : '';
            $value = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value)));

            return mb_substr($value, 0, $max);
        };
        $row = [
            'channel' => isset($input['channel']) && isset(Workflow::CHANNELS[$input['channel']]) ? $input['channel'] : '',
            'sender' => $text('sender', 255),
            'ref_no' => $text('ref_no', 100),
            'subject' => $text('subject', 255),
            'recipient' => $text('recipient', 255),
            'urgency' => isset($input['urgency']) && isset(self::URGENCY[$input['urgency']]) ? $input['urgency'] : 'normal',
            'access' => isset($input['access']) && $input['access'] === 'restricted' ? 'restricted' : 'normal',
            'note' => $text('note', 1000)
        ];
        if ($row['channel'] === '') {
            return ['error' => 'กรุณาเลือกช่องทางที่รับ'];
        }
        if ($row['sender'] === '') {
            return ['error' => 'กรุณาระบุผู้ส่งหรือส่วนราชการเจ้าของหนังสือ'];
        }
        if ($row['subject'] === '') {
            return ['error' => 'กรุณาระบุเรื่อง'];
        }
        $received = Workflow::dateTime(isset($input['received_at']) ? $input['received_at'] : '');
        if ($received === null) {
            return ['error' => 'วันเวลาที่รับไม่ถูกต้อง'];
        }
        if ($received > date('Y-m-d H:i:s', time() + 300)) {
            return ['error' => 'วันเวลาที่รับอยู่ในอนาคต'];
        }
        $row['received_at'] = $received;
        foreach (['ref_date' => 'ลงวันที่ของหนังสือ', 'due_date' => 'กำหนดตอบ'] as $name => $label) {
            $value = isset($input[$name]) ? trim((string) $input[$name]) : '';
            if ($value === '') {
                $row[$name] = null;
                continue;
            }
            $date = \DateTime::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) {
                return ['error' => $label.'ไม่ถูกต้อง'];
            }
            $row[$name] = $value;
        }

        return $row;
    }

    /**
     * ฉบับที่อาจเป็นฉบับเดียวกัน (ผู้ส่ง + ที่ + ลงวันที่) ในแผนกเดียวกัน
     *
     * @param array $clean
     * @param string $department
     *
     * @return array
     */
    public static function duplicates($clean, $department)
    {
        if ($clean['ref_no'] === '') {
            return [];
        }
        $rows = \Kotchasan\Model::createQuery()
            ->select('id', 'receive_no', 'received_at', 'sender', 'ref_date', 'subject')
            ->from('saraban_incoming')
            ->where([
                ['department', $department],
                ['ref_no', $clean['ref_no']],
                ['status', '!=', 'cancelled']
            ])
            ->fetchAll();
        $sender = self::squash($clean['sender']);
        $result = [];
        foreach ($rows as $row) {
            if (self::squash($row->sender) !== $sender) {
                continue;
            }
            if ($clean['ref_date'] !== null && $row->ref_date !== null && $row->ref_date !== $clean['ref_date']) {
                continue;
            }
            $result[] = ['id' => (int) $row->id, 'receive_no' => $row->receive_no, 'received_at' => $row->received_at, 'subject' => $row->subject];
        }

        return $result;
    }

    /**
     * มอบหมาย
     *
     * @param object $login
     * @param int $id
     * @param int $userId ผู้รับมอบหมาย
     * @param string $dueDate
     * @param string $note
     *
     * @return array
     */
    public static function assign($login, $id, $userId, $dueDate, $note)
    {
        $item = self::find($id);
        if (!$item || !self::canView($login, $item)) {
            return self::fail(404, 'ไม่พบหนังสือรับนี้');
        }
        if (!Workflow::covers($login, 'clerk', $item['department'])) {
            return self::fail(403, 'มอบหมายได้เฉพาะงานสารบรรณของแผนกนี้');
        }
        if (!in_array($item['status'], ['received', 'assigned'], true)) {
            return self::fail(409, 'หนังสือรับนี้'.self::STATUS[$item['status']].' มอบหมายใหม่ไม่ได้');
        }
        $user = self::user($userId);
        if (!$user || !\Saraban\Init\Controller::canUse($user)) {
            return self::fail(422, 'ผู้รับมอบหมายต้องเป็นผู้ใช้ระบบสารบรรณ');
        }
        if ($item['department'] !== '' && Workflow::department($user) !== $item['department'] && !Workflow::isAdmin($user)) {
            return self::fail(422, 'ผู้รับมอบหมายต้องอยู่แผนกเดียวกับที่รับหนังสือ');
        }
        $due = trim((string) $dueDate);
        if ($due !== '') {
            $date = \DateTime::createFromFormat('!Y-m-d', $due);
            if (!$date || $date->format('Y-m-d') !== $due) {
                return self::fail(422, 'กำหนดตอบไม่ถูกต้อง');
            }
        }
        $note = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $note)), 0, 500);
        \Kotchasan\DB::create()->update('saraban_incoming', [['id', $item['id']], ['status', $item['status']]], [
            'assigned_to' => (int) $user->id,
            'due_date' => $due === '' ? $item['due_date'] : $due,
            'status' => 'assigned',
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        self::event($item['id'], 'assign', $item['status'], 'assigned', $login->id, 'มอบหมายให้ '.$user->name.($due !== '' ? ' กำหนดตอบ '.$due : '').($note !== '' ? ': '.$note : ''));

        return ['status' => 'ok', 'code' => 200, 'message' => 'มอบหมายให้ '.$user->name.' แล้ว', 'item' => self::find($item['id'])];
    }

    /**
     * ปิดงาน (ผู้รับมอบหมายหรืองานสารบรรณ) ผูกหนังสือตอบกลับได้
     *
     * @param object $login
     * @param int $id
     * @param int $replyId
     * @param string $note
     *
     * @return array
     */
    public static function close($login, $id, $replyId, $note)
    {
        $item = self::find($id);
        if (!$item || !self::canView($login, $item)) {
            return self::fail(404, 'ไม่พบหนังสือรับนี้');
        }
        $assignee = $item['assigned_to'] === (int) $login->id;
        if (!$assignee && !Workflow::covers($login, 'clerk', $item['department'])) {
            return self::fail(403, 'ปิดงานได้เฉพาะผู้รับมอบหมายหรืองานสารบรรณ');
        }
        if (!in_array($item['status'], ['received', 'assigned'], true)) {
            return self::fail(409, 'หนังสือรับนี้'.self::STATUS[$item['status']]);
        }
        $reply = null;
        if ($replyId > 0) {
            $reply = Workflow::load($replyId);
            if (!$reply || !Workflow::canView($login, $reply)) {
                return self::fail(422, 'ไม่พบหนังสือตอบกลับ หรือคุณไม่มีสิทธิ์เห็นหนังสือนั้น');
            }
        }
        $note = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $note)), 0, 500);
        if ($reply === null && mb_strlen($note) < 3) {
            return self::fail(422, 'กรุณาผูกหนังสือตอบกลับ หรือบันทึกผลการดำเนินการ');
        }
        \Kotchasan\DB::create()->update('saraban_incoming', [['id', $item['id']], ['status', $item['status']]], [
            'status' => 'done',
            'reply_document_id' => $reply ? $reply->id : null,
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        self::event($item['id'], 'close', $item['status'], 'done', $login->id, trim(($reply ? 'ตอบด้วยหนังสือ '.($reply->doc_no !== '' ? $reply->doc_no : '#'.$reply->id).' ' : '').$note));

        return ['status' => 'ok', 'code' => 200, 'message' => 'บันทึกว่าดำเนินการแล้ว', 'item' => self::find($item['id'])];
    }

    /**
     * ยกเลิกการลงรับ (เลขรับไม่นำกลับมาใช้)
     *
     * @param object $login
     * @param int $id
     * @param string $reason
     *
     * @return array
     */
    public static function cancel($login, $id, $reason)
    {
        $item = self::find($id);
        if (!$item || !self::canView($login, $item)) {
            return self::fail(404, 'ไม่พบหนังสือรับนี้');
        }
        if (!Workflow::covers($login, 'clerk', $item['department'])) {
            return self::fail(403, 'ยกเลิกได้เฉพาะงานสารบรรณของแผนกนี้');
        }
        $reason = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $reason)), 0, 500);
        if (mb_strlen($reason) < 3) {
            return self::fail(422, 'กรุณาระบุเหตุผล');
        }
        if ($item['status'] === 'cancelled') {
            return self::fail(409, 'ยกเลิกไปแล้ว');
        }
        \Kotchasan\DB::create()->update('saraban_incoming', [['id', $item['id']]], ['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);
        self::event($item['id'], 'cancel', $item['status'], 'cancelled', $login->id, $reason);

        return ['status' => 'ok', 'code' => 200, 'message' => 'ยกเลิกเลขรับ '.$item['receive_no'].' แล้ว', 'item' => self::find($item['id'])];
    }

    /**
     * ผู้ใช้เห็นหนังสือรับนี้ได้หรือไม่
     *
     * @param object $login
     * @param array $item
     *
     * @return bool
     */
    public static function canView($login, $item)
    {
        if (!$login || !$item) {
            return false;
        }
        if (Workflow::isAdmin($login) || Workflow::hasRole($login, 'audit')) {
            return true;
        }
        if ($item['assigned_to'] === (int) $login->id || $item['created_by'] === (int) $login->id) {
            return true;
        }
        if ($item['access'] === 'restricted') {
            return false;
        }

        return Workflow::covers($login, 'clerk', $item['department']);
    }

    /**
     * ทะเบียนรับที่ผู้ใช้เห็น
     *
     * @param object $login
     * @param array $filter year, status, search
     *
     * @return array
     */
    public static function listing($login, $filter = [])
    {
        $where = [];
        $wide = Workflow::isAdmin($login) || Workflow::hasRole($login, 'audit');
        if (!$wide) {
            $dept = Workflow::department($login);
            if (Workflow::hasRole($login, 'clerk')) {
                if ($dept !== '') {
                    $where[] = ['I.department', $dept];
                }
            } else {
                $where[] = ['I.assigned_to', (int) $login->id];
            }
        }
        if (!empty($filter['year'])) {
            $where[] = ['I.year', (int) $filter['year']];
        }
        if (!empty($filter['status']) && isset(self::STATUS[$filter['status']])) {
            $where[] = ['I.status', $filter['status']];
        }
        $query = \Kotchasan\Model::createQuery()
            ->select('I.*', 'A.name assignee_name')
            ->from('saraban_incoming I')
            ->join('user A', ['A.id', 'I.assigned_to'], 'LEFT')
            ->where($where)
            ->orderBy('I.year', 'DESC')
            ->orderBy('I.seq', 'DESC')
            ->limit(500);
        if (!empty($filter['search'])) {
            $search = '%'.$filter['search'].'%';
            $query->where([['I.subject', 'LIKE', $search], ['I.sender', 'LIKE', $search], ['I.ref_no', 'LIKE', $search], ['I.receive_no', 'LIKE', $search]], 'OR');
        }
        $result = [];
        foreach ($query->fetchAll() as $row) {
            $item = self::item($row);
            if (self::canView($login, $item)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * งานรับที่มอบหมายให้ผู้ใช้และยังไม่ปิด
     *
     * @param object $login
     *
     * @return array
     */
    public static function assignedTo($login)
    {
        $rows = \Kotchasan\Model::createQuery()
            ->select('I.*', 'A.name assignee_name')
            ->from('saraban_incoming I')
            ->join('user A', ['A.id', 'I.assigned_to'], 'LEFT')
            ->where([['I.assigned_to', (int) $login->id], ['I.status', 'assigned']])
            ->orderBy('I.due_date')
            ->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $result[] = self::item($row);
        }
        // ไม่มีกำหนดตอบไว้ท้าย
        usort($result, function ($a, $b) {
            if ($a['due_date'] === $b['due_date']) {
                return $a['id'] - $b['id'];
            }
            if ($a['due_date'] === null) {
                return 1;
            }
            if ($b['due_date'] === null) {
                return -1;
            }

            return strcmp($a['due_date'], $b['due_date']);
        });

        return $result;
    }

    /**
     * หนังสือรับหนึ่งฉบับ
     *
     * @param int $id
     *
     * @return array|null
     */
    public static function find($id)
    {
        $row = \Kotchasan\Model::createQuery()
            ->select('I.*', 'A.name assignee_name')
            ->from('saraban_incoming I')
            ->join('user A', ['A.id', 'I.assigned_to'], 'LEFT')
            ->where([['I.id', (int) $id]])
            ->first();

        return $row ? self::item($row) : null;
    }

    /**
     * ประวัติของหนังสือรับ
     *
     * @param int $id
     *
     * @return array
     */
    public static function history($id)
    {
        $rows = \Kotchasan\Model::createQuery()
            ->select('E.action', 'E.from_status', 'E.to_status', 'E.reason', 'E.created_at', 'U.name actor_name')
            ->from('saraban_event E')
            ->join('user U', ['U.id', 'E.actor_id'], 'LEFT')
            ->where([['E.incoming_id', (int) $id]])
            ->orderBy('E.id')
            ->fetchAll();
        $labels = ['receive' => 'ลงรับ', 'assign' => 'มอบหมาย', 'close' => 'ดำเนินการแล้ว', 'cancel' => 'ยกเลิก', 'attach' => 'แนบไฟล์', 'detach' => 'ลบไฟล์'];
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'action' => $row->action,
                'label' => $labels[$row->action] ?? $row->action,
                'reason' => $row->reason,
                'actor' => (string) $row->actor_name,
                'at' => $row->created_at
            ];
        }

        return $result;
    }

    /**
     * บันทึกเหตุการณ์ของหนังสือรับ
     *
     * @param int $id
     * @param string $action
     * @param string $from
     * @param string $to
     * @param int $actorId
     * @param string $reason
     */
    public static function event($id, $action, $from, $to, $actorId, $reason = '')
    {
        \Kotchasan\DB::create()->insert('saraban_event', [
            'incoming_id' => (int) $id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'version_no' => 1,
            'revision' => 0,
            'content_hash' => '',
            'actor_id' => (int) $actorId,
            'reason' => mb_substr((string) $reason, 0, 500),
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * ผู้ใช้ตาม id พร้อม user_meta
     *
     * @param int $id
     *
     * @return object|null
     */
    public static function user($id)
    {
        $row = \Kotchasan\DB::create()->first('user', [['id', (int) $id], ['active', 1]], ['id', 'name', 'status', 'permission']);
        if (!$row) {
            return null;
        }
        $user = (object) (array) $row;
        $user->status = (int) $user->status;
        $user->metas = [];
        foreach (\Kotchasan\DB::create()->select('user_meta', [['member_id', (int) $id]], [], ['name', 'value']) as $meta) {
            $meta = (object) (array) $meta;
            $user->metas[$meta->name][] = $meta->value;
        }

        return $user;
    }

    /**
     * ผู้ใช้ที่มอบหมายได้ (ผู้ใช้ระบบสารบรรณในแผนกของงานสารบรรณ)
     *
     * @param object $login
     *
     * @return array
     */
    public static function assignees($login)
    {
        $dept = Workflow::department($login);
        $rows = \Kotchasan\DB::create()->select('user', [['active', 1]], ['orderBy' => ['name' => 'ASC']], ['id']);
        $result = [];
        foreach ($rows as $row) {
            $user = self::user(((object) (array) $row)->id);
            if (!$user || !\Saraban\Init\Controller::canUse($user)) {
                continue;
            }
            if ($dept !== '' && Workflow::department($user) !== $dept && !Workflow::isAdmin($user)) {
                continue;
            }
            $result[] = ['id' => (int) $user->id, 'name' => $user->name];
        }

        return $result;
    }

    /**
     * @param object $row
     *
     * @return array
     */
    private static function item($row)
    {
        $row = (object) (array) $row;
        $overdue = $row->status === 'assigned' && $row->due_date !== null && $row->due_date < date('Y-m-d');

        return [
            'id' => (int) $row->id,
            'department' => (string) $row->department,
            'year' => (int) $row->year,
            'seq' => (int) $row->seq,
            'receive_no' => $row->receive_no,
            'received_at' => $row->received_at,
            'channel' => $row->channel,
            'channel_label' => Workflow::CHANNELS[$row->channel] ?? $row->channel,
            'sender' => $row->sender,
            'ref_no' => $row->ref_no,
            'ref_date' => $row->ref_date,
            'subject' => $row->subject,
            'recipient' => $row->recipient,
            'urgency' => $row->urgency,
            'urgency_label' => self::URGENCY[$row->urgency] ?? $row->urgency,
            'access' => $row->access,
            'assigned_to' => $row->assigned_to === null ? null : (int) $row->assigned_to,
            'assignee' => isset($row->assignee_name) ? (string) $row->assignee_name : '',
            'due_date' => $row->due_date,
            'overdue' => $overdue,
            'status' => $row->status,
            'status_label' => self::STATUS[$row->status] ?? $row->status,
            'reply_document_id' => $row->reply_document_id === null ? null : (int) $row->reply_document_id,
            'note' => (string) $row->note,
            'created_by' => (int) $row->created_by,
            'created_at' => $row->created_at
        ];
    }

    /**
     * ข้อความสำหรับเทียบ (ตัดช่องว่าง ตัวพิมพ์เล็ก)
     *
     * @param string $text
     *
     * @return string
     */
    private static function squash($text)
    {
        return mb_strtolower(preg_replace('/[\s\.]+/u', '', (string) $text));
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

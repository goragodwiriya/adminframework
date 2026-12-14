<?php
/**
 * @filesource modules/saraban/models/numbers.php
 *
 * ทะเบียนเลขหนังสือ
 *
 * - แยกทะเบียน (register) หน่วยงาน (unit) และปี พ.ศ. แต่ละชุดนับจาก 1
 * - ออกเลขในธุรกรรม: เพิ่ม last_no ของแถวตัวนับ (แถวถูกล็อกจนจบธุรกรรม) แล้วบันทึกเลขลงทะเบียน
 *   ถ้าบันทึกทะเบียนไม่สำเร็จ ตัวนับย้อนกลับด้วย จึงไม่มีเลขหาย
 * - ทะเบียนมีดัชนีไม่ซ้ำ (register, unit, year, seq) กันเลขซ้ำอีกชั้น
 * - คำขอแต่ละครั้งมี request_key ส่งซ้ำ (เช่น เครือข่ายขาดแล้วกดใหม่) ได้เลขเดิม ไม่ออกเลขใหม่
 * - หนังสือหนึ่งฉบับมีเลขที่ใช้อยู่ได้เลขเดียว
 * - ยกเลิกเลขต้องมีเหตุผล เก็บผู้ยกเลิกและเวลา เลขที่ยกเลิกไม่ถูกนำกลับมาใช้
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Numbers;

/**
 * ทะเบียนเลข
 */
class Model
{
    /**
     * ทะเบียนและชนิดหนังสือที่ใช้ทะเบียนนั้น
     * format: code = รหัสหน่วยงาน/ลำดับ, seq_year = ลำดับ/ปี พ.ศ.
     *
     * @var array
     */
    const REGISTERS = [
        'send' => ['label' => 'ทะเบียนหนังสือส่ง', 'types' => ['external', 'internal', 'stamped'], 'format' => 'code'],
        'certificate' => ['label' => 'ทะเบียนหนังสือรับรอง', 'types' => ['certificate'], 'format' => 'code'],
        'order' => ['label' => 'ทะเบียนคำสั่ง', 'types' => ['order'], 'format' => 'seq_year']
    ];

    /**
     * ทะเบียนของชนิดหนังสือ
     *
     * @param string $type
     *
     * @return string|null
     */
    public static function registerFor($type)
    {
        foreach (self::REGISTERS as $key => $register) {
            if (in_array($type, $register['types'], true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * ทะเบียนและหน่วยงานที่หนังสือฉบับนี้ใช้
     *
     * @param string $type
     * @param array $data
     *
     * @return array ['register','unit'] หรือ ['error' => ข้อความ]
     */
    public static function target($type, $data)
    {
        $register = self::registerFor($type);
        if ($register === null) {
            return ['error' => 'หนังสือชนิดนี้ไม่มีทะเบียนเลข'];
        }
        if (self::REGISTERS[$register]['format'] === 'code') {
            $docNo = isset($data['doc_no']) ? trim((string) $data['doc_no']) : '';
            $slash = mb_strrpos($docNo, '/');
            $unit = trim($slash === false ? $docNo : mb_substr($docNo, 0, $slash));
            if ($unit === '' || preg_match('/^[0-9๐-๙\s]+$/u', $unit)) {
                return ['error' => 'กรอกรหัสหน่วยงานในช่อง "ที่" ก่อน เช่น นร 0105/ แล้วจึงออกเลข'];
            }
        } else {
            $unit = isset($data['agency']) ? trim(preg_replace('/\s+/u', ' ', (string) $data['agency'])) : '';
            if ($unit === '') {
                return ['error' => 'กรอกส่วนราชการที่ออกคำสั่งก่อน แล้วจึงออกเลข'];
            }
        }

        return ['register' => $register, 'unit' => mb_substr($unit, 0, 100)];
    }

    /**
     * เลขที่แสดงในหนังสือ
     *
     * @param string $register
     * @param string $unit
     * @param int $year พ.ศ.
     * @param int $seq
     *
     * @return string
     */
    public static function format($register, $unit, $year, $seq)
    {
        if (self::REGISTERS[$register]['format'] === 'seq_year') {
            return $seq.'/'.$year;
        }

        return $unit.'/'.$seq;
    }

    /**
     * ปี พ.ศ. ของวันนี้
     *
     * @return int
     */
    public static function currentYear()
    {
        return (int) date('Y') + 543;
    }

    /**
     * ออกเลข
     *
     * @param int $ownerId ผู้ขอ
     * @param int $documentId หนังสือที่ใช้เลข (0 = ไม่ผูกกับหนังสือ)
     * @param string $type
     * @param array $data
     * @param int $year พ.ศ.
     * @param string $requestKey รหัสคำขอ (ว่าง = สร้างให้)
     *
     * @return array ['status' => issued|existing|error, 'number' => แถว, 'message' => ข้อความเมื่อผิดพลาด]
     */
    public static function issue($ownerId, $documentId, $type, $data, $year, $requestKey = '')
    {
        $requestKey = self::cleanKey($requestKey);
        if ($requestKey !== '') {
            $row = self::findByKey($requestKey);
            if ($row) {
                if ($row['owner_id'] !== (int) $ownerId) {
                    return ['status' => 'error', 'message' => 'รหัสคำขอนี้ถูกใช้แล้ว'];
                }

                return ['status' => 'existing', 'number' => $row];
            }
        } else {
            $requestKey = bin2hex(random_bytes(16));
        }
        if ($documentId > 0) {
            $row = self::forDocument($documentId);
            if ($row) {
                return ['status' => 'existing', 'number' => $row];
            }
        }
        $target = self::target($type, $data);
        if (isset($target['error'])) {
            return ['status' => 'error', 'message' => $target['error']];
        }
        $register = $target['register'];
        $unit = $target['unit'];
        $year = (int) $year;
        $db = \Kotchasan\DB::create();
        $where = [['register', $register], ['unit', $unit], ['year', $year]];
        $now = date('Y-m-d H:i:s');
        // สร้างแถวตัวนับนอกธุรกรรม (PostgreSQL ยกเลิกทั้งธุรกรรมเมื่อคำสั่งใดผิด) คำขอพร้อมกันที่สร้างชนกันไม่เป็นไร
        // ใช้ first() ได้ผลเท่า exists() และไม่ขึ้นกับรุ่นของแกน (DB::exists() รุ่นก่อนใช้ไม่ได้บน PostgreSQL)
        if (!$db->first('saraban_counter', $where, ['last_no'])) {
            try {
                $db->insert('saraban_counter', ['register' => $register, 'unit' => $unit, 'year' => $year, 'last_no' => 0, 'updated_at' => $now]);
            } catch (\Throwable $e) {
                if (!$db->first('saraban_counter', $where, ['last_no'])) {
                    throw $e;
                }
            }
        }
        $db->beginTransaction();
        try {
            // UPDATE ล็อกแถวตัวนับไว้จนจบธุรกรรม คำขออื่นของทะเบียนเดียวกันต้องรอ
            $db->update('saraban_counter', $where, [
                'last_no' => \Kotchasan\Database\Sql::raw('last_no + 1'),
                'updated_at' => $now
            ]);
            $seq = (int) $db->value('saraban_counter', 'last_no', $where);
            $row = [
                'register' => $register,
                'unit' => $unit,
                'year' => $year,
                'seq' => $seq,
                'doc_no' => mb_substr(self::format($register, $unit, $year, $seq), 0, 100),
                'document_id' => $documentId > 0 ? (int) $documentId : null,
                'owner_id' => (int) $ownerId,
                'request_key' => $requestKey,
                'status' => 'used',
                'cancel_reason' => '',
                'created_at' => $now
            ];
            $id = $db->insert('saraban_number', $row);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            // คำขอเดียวกันสองครั้งพร้อมกัน: ครั้งหลังชนดัชนี request_key ให้ใช้เลขของครั้งแรก
            $existing = self::findByKey($requestKey);
            if ($existing && $existing['owner_id'] === (int) $ownerId) {
                return ['status' => 'existing', 'number' => $existing];
            }
            throw $e;
        }

        return ['status' => 'issued', 'number' => self::find($id)];
    }

    /**
     * ยกเลิกเลข
     *
     * @param int $id
     * @param int $userId ผู้ยกเลิก
     * @param string $reason
     *
     * @return array ['status' => cancelled|error, 'number' => แถว, 'message']
     */
    public static function cancel($id, $userId, $reason)
    {
        $reason = trim(preg_replace('/\s+/u', ' ', (string) $reason));
        if (mb_strlen($reason) < 3) {
            return ['status' => 'error', 'message' => 'กรุณาระบุเหตุผลที่ยกเลิกเลข'];
        }
        $affected = \Kotchasan\DB::create()->update('saraban_number', [
            ['id', (int) $id],
            ['status', 'used']
        ], [
            'status' => 'cancelled',
            'cancel_reason' => mb_substr($reason, 0, 255),
            'cancelled_by' => (int) $userId,
            'cancelled_at' => date('Y-m-d H:i:s')
        ]);
        if ($affected === 0) {
            return ['status' => 'error', 'message' => 'เลขนี้ถูกยกเลิกไปแล้ว'];
        }

        return ['status' => 'cancelled', 'number' => self::find($id)];
    }

    /**
     * เลขตาม id
     *
     * @param int $id
     *
     * @return array|null
     */
    public static function find($id)
    {
        $row = \Kotchasan\DB::create()->first('saraban_number', [['id', (int) $id]]);

        return $row ? self::row($row) : null;
    }

    /**
     * เลขตามรหัสคำขอ
     *
     * @param string $key
     *
     * @return array|null
     */
    public static function findByKey($key)
    {
        $row = \Kotchasan\DB::create()->first('saraban_number', [['request_key', (string) $key]]);

        return $row ? self::row($row) : null;
    }

    /**
     * เลขที่ใช้อยู่ของหนังสือ
     *
     * @param int $documentId
     *
     * @return array|null
     */
    public static function forDocument($documentId)
    {
        $row = \Kotchasan\DB::create()->first('saraban_number', [
            ['document_id', (int) $documentId],
            ['status', 'used']
        ]);

        return $row ? self::row($row) : null;
    }

    /**
     * รายการในทะเบียน
     *
     * @param string $register ว่าง = ทุกทะเบียน
     * @param int $year 0 = ทุกปี
     * @param int|null $ownerId null = ทุกคน (ผู้ดูแล)
     *
     * @return array
     */
    public static function listing($register, $year, $ownerId)
    {
        $query = \Kotchasan\Model::createQuery()
            ->select('N.*', 'D.title', 'U.name owner_name', 'C.name cancelled_by_name')
            ->from('saraban_number N')
            ->join('saraban_document D', [['D.id', \Kotchasan\Database\Sql::column('N.document_id')]], 'LEFT')
            ->join('user U', [['U.id', \Kotchasan\Database\Sql::column('N.owner_id')]], 'LEFT')
            ->join('user C', [['C.id', \Kotchasan\Database\Sql::column('N.cancelled_by')]], 'LEFT');
        if ($register !== '') {
            $query->where([['N.register', $register]]);
        }
        if ($year > 0) {
            $query->where([['N.year', (int) $year]]);
        }
        if ($ownerId !== null) {
            $query->where([['N.owner_id', (int) $ownerId]]);
        }
        $rows = $query->orderBy('N.register')->orderBy('N.unit')->orderBy('N.year', 'DESC')->orderBy('N.seq', 'DESC')
            ->limit(500)
            ->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $item = self::row($row);
            $item['title'] = isset($row->title) ? (string) $row->title : null;
            $item['owner_name'] = isset($row->owner_name) ? (string) $row->owner_name : '';
            $item['cancelled_by_name'] = isset($row->cancelled_by_name) ? (string) $row->cancelled_by_name : '';
            $result[] = $item;
        }

        return $result;
    }

    /**
     * ปีที่มีในทะเบียน
     *
     * @return array
     */
    public static function years()
    {
        $rows = \Kotchasan\Model::createQuery()
            ->select('year')
            ->from('saraban_counter')
            ->groupBy('year')
            ->orderBy('year', 'DESC')
            ->fetchAll();

        return array_map(function ($row) {
            return (int) $row->year;
        }, $rows);
    }

    /**
     * ค่าที่ใส่กลับในช่อง "ที่" เมื่อยกเลิกเลข (รหัสหน่วยงาน/ หรือว่าง)
     *
     * @param array $number
     *
     * @return string
     */
    public static function blankDocNo($number)
    {
        return self::REGISTERS[$number['register']]['format'] === 'code' ? $number['unit'].'/' : '';
    }

    /**
     * @param string $key
     *
     * @return string
     */
    private static function cleanKey($key)
    {
        return substr(preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $key), 0, 64);
    }

    /**
     * @param object $row
     *
     * @return array
     */
    private static function row($row)
    {
        return [
            'id' => (int) $row->id,
            'register' => (string) $row->register,
            'register_label' => isset(self::REGISTERS[$row->register]) ? self::REGISTERS[$row->register]['label'] : (string) $row->register,
            'unit' => (string) $row->unit,
            'year' => (int) $row->year,
            'seq' => (int) $row->seq,
            'doc_no' => (string) $row->doc_no,
            'document_id' => $row->document_id === null ? null : (int) $row->document_id,
            'owner_id' => (int) $row->owner_id,
            'status' => (string) $row->status,
            'cancel_reason' => (string) $row->cancel_reason,
            'cancelled_by' => $row->cancelled_by === null ? null : (int) $row->cancelled_by,
            'cancelled_at' => $row->cancelled_at,
            'created_at' => $row->created_at
        ];
    }
}

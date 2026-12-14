<?php
/**
 * @filesource modules/saraban/models/document.php
 *
 * เอกสารส่วนตัว — อ่าน/บันทึก/ลบ โดยทุกคำสั่งผูกกับ owner_id เสมอ
 * (ผู้ใช้อื่นเดา id ได้ก็ไม่เห็นและแก้ไม่ได้ เพราะเงื่อนไขอยู่ในคำสั่ง SQL เอง)
 *
 * กันบันทึกทับกันด้วยเลขรุ่นข้อมูล (revision):
 *   UPDATE ... WHERE id = ? AND owner_id = ? AND revision = <รุ่นที่ผู้ใช้เปิดมา>
 * ถ้ามีหน้าต่างอื่นบันทึกไปก่อน รุ่นจะไม่ตรง แถวที่ถูกแก้เป็น 0 และระบบตอบ "ขัดแย้ง"
 * แทนการเขียนทับ
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Document;

use Saraban\Forms\Model as Forms;

/**
 * ตารางเอกสาร
 */
class Model extends \Kotchasan\Model
{
    /**
     * ช่องที่ยกมาจากเอกสารล่าสุดชนิดเดียวกันของผู้ใช้ เมื่อเริ่มเอกสารใหม่
     * (ข้อมูลประจำของหน่วยงานและผู้ลงนาม — ไม่ยกเนื้อหา เรื่อง หรือเลขที่)
     *
     * @var array
     */
    const CARRY_OVER = ['agency', 'address', 'owner_unit', 'phone', 'fax', 'email', 'signer_name', 'signer_position'];

    /**
     * เอกสารหนึ่งฉบับของเจ้าของ
     *
     * @param int $id
     * @param int $ownerId
     *
     * @return object|null
     */
    public static function get($id, $ownerId)
    {
        $row = static::createQuery()
            ->select('id', 'owner_id', 'doc_type', 'form_version', 'title', 'doc_no', 'doc_date', 'content', 'revision', 'status', 'department', 'access', 'version_no', 'status_at', 'created_at', 'updated_at')
            ->from('saraban_document')
            ->where([
                ['id', (int) $id],
                ['owner_id', (int) $ownerId]
            ])
            ->first();
        if ($row) {
            $content = json_decode((string) $row->content, true);
            $row->data = is_array($content) ? $content : [];
            $row->id = (int) $row->id;
            $row->revision = (int) $row->revision;
            $row->form_version = (int) $row->form_version;
            $row->version_no = (int) $row->version_no;
        }

        return $row;
    }

    /**
     * ค่าตั้งต้นของเอกสารใหม่: ค่าปริยายของแบบ + ข้อมูลประจำจากฉบับล่าสุดชนิดเดียวกัน
     *
     * @param string $type
     * @param int $ownerId
     *
     * @return array
     */
    public static function newData($type, $ownerId)
    {
        $data = Forms::defaults($type);
        $last = static::createQuery()
            ->select('content')
            ->from('saraban_document')
            ->where([
                ['owner_id', (int) $ownerId],
                ['doc_type', $type]
            ])
            ->orderBy('updated_at', 'DESC')
            ->limit(1)
            ->first();
        if ($last) {
            $content = json_decode((string) $last->content, true);
            if (is_array($content)) {
                foreach (self::CARRY_OVER as $name) {
                    if (array_key_exists($name, $data) && isset($content[$name]) && is_string($content[$name])) {
                        $data[$name] = $content[$name];
                    }
                }
            }
        }

        // ช่องที่ฉบับก่อนของผู้ใช้ไม่มีให้ ใช้ค่าของหน่วยงาน
        return \Saraban\Org\Model::fill($type, $data);
    }

    /**
     * บันทึก
     *
     * @param int $ownerId
     * @param int $id 0 = ฉบับใหม่
     * @param string $type
     * @param array $data ผ่าน Forms::sanitize() แล้ว
     * @param int $revision รุ่นที่ผู้ใช้เปิดมาแก้ (ฉบับใหม่ไม่ใช้)
     *
     * แก้ได้เฉพาะฉบับที่ยังเป็นร่างหรือถูกส่งคืน (เงื่อนไขอยู่ในคำสั่ง UPDATE เอง)
     * ฉบับที่ส่งตรวจแล้วตอบ locked
     *
     * @return array ['status' => saved|conflict|notfound|locked, 'id' => int, 'revision' => int, 'updated_at' => string]
     */
    public static function save($ownerId, $id, $type, $data, $revision)
    {
        $form = Forms::get($type);
        $now = date('Y-m-d H:i:s');
        $row = [
            'title' => mb_substr(\Saraban\Forms\Model::title($data), 0, 255),
            'doc_no' => mb_substr(isset($data['doc_no']) ? $data['doc_no'] : '', 0, 100),
            'doc_date' => !empty($data['doc_date']) ? $data['doc_date'] : null,
            'content' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now
        ];
        $db = \Kotchasan\DB::create();
        if ($id === 0) {
            $row['owner_id'] = (int) $ownerId;
            $row['doc_type'] = $type;
            $row['form_version'] = $form['version'];
            $row['revision'] = 1;
            $row['created_at'] = $now;
            $newId = $db->insert('saraban_document', $row);

            return ['status' => 'saved', 'id' => (int) $newId, 'revision' => 1, 'updated_at' => $now];
        }
        $row['revision'] = (int) $revision + 1;
        $affected = $db->update('saraban_document', [
            ['id', (int) $id],
            ['owner_id', (int) $ownerId],
            ['doc_type', $type],
            ['revision', (int) $revision],
            ['status', \Saraban\Workflow\Model::EDITABLE]
        ], $row);
        if ($affected > 0) {
            return ['status' => 'saved', 'id' => (int) $id, 'revision' => $row['revision'], 'updated_at' => $now];
        }
        // ไม่มีแถวถูกแก้: ไม่ใช่ของผู้ใช้/ไม่มีอยู่ หรือมีคนบันทึกรุ่นใหม่กว่าไปแล้ว
        $current = self::get($id, $ownerId);
        if (!$current || $current->doc_type !== $type) {
            return ['status' => 'notfound', 'id' => (int) $id, 'revision' => 0, 'updated_at' => ''];
        }
        if (!in_array($current->status, \Saraban\Workflow\Model::EDITABLE, true)) {
            return ['status' => 'locked', 'id' => (int) $id, 'revision' => $current->revision, 'updated_at' => $current->updated_at, 'doc_status' => $current->status];
        }

        return ['status' => 'conflict', 'id' => (int) $id, 'revision' => $current->revision, 'updated_at' => $current->updated_at];
    }

    /**
     * ลบเอกสารของเจ้าของ
     *
     * ลบได้เฉพาะร่างที่ยังไม่เคยเข้าขั้นตอนงาน (ไม่มีประวัติใน saraban_event)
     * ฉบับที่เคยส่งตรวจแล้วเป็นหลักฐาน ลบไม่ได้
     *
     * @param int|array $ids
     * @param int $ownerId
     *
     * @return int จำนวนที่ลบ
     */
    public static function remove($ids, $ownerId)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if (empty($ids)) {
            return 0;
        }
        $used = [];
        // แนบหรือลบไฟล์ของร่างไม่นับเป็นการเข้าขั้นตอนงาน
        foreach (static::createQuery()->select('document_id')->from('saraban_event')->where([['document_id', $ids], ['action', 'NOT IN', ['attach', 'detach']]])->groupBy('document_id')->fetchAll() as $row) {
            $used[] = (int) $row->document_id;
        }
        $ids = array_values(array_diff($ids, $used));
        if (empty($ids)) {
            return 0;
        }
        $db = \Kotchasan\DB::create();
        $count = $db->delete('saraban_document', [
            ['id', $ids],
            ['owner_id', (int) $ownerId],
            ['status', 'draft']
        ], 0);
        if ($count > 0) {
            foreach ($ids as $id) {
                if (!$db->first('saraban_document', [['id', $id]], ['id'])) {
                    $db->delete('saraban_event', [['document_id', $id]], 0);
                }
            }
            // ไฟล์แนบของร่างที่ลบ
            foreach (\Saraban\Files\Model::orphans() as $fileId) {
                \Saraban\Files\Model::discard($fileId);
            }
        }

        return $count;
    }

    /**
     * จำนวนเอกสารของผู้ใช้แยกตามชนิด
     *
     * @param int $ownerId
     *
     * @return array type => count
     */
    public static function counts($ownerId)
    {
        $rows = static::createQuery()
            ->select('doc_type', \Kotchasan\Database\Sql::COUNT('id', 'total'))
            ->from('saraban_document')
            ->where([['owner_id', (int) $ownerId]])
            ->groupBy('doc_type')
            ->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $result[$row->doc_type] = (int) $row->total;
        }

        return $result;
    }

    /**
     * query ของตารางเอกสาร (เฉพาะของเจ้าของ)
     *
     * @param array $params
     * @param int $ownerId
     *
     * @return \Kotchasan\QueryBuilder\QueryBuilderInterface
     */
    public static function toDataTable($params, $ownerId)
    {
        $where = [['owner_id', (int) $ownerId]];
        if (!empty($params['doc_type']) && Forms::get($params['doc_type'])) {
            $where[] = ['doc_type', $params['doc_type']];
        }
        $query = static::createQuery()
            ->select('id', 'doc_type', 'title', 'doc_no', 'doc_date', 'status', 'version_no', 'updated_at')
            ->from('saraban_document')
            ->where($where);
        if (!empty($params['search'])) {
            $search = '%'.$params['search'].'%';
            $query->where([
                ['title', 'LIKE', $search],
                ['doc_no', 'LIKE', $search]
            ], 'OR');
        }

        return $query;
    }
}

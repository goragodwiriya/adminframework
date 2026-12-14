<?php
/**
 * @filesource modules/saraban/controllers/documents.php
 *
 * api/saraban/documents — ตาราง "เอกสารของฉัน" (เห็นเฉพาะของตัวเองเสมอ)
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Documents;

use Kotchasan\Http\Request;
use Saraban\Document\Model as Document;
use Saraban\Forms\Model as Forms;
use Saraban\Init\Controller as Init;

/**
 * ตารางเอกสาร
 */
class Controller extends \Gcms\Table
{
    /**
     * @var array
     */
    protected $allowedSortColumns = ['id', 'doc_type', 'title', 'doc_no', 'doc_date', 'status', 'updated_at'];

    /**
     * @param Request $request
     * @param object $login
     *
     * @return mixed
     */
    protected function checkAuthorization(Request $request, $login)
    {
        if (!Init::canUse($login)) {
            return $this->errorResponse('Forbidden', 403);
        }

        return true;
    }

    /**
     * @param Request $request
     * @param object $login
     *
     * @return array
     */
    protected function getCustomParams(Request $request, $login): array
    {
        return [
            'doc_type' => $request->get('doc_type')->filter('a-z')
        ];
    }

    /**
     * @param array $params
     * @param object $login
     *
     * @return \Kotchasan\QueryBuilder\QueryBuilderInterface
     */
    protected function toDataTable($params, $login)
    {
        return Document::toDataTable($params, $login->id);
    }

    /**
     * @param array $params
     * @param object|null $login
     *
     * @return array
     */
    protected function getFilters($params, $login = null)
    {
        $types = [];
        foreach (Forms::summaries() as $form) {
            $types[] = ['value' => $form['type'], 'text' => $form['short']];
        }

        return ['doc_type' => $types];
    }

    /**
     * @param array $datas
     * @param object|null $login
     *
     * @return array
     */
    protected function formatDatas(array $datas, $login = null): array
    {
        $labels = [];
        foreach (Forms::summaries() as $form) {
            $labels[$form['type']] = $form['short'];
        }
        foreach ($datas as $row) {
            $row->type_text = isset($labels[$row->doc_type]) ? $labels[$row->doc_type] : $row->doc_type;
            $row->title = $row->title === '' ? '(ยังไม่มีเรื่อง)' : $row->title;
            $row->doc_date_text = Forms::thaiDate((string) $row->doc_date);
            $row->status_text = \Saraban\Workflow\Model::STATUS[$row->status] ?? $row->status;
        }

        return $datas;
    }

    /**
     * แก้ไข → เปิดหน้าร่างหนังสือ
     *
     * @param Request $request
     * @param object $login
     *
     * @return \Kotchasan\Http\Response
     */
    protected function handleEditAction(Request $request, $login)
    {
        if (!Init::canUse($login)) {
            return $this->errorResponse('Forbidden', 403);
        }
        $id = $request->post('id')->toInt();
        $document = Document::get($id, $login->id);
        if (!$document) {
            return $this->errorResponse('ไม่พบเอกสาร หรือคุณไม่ใช่เจ้าของเอกสารนี้', 404);
        }
        if (!in_array($document->status, \Saraban\Workflow\Model::EDITABLE, true)) {
            return $this->redirectResponse('/saraban-case?id='.$id);
        }

        return $this->redirectResponse('/saraban-edit?id='.$id);
    }

    /**
     * ลบ (เฉพาะของตัวเอง — เงื่อนไขเจ้าของอยู่ในคำสั่งลบ)
     *
     * @param Request $request
     * @param object $login
     *
     * @return \Kotchasan\Http\Response
     */
    protected function handleDeleteAction(Request $request, $login)
    {
        if (!Init::canUse($login)) {
            return $this->errorResponse('Forbidden', 403);
        }
        $ids = $request->request('ids', [])->toInt();
        if (empty($ids)) {
            $ids = [$request->request('id')->toInt()];
        }
        $removed = Document::remove($ids, $login->id);
        if ($removed === 0) {
            return $this->errorResponse('ไม่มีเอกสารที่ลบได้ (ลบได้เฉพาะร่างที่ยังไม่เคยส่งตรวจ)', 400);
        }
        \Index\Log\Model::add(0, 'saraban', 'Delete', 'ลบหนังสือ '.$removed.' ฉบับ', $login->id);

        return $this->redirectResponse('reload', 'ลบแล้ว '.$removed.' ฉบับ', 200, 0, 'saraban-documents');
    }
}

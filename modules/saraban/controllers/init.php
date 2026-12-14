<?php
/**
 * @filesource modules/saraban/controllers/init.php
 *
 * เมนูและสิทธิ์ของระบบสารบรรณ (ค้นพบอัตโนมัติ — ไม่ต้องแก้ไฟล์กลาง)
 *
 * โมดูลนี้ใช้ข้อความภาษาไทยตรง ๆ แทนคีย์ภาษา เพราะหนังสือราชการเป็นภาษาไทยเสมอ
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Init;

use Gcms\Api as ApiController;

/**
 * Init Controller
 */
class Controller extends \Gcms\Controller
{
    /**
     * สิทธิ์ใช้งาน (ผู้ดูแลระบบผ่านเสมอ)
     *
     * @param array       $permissions
     * @param mixed       $params
     * @param object|null $login
     *
     * @return array
     */
    public static function initPermission($permissions, $params = null, $login = null)
    {
        $permissions[] = [
            'value' => 'can_use_saraban',
            'text' => 'ใช้งานระบบสารบรรณ (ร่างหนังสือ)'
        ];
        foreach (\Saraban\Workflow\Model::ROLES as $role) {
            $permissions[] = ['value' => $role['permission'], 'text' => 'สารบรรณ: '.$role['label']];
        }

        return $permissions;
    }

    /**
     * เมนู
     *
     * @param array       $menus
     * @param mixed       $params
     * @param object|null $login
     *
     * @return array
     */
    public static function initMenus($menus, $params = null, $login = null)
    {
        if (!self::canUse($login)) {
            return $menus;
        }
        $menus = parent::insertMenuAfter($menus, [
            [
                'title' => 'สารบรรณ',
                'icon' => 'icon-documents',
                'children' => [
                    ['title' => 'งานรอฉัน', 'url' => '/saraban-queue', 'icon' => 'icon-inbox'],
                    ['title' => 'เอกสารของฉัน', 'url' => '/saraban', 'icon' => 'icon-list'],
                    ['title' => 'ร่างหนังสือใหม่', 'url' => '/saraban-new', 'icon' => 'icon-edit'],
                    ['title' => 'คลังต้นแบบ', 'url' => '/saraban-templates', 'icon' => 'icon-copy'],
                    ['title' => 'ทะเบียนเลข', 'url' => '/saraban-numbers', 'icon' => 'icon-number'],
                    ['title' => 'ทะเบียนรับ', 'url' => '/saraban-incoming', 'icon' => 'icon-download'],
                    ['title' => 'ทะเบียนส่งและคลัง', 'url' => '/saraban-archive', 'icon' => 'icon-folder']
                ]
            ]
        ], 'dashboard');
        if (ApiController::hasPermission($login, 'can_config')) {
            $menus = parent::insertMenuChildren($menus, [
                ['title' => 'ตั้งค่าสารบรรณ', 'url' => '/saraban-settings', 'icon' => 'icon-config']
            ], 'settings');
        }

        return $menus;
    }

    /**
     * ผู้ใช้นี้ใช้ระบบสารบรรณได้หรือไม่
     *
     * @param object|null $login
     *
     * @return bool
     */
    public static function canUse($login)
    {
        return $login && ApiController::hasPermission($login, 'can_use_saraban');
    }
}

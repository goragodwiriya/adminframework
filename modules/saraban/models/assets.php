<?php
/**
 * @filesource modules/saraban/models/assets.php
 *
 * ตราครุฑ
 *   - ภาพที่ผู้ดูแลอัปโหลดเก็บไว้ที่ datas/saraban/garuda.png (หรือ .jpg) และใช้ก่อน
 *   - ถ้ายังไม่ได้อัปโหลด ใช้ภาพที่มากับโมดูลที่ modules/saraban/assets/garuda.png
 *
 * ภาพเก็บเป็นไฟล์ต้นฉบับ (ไม่ย่อ/ไม่แปลง) เพื่อให้พื้นโปร่งใสของ PNG คงอยู่และคมชัดเมื่อพิมพ์
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Assets;

/**
 * ไฟล์ประกอบของหนังสือ
 */
class Model
{
    /**
     * ขนาดไฟล์สูงสุด (ไบต์)
     */
    const MAX_SIZE = 2097152;

    /**
     * @return string
     */
    public static function dir()
    {
        return ROOT_PATH.DATA_FOLDER.'saraban/';
    }

    /**
     * โฟลเดอร์ไฟล์ที่มากับโมดูล (ฟอนต์ TH Sarabun PSK และตราครุฑ)
     *
     * @return string
     */
    public static function bundledDir()
    {
        return ROOT_PATH.'modules/saraban/assets/';
    }

    /**
     * พาธภาพครุฑที่อัปโหลดไว้ (null = ยังไม่ได้อัปโหลด)
     *
     * @return string|null
     */
    public static function uploadedGarudaPath()
    {
        foreach (['png', 'jpg'] as $ext) {
            $path = self::dir().'garuda.'.$ext;
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * พาธภาพครุฑที่ใช้อยู่: ภาพที่อัปโหลดก่อน แล้วจึงภาพที่มากับโมดูล (null = ไม่มีทั้งสองแบบ)
     *
     * @return string|null
     */
    public static function garudaPath()
    {
        $path = self::uploadedGarudaPath();
        if ($path === null && is_file(self::bundledDir().'garuda.png')) {
            $path = self::bundledDir().'garuda.png';
        }

        return $path;
    }

    /**
     * ข้อมูลภาพครุฑสำหรับหน้าจอ
     *
     * @return array|null ['width', 'height', 'ratio', 'version']
     */
    public static function garudaInfo()
    {
        $path = self::garudaPath();
        if ($path === null) {
            return null;
        }
        $info = @getimagesize($path);
        if (!$info || $info[1] <= 0) {
            return null;
        }

        return [
            'width' => $info[0],
            'height' => $info[1],
            'ratio' => $info[0] / $info[1],
            'version' => filemtime($path),
            'uploaded' => self::uploadedGarudaPath() !== null
        ];
    }

    /**
     * บันทึกภาพครุฑใหม่
     *
     * @param \Kotchasan\Http\UploadedFile $file
     *
     * @throws \RuntimeException ข้อความภาษาไทย
     */
    public static function saveGaruda($file)
    {
        if ($file->getSize() > self::MAX_SIZE) {
            throw new \RuntimeException('ไฟล์ใหญ่เกิน 2 MB');
        }
        $info = @getimagesize($file->getTempFileName());
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new \RuntimeException('รองรับเฉพาะภาพ PNG หรือ JPG');
        }
        if ($info[0] < 100 || $info[1] < 100) {
            throw new \RuntimeException('ภาพเล็กเกินไป ควรสูงอย่างน้อย 350 พิกเซล เพื่อให้พิมพ์คมชัด');
        }
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new \RuntimeException('สร้างโฟลเดอร์ '.DATA_FOLDER.'saraban/ ไม่ได้');
        }
        $ext = $info[2] === IMAGETYPE_PNG ? 'png' : 'jpg';
        $target = $dir.'garuda.'.$ext;
        $file->moveTo($target);
        // ภาพเก่าที่เป็นอีกนามสกุลต้องลบ ไม่งั้นจะเลือกผิดไฟล์
        $other = $dir.'garuda.'.($ext === 'png' ? 'jpg' : 'png');
        if (is_file($other)) {
            @unlink($other);
        }
    }

    /**
     * ลบภาพครุฑ
     */
    public static function removeGaruda()
    {
        foreach (['png', 'jpg'] as $ext) {
            $path = self::dir().'garuda.'.$ext;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}

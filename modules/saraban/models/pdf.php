<?php
/**
 * @filesource modules/saraban/models/pdf.php
 *
 * แปลงไฟล์ Word เป็น PDF ด้วย LibreOffice บนเครื่องเซิร์ฟเวอร์ (ไม่ต้องใช้อินเทอร์เน็ต)
 *
 * - PDF มาจากไฟล์ Word ฉบับเดียวกับที่ผู้ใช้ดาวน์โหลด จึงจัดหน้าตรงกัน
 * - LibreOffice ฝังตัวอักษร (เฉพาะตัวที่ใช้) และภาพลงใน PDF เอง
 * - ทุกครั้งที่แปลงใช้โฟลเดอร์ชั่วคราวใหม่นอกเว็บ (sys_get_temp_dir) รวมโปรไฟล์ของ
 *   LibreOffice ด้วย คำขอที่มาพร้อมกันจึงไม่ชนกัน และลบทิ้งทั้งหมดเมื่อเสร็จหรือผิดพลาด
 * - ตัวอักษร: ใช้ TH Sarabun PSK ที่มากับโมดูล (modules/saraban/assets/) หรือไฟล์ฟอนต์ใน datas/saraban/fonts/
 *   ระบบให้ LibreOffice ใช้ฟอนต์จากโฟลเดอร์นั้น ถ้าไม่มีทั้งคู่จะใช้ฟอนต์แทน
 *   (เช่น Laksaman ซึ่งขนาดตัวอักษรเท่า TH SarabunPSK) และแจ้งเตือนผู้ใช้
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Pdf;

/**
 * ตัวแปลง PDF
 */
class Model
{
    /**
     * เวลาสูงสุดในการแปลงหนึ่งครั้ง (วินาที)
     */
    const TIMEOUT = 90;

    /**
     * ชื่อฟอนต์ที่หนังสือใช้
     */
    const FONT = 'TH SarabunPSK';

    /**
     * ปิดตัวแปลงชั่วคราว (ใช้ในชุดทดสอบเพื่อจำลองเครื่องที่ไม่มี LibreOffice)
     *
     * @var bool
     */
    public static $disabled = false;

    /**
     * โฟลเดอร์ฟอนต์ของโปรเจ็ค
     *
     * @return string
     */
    public static function fontDir()
    {
        return ROOT_PATH.DATA_FOLDER.'saraban/fonts/';
    }

    /**
     * ความพร้อมของตัวแปลง
     *
     * @return array ['ready' => bool, 'converter' => string|null, 'font' => [...], 'messages' => []]
     */
    public static function status()
    {
        $messages = [];
        $converter = self::findConverter();
        $canRun = self::canRunProcess();
        if (!$canRun) {
            $messages[] = 'เซิร์ฟเวอร์ปิดการเรียกโปรแกรมภายนอก (proc_open) จึงสร้าง PDF ไม่ได้ ยังดาวน์โหลด Word ได้ตามปกติ';
        } elseif ($converter === null) {
            $messages[] = 'ไม่พบ LibreOffice บนเซิร์ฟเวอร์ จึงสร้าง PDF ไม่ได้ ยังดาวน์โหลด Word ได้ตามปกติ (วิธีติดตั้งอยู่ใน README)';
        }
        $font = self::fontStatus();
        if ($font['message'] !== '') {
            $messages[] = $font['message'];
        }

        return [
            'ready' => $canRun && $converter !== null,
            'converter' => $converter,
            'font' => $font,
            'messages' => $messages
        ];
    }

    /**
     * แปลง .docx เป็น .pdf
     *
     * @param string $docx เนื้อไฟล์ Word
     *
     * @throws \RuntimeException ข้อความภาษาไทยที่แสดงให้ผู้ใช้ได้
     *
     * @return string เนื้อไฟล์ PDF
     */
    public static function convert($docx)
    {
        $converter = self::findConverter();
        if (!self::canRunProcess() || $converter === null) {
            throw new \RuntimeException('ตัวแปลง PDF ยังไม่พร้อม ดาวน์โหลดเป็น Word แทนได้');
        }
        $dir = self::makeTempDir();
        try {
            $source = $dir.'/document.docx';
            file_put_contents($source, $docx);
            if (self::wantsThaiDigits($source)) {
                self::thaiNumeralsProfile($dir.'/profile');
            }
            $env = [
                'HOME' => $dir,
                'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
                'LANG' => 'th_TH.UTF-8',
                'TMPDIR' => $dir
            ];
            $fontsConf = self::fontsConf($dir);
            if ($fontsConf !== null) {
                $env['FONTCONFIG_FILE'] = $fontsConf;
            }
            $command = [
                $converter,
                '-env:UserInstallation='.self::fileUrl($dir.'/profile'),
                '--headless',
                '--norestore',
                '--nolockcheck',
                '--convert-to',
                'pdf',
                '--outdir',
                $dir.'/out',
                $source
            ];
            list($code, $output) = self::run($command, $env, $dir);
            $target = $dir.'/out/document.pdf';
            if ($code !== 0 || !is_file($target)) {
                throw new \RuntimeException('สร้าง PDF ไม่สำเร็จ ดาวน์โหลดเป็น Word แทนได้'.($output === '' ? '' : ' ('.mb_substr(trim($output), 0, 200).')'));
            }
            $pdf = file_get_contents($target);
            if (substr($pdf, 0, 5) !== '%PDF-') {
                throw new \RuntimeException('ไฟล์ PDF ที่ได้ไม่ถูกต้อง ดาวน์โหลดเป็น Word แทนได้');
            }

            return $pdf;
        } finally {
            self::removeTree($dir);
        }
    }

    /**
     * ไฟล์ Word ที่เลือกเลขไทย (ตั้งรูปเลขหน้าเป็น thaiNumbers)
     *
     * @param string $file
     *
     * @return bool
     */
    private static function wantsThaiDigits($file)
    {
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            return false;
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return strpos($xml, 'w:fmt="thaiNumbers"') !== false;
    }

    /**
     * LibreOffice ยังไม่แปลงรูปเลขหน้า thaiNumbers ของ Word จึงตั้งโปรไฟล์ชั่วคราวให้แสดงตัวเลข
     * ในข้อความภาษาไทยเป็นเลขไทย (ตัวเลขในเนื้อหาเป็นเลขไทยอยู่แล้ว ส่วนที่เปลี่ยนจริงคือเลขหน้า)
     *
     * @param string $profile
     */
    private static function thaiNumeralsProfile($profile)
    {
        if (!is_dir($profile.'/user') && !@mkdir($profile.'/user', 0700, true)) {
            return;
        }
        file_put_contents($profile.'/user/registrymodifications.xcu', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<oor:items xmlns:oor="http://openoffice.org/2001/registry" xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<item oor:path="/org.openoffice.Office.Common/I18N/CTL"><prop oor:name="CTLTextNumerals" oor:op="fuse"><value>1</value></prop></item>'
            .'<item oor:path="/org.openoffice.Office.Common/I18N/CTL"><prop oor:name="CTLFont" oor:op="fuse"><value>true</value></prop></item>'
            .'</oor:items>');
    }

    /**
     * หาโปรแกรม LibreOffice
     *
     * ตั้งเองได้ที่ settings/config.php : 'saraban_soffice' => '/path/to/soffice'
     *
     * @return string|null
     */
    public static function findConverter()
    {
        if (self::$disabled) {
            return null;
        }
        $candidates = [];
        $cfg = \Kotchasan\Config::create();
        if (!empty($cfg->saraban_soffice)) {
            $candidates[] = $cfg->saraban_soffice;
        }
        $candidates = array_merge($candidates, [
            '/usr/bin/soffice',
            '/usr/bin/libreoffice',
            '/usr/local/bin/soffice',
            '/usr/lib/libreoffice/program/soffice',
            '/opt/libreoffice/program/soffice',
            '/Applications/LibreOffice.app/Contents/MacOS/soffice',
            'C:\\Program Files\\LibreOffice\\program\\soffice.exe'
        ]);
        foreach (glob('/opt/libreoffice*/program/soffice') ?: [] as $path) {
            $candidates[] = $path;
        }
        foreach ($candidates as $path) {
            if (@is_file($path) && @is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * จำนวนหน้าของ PDF โดยนับวัตถุ /Type /Page (ไม่นับ /Pages) ใช้ได้กับไฟล์ที่ LibreOffice สร้าง
     *
     * @param string $pdf
     *
     * @return int
     */
    public static function pageCount($pdf)
    {
        return (int) preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', (string) $pdf);
    }

    /**
     * ข้อความแยกทีละหน้าด้วย pdftotext (poppler-utils)
     * ตั้งเองได้ที่ settings/config.php : 'saraban_pdftotext' => '/path/to/pdftotext'
     *
     * @param string $pdf
     *
     * @return array|null ข้อความของแต่ละหน้า หรือ null เมื่อไม่มีเครื่องมือ
     */
    public static function pageTexts($pdf)
    {
        $tool = self::findTool('saraban_pdftotext', 'pdftotext');
        if ($tool === null || !self::canRunProcess()) {
            return null;
        }
        $dir = self::makeTempDir();
        try {
            file_put_contents($dir.'/document.pdf', $pdf);
            $env = ['PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin', 'LANG' => 'C.UTF-8'];
            list($code) = self::run([$tool, '-enc', 'UTF-8', $dir.'/document.pdf', $dir.'/out/document.txt'], $env, $dir, 30);
            $text = @file_get_contents($dir.'/out/document.txt');
            if ($code !== 0 || $text === false) {
                return null;
            }
            // pdftotext คั่นหน้าด้วย form feed และจบไฟล์ด้วย form feed หนึ่งตัว
            $pages = explode("\f", $text);
            if (count($pages) > 1 && trim(end($pages)) === '') {
                array_pop($pages);
            }

            return $pages;
        } finally {
            self::removeTree($dir);
        }
    }

    /**
     * @param string $configKey
     * @param string $name
     *
     * @return string|null
     */
    private static function findTool($configKey, $name)
    {
        $candidates = [];
        $cfg = \Kotchasan\Config::create();
        if (!empty($cfg->$configKey)) {
            $candidates[] = $cfg->$configKey;
        }
        foreach (['/usr/bin/', '/usr/local/bin/', '/opt/homebrew/bin/'] as $dir) {
            $candidates[] = $dir.$name;
        }
        foreach ($candidates as $path) {
            if (@is_file($path) && @is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return bool
     */
    private static function canRunProcess()
    {
        if (!function_exists('proc_open')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return !in_array('proc_open', $disabled, true);
    }

    /**
     * ฟอนต์ที่ LibreOffice จะใช้จริงแทน TH SarabunPSK
     *
     * @return array ['requested', 'used', 'exact', 'message']
     */
    public static function fontStatus()
    {
        $result = ['requested' => self::FONT, 'used' => null, 'exact' => false, 'message' => ''];
        if (!self::canRunProcess() || !@is_executable('/usr/bin/fc-match')) {
            $result['message'] = 'ตรวจฟอนต์บนเซิร์ฟเวอร์ไม่ได้ ถ้า PDF ไม่ใช่ TH SarabunPSK ให้ติดตั้งฟอนต์ตาม README';

            return $result;
        }
        $dir = self::makeTempDir();
        try {
            $env = ['HOME' => $dir, 'PATH' => getenv('PATH') ?: '/usr/bin:/bin'];
            $conf = self::fontsConf($dir);
            if ($conf !== null) {
                $env['FONTCONFIG_FILE'] = $conf;
            }
            list($code, $output) = self::run(['/usr/bin/fc-match', '-f', '%{family}', self::FONT], $env, $dir, 20);
        } finally {
            self::removeTree($dir);
        }
        $family = trim($output);
        $result['used'] = $family === '' ? null : $family;
        $result['exact'] = $code === 0 && preg_match('/TH\s?Sarabun/i', $family) === 1;
        if (!$result['exact']) {
            $compatible = preg_match('/Laksaman|Sarabun/i', $family) === 1;
            $result['message'] = 'เซิร์ฟเวอร์ไม่มีฟอนต์ TH SarabunPSK PDF จะใช้ฟอนต์ '.($family === '' ? 'อื่น' : $family).' แทน'
                .($compatible ? ' (ขนาดตัวอักษรเท่ากัน แต่หน้าตาต่างเล็กน้อย)' : ' ซึ่งขนาดไม่เท่ากัน การตัดบรรทัดอาจต่างจาก Word')
                .' ตรวจว่ามีไฟล์ modules/saraban/assets/Regular.ttf และ Bold.ttf';
        }

        return $result;
    }

    /**
     * ถ้าโปรเจ็คมีไฟล์ฟอนต์ ให้ fontconfig รู้จักโฟลเดอร์นั้นเพิ่ม (ไม่แตะการตั้งค่าของเครื่อง)
     *
     * @param string $dir โฟลเดอร์ชั่วคราว
     *
     * @return string|null พาธ fonts.conf
     */
    private static function fontsConf($dir)
    {
        // ฟอนต์ที่มากับโมดูล (modules/saraban/assets/) และฟอนต์ที่ผู้ดูแลวางเพิ่ม (datas/saraban/fonts/)
        $dirs = '';
        foreach ([\Saraban\Assets\Model::bundledDir(), self::fontDir()] as $fonts) {
            if (is_dir($fonts) && !empty(glob($fonts.'*.{ttf,TTF,otf,OTF}', GLOB_BRACE))) {
                $dirs .= '<dir>'.htmlspecialchars(rtrim(realpath($fonts), '/'), ENT_XML1).'</dir>';
            }
        }
        if ($dirs === '') {
            return null;
        }
        $xml = '<?xml version="1.0"?><!DOCTYPE fontconfig SYSTEM "fonts.dtd"><fontconfig>'
            .'<include ignore_missing="yes">/etc/fonts/fonts.conf</include>'
            .$dirs
            .'<cachedir>'.htmlspecialchars($dir.'/fccache', ENT_XML1).'</cachedir>'
            .'</fontconfig>';
        file_put_contents($dir.'/fonts.conf', $xml);

        return $dir.'/fonts.conf';
    }

    /**
     * เรียกโปรแกรมโดยไม่ผ่าน shell พร้อมจำกัดเวลา
     *
     * @param array $command
     * @param array $env
     * @param string $cwd
     * @param int $timeout
     *
     * @return array [exit code, output]
     */
    private static function run($command, $env, $cwd, $timeout = self::TIMEOUT)
    {
        $process = proc_open($command, [
            0 => ['file', $cwd.'/stdin', 'w'],
            1 => ['file', $cwd.'/stdout', 'w'],
            2 => ['file', $cwd.'/stderr', 'w']
        ], $pipes, $cwd, $env);
        if (!is_resource($process)) {
            return [-1, ''];
        }
        $deadline = microtime(true) + $timeout;
        $code = -1;
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $code = $status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($process, 9);
                proc_close($process);

                return [-1, 'หมดเวลา'];
            }
            usleep(100000);
        }
        proc_close($process);
        $output = @file_get_contents($cwd.'/stdout').@file_get_contents($cwd.'/stderr');

        return [$code, (string) $output];
    }

    /**
     * @return string
     */
    private static function makeTempDir()
    {
        $dir = rtrim(sys_get_temp_dir(), '/\\').'/saraban-'.bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0700) || !@mkdir($dir.'/out', 0700)) {
            throw new \RuntimeException('สร้างโฟลเดอร์ชั่วคราวสำหรับแปลงไฟล์ไม่ได้');
        }

        return $dir;
    }

    /**
     * @param string $path
     *
     * @return string
     */
    private static function fileUrl($path)
    {
        $path = str_replace('\\', '/', $path);

        return 'file://'.(substr($path, 0, 1) === '/' ? '' : '/').str_replace(' ', '%20', $path);
    }

    /**
     * ลบโฟลเดอร์ชั่วคราวทั้งต้น (เฉพาะที่อยู่ใต้ sys_get_temp_dir และขึ้นต้นด้วย saraban-)
     *
     * @param string $dir
     */
    private static function removeTree($dir)
    {
        $base = rtrim(sys_get_temp_dir(), '/\\').'/saraban-';
        if (strpos($dir, $base) !== 0 || !is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}

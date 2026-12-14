<?php
/**
 * @filesource modules/saraban/models/docx.php
 *
 * สร้างไฟล์ Word (.docx) จากบล็อกของ models/layout.php
 *
 * เขียน Office Open XML เองด้วย ZipArchive ไม่ต้องติดตั้งไลบรารีเพิ่ม
 * - ข้อความทุกชิ้นผ่าน htmlspecialchars(ENT_XML1) อักขระพิเศษจึงไม่ทำให้ไฟล์เสีย
 * - ตัวอักษร TH SarabunPSK 16pt ตั้งทั้ง ascii/hAnsi/cs (ภาษาไทยเป็น complex script)
 * - เลขหน้ากึ่งกลางด้านบนตั้งแต่หน้า 2 (หน้าแรกใช้หัวกระดาษว่างด้วย titlePg)
 * - ตราครุฑฝังในไฟล์ (word/media) และยึดตำแหน่งกับหน้ากระดาษ
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Saraban\Docx;

/**
 * ตัวสร้างไฟล์ Word
 */
class Model
{
    /**
     * ทวิป (1/20 pt) ต่อ มม.
     */
    const TWIP = 56.6929;

    /**
     * EMU ต่อ มม.
     */
    const EMU = 36000;

    /**
     * สร้างไฟล์ .docx
     *
     * @param array $layout ผลของ \Saraban\Layout\Model::build()
     * @param array $meta ['title' => ..., 'author' => ...]
     * @param string|null $garuda พาธไฟล์ภาพครุฑ (png/jpg) — null = ไม่ใส่ภาพ
     *
     * @return string เนื้อไฟล์ .docx
     */
    public static function render($layout, $meta, $garuda = null)
    {
        $image = null;
        if ($garuda !== null && is_file($garuda)) {
            $info = @getimagesize($garuda);
            if ($info && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) && $info[0] > 0 && $info[1] > 0) {
                $image = [
                    'path' => $garuda,
                    'ext' => $info[2] === IMAGETYPE_PNG ? 'png' : 'jpeg',
                    'ratio' => $info[0] / $info[1]
                ];
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sbx');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot create DOCX archive');
        }
        $zip->addFromString('[Content_Types].xml', self::contentTypes($image));
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('docProps/core.xml', self::core($meta));
        $zip->addFromString('docProps/app.xml', self::app());
        $zip->addFromString('word/document.xml', self::document($layout, $image));
        $zip->addFromString('word/_rels/document.xml.rels', self::documentRels($image));
        $zip->addFromString('word/styles.xml', self::styles($layout['page']));
        $zip->addFromString('word/settings.xml', self::settings());
        $zip->addFromString('word/fontTable.xml', self::fontTable($layout['page']['font']));
        $zip->addFromString('word/header1.xml', self::pageNumberHeader($layout['page']));
        $zip->addFromString('word/header2.xml', self::emptyHeader());
        if ($image) {
            $zip->addFile($image['path'], 'word/media/garuda.'.$image['ext']);
        }
        $zip->close();
        $content = file_get_contents($tmp);
        @unlink($tmp);

        return $content;
    }

    /**
     * @param array $layout
     * @param array|null $image
     *
     * @return string
     */
    private static function document($layout, $image)
    {
        $page = $layout['page'];
        $body = '';
        $drawingId = 1;
        foreach ($layout['blocks'] as $block) {
            $body .= self::paragraph($block, $page, $image, $drawingId);
        }
        $m = $page['margin'];
        $body .= '<w:sectPr>'
            .'<w:headerReference w:type="default" r:id="rIdHeaderDefault"/>'
            .'<w:headerReference w:type="first" r:id="rIdHeaderFirst"/>'
            .'<w:pgSz w:w="'.self::tw($page['width']).'" w:h="'.self::tw($page['height']).'"/>'
            .'<w:pgMar w:top="'.self::tw($m['top']).'" w:right="'.self::tw($m['right']).'" w:bottom="'.self::tw($m['bottom']).'" w:left="'.self::tw($m['left']).'" w:header="'.self::tw($page['header']).'" w:footer="'.self::tw(10).'" w:gutter="0"/>'
            .(isset($page['pageNumber']['digits']) && $page['pageNumber']['digits'] === 'thai' ? '<w:pgNumType w:fmt="thaiNumbers"/>' : '')
            .'<w:cols w:space="720"/>'
            .($page['pageNumber']['firstPage'] ? '' : '<w:titlePg/>')
            .'</w:sectPr>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            .' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            .' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            .' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<w:body>'.$body.'</w:body></w:document>';
    }

    /**
     * @param array $block
     * @param array $page
     * @param array|null $image
     * @param int $drawingId
     *
     * @return string
     */
    private static function paragraph($block, $page, $image, &$drawingId)
    {
        $ppr = '';
        if (!empty($block['keepNext'])) {
            $ppr .= '<w:keepNext/><w:keepLines/>';
        }
        if ($block['border'] === 'bottom') {
            $ppr .= '<w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="000000"/></w:pBdr>';
        }
        if (!empty($block['tabs'])) {
            $ppr .= '<w:tabs>';
            foreach ($block['tabs'] as $tab) {
                $ppr .= '<w:tab w:val="'.($tab['align'] === 'right' ? 'right' : 'left').'"'
                    .($tab['leader'] === 'dot' ? ' w:leader="dot"' : '')
                    .' w:pos="'.self::tw($tab['pos']).'"/>';
            }
            $ppr .= '</w:tabs>';
        }
        $spacing = ' w:before="'.(int) round($block['before'] * 20).'" w:after="0"';
        if ($block['line'] !== null) {
            $spacing .= ' w:line="'.(int) round($block['line'] * 20).'" w:lineRule="exact"';
        } else {
            $spacing .= ' w:line="240" w:lineRule="auto"';
        }
        $ppr .= '<w:spacing'.$spacing.'/>';
        $ind = '';
        foreach (['left', 'right', 'firstLine', 'hanging'] as $key) {
            if (!empty($block['ind'][$key])) {
                $ind .= ' w:'.$key.'="'.self::tw($block['ind'][$key]).'"';
            }
        }
        if ($ind !== '') {
            $ppr .= '<w:ind'.$ind.'/>';
        }
        $jc = [
            'left' => 'left',
            'center' => 'center',
            'right' => 'right',
            'both' => 'both',
            'thaiDistribute' => 'thaiDistribute'
        ];
        $ppr .= '<w:jc w:val="'.(isset($jc[$block['align']]) ? $jc[$block['align']] : 'left').'"/>';

        $runs = '';
        foreach ($block['runs'] as $run) {
            if (!empty($run['tab'])) {
                $runs .= '<w:r><w:tab/></w:r>';
            } elseif (isset($run['image'])) {
                if ($image) {
                    $runs .= '<w:r>'.self::drawing($run, $page, $image, $drawingId++).'</w:r>';
                }
            } elseif (empty($run['placeholder'])) {
                $runs .= self::textRun($run);
            }
        }

        return '<w:p><w:pPr>'.$ppr.'</w:pPr>'.$runs.'</w:p>';
    }

    /**
     * @param array $run
     *
     * @return string
     */
    private static function textRun($run)
    {
        $rpr = '';
        if (!empty($run['bold'])) {
            $rpr .= '<w:b/><w:bCs/>';
        }
        if (!empty($run['size'])) {
            $half = (int) round($run['size'] * 2);
            $rpr .= '<w:sz w:val="'.$half.'"/><w:szCs w:val="'.$half.'"/>';
        }

        return '<w:r>'.($rpr === '' ? '' : '<w:rPr>'.$rpr.'</w:rPr>')
            .'<w:t xml:space="preserve">'.self::esc($run['text']).'</w:t></w:r>';
    }

    /**
     * ภาพยึดหน้ากระดาษ (wrapNone — พื้นที่ของภาพจองไว้ด้วยย่อหน้าเว้นระยะแล้ว)
     *
     * @param array $run
     * @param array $page
     * @param array $image
     * @param int $id
     *
     * @return string
     */
    private static function drawing($run, $page, $image, $id)
    {
        $h = $run['height'];
        $w = $h * $image['ratio'];
        $x = $run['x'] === 'center' ? ($page['width'] - $w) / 2 : $page['margin']['left'];
        $cx = (int) round($w * self::EMU);
        $cy = (int) round($h * self::EMU);

        return '<w:drawing><wp:anchor distT="0" distB="0" distL="0" distR="0" simplePos="0" relativeHeight="'.(251658240 + $id).'" behindDoc="0" locked="1" layoutInCell="1" allowOverlap="1">'
            .'<wp:simplePos x="0" y="0"/>'
            .'<wp:positionH relativeFrom="page"><wp:posOffset>'.(int) round($x * self::EMU).'</wp:posOffset></wp:positionH>'
            .'<wp:positionV relativeFrom="page"><wp:posOffset>'.(int) round($run['y'] * self::EMU).'</wp:posOffset></wp:positionV>'
            .'<wp:extent cx="'.$cx.'" cy="'.$cy.'"/>'
            .'<wp:effectExtent l="0" t="0" r="0" b="0"/>'
            .'<wp:wrapNone/>'
            .'<wp:docPr id="'.$id.'" name="ตราครุฑ '.$id.'"/>'
            .'<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<pic:pic><pic:nvPicPr><pic:cNvPr id="'.$id.'" name="garuda.'.$image['ext'].'"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip r:embed="rIdGaruda"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            .'</pic:pic></a:graphicData></a:graphic></wp:anchor></w:drawing>';
    }

    /**
     * @param array $page
     *
     * @return string
     */
    private static function styles($page)
    {
        $font = self::esc($page['font']);
        $half = (int) round($page['size'] * 2);
        $fonts = '<w:rFonts w:ascii="'.$font.'" w:hAnsi="'.$font.'" w:eastAsia="'.$font.'" w:cs="'.$font.'"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr>'.$fonts
            .'<w:sz w:val="'.$half.'"/><w:szCs w:val="'.$half.'"/>'
            .'<w:lang w:val="th-TH" w:eastAsia="th-TH" w:bidi="th-TH"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr></w:pPrDefault>'
            .'</w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/>'
            .'<w:rPr>'.$fonts.'<w:sz w:val="'.$half.'"/><w:szCs w:val="'.$half.'"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Header"><w:name w:val="header"/><w:basedOn w:val="Normal"/>'
            .'<w:pPr><w:jc w:val="center"/></w:pPr></w:style>'
            .'<w:style w:type="character" w:default="1" w:styleId="DefaultParagraphFont"><w:name w:val="Default Paragraph Font"/><w:uiPriority w:val="1"/><w:semiHidden/></w:style>'
            .'</w:styles>';
    }

    /**
     * @return string
     */
    private static function settings()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:settings xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:defaultTabStop w:val="720"/>'
            .'<w:characterSpacingControl w:val="doNotCompress"/>'
            .'<w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat>'
            .'<w:themeFontLang w:val="th-TH" w:bidi="th-TH"/>'
            .'</w:settings>';
    }

    /**
     * @param string $font
     *
     * @return string
     */
    private static function fontTable($font)
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:fonts xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:font w:name="'.self::esc($font).'"><w:charset w:val="DE"/><w:family w:val="swiss"/><w:pitch w:val="variable"/></w:font>'
            .'</w:fonts>';
    }

    /**
     * หัวกระดาษหน้า 2 เป็นต้นไป: "- เลขหน้า -" กึ่งกลาง
     *
     * @param array $page
     *
     * @return string
     */
    private static function pageNumberHeader($page)
    {
        $n = $page['pageNumber'];
        $thai = isset($n['digits']) && $n['digits'] === 'thai';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:p><w:pPr><w:pStyle w:val="Header"/><w:jc w:val="center"/></w:pPr>'
            .'<w:r><w:t xml:space="preserve">'.self::esc($n['prefix']).'</w:t></w:r>'
            .'<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
            .'<w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>'
            .'<w:r><w:fldChar w:fldCharType="separate"/></w:r>'
            .'<w:r><w:t>'.($thai ? '๒' : '2').'</w:t></w:r>'
            .'<w:r><w:fldChar w:fldCharType="end"/></w:r>'
            .'<w:r><w:t xml:space="preserve">'.self::esc($n['suffix']).'</w:t></w:r>'
            .'</w:p></w:hdr>';
    }

    /**
     * หัวกระดาษหน้าแรก (ว่าง)
     *
     * @return string
     */
    private static function emptyHeader()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p><w:pPr><w:pStyle w:val="Header"/></w:pPr></w:p></w:hdr>';
    }

    /**
     * @param array|null $image
     *
     * @return string
     */
    private static function contentTypes($image)
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .($image ? '<Default Extension="'.$image['ext'].'" ContentType="image/'.$image['ext'].'"/>' : '')
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'<Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/>'
            .'<Override PartName="/word/fontTable.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.fontTable+xml"/>'
            .'<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            .'<Override PartName="/word/header2.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    /**
     * @return string
     */
    private static function rootRels()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param array|null $image
     *
     * @return string
     */
    private static function documentRels($image)
    {
        $base = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rIdStyles" Type="'.$base.'styles" Target="styles.xml"/>'
            .'<Relationship Id="rIdSettings" Type="'.$base.'settings" Target="settings.xml"/>'
            .'<Relationship Id="rIdFonts" Type="'.$base.'fontTable" Target="fontTable.xml"/>'
            .'<Relationship Id="rIdHeaderDefault" Type="'.$base.'header" Target="header1.xml"/>'
            .'<Relationship Id="rIdHeaderFirst" Type="'.$base.'header" Target="header2.xml"/>'
            .($image ? '<Relationship Id="rIdGaruda" Type="'.$base.'image" Target="media/garuda.'.$image['ext'].'"/>' : '')
            .'</Relationships>';
    }

    /**
     * @param array $meta
     *
     * @return string
     */
    private static function core($meta)
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.self::esc(isset($meta['title']) ? $meta['title'] : '').'</dc:title>'
            .'<dc:creator>'.self::esc(isset($meta['author']) ? $meta['author'] : '').'</dc:creator>'
            .'<dc:language>th-TH</dc:language>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:created>'
            .'<dcterms:modified xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:modified>'
            .'</cp:coreProperties>';
    }

    /**
     * @return string
     */
    private static function app()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Saraban</Application></Properties>';
    }

    /**
     * มม. → ทวิป
     *
     * @param float $mm
     *
     * @return int
     */
    private static function tw($mm)
    {
        return (int) round($mm * self::TWIP);
    }

    /**
     * @param string $text
     *
     * @return string
     */
    private static function esc($text)
    {
        return htmlspecialchars((string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

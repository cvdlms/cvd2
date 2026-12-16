<?php
/**
 * exporter.php — Tạo file Word (.docx) bằng PhpWord
 * Layout: A4 ngang, không màu nền, border đen, Times New Roman
 * Port từ eduvn/public/tools/matran sang CVD LMS
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/calculator.php';

// PhpWord: dùng vendor của CVD LMS
if (!class_exists('PhpOffice\PhpWord\PhpWord', false)) {
    $vendorPath = dirname(__DIR__, 3) . '/vendor/autoload.php';
    if (file_exists($vendorPath)) require_once $vendorPath;
}

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\TemplateProcessor;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Table as TableStyle;

/**
 * Đường dẫn file mẫu Word. Nếu tồn tại, hệ thống sẽ điền vào mẫu này;
 * nếu không, hệ thống dựng file trực tiếp bằng code (như trước đây).
 */
function matranTemplatePath(): string {
    return dirname(__DIR__, 2) . '/data/template_matran.docx';
}

/**
 * Vá tiêu đề cột "Đúng/Sai (0.25đ/ý)" trong file mẫu Word cũ thành giá trị động.
 * Với mẫu mới (đã có macro ${ds_pt_item}) hàm này không làm gì.
 */
function mtxPatchDsHeader(string $docxPath, float $dsPtPerItem): void {
    if (!class_exists('ZipArchive')) return;
    $zip = new \ZipArchive();
    if ($zip->open($docxPath) !== true) return;
    $xml = $zip->getFromName('word/document.xml');
    if ($xml === false || $xml === null || strpos($xml, '0.25đ/ý') === false) { $zip->close(); return; }
    $new = str_replace('0.25đ/ý', fmtPt($dsPtPerItem) . 'đ/ý', $xml);
    $zip->addFromString('word/document.xml', $new); // thay tại chỗ, giữ nguyên thứ tự entry
    $zip->close();
}

/** Escape ký tự đặc biệt trước khi chèn vào XML của file Word. */
function mtxEsc(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8');
}

const BORDER_SZ  = 8;
const BORDER_CLR = '000000';
const FONT_NAME  = 'Times New Roman';
const FONT_SIZE  = 10;
const FONT_TITLE = 13;

define('CW', [2800, 804, 803, 803, 803, 803, 803, 803, 803, 803, 850, 850, 850, 1400, 700]);

/**
 * Độ rộng 16 cột của bảng Ma trận (giống cấu trúc mẫu Bộ GD&ĐT):
 * [0]TT [1]Chương/chủ đề [2]Đơn vị kiến thức [3..11] 9 cột Biết/Hiểu/VD của
 * TNKQ-Nhiều lựa chọn / TNKQ-Đúng-Sai / Tự luận, [12..14] Tổng Biết/Hiểu/VD, [15] Tỉ lệ % điểm.
 */
function buildCW(): array {
    $total  = CONTENT_W;
    $cTT    = 500;
    $cChu   = 1900;
    $cDv    = 2300;
    $cTyLe  = 900;
    $cTong  = 700; // mỗi cột Tổng Biết/Hiểu/VD
    $fixed  = $cTT + $cChu + $cDv + $cTyLe + $cTong * 3;
    $remain = $total - $fixed;
    $each   = intdiv($remain, 9);
    $extra  = $remain - $each * 9;
    $cols   = array_fill(0, 9, $each);
    for ($i = 0; $i < $extra; $i++) $cols[$i]++;
    return array_merge([$cTT, $cChu, $cDv], $cols, [$cTong, $cTong, $cTong, $cTyLe]);
}

/**
 * Độ rộng 14 cột của bảng Bản đặc tả:
 * [0]TT [1]Chủ đề/Chương [2]Đơn vị kiến thức [3]Yêu cầu cần đạt [4]Câu
 * [5..13] 9 cột Biết/Hiểu/Vận dụng của TNKQ-Nhiều lựa chọn / Đúng-Sai / Tự luận.
 */
function buildDacTaCW(): array {
    $total  = CONTENT_W;
    $cTT    = 500;
    $cChu   = 1600;
    $cDv    = 1600;
    $cYc    = 3600;
    $cCau   = 1100;
    $fixed  = $cTT + $cChu + $cDv + $cYc + $cCau;
    $remain = $total - $fixed;
    $each   = intdiv($remain, 9);
    $extra  = $remain - $each * 9;
    $cols   = array_fill(0, 9, $each);
    for ($i = 0; $i < $extra; $i++) $cols[$i]++;
    return array_merge([$cTT, $cChu, $cDv, $cYc, $cCau], $cols);
}

/** Hiển thị tổng số câu/ý của một mức độ: số câu (TNKQ + tự luận) và số ý Đúng/Sai. */
function fmtLevelTotal(int $cau, int $y): string {
    if ($cau <= 0 && $y <= 0) return '';
    if ($cau > 0 && $y > 0) return $cau . 'c+' . $y . 'ý';
    return $cau > 0 ? $cau . 'c' : $y . 'ý';
}

function exportMatranWord(array $unitData, array $ctx, array $meta, string $type): void {
    $subj   = preg_replace('/[^a-zA-Z0-9\-_]/', '', str_replace(' ', '-', $meta['subject']));
    $fname  = match($type) { 'matran' => 'ma-tran', 'dacta' => 'dac-ta', default => 'ma-tran-dac-ta' };
    $fname .= "-{$subj}-lop{$meta['grade']}-{$meta['semester']}.docx";
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Cache-Control: max-age=0');

    // Ưu tiên điền vào file mẫu Word (nếu có)
    $tplPath = matranTemplatePath();
    if (is_file($tplPath) && class_exists('PhpOffice\PhpWord\TemplateProcessor')) {
        try {
            $processor = renderMatranTemplate($tplPath, $unitData, $ctx, $meta, $type);
            $tmp = tempnam(sys_get_temp_dir(), 'cvdmatran');
            if ($tmp !== false) {
                $tmpDocx = $tmp . '.docx';
                @unlink($tmp);
                $processor->saveAs($tmpDocx);
                mtxPatchDsHeader($tmpDocx, $ctx['ds_pt_per_item'] ?? 0.25);
                readfile($tmpDocx);
                @unlink($tmpDocx);
                return;
            }
        } catch (\Throwable $e) {
            error_log('CVD Matran: xuất theo mẫu thất bại, chuyển sang dựng trực tiếp. ' . $e->getMessage());
        }
    }

    $phpWord = buildMatranDoc($unitData, $ctx, $meta, $type);
    \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007')->save('php://output');
}

/**
 * Điền dữ liệu vào file mẫu Word (teacher/data/template_matran.docx).
 */
function renderMatranTemplate(string $tplPath, array $unitData, array $ctx, array $meta, string $type): TemplateProcessor {
    $tpl = new TemplateProcessor($tplPath);

    // Chọn phần cần xuất: ma trận, đặc tả hay cả hai
    // cloneBlock($name, 1) giữ lại block (đồng thời xoá 2 dòng đánh dấu),
    // cloneBlock($name, 0) xoá hẳn block.
    $tpl->cloneBlock('block_matran', ($type === 'dacta')  ? 0 : 1);
    $tpl->cloneBlock('block_pb',     ($type === 'all')    ? 1 : 0);
    $tpl->cloneBlock('block_dacta',  ($type === 'matran') ? 0 : 1);

    // Macro dùng chung
    $tpl->setValues([
        'school'     => mtxEsc($meta['school']),
        'subject'    => mtxEsc($meta['subject']),
        'grade'      => mtxEsc($meta['grade']),
        'examType'   => mtxEsc($meta['examType']),
        'semester'   => mtxEsc($meta['semester']),
        'year'       => mtxEsc($meta['year']),
        'duration'   => mtxEsc($meta['duration']),
        'tnkq_per_q' => (string)(float)$ctx['tnkq_per_q'],
        'ds_pt_item' => fmtPt((float)($ctx['ds_pt_per_item'] ?? 0.25)),
    ]);

    if ($type === 'matran' || $type === 'all') {
        fillMatranBlock($tpl, $unitData, $ctx);
    }
    if ($type === 'dacta' || $type === 'all') {
        fillDacTaBlock($tpl, $unitData);
    }

    return $tpl;
}

function fillMatranBlock(TemplateProcessor $tpl, array $unitData, array $ctx): void {
    $tnkq_per_q     = $ctx['tnkq_per_q'];
    $ds_pt_per_item = $ctx['ds_pt_per_item'];
    $tl_per_q       = $ctx['tl_per_q'];

    $n = count($unitData);
    $tpl->cloneRow('m_nd', $n);
    $tot = array_fill_keys(['tnb','tth','tvd','dnb','dth','dvd','lnb','lth','lvd'], 0);
    foreach ($unitData as $i => $u) {
        $r = $i + 1;
        $tpl->setValue("m_nd#$r", mtxEsc($u['nd']));
        $tpl->setValue("m_dv#$r", mtxEsc($u['dv']));
        $tpl->setValue("m_tiet#$r", (string)$u['tiet']);
        $tpl->setValue("m_tnkq_nb#$r", fmtNums($u['tnkq_nb_nums']));
        $tpl->setValue("m_tnkq_th#$r", fmtNums($u['tnkq_th_nums']));
        $tpl->setValue("m_tnkq_vd#$r", fmtNums($u['tnkq_vd_nums']));
        $tpl->setValue("m_ds_nb#$r",   fmtNums($u['ds_nb_nums']));
        $tpl->setValue("m_ds_th#$r",   fmtNums($u['ds_th_nums']));
        $tpl->setValue("m_ds_vd#$r",   fmtNums($u['ds_vd_nums']));
        $tpl->setValue("m_tl_nb#$r",   fmtNums($u['tl_nb_nums']));
        $tpl->setValue("m_tl_th#$r",   fmtNums($u['tl_th_nums']));
        $tpl->setValue("m_tl_vd#$r",   fmtNums($u['tl_vd_nums']));

        $tpl->setValue("m_tong_nb#$r", mtxEsc(fmtLevelTotal($u['u_tnkq_nb'] + $u['u_tl_nb'], $u['u_ds_nb'])));
        $tpl->setValue("m_tong_th#$r", mtxEsc(fmtLevelTotal($u['u_tnkq_th'] + $u['u_tl_th'], $u['u_ds_th'])));
        $tpl->setValue("m_tong_vd#$r", mtxEsc(fmtLevelTotal($u['u_tnkq_vd'] + $u['u_tl_vd'], $u['u_ds_vd'])));
        $pts = ($u['u_tnkq_nb']+$u['u_tnkq_th']+$u['u_tnkq_vd'])*$tnkq_per_q
             + ($u['u_ds_nb']+$u['u_ds_th']+$u['u_ds_vd'])*$ds_pt_per_item
             + ($u['u_tl_nb']+$u['u_tl_th']+$u['u_tl_vd'])*$tl_per_q;
        $tpl->setValue("m_pts#$r", fmtPt($pts).'đ');
        $tpl->setValue("m_ratio#$r", round($u['ratio']*100).'%');

        $tot['tnb']+=$u['u_tnkq_nb']; $tot['tth']+=$u['u_tnkq_th']; $tot['tvd']+=$u['u_tnkq_vd'];
        $tot['dnb']+=$u['u_ds_nb'];   $tot['dth']+=$u['u_ds_th'];   $tot['dvd']+=$u['u_ds_vd'];
        $tot['lnb']+=$u['u_tl_nb'];   $tot['lth']+=$u['u_tl_th'];   $tot['lvd']+=$u['u_tl_vd'];
    }

    $totTNKQ=$tot['tnb']+$tot['tth']+$tot['tvd']; $totDS=$tot['dnb']+$tot['dth']+$tot['dvd']; $totTL=$tot['lnb']+$tot['lth']+$tot['lvd'];
    $ptsTNKQ=$totTNKQ*$tnkq_per_q; $ptsDS=$totDS*$ds_pt_per_item; $ptsTL=$totTL*$tl_per_q; $grand=$ptsTNKQ+$ptsDS+$ptsTL;
    $pTNKQ=$grand>0?round($ptsTNKQ/$grand*100):0; $pDS=$grand>0?round($ptsDS/$grand*100):0; $pTL=100-$pTNKQ-$pDS;

    $tpl->setValues([
        'm_t_tnb' => $tot['tnb'].'c', 'm_t_tth' => $tot['tth'].'c', 'm_t_tvd' => $tot['tvd'].'c',
        'm_t_dnb' => $tot['dnb'].'ý', 'm_t_dth' => $tot['dth'].'ý', 'm_t_dvd' => $tot['dvd'].'ý',
        'm_t_lnb' => $tot['lnb'].'c', 'm_t_lth' => $tot['lth'].'c', 'm_t_lvd' => $tot['lvd'].'c',
        'm_t_tong_nb' => fmtLevelTotal($tot['tnb'] + $tot['lnb'], $tot['dnb']),
        'm_t_tong_th' => fmtLevelTotal($tot['tth'] + $tot['lth'], $tot['dth']),
        'm_t_tong_vd' => fmtLevelTotal($tot['tvd'] + $tot['lvd'], $tot['dvd']),
        'm_p_tnkq' => fmtPt($ptsTNKQ).'đ', 'm_p_ds' => fmtPt($ptsDS).'đ', 'm_p_tl' => fmtPt($ptsTL).'đ',
        'm_p_total' => fmtPt($grand).'đ',
        'm_r_tnkq' => $pTNKQ.'%', 'm_r_ds' => $pDS.'%', 'm_r_tl' => $pTL.'%',
    ]);
}

function fillDacTaBlock(TemplateProcessor $tpl, array $unitData): void {
    $n = count($unitData);
    $tpl->cloneRow('d_nd', $n);
    foreach ($unitData as $i => $u) {
        $r = $i + 1;
        $tpl->setValue("d_nd#$r", mtxEsc($u['nd']));
        $tpl->setValue("d_dv#$r", mtxEsc($u['dv']));
        $tpl->setComplexValue("d_yccd#$r", reqTextRun($u['muc']));
        $tpl->setValue("d_tnkq_nb#$r", fmtNums($u['tnkq_nb_nums']));
        $tpl->setValue("d_tnkq_th#$r", fmtNums($u['tnkq_th_nums']));
        $tpl->setValue("d_tnkq_vd#$r", fmtNums($u['tnkq_vd_nums']));
        $tpl->setValue("d_ds_nb#$r",   fmtNums($u['ds_nb_nums']));
        $tpl->setValue("d_ds_th#$r",   fmtNums($u['ds_th_nums']));
        $tpl->setValue("d_ds_vd#$r",   fmtNums($u['ds_vd_nums']));
        $tpl->setValue("d_tl_nb#$r",   fmtNums($u['tl_nb_nums']));
        $tpl->setValue("d_tl_th#$r",   fmtNums($u['tl_th_nums']));
        $tpl->setValue("d_tl_vd#$r",   fmtNums($u['tl_vd_nums']));
    }
}

/**
 * Yêu cầu cần đạt dạng nhiều dòng (Nhận biết / Thông hiểu / Vận dụng).
 */
function reqTextRun(array $muc): TextRun {
    $run = new TextRun(['alignment' => Jc::START, 'spaceAfter' => 0, 'spaceBefore' => 0]);
    $groups = [
        ['Nhận biết:',  getReqText($muc, 'NB')],
        ['Thông hiểu:', getReqText($muc, 'TH')],
        ['Vận dụng:',   getReqText($muc, 'VD')],
    ];
    $first = true;
    foreach ($groups as [$label, $items]) {
        if (!$items) continue;
        if (!$first) $run->addTextBreak();
        $run->addText(htmlspecialchars($label), fnt(9, true));
        foreach ($items as $r) {
            $run->addTextBreak();
            $run->addText(htmlspecialchars($r), fnt(9, false));
        }
        $first = false;
    }
    return $run;
}

function buildMatranDoc(array $unitData, array $ctx, array $meta, string $type): PhpWord {
    $phpWord = new PhpWord();
    $phpWord->setDefaultFontName(FONT_NAME);
    $phpWord->setDefaultFontSize(FONT_SIZE);
    $section = $phpWord->addSection([
        'orientation' => 'landscape', 'pageSizeW' => 16838, 'pageSizeH' => 11906,
        'marginTop' => MARGIN_TOP, 'marginBottom' => MARGIN_BTM,
        'marginLeft' => MARGIN_L,  'marginRight'  => MARGIN_R,
    ]);
    if ($type === 'matran' || $type === 'all') buildMaTran($section, $unitData, $ctx, $meta);
    if ($type === 'dacta'  || $type === 'all') {
        if ($type === 'all') $section->addPageBreak();
        buildDacTa($section, $unitData, $ctx, $meta);
    }
    return $phpWord;
}

function buildMaTran($section, array $unitData, array $ctx, array $meta): void {
    extract($ctx);
    $cw = buildCW();
    wText($section, mb_strtoupper($meta['school'], 'UTF-8'), FONT_TITLE, true, Jc::CENTER);
    wText($section, 'MA TRẬN ĐỀ KIỂM TRA', FONT_TITLE, true, Jc::CENTER);
    wText($section, "Môn: {$meta['subject']}   Lớp: {$meta['grade']}   {$meta['examType']} {$meta['semester']} – Năm học {$meta['year']}   Thời gian: {$meta['duration']} phút", 10, false, Jc::CENTER, true);

    $tbl = $section->addTable(tblStyle());

    // ── Header 4 dòng (giống mẫu Bộ GD&ĐT) ──
    $tbl->addRow(wdPt(22));
    wTh($tbl, $cw[0], 'TT', true, 4);
    wTh($tbl, $cw[1], "Chương/\nchủ đề", true, 4);
    wTh($tbl, $cw[2], 'Nội dung/đơn vị kiến thức', true, 4);
    wThSpan($tbl, array_sum(array_slice($cw, 3, 12)), 'Mức độ đánh giá', 12);
    wTh($tbl, $cw[15], "Tỉ lệ\n% điểm", true, 4);

    $tbl->addRow(wdPt(20));
    wThContinue($tbl, $cw[0]); wThContinue($tbl, $cw[1]); wThContinue($tbl, $cw[2]);
    wThSpan($tbl, array_sum(array_slice($cw, 3, 6)), 'TNKQ', 6);
    wThSpan($tbl, array_sum(array_slice($cw, 9, 3)), 'Tự luận', 3);
    wThSpan($tbl, array_sum(array_slice($cw, 12, 3)), 'Tổng', 3);
    wThContinue($tbl, $cw[15]);

    $tbl->addRow(wdPt(20));
    wThContinue($tbl, $cw[0]); wThContinue($tbl, $cw[1]); wThContinue($tbl, $cw[2]);
    wThSpan($tbl, array_sum(array_slice($cw, 3, 3)), 'Nhiều lựa chọn', 3);
    wThSpan($tbl, array_sum(array_slice($cw, 6, 3)), 'Đúng - Sai', 3);
    wThSpanContinue($tbl, array_sum(array_slice($cw, 9, 3)), 3);
    wThSpanContinue($tbl, array_sum(array_slice($cw, 12, 3)), 3);
    wThContinue($tbl, $cw[15]);

    $tbl->addRow(wdPt(20));
    wThContinue($tbl, $cw[0]); wThContinue($tbl, $cw[1]); wThContinue($tbl, $cw[2]);
    for ($i = 0; $i < 12; $i++) wTh($tbl, $cw[3 + $i], ['Biết', 'Hiểu', 'VD'][$i % 3], false);
    wThContinue($tbl, $cw[15]);

    // ── Dữ liệu: gộp TT/Chương-chủ đề theo nhóm chủ đề liền kề ──
    $spans = mtnChuDeSpans($unitData);
    $tot = array_fill_keys(['tnb','tth','tvd','dnb','dth','dvd','lnb','lth','lvd'], 0);
    foreach ($unitData as $u) {
        $tot['tnb']+=$u['u_tnkq_nb']; $tot['tth']+=$u['u_tnkq_th']; $tot['tvd']+=$u['u_tnkq_vd'];
        $tot['dnb']+=$u['u_ds_nb'];   $tot['dth']+=$u['u_ds_th'];   $tot['dvd']+=$u['u_ds_vd'];
        $tot['lnb']+=$u['u_tl_nb'];   $tot['lth']+=$u['u_tl_th'];   $tot['lvd']+=$u['u_tl_vd'];
    }
    $totTNKQ=$tot['tnb']+$tot['tth']+$tot['tvd']; $totDS=$tot['dnb']+$tot['dth']+$tot['dvd']; $totTL=$tot['lnb']+$tot['lth']+$tot['lvd'];
    $ptsTNKQ=$totTNKQ*$tnkq_per_q; $ptsDS=$totDS*$ds_pt_per_item; $ptsTL=$totTL*$tl_per_q; $grand=$ptsTNKQ+$ptsDS+$ptsTL;
    $nb_s=$tot['tnb']*$tnkq_per_q+$tot['dnb']*$ds_pt_per_item+$tot['lnb']*$tl_per_q;
    $th_s=$tot['tth']*$tnkq_per_q+$tot['dth']*$ds_pt_per_item+$tot['lth']*$tl_per_q;
    $vd_s=$tot['tvd']*$tnkq_per_q+$tot['dvd']*$ds_pt_per_item+$tot['lvd']*$tl_per_q;

    $ttCounter = 0;
    foreach ($unitData as $i => $u) {
        $tbl->addRow(0, ['cantSplit' => false]);
        if ($spans[$i] > 0) {
            $ttCounter++;
            wTdVMerge($tbl, $cw[0], (string)$ttCounter, 'restart');
            wTdVMerge($tbl, $cw[1], $u['nd'], 'restart', Jc::START, true);
        } else {
            wTdVMerge($tbl, $cw[0], '', 'continue');
            wTdVMerge($tbl, $cw[1], '', 'continue', Jc::START, true);
        }
        wTdLeft($tbl, $cw[2], $u['dv']);

        wTd($tbl, $cw[3], fmtCountParen($u['tnkq_nb_nums'])); wTd($tbl, $cw[4], fmtCountParen($u['tnkq_th_nums'])); wTd($tbl, $cw[5], fmtCountParen($u['tnkq_vd_nums']));
        wTd($tbl, $cw[6], fmtCountParen($u['ds_nb_nums'], true)); wTd($tbl, $cw[7], fmtCountParen($u['ds_th_nums'], true)); wTd($tbl, $cw[8], fmtCountParen($u['ds_vd_nums'], true));
        wTd($tbl, $cw[9], fmtCountParen($u['tl_nb_nums'])); wTd($tbl, $cw[10], fmtCountParen($u['tl_th_nums'])); wTd($tbl, $cw[11], fmtCountParen($u['tl_vd_nums']));

        $sumB = $u['u_tnkq_nb'] + $u['u_ds_nb'] + $u['u_tl_nb'];
        $sumH = $u['u_tnkq_th'] + $u['u_ds_th'] + $u['u_tl_th'];
        $sumV = $u['u_tnkq_vd'] + $u['u_ds_vd'] + $u['u_tl_vd'];
        wTd($tbl, $cw[12], $sumB > 0 ? (string)$sumB : '');
        wTd($tbl, $cw[13], $sumH > 0 ? (string)$sumH : '');
        wTd($tbl, $cw[14], $sumV > 0 ? (string)$sumV : '');

        $pts = ($u['u_tnkq_nb']+$u['u_tnkq_th']+$u['u_tnkq_vd'])*$tnkq_per_q + ($u['u_ds_nb']+$u['u_ds_th']+$u['u_ds_vd'])*$ds_pt_per_item + ($u['u_tl_nb']+$u['u_tl_th']+$u['u_tl_vd'])*$tl_per_q;
        $pct = $grand > 0 ? $pts / $grand * 100 : 0;
        wTd($tbl, $cw[15], fmtPctVi($pct), true);
    }

    // ── 3 dòng tổng kết ──
    $tbl->addRow(wdPt(22));
    wTdBSpanLeft($tbl, $cw[0]+$cw[1]+$cw[2], 'Tổng số câu/ý', 3);
    wTdB($tbl,$cw[3],$tot['tnb']?:''); wTdB($tbl,$cw[4],$tot['tth']?:''); wTdB($tbl,$cw[5],$tot['tvd']?:'');
    wTdB($tbl,$cw[6],$tot['dnb']?:''); wTdB($tbl,$cw[7],$tot['dth']?:''); wTdB($tbl,$cw[8],$tot['dvd']?:'');
    wTdB($tbl,$cw[9],$tot['lnb']?:''); wTdB($tbl,$cw[10],$tot['lth']?:''); wTdB($tbl,$cw[11],$tot['lvd']?:'');
    wTdB($tbl,$cw[12],($tot['tnb']+$tot['dnb']+$tot['lnb'])?:''); wTdB($tbl,$cw[13],($tot['tth']+$tot['dth']+$tot['lth'])?:''); wTdB($tbl,$cw[14],($tot['tvd']+$tot['dvd']+$tot['lvd'])?:'');
    wTdB($tbl,$cw[15],'');

    $tbl->addRow(wdPt(22));
    wTdBSpanLeft($tbl, $cw[0]+$cw[1]+$cw[2], 'Tổng số điểm', 3);
    wTdB($tbl,$cw[3],fmtPt($tot['tnb']*$tnkq_per_q)); wTdB($tbl,$cw[4],fmtPt($tot['tth']*$tnkq_per_q)); wTdB($tbl,$cw[5],fmtPt($tot['tvd']*$tnkq_per_q));
    wTdB($tbl,$cw[6],fmtPt($tot['dnb']*$ds_pt_per_item)); wTdB($tbl,$cw[7],fmtPt($tot['dth']*$ds_pt_per_item)); wTdB($tbl,$cw[8],fmtPt($tot['dvd']*$ds_pt_per_item));
    wTdB($tbl,$cw[9],fmtPt($tot['lnb']*$tl_per_q)); wTdB($tbl,$cw[10],fmtPt($tot['lth']*$tl_per_q)); wTdB($tbl,$cw[11],fmtPt($tot['lvd']*$tl_per_q));
    wTdB($tbl,$cw[12],fmtPt($nb_s)); wTdB($tbl,$cw[13],fmtPt($th_s)); wTdB($tbl,$cw[14],fmtPt($vd_s));
    wTdB($tbl,$cw[15],fmtPt($grand));

    $pTNKQ = $grand>0 ? round($ptsTNKQ/$grand*100) : 0;
    $pDS   = $grand>0 ? round($ptsDS/$grand*100)   : 0;
    $pTL   = 100 - $pTNKQ - $pDS;
    $pNb   = $grand>0 ? round($nb_s/$grand*100) : 0;
    $pTh   = $grand>0 ? round($th_s/$grand*100) : 0;
    $pVd   = 100 - $pNb - $pTh;

    $tbl->addRow(wdPt(22));
    wTdBSpanLeft($tbl, $cw[0]+$cw[1]+$cw[2], 'Tỉ lệ %', 3);
    wTdBSpan($tbl,array_sum(array_slice($cw,3,3)),$pTNKQ.'%',3);
    wTdBSpan($tbl,array_sum(array_slice($cw,6,3)),$pDS.'%',3);
    wTdBSpan($tbl,array_sum(array_slice($cw,9,3)),$pTL.'%',3);
    wTdB($tbl,$cw[12],$pNb.'%'); wTdB($tbl,$cw[13],$pTh.'%'); wTdB($tbl,$cw[14],$pVd.'%');
    wTdB($tbl,$cw[15],'100%');
}

function buildDacTa($section, array $unitData, array $ctx, array $meta): void {
    wText($section,'BẢN ĐẶC TẢ ĐỀ KIỂM TRA',FONT_TITLE,true,Jc::CENTER);
    wText($section,"Môn: {$meta['subject']}   Lớp: {$meta['grade']}   {$meta['examType']} {$meta['semester']} – Năm học {$meta['year']}",10,false,Jc::CENTER,true);
    $dcw = buildDacTaCW();
    $tbl = $section->addTable(tblStyle());

    // ── Header 4 dòng ──
    $tbl->addRow(wdPt(22));
    wTh($tbl,$dcw[0],'TT',true,4);
    wTh($tbl,$dcw[1],'Chủ đề/Chương',true,4);
    wTh($tbl,$dcw[2],'Nội dung/đơn vị kiến thức',true,4);
    wTh($tbl,$dcw[3],'Yêu cầu cần đạt',true,4);
    wTh($tbl,$dcw[4],'Câu',true,4);
    wThSpan($tbl,array_sum(array_slice($dcw,5,9)),'Số câu hỏi ở các mức độ đánh giá',9);

    $tbl->addRow(wdPt(20));
    for ($i=0;$i<5;$i++) wThContinue($tbl,$dcw[$i]);
    wThSpan($tbl,array_sum(array_slice($dcw,5,6)),'TNKQ',6);
    wThSpan($tbl,array_sum(array_slice($dcw,11,3)),'Tự luận',3);

    $tbl->addRow(wdPt(20));
    for ($i=0;$i<5;$i++) wThContinue($tbl,$dcw[$i]);
    wThSpan($tbl,array_sum(array_slice($dcw,5,3)),'Nhiều lựa chọn',3);
    wThSpan($tbl,array_sum(array_slice($dcw,8,3)),'Đúng - Sai',3);
    wThSpanContinue($tbl,array_sum(array_slice($dcw,11,3)),3);

    $tbl->addRow(wdPt(20));
    for ($i=0;$i<5;$i++) wThContinue($tbl,$dcw[$i]);
    for ($i=0;$i<9;$i++) wTh($tbl,$dcw[5+$i],['Biết','Hiểu','Vận dụng'][$i%3],false);

    // ── Dữ liệu: mỗi dòng = 1 (đơn vị, mức độ) ──
    $ttCounter = 0;
    foreach (mtnDacTaRows($unitData) as $r) {
        $u = $r['u']; $lvl = $r['level'];
        $tbl->addRow(0, ['cantSplit' => false]);

        if ($r['isChuDeFirst']) {
            $ttCounter++;
            wTdVMerge($tbl, $dcw[0], (string)$ttCounter, 'restart');
            wTdVMerge($tbl, $dcw[1], $u['nd'], 'restart', Jc::START, true);
        } else {
            wTdVMerge($tbl, $dcw[0], '', 'continue');
            wTdVMerge($tbl, $dcw[1], '', 'continue', Jc::START, true);
        }
        if ($r['isUnitFirst']) {
            wTdVMerge($tbl, $dcw[2], $u['dv'], 'restart', Jc::START);
        } else {
            wTdVMerge($tbl, $dcw[2], '', 'continue', Jc::START);
        }

        $cell = $tbl->addCell($dcw[3], tdStyle('left'));
        $cell->addText(htmlspecialchars(dacTaLevelLabel($lvl)), fnt(9, true), para(Jc::START));
        foreach (getReqText($u['muc'], $lvl) as $req) {
            $cell->addText(htmlspecialchars('– ' . $req), fnt(9, false), para(Jc::START));
        }

        $cauCell = $tbl->addCell($dcw[4], tdStyle());
        foreach (dacTaCauLines($u, $lvl) as $cl) {
            $cauCell->addText(htmlspecialchars($cl), fnt(9, false), para(Jc::CENTER));
        }

        $colIdx = 5;
        foreach (['tnkq', 'ds', 'tl'] as $type) {
            foreach (['NB', 'TH', 'VD'] as $colLvl) {
                $val = ($colLvl === $lvl) ? dacTaCount($u, $lvl, $type) : '';
                wTd($tbl, $dcw[$colIdx], $val);
                $colIdx++;
            }
        }
    }
}

function tblStyle(): array { return ['borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ,'cellMarginTop'=>30,'cellMarginBottom'=>30,'cellMarginLeft'=>60,'cellMarginRight'=>60,'width'=>CONTENT_W,'unit'=>TblWidth::TWIP,'layout'=>TableStyle::LAYOUT_FIXED]; }
function tdStyle(string $align='center'): array { return ['valign'=>'center','borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ]; }
function fnt(int $size=FONT_SIZE, bool $bold=false): array { return ['name'=>FONT_NAME,'size'=>$size,'bold'=>$bold]; }
function para(string $jc=Jc::CENTER, int $spaceAfter=0): array { return ['alignment'=>$jc,'spaceAfter'=>$spaceAfter,'spaceBefore'=>0]; }
function wdPt(int $pt): int { return $pt*20; }
function wTh($tbl, int $w, string $text, bool $bold=true, int $rowspan=1): void { $style=['valign'=>'center','borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ]; if($rowspan>1)$style['vMerge']='restart'; $cell=$tbl->addCell($w,$style); foreach(explode("\n",$text) as $line)$cell->addText(htmlspecialchars($line),fnt(FONT_SIZE,$bold),para(Jc::CENTER)); }
function wThSpan($tbl, int $w, string $text, int $span): void { $cell=$tbl->addCell($w,['valign'=>'center','gridSpan'=>$span,'borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ]); foreach(explode("\n",$text) as $line)$cell->addText(htmlspecialchars($line),fnt(FONT_SIZE,true),para(Jc::CENTER)); }
function wThContinue($tbl, int $w): void { $tbl->addCell($w,['vMerge'=>'continue','borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ]); }
function wThSpanContinue($tbl, int $w, int $span): void { $tbl->addCell($w,['valign'=>'center','gridSpan'=>$span,'vMerge'=>'continue','borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ]); }
/** Ô dữ liệu gộp dọc (TT / Chủ đề / Đơn vị kiến thức) xuyên suốt nhiều dòng: 'restart' ghi nội dung, 'continue' để trống. */
function wTdVMerge($tbl, int $w, string $text, string $mode, string $jc = Jc::CENTER, bool $bold = false): void {
    $cell = $tbl->addCell($w, ['valign'=>'center','vMerge'=>$mode,'borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ]);
    if ($mode === 'restart') $cell->addText(htmlspecialchars($text), fnt(FONT_SIZE, $bold), para($jc));
}
function wTdBSpanLeft($tbl, int $w, string $text, int $span): void { $cell=$tbl->addCell($w,['valign'=>'center','gridSpan'=>$span,'borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ]); $cell->addText(htmlspecialchars($text),fnt(FONT_SIZE,true),para(Jc::START)); }
function wTd($tbl, int $w, string $text, bool $bold=false, string $jc=Jc::CENTER, int $size=FONT_SIZE): void { $cell=$tbl->addCell($w,tdStyle()); $cell->addText(htmlspecialchars($text),fnt($size,$bold),para($jc)); }
function wTdLeft($tbl, int $w, string $text, int $size=FONT_SIZE): void { $cell=$tbl->addCell($w,tdStyle('left')); $cell->addText(htmlspecialchars($text),fnt($size),para(Jc::START)); }
function wTdB($tbl, int $w, string $text, string $jc=Jc::CENTER): void { $cell=$tbl->addCell($w,tdStyle()); $cell->addText(htmlspecialchars($text),fnt(FONT_SIZE,true),para($jc)); }
function wTdBSpan($tbl, int $w, string $text, int $span, string $jc=Jc::CENTER): void { $cell=$tbl->addCell($w,['valign'=>'center','gridSpan'=>$span,'borderColor'=>BORDER_CLR,'borderSize'=>BORDER_SZ]); $cell->addText(htmlspecialchars($text),fnt(FONT_SIZE,true),para($jc)); }
function wText($section, string $text, int $size, bool $bold, string $jc=Jc::START, bool $italic=false): void { $section->addText(htmlspecialchars($text),['name'=>FONT_NAME,'size'=>$size,'bold'=>$bold,'italic'=>$italic],['alignment'=>$jc,'spaceAfter'=>60,'spaceBefore'=>0]); }

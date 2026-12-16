<?php
/**
 * export_dapan.php — Xuất Đáp án cho một đề đã tạo (tham chiếu examId lưu bởi export_de.php)
 *
 * Input GET/POST: exam_id
 * Output: file .docx (Đáp án, chỉ Câu/Đáp án — không mức độ/điểm)
 */

session_name('CVD_TEACHER_SESSION');
session_start();

require_once __DIR__ . '/config.php';

function jsonFail(string $msg): void {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Auth ───────────────────────────────────────────────────────
if (!isset($_SESSION['username']) || $_SESSION['username'] === 'admin') {
    jsonFail('Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang.');
}
$teacherId = $_SESSION['username'];

$examId = preg_replace('/[^A-Za-z0-9_]/', '', $_REQUEST['exam_id'] ?? '');
if ($examId === '') {
    jsonFail('Thiếu mã đề (exam_id).');
}

$examFile = dirname(__DIR__, 2) . '/exams/generated/' . $examId . '.json';
if (!is_file($examFile)) {
    jsonFail('Không tìm thấy đề thi này. Hãy xuất lại đề thi trước.');
}

$exam = json_decode(file_get_contents($examFile), true);
if (!is_array($exam)) {
    jsonFail('Dữ liệu đề thi không hợp lệ.');
}
if (($exam['teacher_id'] ?? '') !== $teacherId) {
    jsonFail('Bạn không có quyền truy cập đề thi này.');
}

$meta = $exam['meta'] ?? [];
require_once __DIR__ . '/exam_exporter.php';

while (ob_get_level()) ob_end_clean();

try {
    exportAnswerKey([
        'school'   => $meta['school'] ?? '',
        'subject'  => $meta['subject'] ?? ($exam['subject'] ?? ''),
        'grade'    => $meta['grade'] ?? '',
        'semester' => $meta['semester'] ?? '',
        'year'     => $meta['year'] ?? '',
        'duration' => $meta['duration'] ?? '45',
        'examType' => $meta['examType'] ?? 'Kiểm tra',
        'title'    => $exam['title'] ?? 'de-thi',
        'variants' => $exam['variants'] ?? [],
    ]);
} catch (Throwable $e) {
    error_log('CVD ExportDapAn: ' . $e->getMessage());
    jsonFail('Không thể tạo file Word: ' . $e->getMessage());
}
exit;

<?php
/**
 * Tìm bài làm có câu Tự luận (đã chấm hoặc chưa) theo tên/mã học sinh hoặc tên đề,
 * phục vụ tính năng "Chấm lại" khi học sinh khiếu nại điểm.
 * Lọc theo bộ môn giáo viên phụ trách (bản ghi không môn hiển thị cho mọi GV).
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../includes/exam_helper.php';
require_once __DIR__ . '/../../includes/api_auth.php';
requireTeacherSession();

$username = $_SESSION['username'];
$teacherSubjects = [];
$subjectsFile = __DIR__ . '/../../admin/teacher_subjects.json';
if (file_exists($subjectsFile)) {
    $map = json_decode(file_get_contents($subjectsFile), true) ?: [];
    $teacherSubjects = $map[$username] ?? [];
}

$query = trim((string)($_GET['q'] ?? ''));
if ($query === '' || mb_strlen($query) < 2) {
    echo json_encode(['success' => true, 'data' => [], 'message' => 'Nhập ít nhất 2 ký tự để tìm.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$all = exam_scan_essay_submissions($teacherSubjects, false);
$matches = array_values(array_filter($all, function ($item) use ($query) {
    return mb_stripos((string)$item['student_code'], $query) !== false
        || mb_stripos((string)$item['student_name'], $query) !== false
        || mb_stripos((string)$item['test_name'], $query) !== false;
}));

echo json_encode([
    'success' => true,
    'data' => array_slice($matches, 0, 30)
], JSON_UNESCAPED_UNICODE);

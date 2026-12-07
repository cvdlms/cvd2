<?php
/**
 * Sinh câu hỏi trắc nghiệm khó (VD/VDC) bằng Google Gemini cho Ngân hàng câu hỏi.
 * Chỉ trả về bản NHÁP — giáo viên phải xem/sửa và bấm lưu riêng (ai_save_questions
 * trong question_bank_handlers.php) mới được ghi vào ngân hàng.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('CVD_TEACHER_SESSION');
    session_start();
}

if (empty($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Vui lòng đăng nhập tài khoản giáo viên.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../../includes/ai_helper.php';

$username = $_SESSION['username'];
$teacherSubjects = json_decode(file_get_contents(__DIR__ . '/../../admin/teacher_subjects.json'), true) ?: [];
$assignedSubjectIds = $teacherSubjects[$username] ?? [];

$grade = $_POST['grade'] ?? '';
$subjectId = (int)($_POST['subject_id'] ?? 0);
$subjectName = trim((string)($_POST['subject_name'] ?? ''));
$topic = trim((string)($_POST['topic'] ?? ''));
$lesson = trim((string)($_POST['lesson'] ?? ''));
$level = $_POST['level'] ?? 'VD';
$count = max(1, min(10, (int)($_POST['count'] ?? 3)));

$gradeLabels = ['khoi6' => 'lớp 6', 'khoi7' => 'lớp 7', 'khoi8' => 'lớp 8', 'khoi9' => 'lớp 9'];

if (!in_array($grade, array_keys($gradeLabels), true)) {
    echo json_encode(['success' => false, 'message' => 'Khối không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!in_array($subjectId, $assignedSubjectIds, true)) {
    echo json_encode(['success' => false, 'message' => 'Môn học không hợp lệ hoặc bạn không được phân công.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($topic === '' || $lesson === '') {
    echo json_encode(['success' => false, 'message' => 'Vui lòng chọn/nhập chủ đề và bài học trước khi tạo câu hỏi bằng AI.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!in_array($level, ['NB', 'TH', 'VD', 'VDC'], true)) {
    $level = 'VD';
}

$levelDesc = [
    'NB' => 'Nhận biết (dễ, chỉ cần nhớ kiến thức cơ bản)',
    'TH' => 'Thông hiểu (vừa, cần hiểu và giải thích)',
    'VD' => 'Vận dụng (khó, cần suy luận, áp dụng vào tình huống cụ thể, không hỏi lý thuyết trực tiếp)',
    'VDC' => 'Vận dụng cao (rất khó, đòi hỏi suy luận nhiều bước, kết hợp nhiều kiến thức, tình huống phức tạp hoặc đánh lừa — dùng cho câu hỏi "chốt hạ" cuối trò chơi kiến thức)',
];

$prompt = "Bạn là giáo viên biên soạn câu hỏi trắc nghiệm theo đúng chương trình giáo dục phổ thông Việt Nam.\n"
    . "Hãy soạn {$count} câu hỏi trắc nghiệm MỘT đáp án đúng, dành cho học sinh {$gradeLabels[$grade]}, "
    . "môn \"{$subjectName}\", chủ đề \"{$topic}\", bài học \"{$lesson}\".\n"
    . "Mức độ nhận thức yêu cầu: {$level} — {$levelDesc[$level]}.\n"
    . "Yêu cầu:\n"
    . "- Mỗi câu có đúng 4 đáp án (A-D), chỉ 1 đáp án đúng.\n"
    . "- Nội dung chính xác tuyệt đối về kiến thức, không bịa số liệu/sự kiện.\n"
    . "- Câu hỏi và đáp án ngắn gọn, rõ ràng, phù hợp hiển thị trên màn hình lớn (trò chơi \"Ai Là Triệu Phú\").\n"
    . "- Không đánh số thứ tự câu hỏi trong nội dung.\n"
    . "- KHÔNG lặp lại câu hỏi giống nhau.\n"
    . "Trả về DUY NHẤT một mảng JSON đúng định dạng sau, không kèm giải thích gì thêm:\n"
    . "[{\"question\": \"...\", \"options\": [\"...\",\"...\",\"...\",\"...\"], \"correct\": 0}]\n"
    . "(\"correct\" là chỉ số 0-3 của đáp án đúng trong mảng options).";

try {
    $aiCfg = ai_get_config();
    $raw = ai_gemini_generate($aiCfg['api_key'], $aiCfg['model'], $prompt);

    // Model có thể trả thẳng mảng, hoặc bọc trong {"questions": [...]}
    $list = is_array($raw) && isset($raw[0]) ? $raw : ($raw['questions'] ?? []);
    if (!is_array($list)) {
        throw new Exception('AI không trả về danh sách câu hỏi hợp lệ.');
    }

    $questions = [];
    $skipped = 0;
    foreach ($list as $item) {
        if (!is_array($item)) { $skipped++; continue; }
        $q = trim((string)($item['question'] ?? ''));
        $opts = $item['options'] ?? null;
        $correct = $item['correct'] ?? null;
        if ($q === '' || !is_array($opts) || count($opts) < 2 || count($opts) > 6) { $skipped++; continue; }
        $opts = array_values(array_map(fn($o) => trim((string)$o), $opts));
        if (in_array('', $opts, true)) { $skipped++; continue; }
        if (!is_numeric($correct) || (int)$correct < 0 || (int)$correct >= count($opts)) { $skipped++; continue; }

        $questions[] = [
            'question' => $q,
            'options' => $opts,
            'correct' => (int)$correct,
            'level' => $level,
            'type' => 'single',
        ];
        if (count($questions) >= $count) break;
    }

    if (!$questions) {
        throw new Exception('AI không sinh được câu hỏi hợp lệ nào. Vui lòng thử lại.');
    }

    echo json_encode([
        'success' => true,
        'questions' => $questions,
        'topic' => $topic,
        'lesson' => $lesson,
        'skipped' => $skipped,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

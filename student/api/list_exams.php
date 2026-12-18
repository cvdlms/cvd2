<?php
require_once __DIR__ . '/../../includes/api_auth.php';
require_once __DIR__ . '/../../includes/exam_helper.php';
requireStudentSession();

header('Content-Type: application/json; charset=utf-8');

$studentCode = $_SESSION['student_code'];
$studentClassCode = $_SESSION['student_class_code'] ?? $_SESSION['student_class'] ?? '';

$prefix = substr(trim((string)$studentClassCode), 0, 1);
$grade = ctype_digit($prefix) ? 'khoi' . $prefix : '';

$subjects = [];
$subjectsFile = __DIR__ . '/../../admin/subjects.json';
if (file_exists($subjectsFile)) {
    foreach (json_decode(file_get_contents($subjectsFile), true) ?: [] as $s) {
        if (isset($s['id'])) $subjects[(string)$s['id']] = $s;
    }
}

$teacherNames = [];
$usersFile = __DIR__ . '/../../admin/user.json';
if (file_exists($usersFile)) {
    foreach (json_decode(file_get_contents($usersFile), true) ?: [] as $uname => $u) {
        $teacherNames[$uname] = $u['fullname'] ?? $uname;
    }
}

$scoresByExam = [];
if ($studentCode) {
    $scoreFile = __DIR__ . '/../../shared/scores/' . preg_replace('/[^A-Za-z0-9_\-]/', '', $studentCode) . '.json';
    if (file_exists($scoreFile)) {
        foreach (json_decode(file_get_contents($scoreFile), true) ?: [] as $entry) {
            if (empty($entry['completed'])) continue;
            $storedId = $entry['source_exam_id'] ?? ($entry['exam_id'] ?? '');
            if ($storedId === '') continue;
            $scoresByExam[$storedId] = $entry;
        }
    }
}

$exams = [];
if ($grade !== '') {
    $baseExams = realpath(__DIR__ . '/../../teacher/exams/');
    if ($baseExams) {
        $gradeDir = $baseExams . DIRECTORY_SEPARATOR . $grade;
        foreach (@glob($gradeDir . DIRECTORY_SEPARATOR . 'subject_*', GLOB_ONLYDIR) ?: [] as $subjectDir) {
            if (!preg_match('/subject_(\d+)/', $subjectDir, $m)) continue;
            $subjectId = (string)$m[1];
            foreach (@glob($subjectDir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
                $data = json_decode(file_get_contents($file), true);
                if (!is_array($data)) continue;
                $testId = $data['test_id'] ?? '';
                if ($testId === '') continue;
                if (empty($data['approved'])) continue;

                $subject = $subjects[$subjectId] ?? null;
                $done = isset($scoresByExam[$testId]);
                $scoreEntry = $done ? $scoresByExam[$testId] : null;
                $examTotalPoints = (float)($data['total_points'] ?? 10);
                // Bản ghi cũ (trước khi có max_score) được chấm trên thang 10 nên fallback 10
                $maxScore = $done
                    ? (float)($scoreEntry['max_score'] ?? 10)
                    : $examTotalPoints;

                $scheduleStatus = exam_schedule_status($data);
                $status = $done ? 'done' : $scheduleStatus; // đã làm luôn ưu tiên hiển thị "done"

                $teacherUsername = $data['teacher'] ?? '';
                $exams[] = [
                    'test_id'          => $testId,
                    'test_name'        => $data['test_name'] ?? 'Bài kiểm tra',
                    'subject_id'       => (int)$subjectId,
                    'subject_name'     => $subject['name'] ?? 'Môn học',
                    'teacher_name'     => $teacherNames[$teacherUsername] ?? $teacherUsername,
                    'exam_type'        => $data['exam_type'] ?? 'practice',
                    'time_limit'       => (int)($data['time_limit'] ?? 45),
                    'total_questions'  => (int)($data['total_questions'] ?? count($data['questions'] ?? [])),
                    'points_per_question' => (float)($data['points_per_question'] ?? 0),
                    'total_points'     => $examTotalPoints,
                    'status'           => $status,
                    'score'            => $done && isset($scoreEntry['score']) ? round((float)$scoreEntry['score'], 1) : null,
                    'max_score'        => $maxScore,
                    'result_id'        => $done ? ($scoreEntry['id'] ?? null) : null,
                    'created_at'       => $data['created_at'] ?? '',
                    'opens_at'         => $data['opens_at'] ?? '',
                    'closes_at'        => $data['closes_at'] ?? ''
                ];
            }
        }
    }
}

$statusOrder = ['open' => 0, 'upcoming' => 1, 'done' => 2, 'closed' => 3];
usort($exams, function($a, $b) use ($statusOrder) {
    $pa = $statusOrder[$a['status']] ?? 9;
    $pb = $statusOrder[$b['status']] ?? 9;
    if ($pa !== $pb) return $pa - $pb;
    // Trong nhóm "open", đề sắp đóng sớm nhất lên trước (học sinh cần ưu tiên làm trước)
    if ($a['status'] === 'open') {
        $ca = $a['closes_at'] !== '' ? strtotime($a['closes_at']) : PHP_INT_MAX;
        $cb = $b['closes_at'] !== '' ? strtotime($b['closes_at']) : PHP_INT_MAX;
        if ($ca !== $cb) return $ca <=> $cb;
    }
    $da = strtotime((string)$a['created_at']);
    $db = strtotime((string)$b['created_at']);
    if ($da === $db) return 0;
    return ($db <=> $da); // newest first
});

$openCount = 0;
$upcomingCount = 0;
$doneCount = 0;
$scoreSum = 0;
foreach ($exams as $e) {
    if ($e['status'] === 'open') $openCount++;
    if ($e['status'] === 'upcoming') $upcomingCount++;
    if ($e['status'] === 'done') {
        $doneCount++;
        // Trung bình quy về thang 10 để các đề khác thang điểm so sánh được
        if ($e['score'] !== null) {
            $scoreSum += $e['max_score'] > 0 ? ($e['score'] / $e['max_score']) * 10 : $e['score'];
        }
    }
}

echo json_encode([
    'success' => true,
    'grade'   => $grade,
    'exams'   => $exams,
    'stats'   => [
        'done'     => $doneCount,
        'avg'      => $doneCount > 0 ? round($scoreSum / $doneCount, 1) : 0,
        'open'     => $openCount,
        'upcoming' => $upcomingCount
    ]
]);

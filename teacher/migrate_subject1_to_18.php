<?php
// Script sửa dữ liệu MỘT LẦN: di chuyển đề thi cũ ở subject_id=1 (Tin học, số cũ)
// sang subject_18 (Tin học, số hiện hành) để khớp với admin/subjects.json hiện tại.
// XÓA FILE NÀY khỏi server ngay sau khi chạy xong.

include '../includes/session_check.php';

if (!in_array($_SESSION['username'] ?? '', ['lam.visal', 'admin'], true)) {
    http_response_code(403);
    die('Không có quyền chạy script này.');
}

header('Content-Type: text/plain; charset=utf-8');

$examsBase = __DIR__ . '/exams';
$report = [];

foreach (glob($examsBase . '/khoi*', GLOB_ONLYDIR) as $gradeDir) {
    $oldDir = $gradeDir . '/subject_1';
    if (!is_dir($oldDir)) {
        continue;
    }

    $newDir = $gradeDir . '/subject_18';
    if (!is_dir($newDir)) {
        mkdir($newDir, 0755, true);
    }

    foreach (glob($oldDir . '/*.json') as $file) {
        $content = file_get_contents($file);
        $data = json_decode($content, true);
        if (!is_array($data)) {
            $report[] = "BỎ QUA (JSON lỗi): $file";
            continue;
        }

        if (($data['subject_id'] ?? null) == 1) {
            $data['subject_id'] = 18;
        }

        $targetFile = $newDir . '/' . basename($file);
        if (file_exists($targetFile)) {
            $report[] = "BỎ QUA (đã có file trùng tên ở đích): $targetFile";
            continue;
        }

        $newContent = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        file_put_contents($targetFile, $newContent);
        unlink($file);
        $report[] = "OK: " . basename($file) . " -> subject_18 (subject_id=18)";
    }

    $remaining = glob($oldDir . '/*');
    if (empty($remaining)) {
        rmdir($oldDir);
        $report[] = "Đã xóa thư mục trống: $oldDir";
    } else {
        $report[] = "LƯU Ý: thư mục $oldDir còn file chưa xử lý, không xóa.";
    }
}

if (empty($report)) {
    echo "Không tìm thấy thư mục subject_1 nào cần di chuyển trên server này.\n";
    echo "Có thể dữ liệu đã đúng rồi, không cần làm gì thêm.\n";
} else {
    echo "KẾT QUẢ DI CHUYỂN:\n\n" . implode("\n", $report) . "\n\n";
    echo "XONG. Hãy xóa file migrate_subject1_to_18.php này khỏi server ngay bây giờ.\n";
}

<?php
session_name('CVD_TEACHER_SESSION');
session_start();

if (!isset($_SESSION['username']) || $_SESSION['username'] !== 'admin') {
    header('Location: ../index.php?role=admin');
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Admin';
$current_page = 'ai_config.php';

$config = [];
if (file_exists('system_config.json')) {
    $config = json_decode(file_get_contents('system_config.json'), true);
}
$aiConfig = $config['ai'] ?? ['provider' => 'gemini', 'api_key' => '', 'model' => 'gemini-2.5-flash', 'updated_at' => null];
$hasKey = trim((string)($aiConfig['api_key'] ?? '')) !== '';
$maskedKey = $hasKey ? (substr($aiConfig['api_key'], 0, 4) . str_repeat('•', max(0, strlen($aiConfig['api_key']) - 8)) . substr($aiConfig['api_key'], -4)) : '';
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cấu Hình AI (Gemini) - CVD Admin</title>
    <link href="../styles/main.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f8f9fa; }
        .config-card { background: white; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .config-header { background: linear-gradient(135deg, #8e44ad 0%, #5b2c87 100%); color: white; padding: 20px; border-radius: 10px 10px 0 0; }
        .info-box { background: #e7f3ff; border-left: 4px solid #0d6efd; padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .current-key-box { background: #f8f9fa; border: 1px solid #e0e0e0; border-radius: 8px; padding: 12px 16px; font-family: monospace; }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container mt-4">
        <div class="row">
            <div class="col-12">
                <div class="config-card">
                    <div class="config-header">
                        <h3 class="mb-0">🤖 Cấu Hình AI — Google Gemini</h3>
                        <p class="mb-0 mt-2">Dùng để sinh câu hỏi khó (Vận dụng / Vận dụng cao) trong Ngân hàng câu hỏi</p>
                    </div>

                    <div class="card-body p-4">
                        <div class="info-box">
                            <i class="bi bi-info-circle-fill"></i>
                            Lấy khóa API miễn phí tại <strong>Google AI Studio</strong> (aistudio.google.com) → API Keys.
                            Khóa này chỉ dùng để gọi tính năng "Tạo câu hỏi bằng AI" ở trang Ngân hàng câu hỏi của giáo viên,
                            không hiển thị công khai cho giáo viên hay học sinh.
                        </div>

                        <?php if ($hasKey): ?>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Khóa hiện tại</label>
                            <div class="current-key-box"><?php echo htmlspecialchars($maskedKey); ?></div>
                            <div class="form-text">Cập nhật lần cuối: <?php echo htmlspecialchars($aiConfig['updated_at'] ?? '—'); ?></div>
                        </div>
                        <?php endif; ?>

                        <form id="aiConfigForm">
                            <div class="mb-3">
                                <label for="ai_api_key" class="form-label fw-bold">Khóa Google API (Gemini)</label>
                                <input type="password" class="form-control" id="ai_api_key" name="ai_api_key"
                                       placeholder="<?php echo $hasKey ? 'Để trống nếu không đổi khóa' : 'Dán khóa API vào đây (dạng AIza...)'; ?>" autocomplete="off">
                                <div class="form-text">Để trống khi lưu nếu bạn chỉ muốn đổi model, không đổi khóa.</div>
                            </div>
                            <div class="mb-3">
                                <label for="ai_model" class="form-label fw-bold">Model</label>
                                <select class="form-select" id="ai_model" name="ai_model">
                                    <?php $curModel = $aiConfig['model'] ?? 'gemini-2.5-flash'; ?>
                                    <option value="gemini-2.5-flash" <?php if ($curModel === 'gemini-2.5-flash') echo 'selected'; ?>>Gemini 2.5 Flash (nhanh, khuyên dùng)</option>
                                    <option value="gemini-2.5-pro" <?php if ($curModel === 'gemini-2.5-pro') echo 'selected'; ?>>Gemini 2.5 Pro (chất lượng cao hơn, chậm hơn)</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save me-1"></i>Lưu Cấu Hình
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('aiConfigForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('action', 'update_ai_config');
            try {
                const response = await fetch('api/system_config_actions.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    alert('✅ ' + result.message);
                    location.reload();
                } else {
                    alert('❌ Lỗi: ' + result.message);
                }
            } catch (err) {
                alert('❌ Có lỗi xảy ra: ' + err.message);
            }
        });
    </script>
</body>
</html>

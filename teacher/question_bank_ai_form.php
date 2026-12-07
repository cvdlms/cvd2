<?php
// question_bank_ai_form.php - Panel "Tạo câu hỏi bằng AI" (Gemini)
// Chỉ sinh BẢN NHÁP; giáo viên xem/sửa rồi mới bấm lưu vào ngân hàng.
?>
<?php
$aiSubjectName = '';
foreach ($assignedSubjects as $s) {
    if ($s['id'] == $selectedSubjectId) { $aiSubjectName = $s['name']; break; }
}
?>
<div class="collapse mb-4" id="aiGenerateForm"
     data-grade="<?php echo htmlspecialchars($selectedGrade, ENT_QUOTES, 'UTF-8'); ?>"
     data-semester="<?php echo htmlspecialchars($selectedSemester, ENT_QUOTES, 'UTF-8'); ?>"
     data-subject-id="<?php echo (int)$selectedSubjectId; ?>"
     data-subject-name="<?php echo htmlspecialchars($aiSubjectName, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="card card-body border-primary-subtle">
        <h5 class="card-title d-flex align-items-center gap-2">
            <i class="bi bi-magic text-primary"></i>
            <span>Tạo Câu Hỏi Khó Bằng AI (Gemini)</span>
        </h5>
        <p class="text-muted small mb-3">
            AI sẽ soạn nháp câu hỏi theo chủ đề/bài học/mức độ bạn chọn. Bạn <b>xem và sửa lại</b> nội dung,
            chỉ những câu bạn chọn "Lưu" mới được thêm vào ngân hàng câu hỏi.
        </p>

        <div class="row g-3" id="aiGenForm">
            <div class="col-12">
                <label for="ai_topic" class="form-label">Chủ Đề</label>
                <select id="ai_topic" class="form-select">
                    <option value="">-- Chọn hoặc nhập chủ đề mới bên dưới --</option>
                    <?php
                    $aiTopics = [];
                    if (is_array($questionsData)) {
                        foreach ($questionsData as $item) {
                            $aiTopics[$item['topic']] = true;
                        }
                    }
                    foreach (array_keys($aiTopics) as $t) {
                        echo '<option value="' . htmlspecialchars($t, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($t) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="col-12">
                <input type="text" id="ai_topic_custom" class="form-control" placeholder="Hoặc nhập tên chủ đề mới...">
            </div>
            <div class="col-12">
                <label for="ai_lesson" class="form-label">Bài Học</label>
                <input type="text" id="ai_lesson" class="form-control" placeholder="Ví dụ: Bài 3: Hệ sinh thái">
            </div>
            <div class="col-md-6">
                <label for="ai_level" class="form-label">Mức Độ Cần Tạo</label>
                <select id="ai_level" class="form-select">
                    <option value="VD" selected>Vận dụng (khó)</option>
                    <option value="VDC">Vận dụng cao (rất khó)</option>
                    <option value="TH">Thông hiểu (vừa)</option>
                    <option value="NB">Nhận biết (dễ)</option>
                </select>
            </div>
            <div class="col-md-6">
                <label for="ai_count" class="form-label">Số Lượng Câu</label>
                <input type="number" id="ai_count" class="form-control" value="3" min="1" max="10">
            </div>
        </div>

        <div class="mt-3">
            <button type="button" class="btn btn-primary" id="aiGenerateBtn">
                <i class="bi bi-stars me-1"></i>Tạo Câu Hỏi
            </button>
            <span class="text-muted small ms-2" id="aiGenStatus"></span>
        </div>

        <div id="aiDraftList" class="mt-4"></div>

        <div class="mt-2" id="aiSaveBar" style="display:none;">
            <button type="button" class="btn btn-success" id="aiSaveSelectedBtn">
                <i class="bi bi-save me-1"></i>Lưu Các Câu Đã Chọn Vào Ngân Hàng
            </button>
        </div>
    </div>
</div>

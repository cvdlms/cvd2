// question_bank_ai.js - Tạo câu hỏi khó bằng AI (Gemini): sinh nháp, cho sửa, rồi lưu vào ngân hàng.
(function () {
    const panel = document.getElementById('aiGenerateForm');
    if (!panel) return;

    const GRADE = panel.dataset.grade;
    const SEMESTER = panel.dataset.semester;
    const SUBJECT_ID = panel.dataset.subjectId;
    const SUBJECT_NAME = panel.dataset.subjectName;

    const topicSelect = document.getElementById('ai_topic');
    const topicCustom = document.getElementById('ai_topic_custom');
    const lessonInput = document.getElementById('ai_lesson');
    const levelSelect = document.getElementById('ai_level');
    const countInput = document.getElementById('ai_count');
    const genBtn = document.getElementById('aiGenerateBtn');
    const statusEl = document.getElementById('aiGenStatus');
    const draftList = document.getElementById('aiDraftList');
    const saveBar = document.getElementById('aiSaveBar');
    const saveBtn = document.getElementById('aiSaveSelectedBtn');

    let drafts = []; // { question, options[], correct, level }
    let draftTopic = '';
    let draftLesson = '';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    topicSelect.addEventListener('change', () => {
        if (topicSelect.value) topicCustom.value = '';
    });

    function currentTopic() {
        return (topicCustom.value.trim() || topicSelect.value || '').trim();
    }

    function renderDrafts() {
        if (!drafts.length) {
            draftList.innerHTML = '';
            saveBar.style.display = 'none';
            return;
        }
        draftList.innerHTML = '<h6 class="fw-bold mb-2"><i class="bi bi-pencil-square me-1"></i>Xem lại & sửa trước khi lưu</h6>' +
            drafts.map((d, i) => `
                <div class="card mb-3 ai-draft-card" data-idx="${i}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input ai-draft-keep" id="aiKeep${i}" checked>
                                <label class="form-check-label small text-muted" for="aiKeep${i}">Giữ câu này để lưu</label>
                            </div>
                            <span class="badge bg-primary-subtle text-primary border">${esc(d.level)}</span>
                        </div>
                        <textarea class="form-control mb-2 ai-draft-question" rows="2">${esc(d.question)}</textarea>
                        <div class="ai-draft-options">
                            ${d.options.map((opt, oi) => `
                                <div class="input-group mb-2">
                                    <span class="input-group-text">
                                        <input type="radio" name="aiCorrect${i}" class="ai-draft-correct" value="${oi}" ${oi === d.correct ? 'checked' : ''}>
                                    </span>
                                    <input type="text" class="form-control ai-draft-option" value="${esc(opt)}">
                                </div>
                            `).join('')}
                        </div>
                    </div>
                </div>
            `).join('');
        saveBar.style.display = '';
    }

    genBtn.addEventListener('click', async () => {
        const topic = currentTopic();
        const lesson = lessonInput.value.trim();
        const level = levelSelect.value;
        const count = Math.max(1, Math.min(10, parseInt(countInput.value, 10) || 3));

        if (!topic) { showErrorToast('Vui lòng chọn hoặc nhập chủ đề.'); return; }
        if (!lesson) { showErrorToast('Vui lòng nhập tên bài học.'); return; }

        genBtn.disabled = true;
        statusEl.textContent = 'Đang gọi AI để soạn câu hỏi, vui lòng chờ...';
        draftList.innerHTML = '';
        saveBar.style.display = 'none';

        try {
            const fd = new FormData();
            fd.append('grade', GRADE);
            fd.append('semester', SEMESTER);
            fd.append('subject_id', SUBJECT_ID);
            fd.append('subject_name', SUBJECT_NAME);
            fd.append('topic', topic);
            fd.append('lesson', lesson);
            fd.append('level', level);
            fd.append('count', count);

            const res = await fetch('api/ai_generate_questions.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Không tạo được câu hỏi.');

            drafts = data.questions;
            draftTopic = data.topic;
            draftLesson = data.lesson;
            statusEl.textContent = 'Đã tạo ' + drafts.length + ' câu hỏi nháp.' + (data.skipped ? ' (' + data.skipped + ' câu bị bỏ do không hợp lệ)' : '');
            renderDrafts();
        } catch (err) {
            statusEl.textContent = '';
            showErrorToast(err.message || 'Có lỗi xảy ra khi gọi AI.');
        } finally {
            genBtn.disabled = false;
        }
    });

    saveBtn.addEventListener('click', async () => {
        const cards = draftList.querySelectorAll('.ai-draft-card');
        const toSave = [];
        cards.forEach(card => {
            const idx = parseInt(card.dataset.idx, 10);
            const keep = card.querySelector('.ai-draft-keep').checked;
            if (!keep) return;
            const question = card.querySelector('.ai-draft-question').value.trim();
            const optionInputs = card.querySelectorAll('.ai-draft-option');
            const options = Array.from(optionInputs).map(i => i.value.trim());
            const correctRadio = card.querySelector('.ai-draft-correct:checked');
            const correct = correctRadio ? parseInt(correctRadio.value, 10) : 0;
            const level = drafts[idx] ? drafts[idx].level : 'VD';
            if (!question || options.some(o => !o)) return;
            toSave.push({ question, options, correct, level });
        });

        if (!toSave.length) { showErrorToast('Chưa chọn câu hỏi nào để lưu (hoặc nội dung chưa đầy đủ).'); return; }

        saveBtn.disabled = true;
        try {
            const fd = new FormData();
            fd.append('action', 'ai_save_questions');
            fd.append('topic', draftTopic);
            fd.append('lesson', draftLesson);
            fd.append('questions_json', JSON.stringify(toSave));

            const res = await fetch(window.location.href, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Không lưu được câu hỏi.');

            showSuccessToast(data.message || 'Đã lưu câu hỏi vào ngân hàng.');
            setTimeout(() => location.reload(), 900);
        } catch (err) {
            showErrorToast(err.message || 'Có lỗi xảy ra khi lưu câu hỏi.');
        } finally {
            saveBtn.disabled = false;
        }
    });
})();

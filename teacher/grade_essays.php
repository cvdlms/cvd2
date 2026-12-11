<?php
include '../includes/session_check.php';

if (!isset($_SESSION['username']) || $_SESSION['username'] === 'admin') {
    header('Location: ../index.php?role=teacher');
    exit;
}

$username = $_SESSION['username'];
$users = json_decode(file_get_contents(__DIR__ . '/../admin/user.json'), true);
$fullname = $users[$username]['fullname'] ?? $username;

$teacherSubjects = [];
$subjectsMap = json_decode(file_get_contents(__DIR__ . '/../admin/teacher_subjects.json'), true) ?: [];
$teacherSubjects = $subjectsMap[$username] ?? [];

require_once __DIR__ . '/../includes/exam_helper.php';
$pendingList = exam_scan_pending_essays($teacherSubjects);

$totalQuestionsPending = 0;
foreach ($pendingList as $item) $totalQuestionsPending += (int)$item['essay_count'];

$groupedByClass = [];
$noClassKey = 'Chưa xác định lớp';
foreach ($pendingList as $idx => $item) {
    $cls = trim((string)($item['class_name'] ?? '')) !== '' ? $item['class_name'] : $noClassKey;
    $groupedByClass[$cls][] = $idx;
}
$noClassItems = $groupedByClass[$noClassKey] ?? null;
unset($groupedByClass[$noClassKey]);
ksort($groupedByClass, SORT_NATURAL | SORT_FLAG_CASE);
if ($noClassItems !== null) $groupedByClass[$noClassKey] = $noClassItems;

$classGroupCount = count($groupedByClass);

$groupsForJs = [];
foreach ($groupedByClass as $className => $indices) {
    $groupsForJs[] = ['name' => $className, 'indices' => $indices];
}

$title = 'Chấm Tự Luận - CVD';
include '../includes/teacher_header.php';
?>
    <style>
        /* ---------- Toolbar ---------- */
        .grade-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:18px}
        .search-box{position:relative;flex:1 1 260px;min-width:220px}
        .search-box i{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--muted);font-size:.9rem;pointer-events:none}
        .search-box .form-control{padding-left:38px;border-radius:999px;border-color:var(--border)}
        .search-box .form-control:focus{border-color:var(--accent);box-shadow:0 0 0 .2rem rgba(79,70,229,.12)}
        .view-switch{display:inline-flex;background:#F1F3F9;border-radius:999px;padding:3px;gap:2px;flex:none}
        .view-switch-btn{border:none;background:transparent;color:var(--muted-strong);font-size:.82rem;font-weight:600;padding:6px 14px;border-radius:999px;transition:all .15s;display:inline-flex;align-items:center;white-space:nowrap}
        .view-switch-btn.active{background:var(--surface);color:var(--accent-dark);box-shadow:var(--shadow-xs)}
        .toolbar-icon-btn{width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none}
        .min-w-0{min-width:0}

        /* ---------- Class group ---------- */
        .class-group{margin-bottom:16px}
        .class-group-header{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--surface);border:1px solid var(--border-soft);border-radius:var(--radius);padding:12px 16px;cursor:pointer;user-select:none;transition:border-color .15s,box-shadow .15s}
        .class-group-header:hover{border-color:var(--accent-mist);box-shadow:var(--shadow-xs)}
        .class-group-header .cg-title{display:flex;align-items:center;gap:10px;min-width:0}
        .class-group-header .cg-icon{width:34px;height:34px;border-radius:10px;background:var(--accent-light);color:var(--accent-dark);display:grid;place-items:center;font-size:1rem;flex:none}
        .class-group-header .cg-name{font-family:var(--display);font-weight:700;font-size:.92rem;color:var(--ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .class-chevron{transition:transform .2s;color:var(--muted);font-size:.9rem}
        .class-group-header[aria-expanded="false"] .class-chevron{transform:rotate(-90deg)}
        .class-body{padding-top:14px}

        /* ---------- Card view ---------- */
        .grading-card{border:1px solid var(--border-soft);border-radius:var(--radius-lg);background:var(--surface);box-shadow:var(--shadow-xs);transition:box-shadow .2s,transform .2s;padding:16px}
        .grading-card:hover{box-shadow:var(--shadow-md);transform:translateY(-3px)}
        .grading-card .gc-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}
        .grading-card .gc-student{display:flex;align-items:center;gap:10px;margin-bottom:10px;min-width:0}
        .grading-card .gc-student .name{font-weight:700;font-size:.9rem;color:var(--ink);line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .grading-card .gc-student .code{font-size:.74rem;color:var(--muted)}
        .grading-card .gc-test{font-size:.8rem;color:var(--muted-strong);margin-bottom:12px;display:flex;align-items:center;gap:6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .grading-card .gc-meta{display:flex;align-items:center;gap:6px;margin-bottom:14px;flex-wrap:wrap}
        .gc-meta .badge{font-weight:600}

        /* ---------- List/table view ---------- */
        .pending-table-wrap{margin-top:14px}
        .pending-table-wrap .avatar.sm{font-size:.68rem}

        /* ---------- Grading modal content ---------- */
        .essay-chip{display:inline-flex;align-items:center;gap:5px;border-radius:999px;padding:3px 10px;font-size:.78rem;font-weight:600}
        .grade-essay-block{border:1px solid var(--border-soft);border-radius:var(--radius);padding:16px;margin-bottom:16px;background:#FAFBFE}
        .grade-essay-block .q-text{font-weight:600;margin-bottom:8px;color:var(--ink)}
        .student-answer-box{background:#fff;border:1px dashed var(--border);border-radius:10px;padding:12px 14px;white-space:pre-wrap;max-height:260px;overflow:auto;font-size:.93rem;line-height:1.55}
        .suggested-toggle{font-size:.83rem;color:var(--accent);cursor:pointer;background:none;border:none;padding:0;font-weight:600}
        .suggested-box{background:var(--accent-light);border-radius:10px;padding:10px 14px;font-size:.88rem;margin-top:8px;white-space:pre-wrap;display:none}
        .subq-rubric{background:var(--warning-light);border:1px solid #FDE68A;border-radius:10px;padding:10px 14px}
        .subq-rubric-item{display:flex;gap:8px;padding:3px 0;font-size:.88rem;align-items:flex-start}
        .subq-rubric-letter{flex:none;width:22px;height:22px;border-radius:50%;background:var(--warning);color:#fff;font-weight:700;font-size:.72rem;display:inline-flex;align-items:center;justify-content:center;margin-top:1px}
        .score-input{width:110px}
        .score-max{color:var(--muted);font-size:.9rem}
        .empty-state.compact{padding:28px 20px}
        .regrade-result-row{border:1px solid var(--border-soft);border-radius:10px;background:var(--surface);flex-wrap:wrap}
        .regrade-result-row:hover{box-shadow:var(--shadow-xs)}
        #saveGradesBtn .spinner-border{width:1em;height:1em;margin-right:6px}
        .toast-save{position:fixed;top:20px;right:20px;z-index:20000;min-width:280px}
    </style>

    <div class="main-content">
    <div class="container py-4 mb-5">
        <div class="row">
            <div class="col-12">
                <div class="section-header">
                    <div class="sh-icon">
                        <i class="bi bi-pencil-fill"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h3>Chấm Tự Luận</h3>
                        <p>Danh sách bài làm có câu Tự luận đang chờ bạn chấm điểm</p>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm align-self-center" data-bs-toggle="modal" data-bs-target="#regradeModal">
                        <i class="bi bi-arrow-repeat me-1"></i>Chấm lại bài đã chấm
                    </button>
                </div>

                <?php if (!empty($pendingList)): ?>
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-xl-4">
                            <div class="stat-card">
                                <span class="stat-icon danger"><i class="bi bi-pencil-fill"></i></span>
                                <div>
                                    <div class="stat-value"><?php echo count($pendingList); ?></div>
                                    <div class="stat-label">Bài chờ chấm</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-4">
                            <div class="stat-card">
                                <span class="stat-icon warning"><i class="bi bi-list-check"></i></span>
                                <div>
                                    <div class="stat-value"><?php echo $totalQuestionsPending; ?></div>
                                    <div class="stat-label">Câu tự luận chờ chấm</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-4">
                            <div class="stat-card">
                                <span class="stat-icon violet"><i class="bi bi-people-fill"></i></span>
                                <div>
                                    <div class="stat-value"><?php echo $classGroupCount; ?></div>
                                    <div class="stat-label">Lớp có bài chờ</div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="eduvn-card eduvn-reveal">
                    <div class="card-body">
                        <?php if (!empty($pendingList)): ?>
                            <div class="grade-toolbar">
                                <div class="search-box">
                                    <i class="bi bi-search"></i>
                                    <input type="text" id="searchInput" class="form-control" placeholder="Tìm theo tên, mã học sinh hoặc tên đề...">
                                </div>
                                <button type="button" class="btn btn-outline-secondary toolbar-icon-btn" id="expandAllBtn" title="Mở tất cả lớp">
                                    <i class="bi bi-arrows-expand"></i>
                                </button>
                                <button type="button" class="btn btn-outline-secondary toolbar-icon-btn" id="collapseAllBtn" title="Thu gọn tất cả lớp">
                                    <i class="bi bi-arrows-collapse"></i>
                                </button>
                                <div class="view-switch" role="group" aria-label="Chế độ hiển thị">
                                    <button type="button" class="view-switch-btn" data-mode="card" id="viewModeCardBtn">
                                        <i class="bi bi-grid-3x3-gap-fill"></i><span class="ms-1">Dạng thẻ</span>
                                    </button>
                                    <button type="button" class="view-switch-btn" data-mode="list" id="viewModeListBtn">
                                        <i class="bi bi-list-ul"></i><span class="ms-1">Dạng danh sách</span>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div id="pendingList">
                            <?php if (empty($pendingList)): ?>
                                <div class="empty-state">
                                    <div class="empty-icon"><i class="bi bi-check2-circle"></i></div>
                                    <h6>Không có bài nào chờ chấm</h6>
                                    <p class="mb-0">Tất cả các bài Tự luận đã được chấm xong. Tuyệt vời!</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>

    <!-- Grading Modal -->
    <div class="modal fade" id="gradingModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">✍️ Chấm bài: <span id="modalStudentName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="modalBody"></div>
                <div class="modal-footer justify-content-between">
                    <div class="small text-muted">
                        Điểm dự kiến sau chấm: <strong id="previewScore"><?php echo '—'; ?></strong><span id="previewMax">/10</span>
                    </div>
                    <div>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                        <button type="button" class="btn btn-primary" id="saveGradesBtn">
                            <i class="bi bi-save me-1"></i> Lưu điểm
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Regrade Search Modal -->
    <div class="modal fade" id="regradeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-arrow-repeat me-2"></i>Chấm lại bài đã chấm</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Dùng khi học sinh khiếu nại điểm. Tìm theo tên, mã học sinh hoặc tên đề thi, rồi chọn bài cần sửa lại điểm.</p>
                    <div class="search-box mb-3">
                        <i class="bi bi-search"></i>
                        <input type="text" id="regradeSearchInput" class="form-control" placeholder="Nhập tên, mã học sinh hoặc tên đề thi (ít nhất 2 ký tự)...">
                    </div>
                    <div id="regradeResults">
                        <p class="text-muted small text-center py-3">Nhập từ khóa để tìm bài đã chấm.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-success toast-save d-none" id="saveToast" role="alert"></div>

    <script>
        const PENDING = <?php echo json_encode($pendingList, JSON_UNESCAPED_UNICODE); ?>;
        const GROUPS = <?php echo json_encode($groupsForJs, JSON_UNESCAPED_UNICODE); ?>;
        const AVATAR_COLORS = ['primary', 'violet', 'info', 'success', 'warning', 'slate'];
        const VIEW_MODE_KEY = 'gradeEssaysViewMode';
        let viewMode = localStorage.getItem(VIEW_MODE_KEY) === 'list' ? 'list' : 'card';
        let searchTerm = '';
        let currentItem = null;
        let isRegradeMode = false;
        let regradeResultsData = [];
        let regradeDebounceTimer = null;
        let gradingModal = null;

        document.addEventListener('DOMContentLoaded', function () {
            gradingModal = new bootstrap.Modal(document.getElementById('gradingModal'));
            document.getElementById('saveGradesBtn').addEventListener('click', saveGrades);
            document.getElementById('modalBody').addEventListener('input', updatePreview);

            const cardBtn = document.getElementById('viewModeCardBtn');
            const listBtn = document.getElementById('viewModeListBtn');
            if (cardBtn && listBtn) {
                cardBtn.addEventListener('click', () => setViewMode('card'));
                listBtn.addEventListener('click', () => setViewMode('list'));
            }
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', (e) => {
                    searchTerm = e.target.value;
                    renderPending();
                });
            }
            const expandBtn = document.getElementById('expandAllBtn');
            const collapseBtn = document.getElementById('collapseAllBtn');
            if (expandBtn) expandBtn.addEventListener('click', () => toggleAllGroups(true));
            if (collapseBtn) collapseBtn.addEventListener('click', () => toggleAllGroups(false));

            const regradeSearchInput = document.getElementById('regradeSearchInput');
            if (regradeSearchInput) {
                regradeSearchInput.addEventListener('input', (e) => {
                    clearTimeout(regradeDebounceTimer);
                    const q = e.target.value;
                    regradeDebounceTimer = setTimeout(() => searchGraded(q), 350);
                });
            }

            renderPending();
        });

        function toggleAllGroups(show) {
            document.querySelectorAll('#pendingList .class-body').forEach(el => {
                bootstrap.Collapse.getOrCreateInstance(el, { toggle: false })[show ? 'show' : 'hide']();
            });
        }

        function setViewMode(mode) {
            viewMode = mode;
            localStorage.setItem(VIEW_MODE_KEY, mode);
            renderPending();
        }

        function normalizeVN(s) {
            return String(s ?? '')
                .toLowerCase()
                .normalize('NFD')
                .replace(/[̀-ͯ]/g, '')
                .replace(/đ/g, 'd');
        }

        function getFilteredGroups() {
            const term = normalizeVN(searchTerm.trim());
            return GROUPS.map(group => ({
                name: group.name,
                indices: group.indices.filter(idx => {
                    if (!term) return true;
                    const item = PENDING[idx];
                    const hay = normalizeVN([item.student_name, item.student_code, item.test_name].join(' '));
                    return hay.includes(term);
                })
            })).filter(group => group.indices.length > 0);
        }

        function avatarColor(code) {
            let h = 0;
            const s = String(code ?? '');
            for (let i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) >>> 0;
            return AVATAR_COLORS[h % AVATAR_COLORS.length];
        }

        function initials(name) {
            const parts = String(name ?? '').trim().split(/\s+/).filter(Boolean);
            if (!parts.length) return '?';
            if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
            return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
        }

        function syncViewSwitch() {
            const cardBtn = document.getElementById('viewModeCardBtn');
            const listBtn = document.getElementById('viewModeListBtn');
            if (cardBtn && listBtn) {
                cardBtn.classList.toggle('active', viewMode === 'card');
                listBtn.classList.toggle('active', viewMode === 'list');
            }
        }

        function renderPending() {
            syncViewSwitch();
            const container = document.getElementById('pendingList');
            if (!PENDING.length) return;

            const groups = getFilteredGroups();
            if (!groups.length) {
                container.innerHTML = `
                <div class="empty-state compact">
                    <div class="empty-icon"><i class="bi bi-search"></i></div>
                    <h6>Không tìm thấy kết quả</h6>
                    <p class="mb-0">Không có bài nào khớp với từ khóa tìm kiếm.</p>
                </div>`;
                return;
            }

            container.innerHTML = groups.map((group, gi) => {
                const collapseId = 'cls-group-' + gi;
                return `
                <div class="class-group">
                    <div class="class-group-header" role="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}" aria-expanded="true">
                        <div class="cg-title">
                            <span class="cg-icon"><i class="bi bi-mortarboard-fill"></i></span>
                            <span class="cg-name">${escHtml(group.name)}</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge badge-soft-danger">${group.indices.length} bài</span>
                            <i class="bi bi-chevron-down class-chevron"></i>
                        </div>
                    </div>
                    <div class="collapse show class-body" id="${collapseId}">
                        ${viewMode === 'list' ? renderListTable(group.indices) : renderCardGrid(group.indices)}
                    </div>
                </div>`;
            }).join('');

            document.querySelectorAll('.start-grading').forEach(btn => {
                btn.addEventListener('click', () => openGrading(PENDING[parseInt(btn.dataset.idx, 10)], false));
            });
        }

        function storageBadge(item) {
            return item.storage === 'practice'
                ? '<span class="badge badge-soft-violet">Luyện tập</span>'
                : '<span class="badge badge-soft-success">Kiểm tra</span>';
        }

        function renderCardGrid(indices) {
            return '<div class="row g-3">' + indices.map(idx => {
                const item = PENDING[idx];
                const name = item.student_name || item.student_code;
                return `
                <div class="col-sm-6 col-lg-4 col-xl-3">
                    <div class="grading-card h-100 d-flex flex-column">
                        <div class="gc-top">
                            ${storageBadge(item)}
                            <small class="text-muted">${escHtml(formatDate(item.timestamp))}</small>
                        </div>
                        <div class="gc-student">
                            <span class="avatar sm ${avatarColor(item.student_code)}">${escHtml(initials(name))}</span>
                            <div class="min-w-0">
                                <div class="name">${escHtml(name)}</div>
                                <div class="code">Mã HS: ${escHtml(item.student_code)}</div>
                            </div>
                        </div>
                        <div class="gc-test" title="${escAttr(item.test_name)}">
                            <i class="bi bi-file-earmark-text text-muted"></i> ${escHtml(item.test_name)}
                        </div>
                        <div class="gc-meta">
                            <span class="badge badge-soft-warning"><i class="bi bi-pencil-square me-1"></i>${parseInt(item.essay_count, 10)} câu tự luận</span>
                            <span class="badge badge-soft-slate">Tạm: ${item.auto_score}/${parseFloat(item.max_score)}</span>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm mt-auto start-grading" data-idx="${idx}">
                            <i class="bi bi-pencil-fill me-1"></i> Chấm ngay
                        </button>
                    </div>
                </div>`;
            }).join('') + '</div>';
        }

        function renderListTable(indices) {
            const rows = indices.map(idx => {
                const item = PENDING[idx];
                const name = item.student_name || item.student_code;
                return `
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="avatar sm ${avatarColor(item.student_code)}">${escHtml(initials(name))}</span>
                            <div class="min-w-0">
                                <div class="fw-semibold text-truncate" style="max-width:180px">${escHtml(name)}</div>
                                <div class="small text-muted">${escHtml(item.student_code)}</div>
                            </div>
                        </div>
                    </td>
                    <td class="text-truncate" style="max-width:260px" title="${escAttr(item.test_name)}">
                        <i class="bi bi-file-earmark-text text-muted me-1"></i>${escHtml(item.test_name)}
                    </td>
                    <td>${storageBadge(item)}</td>
                    <td class="text-nowrap">${parseInt(item.essay_count, 10)} câu</td>
                    <td class="text-nowrap">${item.auto_score}/${parseFloat(item.max_score)}</td>
                    <td class="text-muted small text-nowrap">${escHtml(formatDate(item.timestamp))}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-primary btn-sm start-grading" data-idx="${idx}">
                            <i class="bi bi-pencil-fill me-1"></i>Chấm
                        </button>
                    </td>
                </tr>`;
            }).join('');

            return `
            <div class="pending-table-wrap table-responsive">
                <table class="table eduvn-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Học sinh</th>
                            <th>Đề thi</th>
                            <th>Loại</th>
                            <th>Số câu TL</th>
                            <th>Điểm tạm</th>
                            <th>Thời gian</th>
                            <th class="text-end">Hành động</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>`;
        }

        function formatDate(ts) {
            let d = ts ? new Date(String(ts).replace(' ', 'T')) : new Date();
            if (isNaN(d.getTime())) d = new Date();
            const pad = n => String(n).padStart(2, '0');
            return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
        }

        function searchGraded(q) {
            const box = document.getElementById('regradeResults');
            const term = q.trim();
            if (term.length < 2) {
                regradeResultsData = [];
                box.innerHTML = '<p class="text-muted small text-center py-3">Nhập ít nhất 2 ký tự để tìm.</p>';
                return;
            }
            box.innerHTML = '<p class="text-muted small text-center py-3"><span class="spinner-border spinner-border-sm me-1"></span>Đang tìm...</p>';
            fetch('api/search_graded_essays.php?q=' + encodeURIComponent(term))
                .then(r => r.json())
                .then(res => {
                    regradeResultsData = (res.success && Array.isArray(res.data)) ? res.data : [];
                    renderRegradeResults();
                })
                .catch(() => {
                    box.innerHTML = '<p class="text-danger small text-center py-3">Lỗi kết nối. Vui lòng thử lại.</p>';
                });
        }

        function renderRegradeResults() {
            const box = document.getElementById('regradeResults');
            if (!regradeResultsData.length) {
                box.innerHTML = '<p class="text-muted small text-center py-3">Không tìm thấy bài làm phù hợp.</p>';
                return;
            }
            box.innerHTML = regradeResultsData.map((item, i) => {
                const name = item.student_name || item.student_code;
                return `
                <div class="regrade-result-row d-flex align-items-center gap-3 px-3 py-2 mb-2">
                    <span class="avatar sm ${avatarColor(item.student_code)}">${escHtml(initials(name))}</span>
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-semibold text-truncate">${escHtml(name)} <span class="text-muted small">(${escHtml(item.student_code)})</span></div>
                        <div class="small text-muted text-truncate"><i class="bi bi-file-earmark-text"></i> ${escHtml(item.test_name)} · ${escHtml(item.class_name || '—')} · ${escHtml(formatDate(item.timestamp))}</div>
                    </div>
                    <span class="badge badge-soft-slate text-nowrap">${item.auto_score}/${parseFloat(item.max_score)}</span>
                    ${item.has_pending ? '<span class="badge badge-soft-danger text-nowrap">Còn câu chưa chấm</span>' : ''}
                    <button type="button" class="btn btn-outline-primary btn-sm regrade-pick-btn" data-regrade-idx="${i}">
                        <i class="bi bi-pencil-fill me-1"></i>Chấm lại
                    </button>
                </div>`;
            }).join('');

            document.querySelectorAll('.regrade-pick-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const item = regradeResultsData[parseInt(btn.dataset.regradeIdx, 10)];
                    if (!item) return;
                    const regradeModalEl = document.getElementById('regradeModal');
                    const regradeModalInstance = bootstrap.Modal.getInstance(regradeModalEl);
                    if (regradeModalInstance) regradeModalInstance.hide();
                    openGrading(item, true);
                });
            });
        }

        function openGrading(item, isRegrade) {
            currentItem = item;
            isRegradeMode = !!isRegrade;
            if (!item) return;
            document.getElementById('modalStudentName').textContent =
                (item.student_name || item.student_code) + ' — ' + item.test_name;

            const regradeNotice = isRegradeMode ? `
                <div class="alert alert-warning py-2 px-3 small mb-3">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Đang chấm lại bài đã chấm trước đó — điểm mới sẽ ghi đè điểm cũ.
                </div>` : '';

            const html = regradeNotice + item.essays.map((es, i) => {
                const subs = Array.isArray(es.sub_questions) ? es.sub_questions : [];
                const defaultAwarded = (es.awarded_points !== undefined && es.awarded_points !== null) ? es.awarded_points : 0;
                const subsHtml = subs.length ? `
                    <div class="subq-rubric mb-2">
                        <div class="small fw-semibold text-secondary mb-1"><i class="bi bi-list-ol me-1"></i>Các ý của câu hỏi:</div>
                        ${subs.map((sub, j) => `
                            <div class="subq-rubric-item">
                                <span class="subq-rubric-letter">${escHtml(sub.label || String.fromCharCode(97 + j))}</span>
                                <span>${escHtml(sub.text || '')}${(sub.points !== undefined && sub.points !== null && sub.points !== '') ? ' <em class="text-muted">(' + escHtml(sub.points) + ' điểm)</em>' : ''}</span>
                            </div>`).join('')}
                    </div>` : '';
                return `
                <div class="grade-essay-block" data-qindex="${es.question_index}" data-points="${es.points}">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-dark">Câu ${es.question_index + 1}</span>
                        <span class="essay-chip badge-soft-warning"><i class="bi bi-star"></i> ${es.points} điểm</span>
                    </div>
                    <div class="q-text">${escHtml(es.question)}</div>
                    ${es.image ? `<img src="${escAttr(es.image)}" alt="Hình câu hỏi" style="max-width:100%;max-height:220px;border-radius:8px;margin-bottom:8px">` : ''}
                    ${subsHtml}
                    <div class="small fw-semibold text-secondary mb-1"><i class="bi bi-person-lines-fill me-1"></i>Bài làm của học sinh:</div>
                    <div class="student-answer-box">${es.answer ? escHtml(es.answer) : '<em class="text-muted">(Không viết bài làm)</em>'}</div>
                    ${es.suggested ? `
                        <button type="button" class="suggested-toggle mt-2" onclick="this.nextElementSibling.style.display=this.nextElementSibling.style.display==='block'?'none':'block'">
                            <i class="bi bi-lightbulb me-1"></i>Xem gợi ý đáp án
                        </button>
                        <div class="suggested-box"><strong>Gợi ý:</strong> ${escHtml(es.suggested)}</div>` : ''}
                    <div class="row g-2 mt-2 align-items-center">
                        <div class="col-auto">
                            <label class="form-label small mb-0">Cho điểm:</label>
                            <input type="number" class="form-control form-control-sm score-input"
                                   min="0" max="${es.points}" step="0.25" value="${defaultAwarded}" data-role="awarded">
                            <div class="score-max">/ ${es.points} điểm</div>
                        </div>
                        <div class="col">
                            <label class="form-label small mb-0">Nhận xét:</label>
                            <input type="text" class="form-control form-control-sm" maxlength="500" value="${escAttr(es.teacher_comment || '')}" placeholder="Gửi lời nhận xét cho học sinh (không bắt buộc)" data-role="comment">
                        </div>
                    </div>
                </div>`; }).join('');

            document.getElementById('modalBody').innerHTML = html;
            const scale = parseFloat(item.max_score) || parseFloat(item.total_points) || 10;
            document.getElementById('previewMax').textContent = '/' + (Number.isInteger(scale) ? scale : scale.toFixed(2).replace(/\.?0+$/, ''));
            updatePreview();
            gradingModal.show();
        }

        function updatePreview() {
            if (!currentItem) return;
            const item = currentItem;
            const totalExamPoints = parseFloat(item.total_points) || 0;
            const scale = parseFloat(item.max_score) || totalExamPoints || 10;
            const autoScore = parseFloat(item.auto_score) || 0;

            let essayMaxSum = 0;
            let essayAwardedSum = 0;
            document.querySelectorAll('#modalBody .grade-essay-block').forEach(block => {
                const max = parseFloat(block.dataset.points) || 0;
                const val = parseFloat(block.querySelector('[data-role="awarded"]').value) || 0;
                essayMaxSum += max;
                essayAwardedSum += Math.min(Math.max(val, 0), max);
            });

            let previewScore = 0;
            if (totalExamPoints > 0 && essayMaxSum > 0) {
                const autoPointsEarned = (autoScore / scale) * Math.max(0, totalExamPoints - essayMaxSum);
                previewScore = ((autoPointsEarned + essayAwardedSum) / totalExamPoints) * scale;
            } else {
                const gradable = Math.max(1, item.total_questions - item.essay_count);
                const earnedAuto = (autoScore / scale) * gradable;
                let essayUnits = 0;
                document.querySelectorAll('#modalBody .grade-essay-block').forEach(block => {
                    const max = parseFloat(block.dataset.points) || 0;
                    const val = parseFloat(block.querySelector('[data-role="awarded"]').value) || 0;
                    if (max > 0) essayUnits += Math.min(Math.max(val, 0), max) / max;
                });
                const total = item.total_questions || (gradable + item.essay_count);
                previewScore = ((earnedAuto + essayUnits) / total) * scale;
            }
            document.getElementById('previewScore').textContent = (Math.round(Math.min(scale, Math.max(0, previewScore)) * 10) / 10).toFixed(1);
        }

        function saveGrades() {
            if (!currentItem) return;
            const item = currentItem;
            const grades = [];
            document.querySelectorAll('#modalBody .grade-essay-block').forEach(block => {
                grades.push({
                    question_index: parseInt(block.dataset.qindex, 10),
                    awarded: parseFloat(block.querySelector('[data-role="awarded"]').value) || 0,
                    comment: block.querySelector('[data-role="comment"]').value.trim()
                });
            });

            const btn = document.getElementById('saveGradesBtn');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Đang lưu...';

            fetch('api/save_essay_grades.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    storage: item.storage,
                    result_id: item.result_id,
                    student_code: item.student_code,
                    grades: grades
                })
            })
            .then(r => r.json())
            .then(res => {
                const scale = res.max_score || item.max_score || 10;
                showToast(res.success ? 'success' : 'danger',
                    res.message + (res.success ? ` Điểm mới: ${res.new_score}/${scale}.` : ''));
                if (res.success) {
                    if (isRegradeMode) {
                        gradingModal.hide();
                    } else {
                        setTimeout(() => location.reload(), 1200);
                    }
                }
            })
            .catch(() => showToast('danger', 'Lỗi kết nối. Vui lòng thử lại.'))
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-save me-1"></i> Lưu điểm';
            });
        }

        function showToast(type, msg) {
            const toast = document.getElementById('saveToast');
            toast.className = 'alert alert-' + type + ' toast-save';
            toast.innerHTML = escHtml(msg);
            setTimeout(() => toast.classList.add('d-none'), 4000);
        }

        function escHtml(s) {
            return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }
        function escAttr(s) { return escHtml(s); }
    </script>
<?php include '../includes/footer.php'; ?>

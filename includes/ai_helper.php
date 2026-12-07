<?php
/**
 * Trợ giúp gọi Google Gemini API để sinh câu hỏi trắc nghiệm khó (VD/VDC)
 * cho Ngân hàng câu hỏi. Khóa API do admin cấu hình tại admin/ai_config.php,
 * lưu trong admin/ai_config.json (không commit vào git, chỉ tồn tại trên server).
 */

require_once __DIR__ . '/json_db_helper.php';

define('AI_SYSTEM_CONFIG_FILE', __DIR__ . '/../admin/system_config.json');
define('AI_DEFAULT_MODEL', 'gemini-2.5-flash');

/** Đọc cấu hình AI hiện tại (provider/api_key/model) từ admin/system_config.json['ai']. */
function ai_get_config(): array {
    $cfg = get_json_data(AI_SYSTEM_CONFIG_FILE, []);
    $ai = $cfg['ai'] ?? [];
    return [
        'provider' => $ai['provider'] ?? 'gemini',
        'api_key' => $ai['api_key'] ?? '',
        'model' => $ai['model'] ?? AI_DEFAULT_MODEL,
        'updated_at' => $ai['updated_at'] ?? null,
    ];
}

function ai_save_config(string $apiKey, string $model): bool {
    return update_json_data(AI_SYSTEM_CONFIG_FILE, function ($cfg) use ($apiKey, $model) {
        if (!is_array($cfg)) { $cfg = []; }
        $cfg['ai'] = [
            'provider' => 'gemini',
            'api_key' => trim($apiKey),
            'model' => trim($model) !== '' ? trim($model) : AI_DEFAULT_MODEL,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        return $cfg;
    }, []);
}

/**
 * Gọi Gemini generateContent với 1 prompt văn bản, yêu cầu trả JSON thuần.
 * Trả về mảng PHP đã decode từ JSON do model sinh ra.
 * @throws Exception khi thiếu khóa API, lỗi mạng, hoặc model không trả JSON hợp lệ.
 */
function ai_gemini_generate(string $apiKey, string $model, string $prompt): array {
    if (trim($apiKey) === '') {
        throw new Exception('Chưa cấu hình khóa Google API (Gemini). Vào Admin → Cài đặt AI để nhập khóa.');
    }

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
        . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);

    $body = [
        'contents' => [
            ['role' => 'user', 'parts' => [['text' => $prompt]]],
        ],
        'generationConfig' => [
            'temperature' => 0.9,
            'responseMimeType' => 'application/json',
        ],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new Exception('Không kết nối được tới Google Gemini API: ' . $curlError);
    }

    $decoded = json_decode($raw, true);

    if ($status !== 200) {
        $msg = $decoded['error']['message'] ?? ('Lỗi HTTP ' . $status);
        throw new Exception('Gemini API lỗi: ' . $msg);
    }

    $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if ($text === null) {
        throw new Exception('Gemini không trả về nội dung hợp lệ.');
    }

    // Model đôi khi vẫn bọc JSON trong ```json ... ``` dù đã yêu cầu responseMimeType.
    $text = trim($text);
    $text = preg_replace('/^```(json)?/i', '', $text);
    $text = preg_replace('/```$/', '', $text);
    $text = trim($text);

    $result = json_decode($text, true);
    if (!is_array($result)) {
        throw new Exception('Không đọc được JSON do AI sinh ra. Vui lòng thử lại.');
    }

    return $result;
}

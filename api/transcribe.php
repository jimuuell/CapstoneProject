<?php
// Simple transcription proxy for OpenAI Whisper API
// Expects multipart/form-data with field 'audio' (file). Returns JSON { success: bool, transcript: string }

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'POST required']);
    exit;
}

if (!isset($_FILES['audio']) || $_FILES['audio']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'No audio uploaded']);
    exit;
}

$tmpPath = $_FILES['audio']['tmp_name'];
$origName = $_FILES['audio']['name'] ?? 'audio';

// Get API key from environment variable for safety
$apiKey = getenv('OPENAI_API_KEY') ?: trim('');
if (!$apiKey) {
    echo json_encode(['success' => false, 'error' => 'OpenAI API key not configured (set OPENAI_API_KEY env var)']);
    exit;
}

// Build multipart POST using CURLFile
$ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
$post = [
    'file' => new CURLFile($tmpPath, mime_content_type($tmpPath), $origName),
    'model' => 'whisper-1'
];

curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $apiKey
]);

$res = curl_exec($ch);
$err = curl_error($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($err) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $err]);
    exit;
}

if ($code >= 400) {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $res]);
    exit;
}

$j = json_decode($res, true);
$text = '';
if (is_array($j) && (isset($j['text']) || isset($j['transcript']))) {
    $text = $j['text'] ?? $j['transcript'] ?? '';
}

echo json_encode(['success' => true, 'transcript' => $text]);
exit;

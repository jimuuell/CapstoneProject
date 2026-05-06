<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/queue_email_helper.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
$user_id = (int)$_SESSION['user_id'];

$appointment_id = (int)($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);
if ($appointment_id <= 0) {
    header('Location: appointment.php');
    exit;
}

// Determine a sensible back URL: prefer an explicit return param, then HTTP referrer, else appointment.php
$backUrl = 'appointment.php';
if (!empty($_GET['return'])) {
  $r = $_GET['return'];
  // allow simple tokens
  if ($r === 'history') $backUrl = 'history.php';
  elseif ($r === 'appointment') $backUrl = 'appointment.php';
  elseif (filter_var($r, FILTER_VALIDATE_URL)) $backUrl = $r;
} elseif (!empty($_SERVER['HTTP_REFERER'])) {
  $backUrl = $_SERVER['HTTP_REFERER'];
}

$stmt = $conn->prepare("SELECT a.appointment_id, a.status, a.queue_number, av.availability_id, av.available_date, av.time_start, av.time_end, s.offer_name,
                               u.first_name, u.last_name, u.profile_picture
                        FROM appointments a
                        JOIN availability av ON av.availability_id = a.availability_id
                        JOIN users u ON u.user_id = a.consultee_id
                        LEFT JOIN services s ON s.offer_id = a.offer_id
                        WHERE a.appointment_id = ? AND av.consultant_id = ? LIMIT 1");
$stmt->bind_param('ii', $appointment_id, $user_id);
$stmt->execute();
$infoRes = $stmt->get_result();
if (!$infoRes || $infoRes->num_rows === 0) {
    $stmt->close();
    header('Location: appointment.php');
    exit;
}
$appt = $infoRes->fetch_assoc();
$stmt->close();
$isDone = strtolower($appt['status'] ?? '') === 'done';

function recording_web_path_to_filesystem(string $path): string {
  $projectRoot = realpath(__DIR__ . '/..') ?: (__DIR__ . '/..');
  $normalizedPath = str_replace('\\', '/', trim($path));
  if ($normalizedPath === '') {
    return '';
  }

  $basePath = trim((string)get_project_web_base(), '/');
  $relativePath = ltrim($normalizedPath, '/');

  if ($basePath !== '' && stripos($relativePath, $basePath . '/') === 0) {
    $relativePath = substr($relativePath, strlen($basePath) + 1);
  } elseif (stripos($relativePath, 'CapstoneProject/') === 0) {
    $relativePath = substr($relativePath, strlen('CapstoneProject/'));
  }

  return rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
}

function build_recording_stream_url(int $appointmentId, int $recordingId, bool $download = false): string {
  $params = [
    'appointment_id' => $appointmentId,
    'action' => 'stream_recording',
    'recording_id' => $recordingId,
  ];

  if ($download) {
    $params['download'] = 1;
  }

  return 'record_session.php?' . http_build_query($params);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (($_GET['action'] ?? '') === 'stream_recording')) {
  $recordingId = (int)($_GET['recording_id'] ?? 0);
  if ($recordingId <= 0) {
    http_response_code(404);
    exit('Recording not found.');
  }

  $streamStmt = $conn->prepare("SELECT id, file_path, mime_type FROM session_recordings WHERE id = ? AND appointment_id = ? LIMIT 1");
  if (!$streamStmt) {
    http_response_code(500);
    exit('Unable to load recording.');
  }

  $streamStmt->bind_param('ii', $recordingId, $appointment_id);
  $streamStmt->execute();
  $streamRes = $streamStmt->get_result();
  $recording = $streamRes ? $streamRes->fetch_assoc() : null;
  $streamStmt->close();

  if (!$recording) {
    http_response_code(404);
    exit('Recording not found.');
  }

  $fsPath = recording_web_path_to_filesystem((string)($recording['file_path'] ?? ''));
  if ($fsPath === '' || !is_file($fsPath) || !is_readable($fsPath)) {
    http_response_code(404);
    exit('Recording file not found.');
  }

  $mimeType = trim((string)($recording['mime_type'] ?? ''));
  if ($mimeType === '' || $mimeType === 'application/octet-stream') {
    if (function_exists('finfo_open')) {
      $finfo = finfo_open(FILEINFO_MIME_TYPE);
      if ($finfo) {
        $detectedMime = finfo_file($finfo, $fsPath);
        if (is_string($detectedMime) && $detectedMime !== '') {
          $mimeType = $detectedMime;
        }
        finfo_close($finfo);
      }
    }

    if ($mimeType === '' || $mimeType === 'application/octet-stream') {
      $ext = strtolower((string)pathinfo($fsPath, PATHINFO_EXTENSION));
      if ($ext === 'mp3') $mimeType = 'audio/mpeg';
      elseif ($ext === 'ogg' || $ext === 'oga') $mimeType = 'audio/ogg';
      elseif ($ext === 'wav') $mimeType = 'audio/wav';
      elseif ($ext === 'webm') $mimeType = 'audio/webm';
      else $mimeType = 'application/octet-stream';
    }
  }

  while (ob_get_level() > 0) {
    ob_end_clean();
  }

  header('Content-Type: ' . $mimeType);
  header('Content-Length: ' . (string)filesize($fsPath));
  header('Accept-Ranges: bytes');
  header('X-Content-Type-Options: nosniff');

  $disposition = !empty($_GET['download']) ? 'attachment' : 'inline';
  $filename = basename($fsPath);
  header('Content-Disposition: ' . $disposition . '; filename="' . addcslashes($filename, "\\\"") . '"');

  readfile($fsPath);
  exit;
}

// Handle deletion of a recording via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_recording') {
    header('Content-Type: application/json; charset=utf-8');
    $recId = isset($_POST['recording_id']) ? (int)$_POST['recording_id'] : 0;
    $apptId = isset($_POST['appointment_id']) ? (int)$_POST['appointment_id'] : $appointment_id;
    if ($recId <= 0) { echo json_encode(['success' => false, 'message' => 'Invalid recording id']); exit; }
    // find recording and ensure ownership / appointment match
    $q = $conn->prepare("SELECT file_path, consultant_id FROM session_recordings WHERE id = ? AND appointment_id = ? LIMIT 1");
    $q->bind_param('ii', $recId, $apptId);
    $q->execute();
    $rres = $q->get_result();
    if (!$rres || $rres->num_rows === 0) { $q->close(); echo json_encode(['success' => false, 'message' => 'Recording not found']); exit; }
    $row = $rres->fetch_assoc(); $q->close();
    $owner = (int)($row['consultant_id'] ?? 0);
    if ($owner !== $user_id) { echo json_encode(['success' => false, 'message' => 'Not allowed']); exit; }
    $path = $row['file_path'] ?? '';
    $fs = recording_web_path_to_filesystem((string)$path);
    $deleted = false; $err = null;
    if ($fs && file_exists($fs)) {
      if (!@unlink($fs)) { $err = 'Failed to delete file from disk'; }
      else { $deleted = true; }
    } else {
      // file missing on disk — still allow DB delete
      $deleted = true;
    }
    if ($deleted) {
      $d = $conn->prepare("DELETE FROM session_recordings WHERE id = ? LIMIT 1");
      $d->bind_param('i', $recId);
      $ok = $d->execute();
      $d->close();
      if ($ok) {
        // log action
        $conn->query("CREATE TABLE IF NOT EXISTS consultant_actions (
          id INT AUTO_INCREMENT PRIMARY KEY,
          consultant_id INT NOT NULL,
          action_type VARCHAR(64) NOT NULL,
          appointment_id INT NULL,
          details TEXT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          KEY idx_consultant (consultant_id),
          KEY idx_type (action_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $log = $conn->prepare("INSERT INTO consultant_actions (consultant_id, action_type, appointment_id, details) VALUES (?, 'delete_recording', ?, ?) ");
        if ($log) { $details = 'id=' . $recId . ';path=' . $path; $log->bind_param('iis', $user_id, $apptId, $details); $log->execute(); $log->close(); }
        echo json_encode(['success' => true, 'deleted' => true]);
        exit;
      } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete DB record']); exit;
      }
    }
    echo json_encode(['success' => false, 'message' => $err ?: 'Unknown error']); exit;
}

// Handle audio upload via AJAX (multipart)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ((isset($_POST['action']) && $_POST['action'] === 'upload_audio') || isset($_FILES['audio']))) {
    header('Content-Type: application/json; charset=utf-8');
    // Ensure table for recordings
    $conn->query("CREATE TABLE IF NOT EXISTS session_recordings (
      id INT AUTO_INCREMENT PRIMARY KEY,
      appointment_id INT NOT NULL,
      consultant_id INT NOT NULL,
      file_path VARCHAR(255) NOT NULL,
      mime_type VARCHAR(100) DEFAULT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY appt (appointment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Helpful diagnostics: if no file present, return details to aid debugging
    if (!isset($_FILES['audio']) || !is_array($_FILES['audio']) || ($_FILES['audio']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $files = $_FILES ?? null;
        $msg = 'No audio file uploaded or upload error.';
        // include php.ini limits to help debug oversized uploads
        $limits = [
          'upload_max_filesize' => ini_get('upload_max_filesize'),
          'post_max_size' => ini_get('post_max_size'),
        ];
        echo json_encode(['success' => false, 'message' => $msg, 'files' => $files, 'limits' => $limits]);
        exit;
    }

  $uploadBase = __DIR__ . '/../';
  $uploadDir = rtrim($uploadBase, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'session_audio';
  if (!is_dir($uploadDir)) {
    if (!@mkdir($uploadDir, 0775, true)) {
      echo json_encode(['success' => false, 'message' => 'Failed to create upload directory', 'dir' => $uploadDir]);
      exit;
    }
  }

  // Determine original extension from uploaded filename or mime
  $originalName = $_FILES['audio']['name'] ?? '';
  $origExt = strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) ?: '';
  if ($origExt === '') {
    // try to infer from mime
    $mime = $_FILES['audio']['type'] ?? '';
    if (strpos($mime, 'ogg') !== false) $origExt = 'ogg';
    elseif (strpos($mime, 'wav') !== false) $origExt = 'wav';
    elseif (strpos($mime, 'mp3') !== false || strpos($mime, 'mpeg') !== false) $origExt = 'mp3';
    else $origExt = 'webm';
  }

  $base = 'appointment_' . $appointment_id . '_' . time();
  $fname = $base . '.' . $origExt;
  $dest = $uploadDir . DIRECTORY_SEPARATOR . $fname;
  $tmp = $_FILES['audio']['tmp_name'] ?? null;
  $uploadErr = $_FILES['audio']['error'] ?? null;
  if (!is_uploaded_file($tmp) || !move_uploaded_file($tmp, $dest)) {
    $last = error_get_last();
    $files = $_FILES;
    $limits = [
      'upload_max_filesize' => ini_get('upload_max_filesize'),
      'post_max_size' => ini_get('post_max_size'),
    ];
    $msg = 'Failed to move uploaded file.';
    if ($uploadErr && $uploadErr !== UPLOAD_ERR_OK) {
      $msg .= ' Upload error code: ' . (int)$uploadErr . '.';
    }
    echo json_encode(['success' => false, 'message' => $msg, 'tmp' => $tmp, 'is_uploaded_file' => is_uploaded_file($tmp), 'files' => $files, 'limits' => $limits, 'last_error' => $last]);
    exit;
  }

  // Ensure file has reasonable permissions for web server to serve
  @chmod($dest, 0644);

  // Default final path/mime
  $finalPath = $dest;
  $finalMime = $_FILES['audio']['type'] ?? 'application/octet-stream';
  $converted = false;

  // If file is not already mp3, attempt to convert to mp3 using ffmpeg
  $currentExt = strtolower(pathinfo($dest, PATHINFO_EXTENSION));
  if ($currentExt !== 'mp3') {
    $ffmpeg = 'ffmpeg';
    $mp3Dest = $uploadDir . DIRECTORY_SEPARATOR . $base . '.mp3';
    $cmd = $ffmpeg . ' -y -i ' . escapeshellarg($dest) . ' -vn -ar 44100 -ac 2 -b:a 192k ' . escapeshellarg($mp3Dest) . ' 2>&1';
    @exec($cmd, $out, $code);
    // Accept conversion if file exists and has size
    if (isset($code) && $code === 0 && file_exists($mp3Dest) && filesize($mp3Dest) > 0) {
      @unlink($dest);
      $finalPath = $mp3Dest;
      $finalMime = 'audio/mpeg';
      $converted = true;
      @chmod($mp3Dest, 0644);
    } else {
      // conversion failed; keep original
      $converted = false;
    }
  } else {
    // already mp3
    $finalMime = 'audio/mpeg';
  }

  // Store relative path for web access (ensure .mp3 when converted)
  $relativePath = rtrim(get_project_web_base(), '/') . '/uploads/session_audio/' . basename($finalPath);
  $stmt = $conn->prepare("INSERT INTO session_recordings (appointment_id, consultant_id, file_path, mime_type) VALUES (?, ?, ?, ?)");
  $stmt->bind_param('iiss', $appointment_id, $user_id, $relativePath, $finalMime);
  $ok = $stmt->execute();
  $newId = $conn->insert_id;
  $stmt->close();
    if ($ok) {
        // Log upload action
        $conn->query("CREATE TABLE IF NOT EXISTS consultant_actions (
          id INT AUTO_INCREMENT PRIMARY KEY,
          consultant_id INT NOT NULL,
          action_type VARCHAR(64) NOT NULL,
          appointment_id INT NULL,
          details TEXT NULL,
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          KEY idx_consultant (consultant_id),
          KEY idx_type (action_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $logStmt = $conn->prepare("INSERT INTO consultant_actions (consultant_id, action_type, appointment_id, details) VALUES (?, 'upload_audio', ?, ?)");
        if ($logStmt) { $d = 'path=' . $relativePath; $logStmt->bind_param('iis', $user_id, $appointment_id, $d); $logStmt->execute(); $logStmt->close(); }
    }
  echo json_encode([
    'success' => (bool)$ok,
    'id' => (int)$newId,
    'path' => $relativePath,
    'stream_url' => ($ok && $newId > 0) ? build_recording_stream_url($appointment_id, (int)$newId) : null,
    'download_url' => ($ok && $newId > 0) ? build_recording_stream_url($appointment_id, (int)$newId, true) : null,
    'converted' => $converted,
    'mime' => $finalMime
  ]);
    exit;
}

// Ensure storage table exists (idempotent)
$conn->query("CREATE TABLE IF NOT EXISTS session_minutes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT NOT NULL,
  consultant_id INT NOT NULL,
  minutes TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_appt (appointment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Load existing minutes if any
$existing = '';
$stmt = $conn->prepare("SELECT minutes FROM session_minutes WHERE appointment_id = ? LIMIT 1");
$stmt->bind_param('i', $appointment_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res && $res->num_rows) { $existing = (string)$res->fetch_assoc()['minutes']; }
$stmt->close();

$conn->query("CREATE TABLE IF NOT EXISTS session_recordings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT NOT NULL,
  consultant_id INT NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY appt (appointment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$recordings = [];
$stmt = $conn->prepare("SELECT id, file_path, mime_type, created_at, consultant_id FROM session_recordings WHERE appointment_id = ? ORDER BY created_at DESC");
$stmt->bind_param('i', $appointment_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) $recordings[] = $r;
$stmt->close();

// Support returning only the recorder fragment for inline injection (AJAX)
if (isset($_GET['partial']) && $_GET['partial'] == '1') {
  header('Content-Type: text/html; charset=utf-8');
  ?>
  <div class="record-session-fragment">
    <h2 style="font-size: 22px; margin:0 0 12px 0; color:#1f2c6c;">Record Session Minutes</h2>
    <div class="meta" style="display:flex; gap:20px; align-items:flex-start; border:3px solid #ddd; border-radius:8px; padding:16px;">
      <div style="flex-shrink:0;">
        <?php
          $consulteeProfile = $appt['profile_picture'] ?? null;
          $consulteeProfileUrl = $consulteeProfile ? resolve_profile_url($consulteeProfile) : resolve_profile_url(null);
        ?>
        <img src="<?= htmlspecialchars($consulteeProfileUrl) ?>" alt="Profile" style="width:80px; height:80px; border-radius:50%; object-fit:cover; border:3px solid #1f2c6c;" />
      </div>
      <div style="flex:1;">
        <div style="font-size:20px; font-weight:bold; margin-bottom:10px;"><?= htmlspecialchars(($appt['first_name'] ?? '') . ' ' . ($appt['last_name'] ?? '')) ?></div>
        <div><strong>Service:</strong> <?= htmlspecialchars($appt['offer_name'] ?? 'Service') ?></div>
        <div><strong>Date/Time:</strong> <?= htmlspecialchars($appt['available_date']) ?>, <?= htmlspecialchars(date('g:i A', strtotime($appt['time_start']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($appt['time_end']))) ?></div>
      </div>
    </div>
    <form method="post">
      <input type="hidden" name="appointment_id" value="<?= (int)$appointment_id ?>" />
      <div class="field">
        <label for="minutes" style="color:#1f2c6c;">Minutes of the Meeting</label>
        <div class="live-stt-wrapper">
          <textarea id="minutes" name="minutes" placeholder="Type the minutes here..." <?= $isDone ? 'readonly' : 'required' ?> style="<?= $isDone ? 'background:#fafafa' : '' ?>"><?= htmlspecialchars($existing) ?></textarea>
          <?php if (!$isDone): ?>
            <select id="sttLang" title="Speech language" aria-label="Speech language" style="position:absolute;right:30px;bottom:24px;padding:6px;border-radius:6px;border:1px solid #e6e6e6;background:#fff;font-size:0.9rem;">
              <option value="fil-PH" selected>Filipino (fil-PH)</option>
              <option value="en-US">English (en-US)</option>
            </select>
            <button type="button" id="liveSttBtn" class="live-stt-btn" aria-pressed="false" title="Start speech-to-text">🎤</button>
            <span id="liveSttStatus" class="live-stt-status" aria-live="polite"></span>
          <?php endif; ?>
        </div>
      </div>
      <div class="recorder">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
          <strong style="color:#1f2c6c;">Audio recording (optional)</strong>
          <span id="recTimer" class="pill" style="display:none;">00:00</span>
        </div>
        <?php if (!$isDone): ?>
          <div class="rec-controls">
            <button type="button" id="btnStart" class="btn btn-outline">Start recording</button>
            <button type="button" id="btnStop" class="btn btn-outline" disabled>Stop</button>
            <span style="margin-left:12px;display:inline-flex;align-items:center;gap:8px;"><span id="recStatus" class="rec-status"></span></span>
            <div style="margin-left:auto; display:inline-flex; align-items:center; gap:8px;">
              <input type="file" id="audioFileInput" accept="audio/*" style="display:none" />
              <button type="button" id="btnChooseFile" class="btn btn-outEline">Choose file</button>
              <button type="button" id="btnUpload" class="btn btn-primary" disabled>Upload</button>
              <span id="fileName" style="font-size:0.95rem;color:#444;max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:inline-block;vertical-align:middle;margin-left:6px;"></span>
            </div>
          </div>
          <audio id="recPlayer" style="margin-top:8px; width:100%;" controls></audio>
        <?php endif; ?>
        <?php if (!empty($recordings)): ?>
          <div id="previousRecordings" style="margin-top:10px;">
            <div style="font-weight:700;margin-bottom:6px;">Previous recordings</div>
            <div id="previousRecordingsList">
            <?php foreach ($recordings as $rc): ?>
              <?php $playUrl = build_recording_stream_url($appointment_id, (int)$rc['id']); ?>
              <?php $downloadUrl = build_recording_stream_url($appointment_id, (int)$rc['id'], true); ?>
              <div class="recording-row" data-recording-id="<?= (int)$rc['id'] ?>" style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                <audio controls style="flex:1">
                  <source src="<?= htmlspecialchars($playUrl) ?>"<?= !empty($rc['mime_type']) ? ' type="' . htmlspecialchars($rc['mime_type']) . '"' : '' ?>>
                </audio>
                <span class="appt-meta" style="white-space:nowrap;"><?= htmlspecialchars($rc['created_at']) ?></span>
                <a href="<?= htmlspecialchars($downloadUrl) ?>" download style="text-decoration:none;" class="btn btn-outline">Download</a>
                <?php if (((int)($rc['consultant_id'] ?? 0)) === $user_id): ?>
                  <button type="button" class="btn btn-outline delete-recording" data-id="<?= (int)$rc['id'] ?>">Delete</button>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
      <div class="actions" style="margin-top:10px;">
        <a href="<?= htmlspecialchars($backUrl) ?>" id="backBtn" class="btn btn-outline">Back</a>
        <?php if (!$isDone): ?>
          <button type="submit" class="btn btn-primary">Save & Mark as Done</button>
        <?php endif; ?>
      </div>
    </form>
  </div>
  <script>
  (function(){
  let mediaRecorder = null;
    let chunks = [];
    let blob = null;
  let selectedFile = null;
    const btnStart = document.getElementById('btnStart');
    const btnStop = document.getElementById('btnStop');
    const btnUpload = document.getElementById('btnUpload');
    const recPlayer = document.getElementById('recPlayer');
    const recStatus = document.getElementById('recStatus');
    const recTimer = document.getElementById('recTimer');
  const audioFileInput = document.getElementById('audioFileInput');
  const btnChooseFile = document.getElementById('btnChooseFile');
  const fileNameSpan = document.getElementById('fileName');
    let timerId = null, sec = 0;

    function updateTimer(){
      sec += 1; const m = String(Math.floor(sec/60)).padStart(2,'0'); const s = String(sec%60).padStart(2,'0');
      recTimer.textContent = m+":"+s;
    }

    btnStart?.addEventListener('click', async function(){
      try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        const mime = MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : (MediaRecorder.isTypeSupported('audio/ogg') ? 'audio/ogg' : '');
        mediaRecorder = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined);
        chunks = []; blob = null; sec = 0; recTimer.style.display = 'inline-block'; recTimer.textContent = '00:00';
        timerId = setInterval(updateTimer, 1000);
        mediaRecorder.ondataavailable = e => { if (e.data && e.data.size) chunks.push(e.data); };
        mediaRecorder.onstop = () => {
          clearInterval(timerId); timerId = null;
          if (!chunks || chunks.length === 0) {
            recStatus.textContent = 'No audio captured. Check microphone permissions.';
            blob = null;
            btnUpload.disabled = true;
            return;
          }
          const chunkType = (chunks[0] && chunks[0].type) ? chunks[0].type : (mime || 'audio/webm');
          blob = new Blob(chunks, { type: chunkType });
          recPlayer.src = URL.createObjectURL(blob);
          recPlayer.muted = false;
          recPlayer.controls = true;
          btnUpload.disabled = false;
          recStatus.textContent = 'Recording ready to upload';
        };
        mediaRecorder.start();
        btnStart.disabled = true; btnStop.disabled = false; btnUpload.disabled = true; recStatus.textContent = 'Recording...';
        selectedFile = null; fileNameSpan.textContent = '';
      } catch (err) {
        console.error(err);
        alert('Microphone access denied or unsupported browser.');
      }
    });

    btnStop?.addEventListener('click', function(){
      try { mediaRecorder?.stop(); } catch(e) {}
      btnStart.disabled = false; btnStop.disabled = true;
    });

    btnChooseFile?.addEventListener('click', function(){ audioFileInput?.click(); });

    audioFileInput?.addEventListener('change', function(e){
      if (audioFileInput.files && audioFileInput.files.length) {
        selectedFile = audioFileInput.files[0];
        fileNameSpan.textContent = selectedFile.name;
        btnUpload.disabled = false;
        recStatus.textContent = 'File ready to upload';
        try { recPlayer.src = URL.createObjectURL(selectedFile); recPlayer.controls = true; } catch(e){}
      } else { selectedFile = null; fileNameSpan.textContent = ''; btnUpload.disabled = true; recStatus.textContent = ''; }
    });

    btnUpload?.addEventListener('click', async function(){
      if (!blob && !selectedFile) { alert('No recording or file to upload.'); return; }
      try {
        btnUpload.disabled = true;
        recStatus.textContent = 'Uploading...';
        const fd = new FormData();
        fd.append('action','upload_audio');
        fd.append('appointment_id', '<?= (int)$appointment_id ?>');

        let fileToSend = null;
        if (selectedFile) { fileToSend = selectedFile; }
        else if (blob) {
          const btype = blob.type || '';
          let ext = 'webm';
          if (btype.includes('ogg')) ext = 'ogg'; else if (btype.includes('mpeg')||btype.includes('mp3')) ext = 'mp3'; else if (btype.includes('wav')) ext = 'wav';
          const filename = 'recording.' + ext;
          fileToSend = new File([blob], filename, { type: blob.type || 'audio/webm' });
        }
        fd.append('audio', fileToSend);

        const target = 'record_session.php?appointment_id=<?= (int)$appointment_id ?>';
        const resp = await fetch(target, { method: 'POST', body: fd });
        if (!resp.ok) { const txt = await resp.text(); throw new Error('Upload failed: ' + resp.status + ' ' + txt); }
        const j = await resp.json();
        if (!j || !j.success) throw new Error(j?.message || j?.error || 'Upload failed');

        recStatus.textContent = j.converted ? 'Uploaded as MP3' : 'Uploaded (original format)';
        btnUpload.disabled = true;
        if (j.stream_url || j.path) {
          const streamUrl = j.stream_url || j.path;
          const downloadUrl = j.download_url || streamUrl;
          const wrap = document.createElement('div');
          wrap.className = 'recording-row';
          if (j.id) wrap.setAttribute('data-recording-id', j.id);
          wrap.style.display = 'flex'; wrap.style.alignItems='center'; wrap.style.gap='8px'; wrap.style.marginBottom='6px';
          const aud = document.createElement('audio'); aud.controls = true; aud.style.flex='1'; aud.src = streamUrl; wrap.appendChild(aud);
          const meta = document.createElement('span'); meta.className='appt-meta'; meta.textContent = 'just now'; wrap.appendChild(meta);
          try { const dl = document.createElement('a'); dl.href = downloadUrl; try { dl.download = decodeURIComponent(downloadUrl.split('/').pop()); } catch(e){ dl.download = ''; } dl.textContent = 'Download'; dl.className = 'btn btn-outline'; dl.style.whiteSpace = 'nowrap'; wrap.appendChild(dl); } catch(e){}
          if (j.id) { const del = document.createElement('button'); del.type = 'button'; del.className = 'btn btn-outline delete-recording'; del.setAttribute('data-id', j.id); del.textContent = 'Delete'; wrap.appendChild(del); }
          let list = document.getElementById('previousRecordingsList');
          if (!list) {
            const prev = document.createElement('div'); prev.id = 'previousRecordings'; prev.style.marginTop = '10px';
            const header = document.createElement('div'); header.style.fontWeight = '700'; header.style.marginBottom = '6px'; header.textContent = 'Previous recordings';
            prev.appendChild(header);
            const inner = document.createElement('div'); inner.id = 'previousRecordingsList'; prev.appendChild(inner);
            const recorderDiv = document.querySelector('.recorder');
            if (recorderDiv && recorderDiv.parentNode) recorderDiv.parentNode.insertBefore(prev, recorderDiv.nextSibling);
            list = inner;
          }
          list.appendChild(wrap);
        }
      } catch (err) {
        console.error(err);
        alert(err.message || 'Upload failed');
        recStatus.textContent = 'Upload failed';
      } finally {
        selectedFile = null; audioFileInput.value = ''; fileNameSpan.textContent = '';
      }
    });

    document.addEventListener('click', async function(e){
      const btn = e.target.closest && e.target.closest('.delete-recording');
      if (!btn) return;
      const recId = btn.getAttribute('data-id');
      if (!recId) return;
      if (!confirm('Delete this recording? This action cannot be undone.')) return;
      try {
        btn.disabled = true;
        const fd = new FormData(); fd.append('action','delete_recording'); fd.append('recording_id', recId); fd.append('appointment_id', '<?= (int)$appointment_id ?>');
        const target = 'record_session.php?appointment_id=<?= (int)$appointment_id ?>';
        const resp = await fetch(target, { method: 'POST', body: fd });
        const j = await resp.json();
        if (!j || !j.success) throw new Error(j?.message || 'Delete failed');
        const row = document.querySelector('.recording-row[data-recording-id="' + recId + '"]');
        if (row) row.remove();
      } catch(err) {
        console.error(err);
        alert(err.message || 'Failed to delete recording');
        btn.disabled = false;
      }
    });

    const backBtn = document.getElementById('backBtn');
    if (backBtn) { backBtn.addEventListener('click', function(e){ try { const ref = document.referrer || ''; if (ref && (ref.indexOf(location.origin) === 0)) { e.preventDefault(); history.back(); } } catch(err){} }); }

    (function(){
      const liveBtn = document.getElementById('liveSttBtn');
      const liveStatus = document.getElementById('liveSttStatus');
      const textarea = document.getElementById('minutes');
      if (!liveBtn || !liveStatus || !textarea) return;

      const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
      if (!SpeechRecognition) { liveBtn.disabled = true; liveStatus.textContent = 'Speech-to-text not supported in this browser.'; return; }

      const recog = new SpeechRecognition();
      const langSelect = document.getElementById('sttLang');
      recog.lang = (langSelect && langSelect.value) ? langSelect.value : 'fil-PH';
      recog.interimResults = true;
      recog.continuous = true;

      let listening = false;
      let committed = '';
      let restartAttempts = 0;

      function updateUI(){ liveBtn.classList.toggle('listening', listening); liveBtn.setAttribute('aria-pressed', listening ? 'true' : 'false'); liveBtn.innerHTML = listening ? '<img src="../assets/icons/voice.png">' : '<img src="../assets/icons/voice.png">'; }

      recog.onstart = () => { listening = true; restartAttempts = 0; committed = textarea.value || ''; const langLabel = (langSelect && langSelect.options[langSelect.selectedIndex]) ? langSelect.options[langSelect.selectedIndex].text : recog.lang; liveStatus.textContent = 'Listening (' + langLabel + ')…'; updateUI(); };
      recog.onerror = (e) => { console.error('STT error', e); liveStatus.textContent = 'Error: ' + (e.error || 'unknown'); };
      recog.onend = () => { listening = false; updateUI(); liveStatus.textContent = 'Stopped'; if (restartAttempts < 3 && listening === false && liveBtn.dataset.autorestart === '1') { restartAttempts++; try { recog.start(); } catch(e){} } };
      recog.onresult = (ev) => {
        let interim = '';
        for (let i = ev.resultIndex; i < ev.results.length; i++) {
          const r = ev.results[i];
          if (r.isFinal) { committed = (committed ? committed + '\n' : '') + r[0].transcript.trim(); }
          else { interim += r[0].transcript; }
        }
        textarea.value = committed + (interim ? (committed ? '\n' : '') + interim : '');
        textarea.scrollTop = textarea.scrollHeight;
      };

      liveBtn.addEventListener('click', function(){ if (langSelect && !listening) { try { recog.lang = langSelect.value; } catch(e) { console.warn(e); } } if (!listening) { try { recog.start(); liveBtn.dataset.autorestart = '1'; } catch(e){ console.error(e); } } else { liveBtn.dataset.autorestart = '0'; try { recog.stop(); } catch(e){} } });
      updateUI();
    })();
  })();
  </script>
  <?php
  exit;
}

// Handle save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $minutes = trim($_POST['minutes'] ?? '');
    if ($minutes !== '' && !isset($_POST['action'])) {
        // upsert minutes
        $stmt = $conn->prepare("INSERT INTO session_minutes (appointment_id, consultant_id, minutes)
                                VALUES (?, ?, ?)
                                ON DUPLICATE KEY UPDATE minutes = VALUES(minutes), updated_at = CURRENT_TIMESTAMP");
        $stmt->bind_param('iis', $appointment_id, $user_id, $minutes);
        $ok = $stmt->execute();
        $stmt->close();
        // mark appointment as done
        $stmtUp = $conn->prepare("UPDATE appointments SET status = 'done' WHERE appointment_id = ?");
        if ($stmtUp) {
          $stmtUp->bind_param('i', $appointment_id);
          $stmtUp->execute();
          $stmtUp->close();
        }
        // advance the availability's currently_serving_queue_number so the next person moves up
        $availability_id = (int)($appt['availability_id'] ?? 0);
        if ($availability_id > 0) {
          // Robust flow: read the current serving number, find the next appointment with queue_number > current,
          // set availability.currently_serving_queue_number to that next queue_number (if exists), and notify that consultee.
          try {
                // get current serving (may be 0 if none have been served yet)
                $qcur = $conn->prepare("SELECT currently_serving_queue_number FROM availability WHERE availability_id = ? LIMIT 1");
                $currentServing = 0;
                if ($qcur) {
                  $qcur->bind_param('i', $availability_id);
                  $qcur->execute();
                  $rr = $qcur->get_result();
                  if ($rr && $rrow = $rr->fetch_assoc()) {
                    $currentServing = (int)($rrow['currently_serving_queue_number'] ?? 0);
                  }
                  $qcur->close();
                }

                // queue number of the appointment we just marked done
                $completedQueue = (int)($appt['queue_number'] ?? 0);

                // update availability to mark this appointment as the last served
                if ($completedQueue > 0) {
                  $updDone = $conn->prepare("UPDATE availability SET currently_serving_queue_number = ? WHERE availability_id = ? AND consultant_id = ?");
                  if ($updDone) {
                    $updDone->bind_param('iii', $completedQueue, $availability_id, $user_id);
                    $updDone->execute();
                    $updDone->close();
                  }
                }

                // find the next queued appointment with queue_number > completedQueue
                $nextStmt = $conn->prepare("SELECT a.appointment_id, a.consultee_id, a.queue_number, av.available_date, av.time_start, av.time_end, COALESCE(a.custom_service_name, s.offer_name) AS service_name FROM appointments a JOIN availability av ON a.availability_id = av.availability_id LEFT JOIN services s ON a.offer_id = s.offer_id WHERE a.availability_id = ? AND a.status != 'cancelled' AND a.queue_number > ? ORDER BY a.queue_number ASC LIMIT 1");
                if ($nextStmt) {
                  $nextStmt->bind_param('ii', $availability_id, $completedQueue);
                  $nextStmt->execute();
                  $resN = $nextStmt->get_result();
                  if ($resN && $nextRow = $resN->fetch_assoc()) {
                    // notify that consultee (dedupe)
                    $apptId = (int)$nextRow['appointment_id'];
                    $toUser = (int)$nextRow['consultee_id'];
                $svc = $nextRow['service_name'] ?? 'Service';
                $rawDate = $nextRow['available_date'] ?? '';
                $dObj = $rawDate ? date_create($rawDate) : null;
                $dt = $dObj ? date_format($dObj, 'F, j, Y') : $rawDate;
                $ta = !empty($nextRow['time_start']) ? date('g:i A', strtotime($nextRow['time_start'])) : '';
                $tb = !empty($nextRow['time_end']) ? date('g:i A', strtotime($nextRow['time_end'])) : '';

                $type = 'queue_your_turn';
                $like = '%"appointment_id":' . $apptId . '%';
                $chk = $conn->prepare("SELECT 1 FROM notifications WHERE user_id = ? AND type = ? AND data LIKE ? LIMIT 1");
                $exists = false;
                if ($chk) {
                  $chk->bind_param('iss', $toUser, $type, $like);
                  $chk->execute();
                  $chk->store_result();
                  $exists = $chk->num_rows > 0;
                  $chk->close();
                }
                if (!$exists) {
                  // Fire an email so the consultee knows it's their turn
                  send_queue_turn_email($conn, $apptId);

                  $title = "It's your turn";
                  $body = "It's your turn for your appointment for {$svc} on {$dt} ({$ta} - {$tb}). Please proceed to the consultation.";
                  $url = '/consultee_php/my_appointments.php';
                  if (function_exists('notify_user')) {
                    notify_user($conn, $toUser, 0, $type, $title, $body, $url, ['appointment_id' => $apptId], 0, null);
                  } else {
                    $ins = $conn->prepare("INSERT INTO notifications (user_id, actor_id, type, title, body, url, data) VALUES (?,?,?,?,?,?,?)");
                    if ($ins) {
                      $json = json_encode(['appointment_id' => $apptId]);
                      $actor = 0;
                      $ins->bind_param('iisssss', $toUser, $actor, $type, $title, $body, $url, $json);
                      $ins->execute();
                      $ins->close();
                    }
                  }
                }
              }
              $nextStmt->close();
            }
          } catch (Exception $e) {
            // non-fatal
          }
        }
        // Log record minutes
        if ($ok) {
          $conn->query("CREATE TABLE IF NOT EXISTS consultant_actions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            consultant_id INT NOT NULL,
            action_type VARCHAR(64) NOT NULL,
            appointment_id INT NULL,
            details TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_consultant (consultant_id),
            KEY idx_type (action_type)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
          $logStmt = $conn->prepare("INSERT INTO consultant_actions (consultant_id, action_type, appointment_id, details) VALUES (?, 'record_minutes', ?, ?)");
          if ($logStmt) { $d = 'len=' . strlen($minutes); $logStmt->bind_param('iis', $user_id, $appointment_id, $d); $logStmt->execute(); $logStmt->close(); }
        }
        header('Location: appointment.php');
        exit;
    }
}

$profilePicture = $_SESSION['profile_picture'] ?? (function_exists('resolve_profile_url') ? resolve_profile_url(null) : '../assets/profiles/profile_pic.png');
$first = $_SESSION['first_name'] ?? ($_SESSION['email'] ?? 'User');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="/CapstoneProject/assets/icon.png" />
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Record Session</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/footer.css" />
  <link rel="stylesheet" href="../style/record_session.css" />
  <link rel="stylesheet" href="../style/loader.css">
</head>
<body>
    <?php require_once __DIR__ . '/../includes/loader.php'; ?>
  <header>
     <div class="logo">
      <img src="../assets/logo.png" alt="BPC Logo">
      <h1><a href="cnt_dash.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="cnt_dash.php">Home</a></li>
        <li><a href="appointment.php">Appointments</a></li>
        <li><a href="schedule.php">Schedule</a></li>
        <li><a href="history.php">History</a></li>
        <li>
          <a href="account.php">
            <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="nav-avatar">
            Hi, <?= htmlspecialchars($first) ?>
          </a>
        </li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
      </ul>
    </nav>
  </header>

  <main>
    <div class="container">
      <h2 style="font-size: 28px; margin:0px 0 20px 0; color:#1f2c6c;">Consultation Report</h2>
      <div class="meta" style="display:flex; gap:20px; align-items:flex-start; border:1px solid #ddd; border-radius:8px; padding:16px;">
        <div style="flex-shrink:0;">
          <?php
            $consulteeProfile = $appt['profile_picture'] ?? null;
            $consulteeProfileUrl = $consulteeProfile ? resolve_profile_url($consulteeProfile) : resolve_profile_url(null);
          ?>
          <img src="<?= htmlspecialchars($consulteeProfileUrl) ?>" alt="Profile" style="width:80px; height:80px; border-radius:50%; object-fit:cover; border:3px solid #1f2c6c;" />
        </div>
        <div style="flex:1;">
          <div style="font-size:20px; color: #1f2c6c;font-weight:bold; margin-bottom:10px;"><?= htmlspecialchars(($appt['first_name'] ?? '') . ' ' . ($appt['last_name'] ?? '')) ?></div>
          <div><strong>Service:</strong> <?= htmlspecialchars($appt['offer_name'] ?? 'Service') ?></div>
          <div><strong>Date/Time:</strong> <?= htmlspecialchars($appt['available_date']) ?>, <?= htmlspecialchars(date('g:i A', strtotime($appt['time_start']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($appt['time_end']))) ?></div>
        </div>
      </div>
      <form method="post">
        <input type="hidden" name="appointment_id" value="<?= (int)$appointment_id ?>" />
        <div class="field">
          <label for="minutes" style="color:#1f2c6c;">Minutes of the Meeting</label>
          <div class="live-stt-wrapper">
            <textarea id="minutes" name="minutes" placeholder="Enter a brief consultation summary, including key points, actions taken, and follow-up if any." <?= $isDone ? 'readonly' : 'required' ?> style="<?= $isDone ? 'background:#fafafa' : '' ?>"><?= htmlspecialchars($existing) ?></textarea>
            <?php if (!$isDone): ?>
              <select id="sttLang" title="Speech language" aria-label="Speech language" style="position:absolute;right:30px;bottom:24px;padding:6px;border-radius:6px;border:1px solid #e6e6e6;background:#fff;font-size:0.9rem;">
                <option value="fil-PH" selected>Filipino (fil-PH)</option>
                <option value="en-US">English (en-US)</option>
              </select>
              <button type="button" id="liveSttBtn" class="live-stt-btn" aria-pressed="false" title="Start speech-to-text">🎤</button>
              <span id="liveSttStatus" class="live-stt-status" aria-live="polite"></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="recorder">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
            <strong style="color:#1f2c6c;">Audio recording (optional)</strong>
            <span id="recTimer" class="pill" style="display:none;">00:00</span>
          </div>
          <?php if (!$isDone): ?>
            <div class="rec-controls">
              <button type="button" id="btnStart" class="btn btn-outline">Start recording</button>
              <button type="button" id="btnStop" class="btn btn-outline" disabled>Stop</button>
              <span style="margin-left:12px;display:inline-flex;align-items:center;gap:8px;"><span id="recStatus" class="rec-status"></span></span>
              <div style="margin-left:auto; display:inline-flex; align-items:center; gap:8px;">
                <input type="file" id="audioFileInput" accept="audio/*" style="display:none" />
                <button type="button" id="btnChooseFile" class="btn btn-outEline">Choose file</button>
                <button type="button" id="btnUpload" class="btn btn-primary" disabled>Upload</button>
                <span id="fileName" style="font-size:0.95rem;color:#444;max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:inline-block;vertical-align:middle;margin-left:6px;"></span>
              </div>
            </div>
            <audio id="recPlayer" style="margin-top:8px; width:100%;" controls></audio>
          <?php endif; ?>
          <?php if (!empty($recordings)): ?>
            <div id="previousRecordings" style="margin-top:10px;">
              <div style="font-weight:700;margin-bottom:6px;">Previous recordings</div>
              <div id="previousRecordingsList">
              <?php foreach ($recordings as $rc): ?>
                <?php $playUrl = build_recording_stream_url($appointment_id, (int)$rc['id']); ?>
                <?php $downloadUrl = build_recording_stream_url($appointment_id, (int)$rc['id'], true); ?>
                <div class="recording-row" data-recording-id="<?= (int)$rc['id'] ?>" style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                  <audio controls style="flex:1">
                    <source src="<?= htmlspecialchars($playUrl) ?>"<?= !empty($rc['mime_type']) ? ' type="' . htmlspecialchars($rc['mime_type']) . '"' : '' ?>>
                  </audio>
                  <span class="appt-meta" style="white-space:nowrap;"><?= htmlspecialchars($rc['created_at']) ?></span>
                  <a href="<?= htmlspecialchars($downloadUrl) ?>" download style="text-decoration:none;" class="btn btn-outline">Download</a>
                  <?php if (((int)($rc['consultant_id'] ?? 0)) === $user_id): ?>
                    <button type="button" class="btn btn-outline delete-recording" data-id="<?= (int)$rc['id'] ?>">Delete</button>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </div>
        <div class="actions">
          <a href="<?= htmlspecialchars($backUrl) ?>" id="backBtn" class="btn btn-outline">Back</a>
          <?php if (!$isDone): ?>
            <button type="submit" class="btn btn-primary">Save & Mark as Done</button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </main>

  <footer>
    <div class="footer-content">
      <p>© 2025 BPC LINK | Online Appointment Management System</p>
      <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
    </div>
  </footer>
  <script>
  (function(){
  let mediaRecorder = null;
    let chunks = [];
    let blob = null;
  let selectedFile = null;
    const btnStart = document.getElementById('btnStart');
    const btnStop = document.getElementById('btnStop');
    const btnUpload = document.getElementById('btnUpload');
    const recPlayer = document.getElementById('recPlayer');
    const recStatus = document.getElementById('recStatus');
    const recTimer = document.getElementById('recTimer');
  const audioFileInput = document.getElementById('audioFileInput');
  const btnChooseFile = document.getElementById('btnChooseFile');
  const fileNameSpan = document.getElementById('fileName');
    let timerId = null, sec = 0;

    function updateTimer(){
      sec += 1; const m = String(Math.floor(sec/60)).padStart(2,'0'); const s = String(sec%60).padStart(2,'0');
      recTimer.textContent = m+":"+s;
    }

    btnStart?.addEventListener('click', async function(){
      try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        const mime = MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : (MediaRecorder.isTypeSupported('audio/ogg') ? 'audio/ogg' : '');
        mediaRecorder = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined);
        chunks = []; blob = null; sec = 0; recTimer.style.display = 'inline-block'; recTimer.textContent = '00:00';
        timerId = setInterval(updateTimer, 1000);
        mediaRecorder.ondataavailable = e => { if (e.data && e.data.size) chunks.push(e.data); };
        mediaRecorder.onstop = () => {
          clearInterval(timerId); timerId = null;
          // If no data captured, show error
          if (!chunks || chunks.length === 0) {
            recStatus.textContent = 'No audio captured. Check microphone permissions.';
            blob = null;
            btnUpload.disabled = true;
            return;
          }
          // Prefer the actual chunk MIME type when creating the blob
          const chunkType = (chunks[0] && chunks[0].type) ? chunks[0].type : (mime || 'audio/webm');
          blob = new Blob(chunks, { type: chunkType });
          // ensure player uses the blob and is unmuted
          recPlayer.src = URL.createObjectURL(blob);
          recPlayer.muted = false;
          recPlayer.controls = true;
          btnUpload.disabled = false;
          recStatus.textContent = 'Recording ready to upload';
        };
        mediaRecorder.start();
        btnStart.disabled = true; btnStop.disabled = false; btnUpload.disabled = true; recStatus.textContent = 'Recording...';
        // clear selected file when recording
        selectedFile = null; fileNameSpan.textContent = '';
      } catch (err) {
        console.error(err);
        alert('Microphone access denied or unsupported browser.');
      }
    });

    btnStop?.addEventListener('click', function(){
      try { mediaRecorder?.stop(); } catch(e) {}
      btnStart.disabled = false; btnStop.disabled = true;
    });

    // Choose file button triggers hidden file input
    btnChooseFile?.addEventListener('click', function(){
      audioFileInput?.click();
    });

    audioFileInput?.addEventListener('change', function(e){
      if (audioFileInput.files && audioFileInput.files.length) {
        selectedFile = audioFileInput.files[0];
        fileNameSpan.textContent = selectedFile.name;
        // Enable upload button so user can upload chosen file
        btnUpload.disabled = false;
        recStatus.textContent = 'File ready to upload';
        // set player src to the chosen file
        try { recPlayer.src = URL.createObjectURL(selectedFile); recPlayer.controls = true; } catch(e){}
      } else {
        selectedFile = null; fileNameSpan.textContent = '';
        btnUpload.disabled = true; recStatus.textContent = '';
      }
    });

    btnUpload?.addEventListener('click', async function(){
      if (!blob && !selectedFile) { alert('No recording or file to upload.'); return; }
      try {
        btnUpload.disabled = true;
        recStatus.textContent = 'Uploading...';
        console.log('Uploading audio...');
        const fd = new FormData();
        fd.append('action','upload_audio');
        fd.append('appointment_id', '<?= (int)$appointment_id ?>');

        let fileToSend = null;
        if (selectedFile) {
          fileToSend = selectedFile;
        } else if (blob) {
          // create a File from the blob
          const btype = blob.type || '';
          let ext = 'webm';
          if (btype.includes('ogg')) ext = 'ogg'; else if (btype.includes('mpeg')||btype.includes('mp3')) ext = 'mp3'; else if (btype.includes('wav')) ext = 'wav';
          const filename = 'recording.' + ext;
          fileToSend = new File([blob], filename, { type: blob.type || 'audio/webm' });
        }
        fd.append('audio', fileToSend);

        // Use absolute path to avoid relative-url issues
        const target = 'record_session.php?appointment_id=<?= (int)$appointment_id ?>';
        const resp = await fetch(target, { method: 'POST', body: fd });
        if (!resp.ok) {
          const txt = await resp.text();
          throw new Error('Upload failed: ' + resp.status + ' ' + txt);
        }
        const j = await resp.json();
        if (!j || !j.success) throw new Error(j?.message || j?.error || 'Upload failed');

        recStatus.textContent = j.converted ? 'Uploaded as MP3' : 'Uploaded (original format)';
        console.log('Upload success', j);
        // disable upload until re-record
        btnUpload.disabled = true;

        // Append new recording to previous recordings list; create container if it doesn't exist
        if (j.stream_url || j.path) {
          const streamUrl = j.stream_url || j.path;
          const downloadUrl = j.download_url || streamUrl;
          const wrap = document.createElement('div');
          wrap.className = 'recording-row';
          if (j.id) wrap.setAttribute('data-recording-id', j.id);
          wrap.style.display = 'flex'; wrap.style.alignItems='center'; wrap.style.gap='8px'; wrap.style.marginBottom='6px';
          const aud = document.createElement('audio'); aud.controls = true; aud.style.flex='1'; aud.src = streamUrl; wrap.appendChild(aud);
          const meta = document.createElement('span'); meta.className='appt-meta'; meta.textContent = 'just now'; wrap.appendChild(meta);
          try {
            const dl = document.createElement('a'); dl.href = downloadUrl; try { dl.download = decodeURIComponent(downloadUrl.split('/').pop()); } catch(e){ dl.download = ''; }
            dl.textContent = 'Download'; dl.className = 'btn btn-outline'; dl.style.whiteSpace = 'nowrap'; wrap.appendChild(dl);
          } catch(e){}
          // add delete button for uploaded item if server returned the id
          if (j.id) {
            const del = document.createElement('button'); del.type = 'button'; del.className = 'btn btn-outline delete-recording'; del.setAttribute('data-id', j.id); del.textContent = 'Delete'; wrap.appendChild(del);
          }
          let list = document.getElementById('previousRecordingsList');
          if (!list) {
            const prev = document.createElement('div'); prev.id = 'previousRecordings'; prev.style.marginTop = '10px';
            const header = document.createElement('div'); header.style.fontWeight = '700'; header.style.marginBottom = '6px'; header.textContent = 'Previous recordings';
            prev.appendChild(header);
            const inner = document.createElement('div'); inner.id = 'previousRecordingsList'; prev.appendChild(inner);
            const recorderDiv = document.querySelector('.recorder');
            if (recorderDiv && recorderDiv.parentNode) recorderDiv.parentNode.insertBefore(prev, recorderDiv.nextSibling);
            list = inner;
          }
          list.appendChild(wrap);
        }
      } catch (err) {
        console.error(err);
        alert(err.message || 'Upload failed');
        recStatus.textContent = 'Upload failed';
      } finally {
        // keep disabled until user records again
        // reset selected file so user must choose again to avoid accidental re-upload
        selectedFile = null; audioFileInput.value = ''; fileNameSpan.textContent = '';
      }
    });

    // Delegated handler for delete recording buttons
    document.addEventListener('click', async function(e){
      const btn = e.target.closest && e.target.closest('.delete-recording');
      if (!btn) return;
      const recId = btn.getAttribute('data-id');
      if (!recId) return;
      if (!confirm('Delete this recording? This action cannot be undone.')) return;
      try {
        btn.disabled = true;
        const fd = new FormData(); fd.append('action','delete_recording'); fd.append('recording_id', recId); fd.append('appointment_id', '<?= (int)$appointment_id ?>');
        const target = 'record_session.php?appointment_id=<?= (int)$appointment_id ?>';
        const resp = await fetch(target, { method: 'POST', body: fd });
        const j = await resp.json();
        if (!j || !j.success) throw new Error(j?.message || 'Delete failed');
        // remove row from DOM
        const row = document.querySelector('.recording-row[data-recording-id="' + recId + '"]');
        if (row) row.remove();
      } catch(err) {
        console.error(err);
        alert(err.message || 'Failed to delete recording');
        btn.disabled = false;
      }
    });

    // Prefer history.back() when the previous page was within the app
    const backBtn = document.getElementById('backBtn');
    if (backBtn) {
      backBtn.addEventListener('click', function(e){
        try {
          const ref = document.referrer || '';
          // If referrer is from this app and not empty, prefer history.back()
          if (ref && (ref.indexOf(location.origin) === 0)) {
            e.preventDefault();
            history.back();
          }
        } catch(err) {}
      });
    }

    // Live client-side speech-to-text (Web Speech API) — inserts interim + final text into the minutes textarea
    (function(){
      const liveBtn = document.getElementById('liveSttBtn');
      const liveStatus = document.getElementById('liveSttStatus');
      const textarea = document.getElementById('minutes');
      if (!liveBtn || !liveStatus || !textarea) return;

      const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
      if (!SpeechRecognition) {
        liveBtn.disabled = true;
        liveStatus.textContent = 'Speech-to-text not supported in this browser.';
        return;
      }

      const recog = new SpeechRecognition();
      const langSelect = document.getElementById('sttLang');
      recog.lang = (langSelect && langSelect.value) ? langSelect.value : 'fil-PH';
      recog.interimResults = true;
      recog.continuous = true; // keep listening; we'll restart onend for some browsers

      let listening = false;
      let committed = ''; // committed (finalized) text while listening
      let restartAttempts = 0;

      function updateUI(){
        liveBtn.classList.toggle('listening', listening);
        liveBtn.setAttribute('aria-pressed', listening ? 'true' : 'false');
        liveBtn.innerHTML = listening ? '<img src="../assets/icons/voice.png">' : '<img src="../assets/icons/voice.png">';
      }

      recog.onstart = () => {
        listening = true; restartAttempts = 0; committed = textarea.value || '';
        const langLabel = (langSelect && langSelect.options[langSelect.selectedIndex]) ? langSelect.options[langSelect.selectedIndex].text : recog.lang;
        liveStatus.textContent = 'Listening (' + langLabel + ')…'; updateUI();
      };

      recog.onerror = (e) => {
        console.error('STT error', e);
        liveStatus.textContent = 'Error: ' + (e.error || 'unknown');
      };

      recog.onend = () => {
        listening = false; updateUI();
        liveStatus.textContent = 'Stopped';
        // Some browsers silently stop after a while; auto-restart a few times
        if (restartAttempts < 3 && listening === false && liveBtn.dataset.autorestart === '1') {
          restartAttempts++; try { recog.start(); } catch(e){}
        }
      };

      recog.onresult = (ev) => {
        let interim = '';
        for (let i = ev.resultIndex; i < ev.results.length; i++) {
          const r = ev.results[i];
          if (r.isFinal) {
            committed = (committed ? committed + '\n' : '') + r[0].transcript.trim();
          } else {
            interim += r[0].transcript;
          }
        }
        // update textarea: committed + interim
        textarea.value = committed + (interim ? (committed ? '\n' : '') + interim : '');
        // scroll to bottom
        textarea.scrollTop = textarea.scrollHeight;
      };

      liveBtn.addEventListener('click', function(){
        // before starting, ensure recognition language follows selector
        if (langSelect && !listening) {
          try { recog.lang = langSelect.value; } catch(e) { console.warn(e); }
        }
        if (!listening) {
          try { recog.start(); liveBtn.dataset.autorestart = '1'; } catch(e){ console.error(e); }
        } else {
          liveBtn.dataset.autorestart = '0'; try { recog.stop(); } catch(e){}
        }
      });

      // ensure UI starts correctly
      updateUI();
    })();
  })();
  </script>
</body>
</html>



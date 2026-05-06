<?php
// Resolve stored profile picture value to a URL the browser can load
function resolve_profile_url(?string $profile): string {
    // project root (parent of includes/)
    $projectRoot = realpath(__DIR__ . '/..') ?: __DIR__;
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT']) ?: null;

    // compute web base (path from document root to project root)
    $webBase = '';
    if ($docRoot) {
        $projNorm = str_replace('\\', '/', rtrim($projectRoot, '/\\'));
        $docNorm = str_replace('\\', '/', rtrim($docRoot, '/\\'));
        if (strpos($projNorm, $docNorm) === 0) {
            $rel = substr($projNorm, strlen($docNorm));
            $webBase = '/' . trim(str_replace('\\', '/', $rel), '/');
            if ($webBase === '/') $webBase = '';
        } else {
            // fallback: assume project sits directly under document root name
            $webBase = '/' . trim(basename($projectRoot), '/');
        }
    } else {
        $webBase = '/' . trim(basename($projectRoot), '/');
    }

    $defaultBase = 'profile_pic';
    $exts = ['png','jpg','jpeg','gif','webp','svg'];

    // candidate directories (absolute filesystem paths)
    $candidatesDirs = [
        $projectRoot . '/assets/profiles/',
        $projectRoot . '/assets/',
        $projectRoot . '/uploads/profile_pictures/',
        $projectRoot . '/uploads/',
        $projectRoot . '/',
    ];

    $toWeb = function(string $fsPath) use ($docRoot, $projectRoot, $webBase) {
        $real = realpath($fsPath);
        if ($real === false) return null;
        $realNorm = str_replace('\\', '/', $real);

        // if file is inside document root, return root-relative path
        if ($docRoot) {
            $docNorm = str_replace('\\', '/', realpath($docRoot));
            if ($docNorm !== false && strpos($realNorm, $docNorm) === 0) {
                $rel = substr($realNorm, strlen($docNorm));
                if ($rel === '' || $rel[0] !== '/') $rel = '/' . ltrim($rel, '/');
                return $rel;
            }
        }

        // otherwise build path relative to project root and prefix webBase
        $projNorm = str_replace('\\', '/', realpath($projectRoot));
        if ($projNorm !== false && strpos($realNorm, $projNorm) === 0) {
            $rel = ltrim(substr($realNorm, strlen($projNorm)), '/');
            return rtrim($webBase, '/') . '/' . $rel;
        }

        return null;
    };

    // default: try to find default image in candidates
    if (empty($profile)) {
        foreach ($candidatesDirs as $dir) {
            foreach ($exts as $e) {
                $f = $dir . $defaultBase . '.' . $e;
                if (file_exists($f)) {
                    $web = $toWeb($f);
                    if ($web) return $web;
                }
            }
        }
        // fallback web path
        return rtrim($webBase, '/') . '/assets/profiles/' . $defaultBase . '.png';
    }

    // absolute URL -> return as-is
    if (preg_match('#^https?://#i', $profile)) return $profile;

    // root-relative -> return as-is
    if (isset($profile[0]) && $profile[0] === '/') return $profile;

    // try profile as path relative to project root
    $profileCandidate = $projectRoot . '/' . ltrim($profile, '/');
    if (file_exists($profileCandidate)) {
        $web = $toWeb($profileCandidate);
        if ($web) return $web;
    }

    // if profile has no extension, try common exts in candidate dirs
    $baseName = pathinfo($profile, PATHINFO_FILENAME);
    foreach ($candidatesDirs as $dir) {
        foreach ($exts as $e) {
            $f = $dir . $baseName . '.' . $e;
            if (file_exists($f)) {
                $web = $toWeb($f);
                if ($web) return $web;
            }
        }
    }

    // try as filename in candidate dirs
    foreach ($candidatesDirs as $dir) {
        $f = $dir . $profile;
        if (file_exists($f)) {
            $web = $toWeb($f);
            if ($web) return $web;
        }
    }

    // final fallback
    return rtrim($webBase, '/') . '/assets/profiles/' . $defaultBase . '.png';
}

function get_project_web_base(): string {
    $projectRoot = realpath(__DIR__ . '/..') ?: __DIR__;
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;

    if ($docRoot) {
        $projNorm = str_replace('\\', '/', rtrim($projectRoot, '/\\'));
        $docNorm = str_replace('\\', '/', rtrim($docRoot, '/\\'));
        if (strpos($projNorm, $docNorm) === 0) {
            $rel = trim(substr($projNorm, strlen($docNorm)), '/');
            return $rel === '' ? '' : '/' . $rel;
        }
    }

    return '/' . trim(basename($projectRoot), '/');
}

function get_videocall_signing_secret(): string {
    $envSecret = trim((string)(getenv('BPC_VIDEOCALL_SECRET') ?: ''));
    if ($envSecret !== '') {
        return $envSecret;
    }

    $salt = 'bpc-link-videocall-fallback-secret-v1';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $projectPath = (string)(realpath(__DIR__ . '/..') ?: __DIR__);
    return hash('sha256', $salt . '|' . $host . '|' . $projectPath);
}

function create_video_call_access_signature(int $appointmentId, string $role, int $expiresAt): string {
    $role = strtolower(trim($role));
    $payload = $appointmentId . '|' . $role . '|' . $expiresAt;
    return hash_hmac('sha256', $payload, get_videocall_signing_secret());
}

function verify_video_call_access_signature(int $appointmentId, string $role, int $expiresAt, string $signature): bool {
    if ($appointmentId <= 0 || $expiresAt <= 0 || trim($signature) === '') {
        return false;
    }
    if (!in_array(strtolower(trim($role)), ['consultant', 'consultee'], true)) {
        return false;
    }

    $now = time();
    if ($expiresAt < $now) {
        return false;
    }

    $expected = create_video_call_access_signature($appointmentId, $role, $expiresAt);
    return hash_equals($expected, trim($signature));
}

function build_video_call_url(int $appointmentId, string $role, ?int $expiresAt = null, bool $absolute = false): string {
    $role = strtolower(trim($role));
    if (!in_array($role, ['consultant', 'consultee'], true)) {
        $role = 'consultee';
    }

    if ($expiresAt === null || $expiresAt <= time()) {
        $expiresAt = time() + (4 * 60 * 60);
    }

    $sig = create_video_call_access_signature($appointmentId, $role, $expiresAt);
    $path = rtrim(get_project_web_base(), '/') . '/includes/video_call.php';
    $query = http_build_query([
        'appointment_id' => $appointmentId,
        'access_role' => $role,
        'access_exp' => $expiresAt,
        'access_sig' => $sig,
    ]);
    $url = $path . '?' . $query;

    if ($absolute && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . $_SERVER['HTTP_HOST'] . $url;
    }

    return $url;
}

function build_session_recording_stream_url(int $appointmentId, int $recordingId, bool $download = false, bool $absolute = false): string {
    $path = rtrim(get_project_web_base(), '/') . '/consultant_php/record_session.php';
    $query = http_build_query([
        'appointment_id' => $appointmentId,
        'action' => 'stream_recording',
        'recording_id' => $recordingId,
        'download' => $download ? 1 : 0,
    ]);
    $url = $path . '?' . $query;

    if ($absolute && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . $_SERVER['HTTP_HOST'] . $url;
    }

    return $url;
}

?>

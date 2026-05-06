<?php
session_start();
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/helpers.php';

$sessionUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$hasSessionUser = $sessionUserId > 0;
$appointment_id = (int)($_GET['appointment_id'] ?? 0);
$accessRole = strtolower(trim((string)($_GET['access_role'] ?? '')));
$accessExp = (int)($_GET['access_exp'] ?? 0);
$accessSig = trim((string)($_GET['access_sig'] ?? ''));

if ($appointment_id <= 0) {
		http_response_code(400);
		echo 'Invalid appointment.';
		exit;
}

$sql = "SELECT
	a.appointment_id,
	a.status,
	a.queue_number,
	a.consultee_id,
	av.availability_id,
	av.consultant_id,
	av.available_date,
	av.time_start,
	av.time_end,
	av.mode,
	av.currently_serving_queue_number,
	COALESCE(a.custom_service_name, s.offer_name) AS service_name,
	con.first_name AS consultant_first,
	con.last_name AS consultant_last,
	cte.first_name AS consultee_first,
	cte.last_name AS consultee_last
FROM appointments a
JOIN availability av ON av.availability_id = a.availability_id
LEFT JOIN services s ON s.offer_id = a.offer_id
JOIN users con ON con.user_id = av.consultant_id
JOIN users cte ON cte.user_id = a.consultee_id
WHERE a.appointment_id = ?
LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
		http_response_code(500);
		echo 'Server error.';
		exit;
}
$stmt->bind_param('i', $appointment_id);
$stmt->execute();
$res = $stmt->get_result();
$appointment = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$appointment) {
		http_response_code(404);
		echo 'Appointment not found.';
		exit;
}

$mode = strtolower((string)($appointment['mode'] ?? ''));
$status = strtolower((string)($appointment['status'] ?? ''));
if ($mode !== 'online' || !in_array($status, ['approved', 'done'], true)) {
		http_response_code(403);
		echo 'Video call is not available for this appointment.';
		exit;
}

$consultant_id = (int)$appointment['consultant_id'];
$consultee_id = (int)$appointment['consultee_id'];

$isConsultant = false;
$isConsultee = false;
$usingTokenAccess = false;

if ($hasSessionUser) {
		$isConsultant = ($sessionUserId === $consultant_id);
		$isConsultee = ($sessionUserId === $consultee_id);
} else {
		$tokenValid = verify_video_call_access_signature($appointment_id, $accessRole, $accessExp, $accessSig);
		if ($tokenValid) {
				if ($accessRole === 'consultant') {
						$isConsultant = true;
				} elseif ($accessRole === 'consultee') {
						$isConsultee = true;
				}
				$usingTokenAccess = ($isConsultant || $isConsultee);
		}
}

if (!$isConsultant && !$isConsultee) {
		if (!$hasSessionUser) {
				http_response_code(403);
				echo 'Access denied. Please use a valid call link or log in.';
				exit;
		}
		http_response_code(403);
		echo 'You do not have access to this session.';
		exit;
}

function has_consultee_join_admission(mysqli $conn, int $appointmentId, int $consulteeId): bool {
		$stmt = $conn->prepare("SELECT data
				FROM notifications
				WHERE user_id = ?
					AND type = 'video_join_admitted'
				ORDER BY created_at DESC
				LIMIT 80");
		if (!$stmt) {
				return false;
		}

		$stmt->bind_param('i', $consulteeId);
		$stmt->execute();
		$res = $stmt->get_result();

		$admitted = false;
		while ($res && ($row = $res->fetch_assoc())) {
				$decoded = null;
				if (!empty($row['data'])) {
						$tmp = json_decode((string)$row['data'], true);
						if (is_array($tmp)) {
								$decoded = $tmp;
						}
				}

				if ((int)($decoded['appointment_id'] ?? 0) !== $appointmentId) {
						continue;
				}

				$event = (string)($decoded['event'] ?? '');
				if ($event !== '' && $event !== 'video_join_admitted') {
						continue;
				}

				$targetConsultee = (int)($decoded['consultee_id'] ?? 0);
				if ($targetConsultee > 0 && $targetConsultee !== $consulteeId) {
						continue;
				}

				$admitted = true;
				break;
		}

		$stmt->close();
		return $admitted;
}

try {
		$tz = new DateTimeZone('Asia/Manila');
} catch (Exception $e) {
		$tz = new DateTimeZone(date_default_timezone_get());
}

$now = new DateTime('now', $tz);
$slotStart = null;
$slotDate = (string)($appointment['available_date'] ?? '');
$slotStartTime = (string)($appointment['time_start'] ?? '');
if ($slotDate !== '' && $slotStartTime !== '') {
		try {
				$slotStart = new DateTime($slotDate . ' ' . $slotStartTime, $tz);
		} catch (Exception $e) {
				$slotStart = null;
		}
}

$queueNumber = (int)($appointment['queue_number'] ?? 0);
$currentlyServing = (int)($appointment['currently_serving_queue_number'] ?? 0);
$nextQueue = $currentlyServing + 1;
$isTurnNow = ($queueNumber > 0 && $queueNumber === $nextQueue);
$beforeSlotStart = ($slotStart instanceof DateTime) ? ($now < $slotStart) : false;

if ($isConsultee) {
		if ($status !== 'approved') {
				http_response_code(403);
				echo 'This appointment is no longer active.';
				exit;
		}
		if ($beforeSlotStart || !$isTurnNow) {
				http_response_code(403);
				echo 'You can only join the video call when it is your turn.';
				exit;
		}
		if (!has_consultee_join_admission($conn, $appointment_id, $consultee_id)) {
				http_response_code(403);
				echo 'Waiting for consultant approval. Please click Ask to Join on your dashboard first.';
				exit;
		}
}

$displayName = trim((string)($_SESSION['first_name'] ?? '') . ' ' . (string)($_SESSION['last_name'] ?? ''));
if ($displayName === '') {
		$displayName = $isConsultant
				? trim(($appointment['consultant_first'] ?? '') . ' ' . ($appointment['consultant_last'] ?? ''))
				: trim(($appointment['consultee_first'] ?? '') . ' ' . ($appointment['consultee_last'] ?? ''));
}
if ($displayName === '') {
		$displayName = $isConsultant ? 'Consultant' : 'Consultee';
}

$email = (string)($_SESSION['email'] ?? '');
$profile = $_SESSION['profile_picture'] ?? null;
$avatarUrl = resolve_profile_url($profile);
if (!$hasSessionUser) {
		$avatarUrl = resolve_profile_url(null);
}

$roomSeed = 'bpc-link-' . $appointment_id . '-' . $consultant_id . '-' . $consultee_id;
$roomHash = substr(hash('sha256', $roomSeed), 0, 12);
$baseRoomName = 'BPCLinkAppt' . $appointment_id . $roomHash;

$jitsiDomain = '8x8.vc';
$jaasAppId = 'vpaas-magic-cookie-31cb48e3c74b4507b8cb5686fbc51cd2';
$roomName = $jaasAppId . '/' . $baseRoomName;

$roleLabel = $isConsultant ? 'Consultant' : 'Consultee';
$serviceName = (string)($appointment['service_name'] ?? 'Consultation');
$consultantName = trim((string)($appointment['consultant_first'] ?? '') . ' ' . (string)($appointment['consultant_last'] ?? ''));
$consulteeName = trim((string)($appointment['consultee_first'] ?? '') . ' ' . (string)($appointment['consultee_last'] ?? ''));

$recordSessionUrl = '../consultant_php/record_session.php?appointment_id=' . urlencode((string)$appointment_id) . '&return=appointment';
$backUrl = $hasSessionUser ? ($isConsultant ? '../consultant_php/appointment.php' : '../consultee_php/consultee.php') : rtrim(get_project_web_base(), '/') . '/index.php';
$canRecordAndFinish = ($isConsultant && $hasSessionUser);
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title>Video Consultation</title>
	<link rel="icon" href="<?= htmlspecialchars(rtrim(get_project_web_base(), '/') . '/assets/icon.png') ?>" />
	<link rel="stylesheet" href="../style/video_call.css" />
</head>
<body>
	<div class="page">
		<main class="call-area">
			<div id="jitsiContainer" class="jitsi-container" aria-label="Video call"></div>
		</main>

		<aside class="panel">
			<h1>
				<img src="<?= htmlspecialchars(rtrim(get_project_web_base(), '/') . '/assets/icon.png') ?>" alt="BPC Link logo" class="panel-title-logo" />
				<span>Video Consultation</span>
			</h1>
			<div class="meta-grid">
				<div class="meta-row"><span>Service</span><strong><?= htmlspecialchars($serviceName) ?></strong></div>
				<?php if ($isConsultee): ?>
					<div class="meta-row"><span>Consultant</span><strong><?= htmlspecialchars($consultantName ?: '—') ?></strong></div>
				<?php endif; ?>
				<?php if ($isConsultant): ?>
					<div class="meta-row"><span>Consultee</span><strong><?= htmlspecialchars($consulteeName ?: '—') ?></strong></div>
				<?php endif; ?>
				<div class="meta-row"><span>Queue</span><strong>#<?= (int)$queueNumber ?></strong></div>
			</div>
		<?php if ($isConsultee): ?>
			<div id="recordingNoticeCard" class="recording-notice-card" style="display: none;">
				<div class="recording-icon">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
						<circle cx="12" cy="12" r="8"/>
					</svg>
				</div>
				<div class="recording-text">
					<strong>Recording in Progress</strong>
					<p>This consultation is being recorded by the consultant.</p>
				</div>
			</div>
		<?php endif; ?>
			<?php if ($canRecordAndFinish): ?>
				<div class="audio-card">
					<h2>Audio Recording</h2>
					<p>Optional recording for this consultation. The consultee will be notified when recording starts.</p>

					<div class="audio-actions">
						<button id="btnStartRec" type="button">Start Recording</button>
					</div>
					<div id="recordingStatus" class="status">Idle</div>
					<audio id="localAudioPreview" controls></audio>
				</div>
				<?php elseif ($isConsultant && $usingTokenAccess): ?>
					<div class="audio-card">
						<h2>Limited Access</h2>
						<p>You joined via secure link without login. For recording upload and finish workflow, please sign in first.</p>
						<a class="btn secondary" href="../auth/login.php">Login</a>
					</div>
				<?php endif; ?>

			<div class="footer-actions">
                <?php if ($canRecordAndFinish): ?>
			<button id="btnFinishConsultation" class="btn primary" type="button">
				<span>Finish Consultation</span>
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<polyline points="9 18 15 12 9 6"></polyline>
				</svg>
			</button>
				<?php endif; ?>
				<a id="btnLeaveCall" class="btn secondary" href="<?= htmlspecialchars($backUrl) ?>">Leave</a>

			</div>
		</aside>
	</div>

	<?php if ($isConsultant && $hasSessionUser): ?>
		<div id="joinRequestsPopup" class="join-requests-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="joinRequestsTitle">
			<div class="join-requests-modal">
				<h2 id="joinRequestsTitle">Join Requests</h2>
				<p class="join-requests-subtitle">Review and admit consultees who are asking to join this appointment.</p>
				<div id="joinRequestsList" class="join-requests-list"></div>
			</div>
		</div>
	<?php endif; ?>

	<?php if ($isConsultee): ?>
		<div id="consultantEndCallPopup" class="consultant-end-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="consultantEndCallTitle">
			<div class="consultant-end-card">
				<h2 id="consultantEndCallTitle">Consultant Update</h2>
				<p id="consultantEndCallMessage">The consultant has ended this consultation.</p>
				<div class="consultant-end-actions">
					<button id="btnConsulteeLeaveNow" class="btn secondary" type="button">Leave</button>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<script src="https://<?= htmlspecialchars($jitsiDomain) ?>/<?= htmlspecialchars($jaasAppId) ?>/external_api.js"></script>
	<script>
		(function () {
			const roomName = <?= json_encode($roomName) ?>;
			const userDisplayName = <?= json_encode($displayName) ?>;
			const userEmail = <?= json_encode($email) ?>;
			const userAvatar = <?= json_encode($avatarUrl) ?>;
			const appointmentId = <?= json_encode((int)$appointment_id) ?>;
			const hasSessionUser = <?= json_encode((bool)$hasSessionUser) ?>;
			const isConsultantView = <?= json_encode((bool)$isConsultant) ?>;
			const isConsulteeView = <?= json_encode((bool)$isConsultee) ?>;
			const consulteeUserId = <?= json_encode((int)$consultee_id) ?>;
			const leaveUrl = <?= json_encode($backUrl) ?>;
			const consultantDisplayName = <?= json_encode($consultantName ?: 'Consultant') ?>;
			const pageOpenedAt = new Date();
			const END_EVENT_FRESHNESS_GRACE_MS = 5 * 60 * 1000;

			function goBackOrFallback() {
				if (window.history.length > 1) {
					window.history.back();
					return;
				}
				window.location.href = leaveUrl;
			}

			const parentNode = document.getElementById('jitsiContainer');
			const domain = <?= json_encode($jitsiDomain) ?>;

			const options = {
				roomName: roomName,
				parentNode: parentNode,
				userInfo: {
					displayName: userDisplayName,
					email: userEmail,
					avatarUrl: userAvatar
				},
				configOverwrite: {
					prejoinPageEnabled: false,
					disableDeepLinking: true
				},
				interfaceConfigOverwrite: {
					MOBILE_APP_PROMO: false
				}
			};

			const api = new JitsiMeetExternalAPI(domain, options);

			const consultantParticipantIds = new Set();
			let lastRecordingState = null;
			let consultantEndPopupShown = false;
			let hasInitializedEndEventBaseline = false;
			let endEventBaselineNotificationId = 0;
			let joinRequestPollTimer = null;

			const joinRequestsPopup = document.getElementById('joinRequestsPopup');
			const joinRequestsList = document.getElementById('joinRequestsList');
			const joinRequestBusyMap = new Map();
			const knownJoinRequestIds = new Set();
			let joinRequestInitialLoadDone = false;
			let joinRequestSoundArmed = false;

			function armJoinRequestSound() {
				joinRequestSoundArmed = true;
			}

			function playJoinRequestAlert() {
				if (!joinRequestSoundArmed) return;

				try {
					const AudioCtx = window.AudioContext || window.webkitAudioContext;
					if (!AudioCtx) return;

					const context = new AudioCtx();
					const oscillator = context.createOscillator();
					const gain = context.createGain();

					oscillator.type = 'sine';
					oscillator.frequency.value = 880;
					gain.gain.value = 0.0001;

					oscillator.connect(gain);
					gain.connect(context.destination);

					const now = context.currentTime;
					gain.gain.exponentialRampToValueAtTime(0.12, now + 0.01);
					gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.2);

					oscillator.start(now);
					oscillator.stop(now + 0.22);

					oscillator.onended = function () {
						try { context.close(); } catch (e) {}
					};
				} catch (error) {
					console.warn('Join request alert sound blocked:', error);
				}
			}

			function syncJoinRequestStateAndAlert(requests) {
				if (!Array.isArray(requests)) return;

				const currentIds = new Set();
				let hasNewRequest = false;

				requests.forEach(function (request) {
					const id = Number(request && request.notification_id ? request.notification_id : 0);
					if (!id) return;
					currentIds.add(id);
					if (joinRequestInitialLoadDone && !knownJoinRequestIds.has(id)) {
						hasNewRequest = true;
					}
				});

				knownJoinRequestIds.clear();
				currentIds.forEach(function (id) {
					knownJoinRequestIds.add(id);
				});

				if (hasNewRequest) {
					playJoinRequestAlert();
				}

				if (!joinRequestInitialLoadDone) {
					joinRequestInitialLoadDone = true;
				}
			}

			function escapeHtml(value) {
				return String(value || '')
					.replace(/&/g, '&amp;')
					.replace(/</g, '&lt;')
					.replace(/>/g, '&gt;')
					.replace(/\"/g, '&quot;')
					.replace(/'/g, '&#39;');
			}

			function renderJoinRequests(requests) {
				if (!joinRequestsPopup || !joinRequestsList) return;

				if (!Array.isArray(requests) || requests.length === 0) {
					joinRequestsList.innerHTML = '';
					joinRequestsPopup.style.display = 'none';
					return;
				}

				joinRequestsPopup.style.display = 'flex';
				joinRequestsList.innerHTML = requests.map(function (request) {
					const id = Number(request.notification_id || 0);
					const name = escapeHtml(request.consultee_name || 'Consultee');
					const title = escapeHtml(request.title || (name + ' is asking to join this appointment.'));
					const isBusy = !!joinRequestBusyMap.get(id);
					return '<div class="join-request-item">'
						+ '<p>' + title + '</p>'
						+ '<button type="button" class="btn primary btn-admit-join" data-request-id="' + id + '"'
						+ (isBusy ? ' disabled' : '') + '>'
						+ (isBusy ? 'Admitting...' : 'Admit')
						+ '</button>'
						+ '</div>';
				}).join('');
			}

			async function pollJoinRequestsForConsultant() {
				if (!isConsultantView || !hasSessionUser || !joinRequestsPopup || !joinRequestsList) return;

				try {
					const response = await fetch('../api/video_join_request.php?action=list_pending_requests&appointment_id=' + encodeURIComponent(String(appointmentId)), {
						cache: 'no-store'
					});
					if (!response.ok) return;

					const payload = await response.json();
					if (!payload || payload.success !== true) return;

					const requests = Array.isArray(payload.requests) ? payload.requests : [];
					syncJoinRequestStateAndAlert(requests);
					renderJoinRequests(requests);
				} catch (error) {
					console.error('Failed to poll join requests:', error);
				}
			}

			async function admitJoinRequest(requestNotificationId) {
				const requestId = Number(requestNotificationId || 0);
				if (!requestId) return;

				joinRequestBusyMap.set(requestId, true);
				await pollJoinRequestsForConsultant();

				try {
					const response = await fetch('../api/video_join_request.php', {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json'
						},
						body: JSON.stringify({
							action: 'admit_join',
							appointment_id: appointmentId,
							request_notification_id: requestId
						})
					});

					const payload = await response.json().catch(function () { return null; });
					if (!response.ok || !payload || payload.success !== true) {
						throw new Error((payload && payload.message) ? payload.message : 'Failed to admit join request.');
					}
				} catch (error) {
					console.error(error);
					window.alert('Unable to admit this request right now. Please try again.');
				} finally {
					joinRequestBusyMap.delete(requestId);
					await pollJoinRequestsForConsultant();
				}
			}

			function parseCreatedAtMs(value) {
				if (!value) return NaN;
				if (value instanceof Date) return value.getTime();
				if (typeof value === 'number') return Number.isFinite(value) ? value : NaN;

				const raw = String(value).trim();
				if (!raw) return NaN;

				// Handle MySQL DATETIME safely across browsers: YYYY-MM-DD HH:MM:SS
				const mysqlMatch = raw.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})$/);
				if (mysqlMatch) {
					const year = Number(mysqlMatch[1]);
					const month = Number(mysqlMatch[2]) - 1;
					const day = Number(mysqlMatch[3]);
					const hour = Number(mysqlMatch[4]);
					const minute = Number(mysqlMatch[5]);
					const second = Number(mysqlMatch[6]);
					const localDate = new Date(year, month, day, hour, minute, second);
					return localDate.getTime();
				}

				const parsed = new Date(raw);
				return Number.isNaN(parsed.getTime()) ? NaN : parsed.getTime();
			}

			function getLatestByCreatedAt(a, b) {
				if (!a) return b;
				if (!b) return a;
				const aMs = parseCreatedAtMs(a.created_at);
				const bMs = parseCreatedAtMs(b.created_at);

				if (Number.isNaN(aMs) && Number.isNaN(bMs)) return a;
				if (Number.isNaN(aMs)) return b;
				if (Number.isNaN(bMs)) return a;
				return aMs >= bMs ? a : b;
			}

			function showConsultantEndPopup(type) {
				if (!isConsulteeView || consultantEndPopupShown) return;

				const popup = document.getElementById('consultantEndCallPopup');
				const title = document.getElementById('consultantEndCallTitle');
				const message = document.getElementById('consultantEndCallMessage');
				const leaveNowBtn = document.getElementById('btnConsulteeLeaveNow');
				if (!popup || !title || !message || !leaveNowBtn) return;

				if (type === 'video_consultation_finished') {
					title.textContent = 'Consultation Finished';
					message.textContent = 'The consultant has finished this consultation. Please leave the video call now.';
				} else {
					title.textContent = 'Consultant Left the Call';
					message.textContent = 'The consultant has left the video call. Would you like to leave too?';
				}

				popup.style.display = 'flex';
				consultantEndPopupShown = true;

				leaveNowBtn.addEventListener('click', function () {
					goBackOrFallback();
				}, { once: true });
			}

			function getEndpointMessageText(payload) {
				if (!payload) return '';
				if (typeof payload === 'string') return payload;

				if (payload.data && payload.data.eventData && typeof payload.data.eventData.text === 'string') {
					return payload.data.eventData.text;
				}
				if (payload.eventData && typeof payload.eventData.text === 'string') {
					return payload.eventData.text;
				}
				if (payload.eventData && typeof payload.eventData === 'string') {
					return payload.eventData;
				}
				if (payload.text && typeof payload.text === 'string') {
					return payload.text;
				}

				return '';
			}

			function sendConsultantRealtimeSignal(eventType) {
				if (!isConsultantView) return;
				try {
					api.executeCommand('sendEndpointTextMessage', '', JSON.stringify({
						event: eventType,
						appointment_id: appointmentId
					}));
				} catch (error) {
					console.error('Failed to send realtime in-call signal:', error);
				}
			}

			async function notifyConsulteeCallEvent(type, title, body) {
				if (!isConsultantView || !consulteeUserId) return;
				try {
					await fetch('../api/create_notification.php', {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json'
						},
						keepalive: true,
						body: JSON.stringify({
							type: type,
							title: title,
							body: body,
							user_id: consulteeUserId,
							data: {
								event: type,
								appointment_id: appointmentId
							}
						})
					});
				} catch (error) {
					console.error('Failed to send consultant call event notification:', error);
				}
			}

			async function notifyConsulteeRecordingStarted() {
				if (!isConsultantView || !consulteeUserId) return;
				try {
					await fetch('../api/create_notification.php', {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json'
						},
						body: JSON.stringify({
							type: 'video_recording_started',
							title: 'Consultation Recording Started',
							body: 'Your consultant has started recording this consultation.',
							user_id: consulteeUserId,
							data: {
								event: 'video_recording_started',
								appointment_id: appointmentId
							}
						})
					});
				} catch (error) {
					console.error('Failed to send recording start notification:', error);
				}
			}

			async function notifyConsulteeRecordingStopped() {
				if (!isConsultantView || !consulteeUserId) return;
				try {
					await fetch('../api/create_notification.php', {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json'
						},
						body: JSON.stringify({
							type: 'video_recording_stopped',
							title: 'Consultation Recording Stopped',
							body: 'Recording has ended.',
							user_id: consulteeUserId,
							data: {
								event: 'video_recording_stopped',
								appointment_id: appointmentId
							}
						})
					});
				} catch (error) {
					console.error('Failed to send recording stop notification:', error);
				}
			}

			async function pollRecordingStartAlerts() {
				if (!isConsulteeView) return;
				const card = document.getElementById('recordingNoticeCard');
				if (!card) return;

				try {
					const response = await fetch('../api/get_notifications.php', {
						cache: 'no-store'
					});
					if (!response.ok) return;

					const payload = await response.json();
					const notifications = Array.isArray(payload.notifications) ? payload.notifications : [];

					let latestStartEvent = null;
					let latestStopEvent = null;
					let latestConsultantLeftEvent = null;
					let latestConsultationFinishedEvent = null;

					notifications.forEach(function (note) {
						if (!note || !note.id) return;

						const data = note.data || {};
						const sameAppointment = Number(data.appointment_id || 0) === Number(appointmentId);
						if (!sameAppointment) return;

						const isRecordingStartedEvent = (data.event === 'video_recording_started') || (note.type === 'video_recording_started');
						const isRecordingStoppedEvent = (data.event === 'video_recording_stopped') || (note.type === 'video_recording_stopped');

						const isConsultantLeftEvent = (data.event === 'video_consultant_left_call') || (note.type === 'video_consultant_left_call');
						const isConsultationFinishedEvent = (data.event === 'video_consultation_finished') || (note.type === 'video_consultation_finished');

						if (isRecordingStartedEvent) {
							latestStartEvent = getLatestByCreatedAt(latestStartEvent, note);
						} else if (isRecordingStoppedEvent) {
							latestStopEvent = getLatestByCreatedAt(latestStopEvent, note);
						} else if (isConsultantLeftEvent) {
							latestConsultantLeftEvent = getLatestByCreatedAt(latestConsultantLeftEvent, note);
						} else if (isConsultationFinishedEvent) {
							latestConsultationFinishedEvent = getLatestByCreatedAt(latestConsultationFinishedEvent, note);
						}
					});

					let shouldShowCard = false;
					if (latestStartEvent && !latestStopEvent) {
						shouldShowCard = true;
					} else if (latestStartEvent && latestStopEvent) {
						shouldShowCard = latestStartEvent.created_at > latestStopEvent.created_at;
					}

					if (shouldShowCard !== lastRecordingState) {
						card.style.display = shouldShowCard ? 'flex' : 'none';
						lastRecordingState = shouldShowCard;
					}

					const latestEndEvent = getLatestByCreatedAt(latestConsultantLeftEvent, latestConsultationFinishedEvent);
					if (latestEndEvent && !consultantEndPopupShown) {
						const latestEndId = Number(latestEndEvent.id || 0);

						// Ignore stale end events already present when this page load started (rejoin case).
						if (!hasInitializedEndEventBaseline) {
							hasInitializedEndEventBaseline = true;
							endEventBaselineNotificationId = latestEndId;
							return;
						}

						if (latestEndId > 0 && latestEndId <= endEventBaselineNotificationId) {
							return;
						}

						const latestEndCreatedAtMs = parseCreatedAtMs(latestEndEvent.created_at || '');
						const pageOpenedAtMs = pageOpenedAt.getTime();
						const isFreshEndEvent = Number.isNaN(latestEndCreatedAtMs)
							? true
							: latestEndCreatedAtMs >= (pageOpenedAtMs - END_EVENT_FRESHNESS_GRACE_MS);
						if (!isFreshEndEvent) {
							return;
						}

						const endType = (latestEndEvent.data && latestEndEvent.data.event)
							? latestEndEvent.data.event
							: latestEndEvent.type;
						if (latestEndId > 0) {
							endEventBaselineNotificationId = latestEndId;
						}
						showConsultantEndPopup(endType);
					}

					if (!hasInitializedEndEventBaseline) {
						hasInitializedEndEventBaseline = true;
						endEventBaselineNotificationId = 0;
					}
				} catch (error) {
					console.error('Failed to poll recording alerts:', error);
				}
			}

			if (isConsulteeView) {
				api.addEventListener('endpointTextMessageReceived', function (payload) {
					if (consultantEndPopupShown) return;
					const text = getEndpointMessageText(payload);
					if (!text) return;

					let messageData = null;
					try {
						messageData = JSON.parse(text);
					} catch (error) {
						messageData = null;
					}
					if (!messageData || Number(messageData.appointment_id || 0) !== Number(appointmentId)) return;

					if (messageData.event === 'video_consultation_finished' || messageData.event === 'video_consultant_left_call') {
						showConsultantEndPopup(messageData.event);
					}
				});

				api.addEventListener('participantJoined', function (participant) {
					if (!participant) return;
					const pid = participant.id || participant.participantId || '';
					const name = (participant.displayName || participant.formattedDisplayName || '').trim();
					if (pid && name && name.toLowerCase() === String(consultantDisplayName).trim().toLowerCase()) {
						consultantParticipantIds.add(pid);
					}
				});

				api.addEventListener('participantLeft', function (participant) {
					if (consultantEndPopupShown) return;
					const pid = participant && (participant.id || participant.participantId || '');
					if (pid && consultantParticipantIds.has(pid)) {
						showConsultantEndPopup('video_consultant_left_call');
						return;
					}

					if (!pid) {
						showConsultantEndPopup('video_consultant_left_call');
					}
				});

				pollRecordingStartAlerts();
				setInterval(pollRecordingStartAlerts, 5000);
			}

			if (isConsultantView && hasSessionUser && joinRequestsPopup && joinRequestsList) {
				window.addEventListener('click', armJoinRequestSound, { once: true });
				window.addEventListener('keydown', armJoinRequestSound, { once: true });
				window.addEventListener('touchstart', armJoinRequestSound, { once: true });

				joinRequestsList.addEventListener('click', function (event) {
					const target = event.target;
					if (!target || !target.classList || !target.classList.contains('btn-admit-join')) {
						return;
					}

					const requestId = Number(target.getAttribute('data-request-id') || 0);
					if (!requestId) return;
					admitJoinRequest(requestId);
				});

				pollJoinRequestsForConsultant();
				joinRequestPollTimer = setInterval(pollJoinRequestsForConsultant, 4000);
			}

			const leaveCallBtn = document.getElementById('btnLeaveCall');
			if (leaveCallBtn) {
				if (isConsultantView) {
					leaveCallBtn.addEventListener('click', async function (event) {
						event.preventDefault();
						sendConsultantRealtimeSignal('video_consultant_left_call');
						await notifyConsulteeCallEvent(
							'video_consultant_left_call',
							'Consultant Left the Video Call',
							'Your consultant has left the video call.'
						);
						goBackOrFallback();
					});
				} else {
					leaveCallBtn.addEventListener('click', function (event) {
						event.preventDefault();
						goBackOrFallback();
					});
				}
			}

			<?php if ($canRecordAndFinish): ?>
			const startBtn = document.getElementById('btnStartRec');
			const finishBtn = document.getElementById('btnFinishConsultation');
			const statusLabel = document.getElementById('recordingStatus');
			const preview = document.getElementById('localAudioPreview');

			let mediaRecorder = null;
			let recordChunks = [];
			let recordedBlob = null;
			let micStream = null;
			let tabStream = null;
			let mixedStream = null;
			let audioContext = null;
			let audioDestination = null;
			let recordButtonState = 'start';
			let pendingStopResolve = null;
			let pendingStopReject = null;

			function stopStreamTracks(stream) {
				if (!stream) return;
				stream.getTracks().forEach(function (track) {
					try { track.stop(); } catch (e) {}
				});
			}

			function cleanupCaptureResources() {
				stopStreamTracks(micStream);
				stopStreamTracks(tabStream);
				stopStreamTracks(mixedStream);
				micStream = null;
				tabStream = null;
				mixedStream = null;

				if (audioContext) {
					try { audioContext.close(); } catch (e) {}
				}
				audioContext = null;
				audioDestination = null;
			}

			function updateStatus(text) {
				statusLabel.textContent = text;
				statusLabel.className = 'status status-idle';
			}

			function setStatus(state, text) {
				statusLabel.textContent = text;
				statusLabel.className = 'status status-' + state;
			}

			function setRecordButtonState(state) {
				recordButtonState = state;
				if (state === 'stop') {
					startBtn.textContent = 'Stop';
					startBtn.disabled = false;
					return;
				}
				if (state === 'restart') {
					startBtn.textContent = 'Restart Recording';
					startBtn.disabled = false;
					return;
				}
				if (state === 'processing') {
					startBtn.textContent = 'Preparing...';
					startBtn.disabled = true;
					return;
				}
				startBtn.textContent = 'Start Recording';
				startBtn.disabled = false;
			}

			function stopRecordingAndFinalize() {
				if (!mediaRecorder || mediaRecorder.state === 'inactive') {
					return Promise.resolve(recordedBlob);
				}

				return new Promise(function (resolve, reject) {
					pendingStopResolve = resolve;
					pendingStopReject = reject;

					try {
						mediaRecorder.stop();
					} catch (error) {
						pendingStopResolve = null;
						pendingStopReject = null;
						reject(error);
					}
				});
			}

			async function uploadAudioBlob(blob) {
				const formData = new FormData();
				formData.append('action', 'upload_audio');
				formData.append('appointment_id', <?= json_encode((string)$appointment_id) ?>);

				const type = blob.type || 'audio/webm';
				let ext = 'webm';
				if (type.includes('ogg')) ext = 'ogg';
				else if (type.includes('wav')) ext = 'wav';
				else if (type.includes('mpeg') || type.includes('mp3')) ext = 'mp3';

				const file = new File([blob], 'video-call-audio.' + ext, { type: type });
				formData.append('audio', file);

				const response = await fetch('../consultant_php/record_session.php?appointment_id=' + encodeURIComponent(<?= json_encode((string)$appointment_id) ?>), {
					method: 'POST',
					body: formData
				});

				if (!response.ok) {
					const text = await response.text();
					throw new Error('Upload failed: ' + text);
				}

				const json = await response.json();
				if (!json || !json.success) {
					throw new Error((json && json.message) ? json.message : 'Audio upload failed');
				}
			}

			setRecordButtonState('start');

			startBtn.addEventListener('click', async function () {
				if (recordButtonState === 'stop') {
					try {
						if (mediaRecorder && mediaRecorder.state !== 'inactive') {
							setStatus('processing', 'Stopping recording...');
							setRecordButtonState('processing');
							await stopRecordingAndFinalize();
						} else {
							cleanupCaptureResources();
							setRecordButtonState('restart');
						}
						notifyConsulteeRecordingStopped();
					} catch (error) {
						console.error(error);
						setRecordButtonState('restart');
					}
					return;
				}

				try {
					setRecordButtonState('processing');
					if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
						setStatus('error', 'Your browser does not support tab audio recording.');
						setRecordButtonState(recordedBlob ? 'restart' : 'start');
						return;
					}

					setStatus('processing', 'Allow microphone and share this tab with audio to record both sides.');

					micStream = await navigator.mediaDevices.getUserMedia({ audio: true });
					tabStream = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: true });

					const hasTabAudio = tabStream.getAudioTracks().length > 0;
					if (!hasTabAudio) {
						cleanupCaptureResources();
						setStatus('error', 'No tab audio captured. Please choose a tab and enable "Share tab audio".');
						setRecordButtonState(recordedBlob ? 'restart' : 'start');
						return;
					}

					audioContext = new (window.AudioContext || window.webkitAudioContext)();
					audioDestination = audioContext.createMediaStreamDestination();

					const micSource = audioContext.createMediaStreamSource(micStream);
					const tabAudioOnly = new MediaStream(tabStream.getAudioTracks());
					const tabSource = audioContext.createMediaStreamSource(tabAudioOnly);
					micSource.connect(audioDestination);
					tabSource.connect(audioDestination);
					mixedStream = audioDestination.stream;

					const mime = MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : '';
					mediaRecorder = new MediaRecorder(mixedStream, mime ? { mimeType: mime } : undefined);
					recordChunks = [];
					recordedBlob = null;
					pendingStopResolve = null;
					pendingStopReject = null;

					mediaRecorder.ondataavailable = function (event) {
						if (event.data && event.data.size > 0) recordChunks.push(event.data);
					};

					mediaRecorder.onstop = function () {
						let finalizedBlob = null;
						if (recordChunks.length > 0) {
							recordedBlob = new Blob(recordChunks, { type: recordChunks[0].type || 'audio/webm' });
							finalizedBlob = recordedBlob;
							preview.src = URL.createObjectURL(recordedBlob);
							setStatus('ready', 'Recording ready for upload.');
						} else {
							recordedBlob = null;
							setStatus('error', 'No audio captured.');
						}

						cleanupCaptureResources();
						setRecordButtonState('restart');

						if (typeof pendingStopResolve === 'function') {
							const resolve = pendingStopResolve;
							pendingStopResolve = null;
							pendingStopReject = null;
							resolve(finalizedBlob);
						}
					};

					tabStream.getTracks().forEach(function (track) {
						track.addEventListener('ended', function () {
							if (mediaRecorder && mediaRecorder.state === 'recording') {
								setStatus('processing', 'Screen/tab sharing ended. Stopping recording...');
								stopRecordingAndFinalize().catch(function (error) {
									console.error(error);
								});
							}
						});
					});

					mediaRecorder.start();
					setStatus('recording', 'Recording...');
					setRecordButtonState('stop');
					notifyConsulteeRecordingStarted();
				} catch (error) {
					cleanupCaptureResources();
					setStatus('error', 'Recording setup failed. Allow mic and tab audio permissions.');
					setRecordButtonState(recordedBlob ? 'restart' : 'start');
					console.error(error);
				}
			});

			finishBtn.addEventListener('click', async function () {
				finishBtn.disabled = true;
				setStatus('processing', 'Finishing consultation...');

				try {
					if (mediaRecorder && mediaRecorder.state === 'recording') {
						const finalizedBlob = await stopRecordingAndFinalize();
						if (finalizedBlob) {
							recordedBlob = finalizedBlob;
						}
					}

					if (recordedBlob) {
						setStatus('processing', 'Uploading audio recording...');
						await uploadAudioBlob(recordedBlob);
					}

					sendConsultantRealtimeSignal('video_consultation_finished');
					await notifyConsulteeCallEvent(
						'video_consultation_finished',
						'Consultation Finished',
						'Your consultant has finished the consultation.'
					);

					window.location.href = <?= json_encode($recordSessionUrl) ?>;
				} catch (error) {
					console.error(error);
					const continueWithoutUpload = window.confirm('Failed to upload audio. Continue to consultation report anyway?');
					if (continueWithoutUpload) {
						sendConsultantRealtimeSignal('video_consultation_finished');
						await notifyConsulteeCallEvent(
							'video_consultation_finished',
							'Consultation Finished',
							'Your consultant has finished the consultation.'
						);
						window.location.href = <?= json_encode($recordSessionUrl) ?>;
						return;
					}
					finishBtn.disabled = false;
					setStatus('idle', 'Finish cancelled.');
				}
			});
			<?php endif; ?>

			window.addEventListener('beforeunload', function () {
				if (joinRequestPollTimer) {
					clearInterval(joinRequestPollTimer);
					joinRequestPollTimer = null;
				}
				try { api.dispose(); } catch (e) {}
			});
		})();
	</script>
</body>
</html>

<?php
session_start();
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

requireLogin('../login.php');
$user_id = currentUserId();
$user_role = currentRole();
$consultation_id = (int)($_GET['id'] ?? $_POST['consultation_id'] ?? 0);

$consultation_statement = $conn->prepare('SELECT c.*, p.first_name AS patient_first_name, p.last_name AS patient_last_name, d.user_id AS doctor_user_id, du.first_name AS doctor_first_name, du.last_name AS doctor_last_name FROM telemedicine_consultations c JOIN users p ON p.id = c.patient_id JOIN doctors d ON d.id = c.doctor_id JOIN users du ON du.id = d.user_id WHERE c.id = ? LIMIT 1');
$consultation_statement->bind_param('i', $consultation_id);
$consultation_statement->execute();
$consultation = $consultation_statement->get_result()->fetch_assoc();
$authorized = $consultation && ((int)$consultation['patient_id'] === $user_id || (int)$consultation['doctor_user_id'] === $user_id);

if (!$authorized || $consultation['consultation_status'] !== 'confirmed') {
    http_response_code(404);
    exit('This consultation room is unavailable until the request is confirmed.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['room_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['room_action'];
    if ($action === 'chat_send') {
        $message_text = trim($_POST['message'] ?? '');
        if ($message_text === '' || strlen($message_text) > 2000) {
            http_response_code(400);
            echo json_encode(['error' => 'Message must be between 1 and 2000 characters.']);
            exit;
        }
        $message_insert = $conn->prepare('INSERT INTO telemedicine_messages (consultation_id, sender_id, message_text) VALUES (?, ?, ?)');
        $message_insert->bind_param('iis', $consultation_id, $user_id, $message_text);
        $message_insert->execute();
        echo json_encode(['ok' => true, 'id' => $conn->insert_id]);
        exit;
    }

    if ($action === 'chat_fetch') {
        $after_id = max(0, (int)($_POST['after_id'] ?? 0));
        $message_fetch = $conn->prepare('SELECT m.id, m.sender_id, m.message_text, m.created_at, u.first_name, u.last_name FROM telemedicine_messages m JOIN users u ON u.id = m.sender_id WHERE m.consultation_id = ? AND m.id > ? ORDER BY m.id ASC LIMIT 100');
        $message_fetch->bind_param('ii', $consultation_id, $after_id);
        $message_fetch->execute();
        $message_result = $message_fetch->get_result();
        $messages = [];
        while ($message_row = $message_result->fetch_assoc()) {
            $messages[] = $message_row;
        }
        echo json_encode(['messages' => $messages]);
        exit;
    }

    if ($action === 'signal_send') {
        if ($consultation['consultation_type'] !== 'video') {
            http_response_code(400);
            echo json_encode(['error' => 'Video signaling is only available for video consultations.']);
            exit;
        }
        $signal_type = $_POST['signal_type'] ?? '';
        $payload = $_POST['payload'] ?? '';
        if (!in_array($signal_type, ['offer', 'answer', 'candidate', 'hangup'], true) || strlen($payload) > 100000) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid call signal.']);
            exit;
        }
        $signal_insert = $conn->prepare('INSERT INTO telemedicine_signals (consultation_id, sender_id, signal_type, signal_payload) VALUES (?, ?, ?, ?)');
        $signal_insert->bind_param('iiss', $consultation_id, $user_id, $signal_type, $payload);
        $signal_insert->execute();
        echo json_encode(['ok' => true, 'id' => $conn->insert_id]);
        exit;
    }

    if ($action === 'signal_fetch') {
        if ($consultation['consultation_type'] !== 'video') {
            http_response_code(400);
            echo json_encode(['error' => 'Video signaling is only available for video consultations.']);
            exit;
        }
        $after_id = max(0, (int)($_POST['after_id'] ?? 0));
        $signal_fetch = $conn->prepare('SELECT id, sender_id, signal_type, signal_payload FROM telemedicine_signals WHERE consultation_id = ? AND sender_id <> ? AND id > ? ORDER BY id ASC LIMIT 100');
        $signal_fetch->bind_param('iii', $consultation_id, $user_id, $after_id);
        $signal_fetch->execute();
        $signal_result = $signal_fetch->get_result();
        $signals = [];
        while ($signal_row = $signal_result->fetch_assoc()) {
            $signal_row['signal_payload'] = json_decode($signal_row['signal_payload'] ?? '', true);
            $signals[] = $signal_row;
        }
        echo json_encode(['signals' => $signals]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Unknown room action.']);
    exit;
}

$escape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$is_patient = (int)$consultation['patient_id'] === $user_id;
$peer_name = $is_patient
    ? 'Dr. ' . $consultation['doctor_first_name'] . ' ' . $consultation['doctor_last_name']
    : $consultation['patient_first_name'] . ' ' . $consultation['patient_last_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demo Consultation Room - Smart Hospital</title>
    <style>
        :root { font-family: "Segoe UI", Arial, sans-serif; color: #18313a; background: #f3f6f7; }
        * { box-sizing: border-box; }
        body { margin: 0; }
        header { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 12px max(20px, calc((100% - 1180px) / 2)); background: #fff; border-bottom: 1px solid #d8e0e3; }
        header a { color: #176b68; font-size: 14px; font-weight: 600; }
        main { max-width: 1180px; margin: 0 auto; padding: 24px 22px 50px; }
        .notice { padding: 10px 13px; margin: 0 0 20px; border-left: 3px solid #bd7a0c; background: #fff8e9; color: #68470f; font-size: 13px; }
        .room-meta { display: flex; justify-content: space-between; align-items: end; gap: 20px; margin-bottom: 18px; }
        .room-meta h1 { margin: 0 0 4px; color: #17324d; font-size: 25px; }
        .room-meta p { margin: 0; color: #64748b; font-size: 13px; }
        .room-meta .peer { color: #304555; font-weight: 600; }
        .room-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(290px, .8fr); gap: 26px; align-items: start; }
        section { min-width: 0; }
        .section-title { display: flex; justify-content: space-between; align-items: center; padding-bottom: 11px; margin-bottom: 13px; border-bottom: 1px solid #dfe6e9; }
        .section-title h2 { margin: 0; font-size: 17px; color: #203b50; }
        .section-title span { color: #71808d; font-size: 12px; }
        .video-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .video-frame { position: relative; min-width: 0; overflow: hidden; border-radius: 4px; background: #162528; }
        video { display: block; width: 100%; aspect-ratio: 16 / 10; background: #162528; object-fit: cover; }
        .video-label { position: absolute; left: 9px; bottom: 8px; padding: 3px 7px; border-radius: 3px; background: rgba(13, 26, 30, .78); color: white; font-size: 11px; }
        .controls { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px; }
        button { min-height: 38px; padding: 8px 13px; border: 0; border-radius: 4px; background: #176b68; color: white; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
        button.secondary { border: 1px solid #cbd5e1; background: white; color: #405462; }
        button.danger { background: #a43b36; }
        button[aria-pressed="false"] { border-color: #cbd5e1; background: #eef2f4; color: #405462; }
        button:disabled { opacity: .5; cursor: not-allowed; }
        #call-status { min-height: 20px; margin: 10px 0 0; color: #526575; font-size: 12px; }
        #messages { height: 350px; overflow: auto; padding: 8px; margin: 10px 0; border: 1px solid #dce4e6; background: #f8fafb; }
        .chat-message { max-width: 90%; padding: 8px 10px; margin: 0 0 8px; border-radius: 4px; background: white; border: 1px solid #e2e8ea; overflow-wrap: anywhere; }
        .chat-message.mine { margin-left: auto; border-color: #c4e1db; background: #eaf5f2; }
        .chat-message small { display: block; margin-bottom: 3px; color: #61717a; font-size: 11px; }
        .chat-message div { color: #263e50; font-size: 13px; white-space: pre-wrap; }
        #chat-form { display: flex; gap: 8px; }
        #chat-input { flex: 1; min-width: 0; min-height: 40px; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 4px; font: inherit; font-size: 13px; }
        #chat-input:focus { outline: 2px solid #88b7d2; outline-offset: 1px; }
        @media (max-width: 760px) { header { padding: 12px 16px; } .room-grid { grid-template-columns: 1fr; gap: 24px; } .room-meta { align-items: flex-start; flex-direction: column; gap: 5px; } }
        @media (max-width: 520px) { main { padding: 16px 12px 36px; } .video-grid { grid-template-columns: 1fr; } #messages { height: 270px; } }
    </style>
</head>
<body>
<header><strong>Smart Hospital · Demo Room</strong><a href="telemedicine.php">Back to consultations</a></header>
<main>
    <div class="notice"><strong>Demo consultation.</strong> This is not a clinical service. Do not share urgent requests or sensitive medical details here. Video requires camera permission, HTTPS or localhost, and a compatible network.</div>
    <div class="room-meta">
        <div><h1><?php echo $consultation['consultation_type'] === 'video' ? 'Video consultation' : 'Chat consultation'; ?></h1><p class="peer"><?php echo $escape($peer_name); ?></p><p><?php echo date('l, M d, Y', strtotime($consultation['scheduled_at'])); ?> · <?php echo date('g:i A', strtotime($consultation['scheduled_at'])); ?></p></div>
        <p><?php echo $escape($consultation['reason']); ?></p>
    </div>
    <div class="room-grid">
        <?php if ($consultation['consultation_type'] === 'video'): ?>
            <section>
                <div class="section-title"><h2>Video connection</h2><span>Peer-to-peer demo</span></div>
                <div class="video-grid">
                    <div class="video-frame"><video id="local-video" autoplay muted playsinline></video><span class="video-label">You</span></div>
                    <div class="video-frame"><video id="remote-video" autoplay playsinline></video><span class="video-label"><?php echo $escape($peer_name); ?></span></div>
                </div>
                <div class="controls">
                    <?php if ($is_patient): ?><button type="button" id="start-call">Start video</button><?php endif; ?>
                    <button type="button" class="secondary" id="mic-toggle" aria-pressed="true" disabled>Mute microphone</button>
                    <button type="button" class="secondary" id="camera-toggle" aria-pressed="true" disabled>Turn camera off</button>
                    <button type="button" class="danger" id="hangup">End call</button>
                </div>
                <p id="call-status" role="status">Waiting for participants. Camera and microphone access will be requested when the call starts.</p>
            </section>
        <?php else: ?>
            <section>
                <div class="section-title"><h2>Chat consultation</h2><span>Private to participants</span></div>
                <p id="call-status" role="status">Use the chat to exchange messages with the assigned participant. This demo is not monitored continuously.</p>
            </section>
        <?php endif; ?>
        <section>
            <div class="section-title"><h2>Messages</h2><span>Participant chat</span></div>
            <div id="messages" aria-live="polite"></div>
            <form id="chat-form">
                <input id="chat-input" maxlength="2000" autocomplete="off" placeholder="Write a message" aria-label="Write a message" required>
                <button type="submit">Send</button>
            </form>
        </section>
    </div>
</main>
<script>
const consultationId = <?php echo $consultation_id; ?>;
const currentUserId = <?php echo $user_id; ?>;
const currentUserRole = <?php echo json_encode($user_role); ?>;
const canStartVideo = <?php echo json_encode($is_patient && $consultation['consultation_type'] === 'video'); ?>;
const messagesBox = document.getElementById('messages');
const chatForm = document.getElementById('chat-form');
const chatInput = document.getElementById('chat-input');
const statusLine = document.getElementById('call-status');
const localVideo = document.getElementById('local-video');
const remoteVideo = document.getElementById('remote-video');
const hasVideo = Boolean(localVideo && remoteVideo);
const micToggle = document.getElementById('mic-toggle');
const cameraToggle = document.getElementById('camera-toggle');
let lastMessageId = 0;
let lastSignalId = 0;
let peerConnection = null;
let localStream = null;
let pendingCandidates = [];
let pollBusy = false;

async function roomRequest(data) {
    const payload = new URLSearchParams({consultation_id: String(consultationId), ...data});
    const response = await fetch(location.href, {method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: payload});
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Room request failed.');
    return result;
}

function addMessage(message) {
    const article = document.createElement('article');
    article.className = 'chat-message' + (Number(message.sender_id) === currentUserId ? ' mine' : '');
    const author = document.createElement('small');
    author.textContent = `${message.first_name} ${message.last_name} · ${message.created_at}`;
    const text = document.createElement('div');
    text.textContent = message.message_text;
    article.append(author, text);
    messagesBox.append(article);
}

chatForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const message = chatInput.value.trim();
    if (!message) return;
    try {
        await roomRequest({room_action: 'chat_send', message});
        chatInput.value = '';
        await fetchMessages();
    } catch (error) { statusLine.textContent = error.message; }
});

async function fetchMessages() {
    const result = await roomRequest({room_action: 'chat_fetch', after_id: String(lastMessageId)});
    for (const message of result.messages) {
        lastMessageId = Math.max(lastMessageId, Number(message.id));
        addMessage(message);
    }
    if (result.messages.length) messagesBox.scrollTop = messagesBox.scrollHeight;
}

async function sendSignal(signalType, payload = '') {
    await roomRequest({room_action: 'signal_send', signal_type: signalType, payload: typeof payload === 'string' ? payload : JSON.stringify(payload)});
}

async function ensurePeerConnection() {
    if (!hasVideo) throw new Error('This consultation is chat-only.');
    if (peerConnection) return peerConnection;
    if (!navigator.mediaDevices?.getUserMedia) throw new Error('Camera and microphone require HTTPS or localhost and browser permission.');
    peerConnection = new RTCPeerConnection({iceServers: [{urls: 'stun:stun.l.google.com:19302'}]});
    peerConnection.onicecandidate = (event) => { if (event.candidate) sendSignal('candidate', event.candidate).catch((error) => { statusLine.textContent = error.message; }); };
    peerConnection.ontrack = (event) => { remoteVideo.srcObject = event.streams[0]; statusLine.textContent = 'Remote participant connected.'; };
    peerConnection.onconnectionstatechange = () => { statusLine.textContent = `Video connection: ${peerConnection.connectionState}.`; };
    localStream = await navigator.mediaDevices.getUserMedia({video: true, audio: true});
    localVideo.srcObject = localStream;
    for (const track of localStream.getTracks()) peerConnection.addTrack(track, localStream);
    micToggle.disabled = false;
    cameraToggle.disabled = false;
    return peerConnection;
}

micToggle?.addEventListener('click', () => {
    const track = localStream?.getAudioTracks()[0];
    if (!track) return;
    track.enabled = !track.enabled;
    micToggle.setAttribute('aria-pressed', String(track.enabled));
    micToggle.textContent = track.enabled ? 'Mute microphone' : 'Unmute microphone';
});

cameraToggle?.addEventListener('click', () => {
    const track = localStream?.getVideoTracks()[0];
    if (!track) return;
    track.enabled = !track.enabled;
    cameraToggle.setAttribute('aria-pressed', String(track.enabled));
    cameraToggle.textContent = track.enabled ? 'Turn camera off' : 'Turn camera on';
});

async function applyPendingCandidates() {
    if (!peerConnection?.remoteDescription) return;
    const candidates = pendingCandidates;
    pendingCandidates = [];
    for (const candidate of candidates) await peerConnection.addIceCandidate(new RTCIceCandidate(candidate));
}

async function handleSignal(signal) {
    const payload = signal.signal_payload;
    if (signal.signal_type === 'hangup') { closeCall(false); statusLine.textContent = 'The other participant left the demo call.'; return; }
    if (signal.signal_type === 'candidate') {
        if (!peerConnection?.remoteDescription) pendingCandidates.push(payload);
        else await peerConnection.addIceCandidate(new RTCIceCandidate(payload));
        return;
    }
    const peer = await ensurePeerConnection();
    if (signal.signal_type === 'offer') {
        await peer.setRemoteDescription(new RTCSessionDescription(payload));
        await applyPendingCandidates();
        const answer = await peer.createAnswer();
        await peer.setLocalDescription(answer);
        await sendSignal('answer', peer.localDescription);
        statusLine.textContent = 'Answer sent; connecting video.';
    } else if (signal.signal_type === 'answer' && canStartVideo) {
        await peer.setRemoteDescription(new RTCSessionDescription(payload));
        await applyPendingCandidates();
        statusLine.textContent = 'Answer received; connecting video.';
    }
}

async function pollSignals() {
    if (pollBusy) return;
    pollBusy = true;
    try {
        const result = await roomRequest({room_action: 'signal_fetch', after_id: String(lastSignalId)});
        for (const signal of result.signals) {
            lastSignalId = Math.max(lastSignalId, Number(signal.id));
            await handleSignal(signal);
        }
    } catch (error) { statusLine.textContent = error.message; }
    finally { pollBusy = false; }
}

const startButton = document.getElementById('start-call');
if (startButton) startButton.addEventListener('click', async () => {
    startButton.disabled = true;
    try {
        const peer = await ensurePeerConnection();
        const offer = await peer.createOffer();
        await peer.setLocalDescription(offer);
        await sendSignal('offer', peer.localDescription);
        statusLine.textContent = 'Call offer sent. The assigned doctor must open this room to answer.';
    } catch (error) {
        statusLine.textContent = error.message;
        startButton.disabled = false;
    }
});

async function closeCall(notifyPeer) {
    if (notifyPeer) await sendSignal('hangup').catch(() => {});
    if (peerConnection) peerConnection.close();
    peerConnection = null;
    pendingCandidates = [];
    if (localStream) for (const track of localStream.getTracks()) track.stop();
    localStream = null;
    if (localVideo) localVideo.srcObject = null;
    if (remoteVideo) remoteVideo.srcObject = null;
    if (micToggle) { micToggle.disabled = true; micToggle.setAttribute('aria-pressed', 'true'); micToggle.textContent = 'Mute microphone'; }
    if (cameraToggle) { cameraToggle.disabled = true; cameraToggle.setAttribute('aria-pressed', 'true'); cameraToggle.textContent = 'Turn camera off'; }
    if (startButton) startButton.disabled = false;
}

document.getElementById('hangup')?.addEventListener('click', () => closeCall(true));
fetchMessages().catch((error) => { statusLine.textContent = error.message; });
window.setInterval(() => { fetchMessages().catch(() => {}); if (hasVideo) pollSignals(); }, 1800);
</script>
</body>
</html>

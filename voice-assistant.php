<?php
require_once __DIR__ . '/includes/header.php';
?>
<h1 class="page-title">Voice Assistant</h1>
<p class="page-sub">Ask questions or say commands. Your role and municipality restrictions apply.</p>

<div class="voice-panel">
  <div class="voice-mic-area">
    <button id="micBtn" class="mic-btn"><i class="fa-solid fa-microphone"></i></button>
    <p id="status">Click the microphone to start listening</p>
  </div>
  <div class="voice-transcript" id="transcript"></div>
  <form id="textForm" class="voice-text-form">
    <input type="text" id="textCommand" placeholder="Or type a command, e.g. 'How many occupied stalls?'">
    <button class="btn-primary">Send</button>
  </form>
  <p class="hint">Example commands: "Open dashboard", "How many available stalls?", "How much revenue?", "How many tenants?", "Stop listening".</p>
</div>

<script>const BASE_URL = <?= json_encode(BASE_URL) ?>;</script>
<script src="<?= asset_url('assets/js/voice.js') ?>"></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php
/** Floating assistant (Chatbot or Voice command). Included from footer.php for signed-in users only. */
?>
<div id="astRoot" data-base="<?= e(BASE_URL) ?>">
  <div class="ast-menu" id="astMenu" hidden>
    <button type="button" data-mode="chat"><span class="ast-ico ast-ico-chat"><i class="fa-solid fa-comments"></i></span>Chatbot</button>
    <button type="button" data-mode="voice"><span class="ast-ico ast-ico-voice"><i class="fa-solid fa-microphone-lines"></i></span>Voice command</button>
  </div>

  <div class="ast-panel" id="astPanel" hidden role="dialog" aria-label="Assistant">
    <div class="ast-head">
      <span class="ast-title"><i class="fa-solid fa-robot"></i> <span id="astTitle">Assistant</span></span>
      <button type="button" class="ast-x" id="astClose" aria-label="Close">&times;</button>
    </div>
    <div class="ast-log" id="astLog" aria-live="polite"></div>
    <div class="ast-chips" id="astChips"></div>
    <div class="ast-voice" id="astVoice" hidden>
      <button type="button" class="ast-mic" id="astMic" aria-label="Start voice command"><i class="fa-solid fa-microphone"></i></button>
      <span class="ast-status" id="astStatus">Tap the microphone and speak.</span>
    </div>
    <form class="ast-form" id="astForm" autocomplete="off">
      <input id="astInput" type="text" placeholder="Type a question or command…" aria-label="Message">
      <button type="submit">Send</button>
    </form>
  </div>

  <button type="button" class="ast-fab" id="astFab" aria-label="Open assistant" title="Assistant" aria-expanded="false">
    <i class="fa-solid fa-comment-dots ast-ico-open"></i>
    <i class="fa-solid fa-xmark ast-ico-close"></i>
  </button>
</div>
<script src="<?= asset_url('assets/js/assistant.js') ?>"></script>

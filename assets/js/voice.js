/* Voice Assistant — Web Speech API + text input
   Uses secure PHP endpoint /ajax/voice-query.php for all queries. */
(function () {
  const micBtn   = document.getElementById('micBtn');
  const statusEl = document.getElementById('status');
  const transcript = document.getElementById('transcript');
  const textForm = document.getElementById('textForm');
  const textInput = document.getElementById('textCommand');

  const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (!SR) {
    statusEl.textContent = 'Speech recognition is not supported by this browser. Type commands instead.';
    micBtn.disabled = true;
  }
  let recognition = null;
  let listening = false;
  let lastFinal = '';
  let lastFinalAt = 0;

  function speak(text) {
    if ('speechSynthesis' in window) {
      const u = new SpeechSynthesisUtterance(text);
      u.rate = 1.0;
      window.speechSynthesis.cancel();
      window.speechSynthesis.speak(u);
    }
  }

  function appendMessage(who, text) {
    const div = document.createElement('div');
    div.className = 'voice-msg ' + who;
    div.innerHTML = '<strong>' + (who === 'user' ? 'You' : 'Assistant') + ':</strong> ' + escapeHtml(text);
    transcript.appendChild(div);
    transcript.scrollTop = transcript.scrollHeight;
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  }

  async function sendCommand(cmd) {
    appendMessage('user', cmd);
    try {
      const res = await fetch(BASE_URL + '/ajax/voice-query.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({command: cmd})
      });
      const data = await res.json();
      const answer = data.answer || data.error || 'No response.';
      appendMessage('assistant', answer);
      speak(answer);
      if (data.navigate) { setTimeout(() => location.href = data.navigate, 900); }
      if (data.action === 'stop') stopListening();
      if (data.action === 'start' && !listening) startListening();
    } catch (e) {
      appendMessage('assistant', 'Network error.');
    }
  }

  function startListening() {
    if (!recognition || listening) return;
    listening = true;
    micBtn.classList.add('active');
    statusEl.textContent = 'Listening…';
    try { recognition.start(); } catch(e){}
  }

  function stopListening() {
    listening = false;
    micBtn.classList.remove('active');
    statusEl.textContent = 'Stopped. Click the mic to start again.';
    try { recognition.stop(); } catch(e){}
  }

  if (SR) {
    recognition = new SR();
    recognition.continuous = true;
    recognition.interimResults = true;
    recognition.lang = 'en-US';

    recognition.onresult = function (event) {
      let interim = '';
      for (let i = event.resultIndex; i < event.results.length; i++) {
        const res = event.results[i];
        if (res.isFinal) {
          const text = res[0].transcript.trim();
          const now = Date.now();
          if (text && (text !== lastFinal || now - lastFinalAt > 1500)) {
            lastFinal = text; lastFinalAt = now;
            sendCommand(text);
          }
        } else {
          interim += res[0].transcript;
        }
      }
      if (interim) statusEl.textContent = '… ' + interim;
      else if (listening) statusEl.textContent = 'Listening…';
    };

    recognition.onerror = function (e) {
      if (e.error === 'no-speech') return;
      statusEl.textContent = 'Error: ' + e.error;
    };

    recognition.onend = function () {
      if (listening) {
        // auto-restart continuous
        try { recognition.start(); } catch(e){}
      }
    };
  }

  micBtn && micBtn.addEventListener('click', () => {
    if (listening) stopListening(); else startListening();
  });

  textForm && textForm.addEventListener('submit', (e) => {
    e.preventDefault();
    const cmd = textInput.value.trim();
    if (!cmd) return;
    textInput.value = '';
    sendCommand(cmd);
  });
})();
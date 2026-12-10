(function () {
  'use strict';

  document.addEventListener('play', function (event) {
    const audio = event.target;
    if (!(audio instanceof HTMLAudioElement) || !audio.dataset.trackId) return;
    document.querySelectorAll('audio[data-track-id]').forEach(function (other) {
      if (other !== audio) other.pause();
    });

    const tokenElement = document.querySelector('meta[name="csrf-token"]');
    const endpointElement = document.querySelector('meta[name="history-endpoint"]');
    const notice = document.getElementById('appNotice');
    if (!tokenElement || !endpointElement) return;
    window.fetch(endpointElement.content, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': tokenElement.content
      },
      body: JSON.stringify({ track_id: audio.dataset.trackId })
    }).then(function (response) {
      if (!response.ok && notice) notice.textContent = 'Playback started, but listening history could not be saved.';
    }).catch(function () {
      if (notice) notice.textContent = 'Playback started, but listening history could not be saved.';
    });
  }, true);
}());

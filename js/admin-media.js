(function () {
  'use strict';

  const table = document.getElementById('adminMediaTable');
  const notice = document.getElementById('appNotice');
  const csrf = document.querySelector('meta[name="csrf-token"]');
  if (!table || !csrf) return;

  function notify(message, isError) {
    if (!notice) return;
    notice.textContent = message;
    notice.classList.toggle('is-error', Boolean(isError));
  }

  table.addEventListener('click', async function (event) {
    const button = event.target.closest('[data-delete-media]');
    if (!button) return;
    const id = button.dataset.deleteMedia;
    const title = button.dataset.mediaTitle || 'this song';
    if (!window.confirm('Delete "' + title + '" and its associated audio/video files? This cannot be undone.')) return;
    button.disabled = true;
    try {
      const response = await window.fetch('api.php?action=tracks', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrf.content
        },
        body: JSON.stringify({ id: id, deleted: true })
      });
      const result = await response.json();
      if (!response.ok || !result || result.success !== true) {
        throw new Error(result && result.error ? result.error : 'The song could not be deleted.');
      }
      const row = table.querySelector('[data-media-track="' + CSS.escape(id) + '"]');
      if (row) row.remove();
      if (!table.querySelector('[data-media-track]')) {
        table.querySelector('tbody').innerHTML = '<tr data-empty-media><td colspan="5">No catalog media has been uploaded.</td></tr>';
      }
      notify('“' + result.data.title + '” was deleted.', false);
    } catch (error) {
      notify(error.message || 'The song could not be deleted.', true);
    } finally {
      button.disabled = false;
    }
  });
}());

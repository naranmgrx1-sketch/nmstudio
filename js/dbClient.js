(function () {
  'use strict';
  let csrfToken = '';

  function isAvailable() {
    return window.location.protocol === 'https:' ||
      (window.location.protocol === 'http:' && ['localhost', '127.0.0.1', '::1'].includes(window.location.hostname));
  }

  async function request(action, method, body) {
    if (!isAvailable()) throw new Error('The local API is available only from localhost.');
    const controller = window.AbortController ? new AbortController() : null;
    const timeout = controller ? window.setTimeout(function () { controller.abort(); }, 5000) : null;
    try {
      const response = await window.fetch('api.php?action=' + encodeURIComponent(action), {
        method: method || 'GET',
        credentials: 'same-origin',
        headers: body ? Object.assign({ 'Content-Type': 'application/json' }, csrfToken ? { 'X-CSRF-Token': csrfToken } : {}) : {},
        body: body ? JSON.stringify(body) : undefined,
        signal: controller ? controller.signal : undefined
      });
      let result;
      try {
        result = await response.json();
      } catch (error) {
        const invalidResponse = new Error('The API returned an invalid JSON response.');
        invalidResponse.status = response.status;
        throw invalidResponse;
      }
      if (!response.ok || !result || result.success !== true) {
        const apiError = new Error(result && result.error ? result.error : 'The API request failed.');
        apiError.status = response.status;
        throw apiError;
      }
      return result.data;
    } finally {
      if (timeout !== null) window.clearTimeout(timeout);
    }
  }

  function toTrack(track) {
    let source = ['synth', 'local', 'url', 'upload'].includes(track.source_type)
      ? (track.source_type === 'upload' ? 'url' : track.source_type)
      : (track.audio_url || track.audio_path ? 'url' : 'database');
    if (source === 'url' && track.audio_url) {
      try {
        const host = new URL(track.audio_url).hostname.toLowerCase();
        if (host === 'youtu.be' || host.endsWith('.youtube.com')) source = 'database';
      } catch (error) {
        source = 'database';
      }
    }
    const item = {
      id: String(track.id),
      remoteId: String(track.id),
      title: String(track.title || ''),
      artist: String(track.artist || 'Unknown artist'),
      album: String(track.album || 'Single'),
      duration: Number.isFinite(Number(track.duration)) ? Math.max(0, Number(track.duration)) : 0,
      source: source,
      mood: String(track.mood || ''),
      description: String(track.description || ''),
      mediaType: String(track.media_type || 'audio'),
      published: Number(track.published) === 1
    };
    if (source === 'url') {
      const audioPath = String(track.audio_path || '').trim();
      if (audioPath) {
        item.url = new URL(audioPath, window.location.href).href;
      } else if (track.audio_url) {
        item.url = String(track.audio_url);
      }
    }
    if (track.thumbnail_path) {
      item.thumbnailUrl = new URL(String(track.thumbnail_path), window.location.href).href;
    }
    if (source === 'synth') item.synth = { base: 110, tempo: 94, scale: [0, 3, 7, 10, 12, 15], wave: 'triangle' };
    return item;
  }

  function toPlaylist(playlist) {
    let trackIds = playlist.track_ids;
    if (typeof trackIds === 'string') {
      try { trackIds = JSON.parse(trackIds); } catch (error) { trackIds = []; }
    }
    return {
      id: String(playlist.id),
      remoteId: String(playlist.id),
      name: String(playlist.name || ''),
      description: '',
      trackIds: Array.isArray(trackIds) ? trackIds.map(String) : []
    };
  }

  window.NMDBClient = {
    isAvailable: isAvailable,
    health: function () { return request('health', 'GET'); },
    getSession: function () {
      return request('session', 'GET').then(function (result) {
        csrfToken = result.csrfToken || '';
        return result.user;
      });
    },
    getTracks: async function () { return (await request('tracks', 'GET')).map(toTrack); },
    saveTrack: function (track) {
      const user = window.NMAuth && window.NMAuth.getCurrentUser();
      if (!user || user.role !== 'owner') return Promise.resolve(null);
      const source = track.source === 'synth' || track.source === 'local' || track.source === 'url' ? track.source : 'database';
      if (source === 'local') return Promise.resolve(null);
      return request('tracks', 'POST', {
        id: track.remoteId || track.id,
        title: track.title,
        artist: track.artist || 'Unknown artist',
        album: track.album || 'Single',
        mood: track.mood || '',
        source_type: source,
        audio_url: source === 'url' ? (track.url || track.audio_url || '') : '',
        audio_path: source === 'url' ? (track.audioPath || track.audio_path || '') : ''
      });
    },
    deleteTrack: function (track) {
      const user = window.NMAuth && window.NMAuth.getCurrentUser();
      if (!user || user.role !== 'owner') return Promise.resolve(null);
      return request('tracks', 'POST', { id: track.remoteId || track.id, title: track.title, artist: track.artist, deleted: true });
    },
    getPlaylists: async function () { return (await request('playlists', 'GET')).map(toPlaylist); },
    savePlaylist: function (playlist) {
      const currentUser = window.NMAuth && window.NMAuth.getCurrentUser();
      return request('playlists', 'POST', {
        id: playlist.remoteId || playlist.id,
        user_id: currentUser && /^\d+$/.test(String(currentUser.id)) ? currentUser.id : null,
        name: playlist.name,
        track_ids: (playlist.trackIds || []).map(function (id) {
          const track = window.NMStore && window.NMStore.getTrack(id);
          return track && track.remoteId ? track.remoteId : id;
        })
      });
    },
    deletePlaylist: function (playlist) {
      const currentUser = window.NMAuth && window.NMAuth.getCurrentUser();
      return request('playlists', 'POST', {
        id: playlist.remoteId || playlist.id,
        user_id: currentUser && /^\d+$/.test(String(currentUser.id)) ? currentUser.id : null,
        name: playlist.name,
        deleted: true
      });
    },
    signIn: function (identifier, password) {
      return request('login', 'POST', { identifier: identifier, password: password }).then(function (result) {
        csrfToken = result.csrfToken || '';
        return result.user;
      });
    },
    register: function (name, email, password) {
      return request('register', 'POST', { name: name, email: email, password: password }).then(function (result) {
        csrfToken = result.csrfToken || '';
        return result.user;
      });
    },
    signOut: function () {
      return request('logout', 'POST', {}).finally(function () { csrfToken = ''; });
    }
  };
}());

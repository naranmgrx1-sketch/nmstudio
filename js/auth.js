(function () {
  'use strict';
  const USERS_KEY = 'nmstudio_users_v1';
  const SESSION_KEY = 'nmstudio_session_v1';
  const OFFLINE_ADMIN_USERNAME = '';
  const OFFLINE_ADMIN_PASSWORD = '';
  const PASSWORD_ITERATIONS = 180000;
  const demoAccountIds = ['demo-listener', 'demo-studio'];
  const demoAccountEmails = ['user@nmstudio.local'];
  let users = [];
  let currentUser = null;

  function save() {
    NMStorage.set(USERS_KEY, users);
    if (currentUser) NMStorage.set(SESSION_KEY, currentUser.id);
    else NMStorage.remove(SESSION_KEY);
  }

  function shouldUseLocal(error) {
    const status = error && error.status;
    return !status || status === 0 || status === 404 || status === 405 || status >= 500;
  }

  function cryptoApi() {
    if (!window.crypto || !window.crypto.subtle || !window.TextEncoder) {
      throw new Error('Local sign-in requires Web Crypto. Open NMStudio through HTTPS or localhost.');
    }
    return window.crypto;
  }

  function encodeBase64(bytes) {
    let binary = '';
    bytes.forEach(function (byte) { binary += String.fromCharCode(byte); });
    return window.btoa(binary);
  }

  function decodeBase64(value) {
    return Uint8Array.from(window.atob(value), function (char) { return char.charCodeAt(0); });
  }

  async function hashPassword(password, salt) {
    const crypto = cryptoApi();
    const saltBytes = salt || crypto.getRandomValues(new Uint8Array(16));
    const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(password), 'PBKDF2', false, ['deriveBits']);
    const bits = await crypto.subtle.deriveBits({
      name: 'PBKDF2',
      salt: saltBytes,
      iterations: PASSWORD_ITERATIONS,
      hash: 'SHA-256'
    }, key, 256);
    return { salt: encodeBase64(saltBytes), hash: encodeBase64(new Uint8Array(bits)) };
  }

  function publicUser(user) {
    return { id: user.id, name: user.name, email: user.email, role: user.role === 'admin' ? 'admin' : 'customer' };
  }

  function init() {
    const storedUsers = NMStorage.get(USERS_KEY, []);
    users = Array.isArray(storedUsers) ? storedUsers.filter(function (user) {
      return user && typeof user.id === 'string' && typeof user.email === 'string' &&
        user.demo !== true && !demoAccountIds.includes(user.id) &&
        !demoAccountEmails.includes(user.email.trim().toLowerCase());
    }).map(function (user) {
      return Object.assign({}, user, { role: 'customer' });
    }) : [];
    currentUser = null;
    save();
    return null;
  }

  function signIn(identifier, password) {
    const normalizedIdentifier = String(identifier || '').trim().toLowerCase();
    if (window.NMDBClient && window.NMDBClient.isAvailable()) {
      return window.NMDBClient.signIn(normalizedIdentifier, password).then(function (user) {
        currentUser = user;
        save();
        return currentUser;
      }).catch(function (error) {
        if (!shouldUseLocal(error)) throw error;
        return signInLocal(normalizedIdentifier, password);
      });
    }
    return signInLocal(normalizedIdentifier, password);
  }

  async function signInLocal(normalizedIdentifier, password) {
    if (OFFLINE_ADMIN_USERNAME && OFFLINE_ADMIN_PASSWORD &&
        normalizedIdentifier === OFFLINE_ADMIN_USERNAME.trim().toLowerCase() &&
        password === OFFLINE_ADMIN_PASSWORD) {
      currentUser = {
        id: 'offline-admin',
        name: 'Admin',
        email: normalizedIdentifier,
        role: 'admin'
      };
      save();
      return currentUser;
    }
    const user = users.find(function (candidate) {
      return candidate.email.toLowerCase() === normalizedIdentifier ||
        String(candidate.name || '').trim().toLowerCase() === normalizedIdentifier;
    });
    if (!user) throw new Error('That email or username and password don’t match a local account.');
    if (user.passwordSalt && user.passwordHash) {
      const derived = await hashPassword(password, decodeBase64(user.passwordSalt));
      if (derived.hash !== user.passwordHash) throw new Error('That email or username and password don’t match a local account.');
    } else if (typeof user.password === 'string' && user.password === password) {
      const derived = await hashPassword(password);
      user.passwordSalt = derived.salt;
      user.passwordHash = derived.hash;
      delete user.password;
      save();
    } else {
      throw new Error('That email or username and password don’t match a local account.');
    }
    currentUser = publicUser(user);
    save();
    return currentUser;
  }

  function signUp(data) {
    const name = String(data.name || '').trim();
    const email = String(data.email || '').trim().toLowerCase();
    const password = String(data.password || '');
    if (!name || !email || password.length < 8) throw new Error('Enter your name, a valid email, and a password of at least 8 characters.');
    if (window.NMDBClient && window.NMDBClient.isAvailable()) {
      return window.NMDBClient.signUp({ name: name, email: email, password: password })
        .then(function (user) {
          currentUser = publicUser(user);
          save();
          return currentUser;
        }).catch(function (error) {
          if (!shouldUseLocal(error)) throw error;
          return signUpLocal({ name: name, email: email, password: password });
        });
    }
    return signUpLocal({ name: name, email: email, password: password });
  }

  async function signUpLocal(data) {
    const name = String(data.name || '').trim();
    const email = String(data.email || '').trim().toLowerCase();
    const password = String(data.password || '');
    if (!name || !email || password.length < 8) throw new Error('Enter your name, a valid email, and a password of at least 8 characters.');
    if (users.some(function (user) { return user.email.toLowerCase() === email; })) throw new Error('An account with that email already exists on this device.');
    const derived = await hashPassword(password);
    const crypto = cryptoApi();
    const user = {
      id: 'user-' + (crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + Math.random().toString(36).slice(2)),
      name: name,
      email: email,
      passwordSalt: derived.salt,
      passwordHash: derived.hash,
      role: 'customer'
    };
    users.push(user);
    currentUser = publicUser(user);
    save();
    return currentUser;
  }

  function signOut() {
    const user = currentUser;
    currentUser = null;
    save();
    if (window.NMDBClient && window.NMDBClient.isAvailable() && user && /^\d+$/.test(String(user.id))) {
      window.NMDBClient.signOut().catch(function (error) {
        console.warn('NMStudio could not end the server session:', error);
      });
    }
  }

  function getUsers() {
    return users.map(function (user) {
      return { id: user.id, name: user.name, email: user.email, role: user.role };
    });
  }

  window.NMAuth = {
    init: init,
    signIn: signIn,
    signUp: signUp,
    signOut: signOut,
    getCurrentUser: function () { return currentUser; },
    getUsers: getUsers
  };
}());

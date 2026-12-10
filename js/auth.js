(function () {
  'use strict';
  let currentUser = null;

  async function init() {
    currentUser = null;
    if (!window.NMDBClient || !window.NMDBClient.isAvailable()) return null;
    try {
      const user = await window.NMDBClient.getSession();
      if (user && ['owner', 'customer'].includes(user.role)) currentUser = user;
      return currentUser;
    } catch (error) {
      console.warn('NM Studio could not restore the owner session:', error);
      return null;
    }
  }

  function signIn(identifier, password) {
    if (!window.NMDBClient || !window.NMDBClient.isAvailable()) {
      return Promise.reject(new Error('Sign-in requires the PHP and MySQL service.'));
    }

    return window.NMDBClient.signIn(String(identifier || '').trim().toLowerCase(), String(password || ''))
      .then(function (user) {
        if (!user || !['owner', 'customer'].includes(user.role)) {
          throw new Error('This account cannot sign in to NM Studio.');
        }
        currentUser = user;
        return currentUser;
      });
  }

  function register(name, email, password) {
    if (!window.NMDBClient || !window.NMDBClient.isAvailable()) {
      return Promise.reject(new Error('Registration requires the PHP and MySQL service.'));
    }
    return window.NMDBClient.register(String(name || '').trim(), String(email || '').trim().toLowerCase(), String(password || ''))
      .then(function (user) {
        if (!user || user.role !== 'customer') {
          throw new Error('The listener account could not be created.');
        }
        currentUser = user;
        return currentUser;
      });
  }

  function signOut() {
    const user = currentUser;
    currentUser = null;
    if (window.NMDBClient && window.NMDBClient.isAvailable() && user) {
      window.NMDBClient.signOut().catch(function (error) {
        console.warn('NM Studio could not end the owner session:', error);
      });
    }
  }

  window.NMAuth = {
    init: init,
    signIn: signIn,
    register: register,
    signOut: signOut,
    getCurrentUser: function () { return currentUser; }
  };
}());

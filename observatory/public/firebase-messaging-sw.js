/**
 * FCM background handler. Config is passed via query string when registered from Observatory.
 * If Firebase is not configured, this file is never registered.
 */
/* eslint-disable no-undef */
importScripts('https://www.gstatic.com/firebasejs/11.6.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/11.6.0/firebase-messaging-compat.js');

try {
  const params = new URL(self.location.href).searchParams;
  const apiKey = params.get('apiKey');
  const projectId = params.get('projectId');
  const messagingSenderId = params.get('messagingSenderId');
  const appId = params.get('appId');
  const authDomain = params.get('authDomain');

  if (apiKey && projectId && messagingSenderId && appId) {
    firebase.initializeApp({
      apiKey,
      authDomain: authDomain || undefined,
      projectId,
      messagingSenderId,
      appId,
    });
    firebase.messaging();
  }
} catch (e) {
  // Keep SW alive even if config is incomplete.
  console.warn('Firebase messaging SW init skipped', e);
}

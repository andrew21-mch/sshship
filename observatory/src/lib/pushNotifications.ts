import type { FirebaseWebConfig } from '../api/types';
import { registerPushDevice, unregisterPushDeviceByToken } from '../api/client';

const TOKEN_KEY = 'sp.fcm.token';

export function isBrowserPushSupported(): boolean {
  return typeof window !== 'undefined'
    && 'Notification' in window
    && 'serviceWorker' in navigator;
}

export async function enableBrowserPush(web: FirebaseWebConfig): Promise<string> {
  if (!isBrowserPushSupported()) {
    throw new Error('This browser does not support web push.');
  }

  const permission = await Notification.requestPermission();
  if (permission !== 'granted') {
    throw new Error('Notification permission was denied.');
  }

  const { initializeApp, getApps } = await import('firebase/app');
  const { getMessaging, getToken, isSupported } = await import('firebase/messaging');

  if (!(await isSupported())) {
    throw new Error('Firebase messaging is not supported in this browser.');
  }

  const app = getApps().length
    ? getApps()[0]!
    : initializeApp({
        apiKey: web.apiKey,
        authDomain: web.authDomain || undefined,
        projectId: web.projectId,
        messagingSenderId: web.messagingSenderId,
        appId: web.appId,
      });

  const qs = new URLSearchParams({
    apiKey: web.apiKey,
    projectId: web.projectId,
    messagingSenderId: web.messagingSenderId,
    appId: web.appId,
  });
  if (web.authDomain) qs.set('authDomain', web.authDomain);

  const registration = await navigator.serviceWorker.register(
    `/firebase-messaging-sw.js?${qs.toString()}`,
  );

  const messaging = getMessaging(app);
  const token = await getToken(messaging, {
    vapidKey: web.vapidKey,
    serviceWorkerRegistration: registration,
  });

  if (!token) {
    throw new Error('Could not obtain an FCM token.');
  }

  await registerPushDevice({ token, platform: 'web' });
  localStorage.setItem(TOKEN_KEY, token);
  return token;
}

export async function disableBrowserPush(): Promise<void> {
  const token = localStorage.getItem(TOKEN_KEY);
  if (token) {
    try {
      await unregisterPushDeviceByToken(token);
    } catch {
      // ignore — channel can still be turned off server-side
    }
    localStorage.removeItem(TOKEN_KEY);
  }
}

export function storedPushToken(): string | null {
  return localStorage.getItem(TOKEN_KEY);
}

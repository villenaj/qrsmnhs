// The Notifications page: turning phone notifications on and off for this device.
(function () {
  'use strict';

  const box = document.getElementById('push');
  if (!box || !box.dataset.key) return;

  const status = document.getElementById('pushStatus');
  const onButton = document.getElementById('pushOn');
  const offButton = document.getElementById('pushOff');
  const testButton = document.getElementById('pushTest');
  const iosHelp = document.getElementById('iosHelp');

  const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const isIos = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

  function say(text) { status.textContent = text; }
  function show(state) {
    onButton.hidden = state !== 'off';
    offButton.hidden = state !== 'on';
    testButton.hidden = state !== 'on';
  }

  // The server's public key, from base64url to bytes.
  function serverKey() {
    const text = box.dataset.key.replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(text + '='.repeat((4 - (text.length % 4)) % 4));
    return Uint8Array.from(raw, (c) => c.charCodeAt(0));
  }

  async function post(url, body) {
    const response = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': box.dataset.token },
      body: JSON.stringify(body || {}),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || 'The server refused (' + response.status + ').');
    return data;
  }

  async function registration() {
    await navigator.serviceWorker.register('/sw.js');
    return navigator.serviceWorker.ready;
  }

  function encoding() {
    const supportedEncodings = PushManager.supportedContentEncodings || ['aes128gcm'];
    return supportedEncodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm';
  }

  async function refresh() {
    if (!supported) {
      show('none');
      if (isIos && !installed) {
        iosHelp.hidden = false;
        say('Add this site to your Home Screen to get notifications.');
      } else {
        say('This browser can\'t show notifications. Try Chrome on Android, or Safari on iPhone with the site added to the Home Screen.');
      }
      return;
    }
    if (Notification.permission === 'denied') {
      show('none');
      say('Notifications are blocked for this site. Allow them in the browser\'s site settings, then reload this page.');
      return;
    }

    const reg = await registration();
    const subscription = await reg.pushManager.getSubscription();
    if (subscription) {
      // Make sure the server still has it (e.g. after signing in as someone else on this phone).
      await post(box.dataset.subscribe, Object.assign(subscription.toJSON(), { contentEncoding: encoding() }));
      say('Notifications are on for this device.');
      show('on');
    } else {
      say('Notifications are off for this device.');
      show('off');
    }
  }

  onButton.addEventListener('click', async function () {
    onButton.disabled = true;
    try {
      const permission = await Notification.requestPermission();
      if (permission !== 'granted') {
        say('Notifications weren\'t allowed. Tap "Allow" when the browser asks.');
        return;
      }
      const reg = await registration();
      const subscription = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: serverKey() });
      await post(box.dataset.subscribe, Object.assign(subscription.toJSON(), { contentEncoding: encoding() }));
      location.reload();
    } catch (e) {
      say('Couldn\'t turn on notifications: ' + e.message);
    } finally {
      onButton.disabled = false;
    }
  });

  offButton.addEventListener('click', async function () {
    offButton.disabled = true;
    try {
      const reg = await registration();
      const subscription = await reg.pushManager.getSubscription();
      if (subscription) {
        await post(box.dataset.unsubscribe, { endpoint: subscription.endpoint });
        await subscription.unsubscribe();
      }
      location.reload();
    } catch (e) {
      say('Couldn\'t turn off notifications: ' + e.message);
      offButton.disabled = false;
    }
  });

  testButton.addEventListener('click', async function () {
    testButton.disabled = true;
    try {
      const result = await post(box.dataset.test);
      say(result.sent ? 'Sent. It should appear in a few seconds.' : 'It wasn\'t delivered. Turn notifications off and on again.');
    } catch (e) {
      say('Couldn\'t send a test: ' + e.message);
    } finally {
      testButton.disabled = false;
    }
  });

  refresh().catch(function (e) { say('Couldn\'t check notifications: ' + e.message); });
})();

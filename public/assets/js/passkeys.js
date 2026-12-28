(function () {
  'use strict';

  // Accepts base64url, plain base64, or the library's "=?BINARY?B?...?=" wrapper.
  function toBuffer(value) {
    if (typeof value !== 'string') {
      throw new Error('Unexpected response from the server.');
    }
    if (value.indexOf('=?BINARY?B?') === 0 && value.slice(-2) === '?=') {
      value = value.slice(11, -2);
    }
    var b64 = value.replace(/-/g, '+').replace(/_/g, '/');
    while (b64.length % 4) { b64 += '='; }
    var raw = atob(b64);
    var bytes = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) { bytes[i] = raw.charCodeAt(i); }
    return bytes.buffer;
  }

  function toBase64Url(buffer) {
    var bytes = new Uint8Array(buffer);
    var s = '';
    for (var i = 0; i < bytes.length; i++) { s += String.fromCharCode(bytes[i]); }
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  async function postJson(payload) {
    var response = await fetch('/passkey-api.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken() },
      body: JSON.stringify(payload)
    });
    var data = null;
    try { data = await response.json(); } catch (e) { /* not JSON */ }
    if (!response.ok || !data) {
      throw new Error((data && data.error) || 'The server could not process the request.');
    }
    return data;
  }

  function friendlyError(err) {
    var name = err && err.name;
    if (name === 'NotAllowedError') {
      return 'The passkey request was cancelled or timed out. Please try again.';
    }
    if (name === 'InvalidStateError') {
      return 'This device already has a passkey for this account.';
    }
    if (name === 'SecurityError') {
      return 'The browser blocked the request because this site address does not match the passkey settings. Check config/app.php and use the same address in the browser.';
    }
    if (name === 'NotSupportedError') {
      return 'This device or browser does not support the required passkey options.';
    }
    return (err && err.message) ? err.message : 'Something went wrong. Please try again.';
  }

  var statusBox = document.getElementById('passkey-status');
  function showStatus(type, message) {
    if (!statusBox) { return; }
    statusBox.hidden = false;
    statusBox.className = 'alert alert-' + type;
    statusBox.textContent = message;
  }

  async function registerPasskey(nickname) {
    var options = await postJson({ action: 'register_options' });
    var pk = options.publicKey;
    pk.challenge = toBuffer(pk.challenge);
    pk.user.id = toBuffer(pk.user.id);
    if (Array.isArray(pk.excludeCredentials)) {
      pk.excludeCredentials = pk.excludeCredentials.map(function (c) {
        c.id = toBuffer(c.id);
        return c;
      });
    }
    var credential = await navigator.credentials.create({ publicKey: pk });
    var r = credential.response;
    var transports = (typeof r.getTransports === 'function') ? r.getTransports() : [];
    return postJson({
      action: 'register_verify',
      clientDataJSON: toBase64Url(r.clientDataJSON),
      attestationObject: toBase64Url(r.attestationObject),
      transports: transports,
      nickname: nickname
    });
  }

  async function loginWithPasskey() {
    var options = await postJson({ action: 'login_options' });
    var pk = options.publicKey;
    pk.challenge = toBuffer(pk.challenge);
    if (Array.isArray(pk.allowCredentials)) {
      pk.allowCredentials = pk.allowCredentials.map(function (c) {
        c.id = toBuffer(c.id);
        return c;
      });
    }
    var assertion = await navigator.credentials.get({ publicKey: pk });
    var r = assertion.response;
    return postJson({
      action: 'login_verify',
      id: toBase64Url(assertion.rawId),
      clientDataJSON: toBase64Url(r.clientDataJSON),
      authenticatorData: toBase64Url(r.authenticatorData),
      signature: toBase64Url(r.signature),
      userHandle: r.userHandle ? toBase64Url(r.userHandle) : ''
    });
  }

  var loginBtn = document.getElementById('passkey-login');
  var registerBtn = document.getElementById('passkey-register');

  if ((loginBtn || registerBtn) && !window.PublicKeyCredential) {
    [loginBtn, registerBtn].forEach(function (b) { if (b) { b.disabled = true; } });
    showStatus('error', 'This browser does not support passkeys. Please use your password instead.');
  }

  if (loginBtn) {
    loginBtn.addEventListener('click', async function () {
      loginBtn.disabled = true;
      showStatus('success', 'Waiting for your device...');
      try {
        var result = await loginWithPasskey();
        var target = (typeof result.redirect === 'string' && result.redirect.charAt(0) === '/' && result.redirect.charAt(1) !== '/')
          ? result.redirect : '/dashboard.php';
        window.location.href = target;
      } catch (err) {
        showStatus('error', friendlyError(err));
        loginBtn.disabled = false;
      }
    });
  }

  if (registerBtn) {
    registerBtn.addEventListener('click', async function () {
      var nicknameInput = document.getElementById('passkey-nickname');
      var nickname = nicknameInput ? nicknameInput.value.trim() : '';
      registerBtn.disabled = true;
      showStatus('success', 'Waiting for your device...');
      try {
        await registerPasskey(nickname);
        window.location.reload();
      } catch (err) {
        showStatus('error', friendlyError(err));
        registerBtn.disabled = false;
      }
    });
  }
})();

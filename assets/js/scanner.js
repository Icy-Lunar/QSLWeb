document.addEventListener('DOMContentLoaded', () => {
  const app = document.getElementById('scanner-app');
  if (!app) return;

  const startButton = document.getElementById('start-scanner');
  const scannerView = document.getElementById('scanner-view');
  const placeholder = document.getElementById('scanner-placeholder');
  const status = document.getElementById('scan-status');
  const result = document.getElementById('scan-result');
  const success = document.getElementById('scan-success');
  const alreadyConfirmed = document.getElementById('scan-already-confirmed');
  const alreadyConfirmedData = document.getElementById('already-confirmed-data');
  const dataList = document.getElementById('scan-card-data');
  const confirmButton = document.getElementById('confirm-received');
  const scanAgainButton = document.getElementById('scan-again');
  const scanAnotherButton = document.getElementById('scan-another');
  let scanner = null;
  let activeToken = '';
  let locked = false;

  function setStatus(message, type = '') {
    status.textContent = message;
    status.className = `scan-status ${type ? `scan-status-${type}` : ''}`;
  }

  function extractToken(raw) {
    const value = String(raw || '').trim();
    const direct = value.match(/^QSL-CARD:([a-f0-9]{64})$/i);
    if (direct) return direct[1].toLowerCase();
    try {
      const parsed = new URL(value);
      const code = parsed.searchParams.get('code');
      if (code && /^[a-f0-9]{64}$/i.test(code)) return code.toLowerCase();
    } catch (_) { /* not a URL */ }
    return '';
  }

  async function postJson(endpoint, body) {
    const response = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ ...body, csrf_token: app.dataset.csrf })
    });
    const json = await response.json().catch(() => ({ ok: false, message: '服务器返回了无效响应。' }));
    if (!response.ok || !json.ok) throw new Error(json.message || '请求失败，请稍后重试。');
    return json;
  }

  async function stopScanner() {
    if (scanner && scanner.isScanning) {
      try { await scanner.stop(); } catch (_) { /* already stopped */ }
    }
    document.getElementById('qr-reader').hidden = true;
  }

  function formatConfirmationTime(card) {
    if (!card?.confirmed_at_iso) return '时间已记录 / Time recorded';
    const date = new Date(card.confirmed_at_iso);
    if (Number.isNaN(date.getTime())) return card.confirmed_at || '时间已记录 / Time recorded';
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
  }

  function showAlreadyConfirmed(card) {
    const confirmedAt = formatConfirmationTime(card);
    activeToken = '';
    result.hidden = true;
    success.hidden = true;
    alreadyConfirmed.hidden = false;
    alreadyConfirmedData.innerHTML = `
      <div><dt>收件呼号 / Callsign</dt><dd>${escapeHtml(card.recipient_callsign)}</dd></div>
      <div><dt>确认时间 / Confirmed at</dt><dd>${escapeHtml(confirmedAt)}</dd></div>`;
    setStatus('该二维码已经完成验收，系统没有再次提交。 / Already confirmed; no duplicate confirmation was submitted.', 'already');
  }

  async function onScan(decodedText) {
    if (locked) return;
    locked = true;
    const token = extractToken(decodedText);
    if (!token) {
      setStatus('这不是本站的 QSL 卡片码。 / This QR code was not issued by this station.', 'error');
      setTimeout(() => { locked = false; }, 1800);
      return;
    }

    setStatus('正在核对卡片记录… / Checking card record…', 'working');
    try {
      const payload = await postJson(app.dataset.lookupUrl, { token });
      activeToken = token;
      scannerView.hidden = true;
      scannerView.style.display = 'none';
      await stopScanner();
      const card = payload.card;
      const qso = [card.band, card.mode].filter(Boolean).join(' · ') || '未记录';
      dataList.innerHTML = `
        <div><dt>收件呼号 / Callsign</dt><dd>${escapeHtml(card.recipient_callsign)}</dd></div>
        <div><dt>交付方式 / Delivery</dt><dd>${escapeHtml(card.delivery_method_label)}</dd></div>
        <div><dt>频段 / 模式 · Band / mode</dt><dd>${escapeHtml(qso)}</dd></div>
        <div><dt>交付日期 / Date</dt><dd>${escapeHtml(card.sent_at)}</dd></div>
        <div><dt>当前状态 / Status</dt><dd>${escapeHtml(card.status_label)}</dd></div>`;
      if (card.status === 'confirmed') {
        showAlreadyConfirmed(card);
        return;
      }
      alreadyConfirmed.hidden = true;
      result.hidden = false;
      status.textContent = '';
      confirmButton.disabled = false;
      confirmButton.textContent = '确认收到 / Confirm receipt';
    } catch (error) {
      setStatus(error.message, 'error');
      setTimeout(() => { locked = false; }, 1800);
    }
  }

  function escapeHtml(value) {
    const element = document.createElement('div');
    element.textContent = String(value ?? '');
    return element.innerHTML;
  }

  async function startScanner() {
    if (typeof Html5Qrcode === 'undefined') {
      setStatus('扫码组件加载失败，请刷新页面。 / Scanner failed to load. Please refresh.', 'error');
      return;
    }
    scannerView.hidden = false;
    scannerView.style.removeProperty('display');
    placeholder.hidden = true;
    result.hidden = true;
    success.hidden = true;
    alreadyConfirmed.hidden = true;
    document.getElementById('qr-reader').hidden = false;
    locked = false;
    activeToken = '';
    setStatus('正在请求摄像头权限… / Requesting camera access…', 'working');
    scanner = scanner || new Html5Qrcode('qr-reader', { verbose: false });
    try {
      await scanner.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 240, height: 240 }, aspectRatio: 1 },
        onScan,
        () => {}
      );
      setStatus('正在扫描，请将二维码放入取景框。 / Scanning — place the QR code inside the frame.');
    } catch (_) {
      placeholder.hidden = false;
      document.getElementById('qr-reader').hidden = true;
      setStatus('无法开启摄像头。请允许权限并使用 HTTPS。 / Camera unavailable. Allow access and use HTTPS.', 'error');
    }
  }

  startButton.addEventListener('click', startScanner);
  scanAgainButton.addEventListener('click', startScanner);
  scanAnotherButton.addEventListener('click', startScanner);
  confirmButton.addEventListener('click', async () => {
    if (!activeToken) return;
    confirmButton.disabled = true;
    confirmButton.textContent = '正在确认… / Confirming…';
    try {
      const payload = await postJson(app.dataset.confirmUrl, { token: activeToken });
      if (payload.already_confirmed) {
        showAlreadyConfirmed(payload.card);
        return;
      }
      result.hidden = true;
      success.hidden = false;
      setStatus('');
    } catch (error) {
      setStatus(error.message, 'error');
      confirmButton.disabled = false;
      confirmButton.textContent = '确认收到 / Confirm receipt';
    }
  });
});


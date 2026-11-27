document.addEventListener('DOMContentLoaded', () => {
  const label = document.getElementById('qsl-label');
  if (!label || typeof QRCode === 'undefined') return;

  const renderQr = (targetId, text) => {
    const target = document.getElementById(targetId);
    if (!target || !text) return;
    new QRCode(target, {
      text,
      width: 200,
      height: 200,
      colorDark: '#071411',
      colorLight: '#ffffff',
      correctLevel: QRCode.CorrectLevel.H
    });
  };

  renderQr('confirm-qr-code', label.dataset.confirmPayload);
  renderQr('site-qr-code', label.dataset.siteUrl);
});


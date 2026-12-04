(function () {
  'use strict';
  const widget = document.currentScript;
  if (!widget || document.getElementById('pme-support-sdk')) return;

  const {baseUrl, token, position, type, label} = widget.dataset;
  function connect() {
    if (document.getElementById('pme-support-sdk') || !widget.isConnected) return;
    const appearance = {position, type, launcherTitle: label};
    window.hubSettings = Object.assign({}, window.hubSettings, appearance);
    if (!window.chatwootSettings) window.chatwootSettings = appearance;

    const script = document.createElement('script');
    script.id = 'pme-support-sdk';
    script.src = baseUrl + '/packs/js/sdk.js';
    script.async = true;
    script.referrerPolicy = 'no-referrer';
    function discard() {
      clearTimeout(timer);
      script.onload = script.onerror = null;
      script.remove();
    }
    const timer = setTimeout(discard, 5000);
    script.onerror = discard;
    script.onload = () => {
      clearTimeout(timer);
      script.onload = script.onerror = null;
      if (typeof window.hubSDK?.run === 'function') window.hubSDK.run({websiteToken: token, baseUrl});
    };
    document.head.appendChild(script);
  }

  function afterLoad() {
    requestAnimationFrame(() => requestAnimationFrame(connect));
  }
  if (document.readyState === 'complete') afterLoad();
  else window.addEventListener('load', afterLoad, {once:true});
})();

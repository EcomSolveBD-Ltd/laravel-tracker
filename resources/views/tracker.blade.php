{{-- EcomSolveBD browser collect (Woo-parity: first-party ladder + 6-char uid, utm, click_ids, first_touch, GA cookies). --}}
@php
  use EcomSolveBD\LaravelTracker\FirstParty;
  $fp = FirstParty::browserEndpoints();
  $merchantKey = (string) config('ecomsolvebd.merchant_key', '');
  $deployEnv = trim((string) config('ecomsolvebd.deploy_env', ''));
  $endpoint = (string) ($fp['endpoint'] ?? '');
  $credentials = (string) ($fp['credentials'] ?? 'omit');
@endphp
@if($merchantKey !== '' && $endpoint !== '')
<script>
(function () {
  var ENDPOINT = @json($endpoint);
  var KEY = @json($merchantKey);
  var DEPLOY = @json($deployEnv);
  var CREDENTIALS = @json($credentials);
  var CHARSET = '0123456789abcdefghijklmnopqrstuvwxyz';
  var FT_KEY = 'esb_first_touch';
  var SESS_KEY = 'esb_sid';

  function genShortId(len) {
    len = len || 6;
    var out = '';
    try {
      var bytes = new Uint8Array(len);
      crypto.getRandomValues(bytes);
      for (var i = 0; i < len; i++) out += CHARSET[bytes[i] % CHARSET.length];
      return out;
    } catch (e) {
      return (Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2))
        .replace(/[^a-z0-9]/g, '')
        .slice(0, len);
    }
  }

  function persistVid(v) {
    try {
      localStorage.setItem('esb_vid', v);
    } catch (e) {}
    try {
      document.cookie =
        'esb_vid=' + encodeURIComponent(v) + ';path=/;max-age=63072000;SameSite=Lax';
    } catch (e) {}
  }

  /** Woo parity: 5–8 char [a-z0-9]. */
  function vid() {
    try {
      var v = localStorage.getItem('esb_vid') || '';
      if (!v) {
        var m = document.cookie.match(/(?:^|;\s*)esb_vid=([^;]+)/);
        if (m && m[1]) {
          try {
            v = decodeURIComponent(m[1]);
          } catch (e) {
            v = m[1];
          }
        }
      }
      v = String(v || '').toLowerCase();
      if (/^[a-z0-9]{5,8}$/.test(v)) {
        persistVid(v);
        return v;
      }
      v = genShortId(6);
      persistVid(v);
      return v;
    } catch (e) {
      return genShortId(6);
    }
  }

  function sessionId() {
    try {
      var s = localStorage.getItem(SESS_KEY);
      if (s && /^\d{9,16}$/.test(s)) return s;
      s = String(Math.floor(Date.now() / 1000));
      localStorage.setItem(SESS_KEY, s);
      return s;
    } catch (e) {
      return String(Math.floor(Date.now() / 1000));
    }
  }

  function cookieVal(name) {
    try {
      var m = document.cookie.match(new RegExp('(?:^|;\\s*)' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
      if (!m || !m[1]) return '';
      try {
        return decodeURIComponent(m[1]);
      } catch (e) {
        return m[1];
      }
    } catch (e2) {
      return '';
    }
  }

  /** Woo `tracker/src/ga-cookies.js` — _ga → client_id */
  function readGaClientId() {
    var raw = cookieVal('_ga');
    if (!raw || raw.indexOf('GA1.') !== 0) return null;
    var parts = raw.split('.');
    if (parts.length < 4) return null;
    var cid = String(parts[2]) + '.' + String(parts[3]);
    return cid && cid !== '.' ? cid.slice(0, 128) : null;
  }

  function readGa4SessionCookieRaw() {
    try {
      var parts = String(document.cookie || '').split(';');
      for (var i = 0; i < parts.length; i++) {
        var seg = parts[i];
        if (!seg) continue;
        var eq = seg.indexOf('=');
        if (eq < 0) continue;
        var name = seg.slice(0, eq).replace(/^\s+|\s+$/g, '');
        if (name.indexOf('_ga_') === 0 && name.length > 4) {
          var val = seg.slice(eq + 1);
          try {
            val = decodeURIComponent(val);
          } catch (e) {}
          if (val) return val.trim();
        }
      }
    } catch (e2) {}
    return null;
  }

  /** Parse `_ga_<MID>` → ga_session_id / ga_session_number (Woo parity). */
  function parseGa4Session(raw) {
    var out = { ga_session_id: null, ga_session_number: null };
    if (!raw || typeof raw !== 'string') return out;
    var v = raw.trim();
    var dotMatch = v.match(/^GS\d+\.\d+\.(\d+)\.(\d+)/);
    if (dotMatch) {
      out.ga_session_id = String(dotMatch[1]).slice(0, 32);
      out.ga_session_number = String(dotMatch[2]).slice(0, 16);
      return out;
    }
    var sPrefix = v.match(/^GS\d+\.\d+\.s(\d+)/i);
    if (sPrefix) {
      out.ga_session_id = String(sPrefix[1]).slice(0, 32);
      var oAfterS = v.match(/\$o(\d+)\$/i);
      if (oAfterS && oAfterS[1]) out.ga_session_number = String(oAfterS[1]).slice(0, 16);
      return out;
    }
    var prefixMatch = v.match(/^GS\d+\.\d+\./);
    if (!prefixMatch) return out;
    var rest = v.slice(prefixMatch[0].length);
    var dollar = rest.indexOf('$');
    if (dollar > 0) {
      var sid = rest.slice(0, dollar);
      if (/^\d+$/.test(sid)) out.ga_session_id = sid.slice(0, 32);
    }
    var oMatch = v.match(/\$o(\d+)\$/i);
    if (oMatch && oMatch[1]) out.ga_session_number = String(oMatch[1]).slice(0, 16);
    return out;
  }

  function gaMetrics() {
    var session = parseGa4Session(readGa4SessionCookieRaw() || '');
    var clientId = readGaClientId();
    var out = {};
    if (clientId) out.client_id = clientId;
    if (session.ga_session_id) out.ga_session_id = session.ga_session_id;
    if (session.ga_session_number) out.ga_session_number = session.ga_session_number;
    // Meta cookies (Woo/Shopify parity) — never fabricate
    try {
      var fbp = cookieVal('_fbp');
      if (fbp) {
        out.fbp = fbp;
        out.original_fbp = fbp;
      }
      var fbc = cookieVal('_fbc');
      if (fbc) {
        out.fbc = fbc;
        out.original_fbc = fbc;
      }
    } catch (e) {}
    return out;
  }

  function captureFromHref(href) {
    var clickIds = {};
    var utm = {};
    try {
      var u = new URL(href);
      ['fbclid', 'gclid', 'ttclid', 'wbraid', 'gbraid', 'msclkid'].forEach(function (k) {
        var v = u.searchParams.get(k);
        if (v) clickIds[k] = v;
      });
      ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'].forEach(function (k) {
        var v = u.searchParams.get(k);
        if (v) utm[k] = v;
      });
    } catch (e) {}
    return { clickIds: clickIds, utm: utm };
  }

  function ensureFirstTouch(snap) {
    try {
      var raw = localStorage.getItem(FT_KEY);
      if (raw) {
        try {
          return JSON.parse(raw);
        } catch (e) {
          return snap;
        }
      }
      localStorage.setItem(FT_KEY, JSON.stringify(snap));
      return snap;
    } catch (e) {
      return snap;
    }
  }

  // Device & technology labels from the user-agent — same labels as the WooCommerce tracker.
  function deviceContext() {
    var ua = String((navigator && navigator.userAgent) || '').replace(/\s+/g, ' ').trim();
    if (!ua) return {};
    var m;
    var device = 'Desktop';
    if (/iPad|Tablet|PlayBook|Silk\/|Kindle/i.test(ua) || (/Android/i.test(ua) && !/Mobile/i.test(ua))) device = 'Tablet';
    else if (/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone|IEMobile|BlackBerry|Opera Mini/i.test(ua)) device = 'Mobile';
    else if (/Smart-?TV|AppleTV|GoogleTV|HbbTV|NetCast|webOS|Tizen|Roku|CrKey/i.test(ua)) device = 'TV';
    var browser = 'Unknown';
    if ((m = ua.match(/\bEdg(?:e|A|iOS)?\/([\d.]+)/i))) browser = 'Edge ' + m[1];
    else if ((m = ua.match(/\bOPR\/([\d.]+)/i) || ua.match(/\bOpera\/([\d.]+)/i))) browser = 'Opera ' + m[1];
    else if ((m = ua.match(/\bSamsungBrowser\/([\d.]+)/i))) browser = 'Samsung Internet ' + m[1];
    else if ((m = ua.match(/\bFirefox\/([\d.]+)/i))) browser = 'Firefox ' + m[1];
    else if ((m = ua.match(/\bChrome\/([\d.]+)/i))) browser = 'Chrome ' + m[1];
    else if ((m = ua.match(/\bVersion\/([\d.]+).*Safari/i))) browser = 'Safari ' + m[1];
    var os = 'Unknown';
    var win = { '10.0': '10/11', '6.3': '8.1', '6.2': '8', '6.1': '7', '6.0': 'Vista', '5.1': 'XP' };
    if ((m = ua.match(/\bWindows NT ([\d.]+)/i))) os = 'Windows ' + (win[m[1]] || m[1]);
    else if (/\bWindows/i.test(ua)) os = 'Windows';
    else if ((m = ua.match(/\b(?:iPhone OS|CPU OS) ([\d_]+)/i))) os = 'iOS ' + m[1].replace(/_/g, '.');
    else if ((m = ua.match(/\bMac OS X ([\d_]+)/i))) os = 'macOS ' + m[1].replace(/_/g, '.');
    else if ((m = ua.match(/\bAndroid ([\d.]+)/i))) os = 'Android ' + m[1];
    else if (/\bLinux/i.test(ua)) os = 'Linux';
    var model = '';
    if (/\biPhone\b/i.test(ua)) model = 'iPhone';
    else if (/\biPad\b/i.test(ua)) model = 'iPad';
    else {
      var group = (ua.match(/\(([^)]+)\)/) || [])[1] || '';
      var parts = group.split(';');
      for (var i = 0; i < parts.length; i++) {
        var part = parts[i].replace(/\s+Build\/.+$/i, '').trim();
        if (/\b(?:SM-[A-Z0-9]+|Pixel\s+\d|CPH\d+|RMX\d+|Infinix|TECNO|OPPO|vivo|Redmi|POCO|OnePlus)\b/i.test(part)) {
          var sm = part.toUpperCase().match(/\bSM-([AMF])(\d{2})\d[A-Z0-9]*\b/);
          model = sm ? 'Samsung ' + sm[1] + sm[2] : part;
          break;
        }
        if (!model && /^Windows NT/i.test(part)) model = part;
      }
    }
    var out = { device: device, browser: browser, os: os };
    if (model) out.device_model = model;
    return out;
  }

  // Failed hits wait in localStorage and go out again (next successful hit, online, page load).
  // Each hit keeps one client_event_id + its original timestamp → stored once however often sent.
  var OUTBOX_KEY = 'esb_outbox_v1';
  function readOutbox() {
    try {
      var list = JSON.parse(localStorage.getItem(OUTBOX_KEY) || '[]');
      return Array.isArray(list) ? list.filter(function (i) { return i && i.b && Date.now() - i.at < 259200000; }) : [];
    } catch (e) { return []; }
  }
  function writeOutbox(list) {
    try {
      if (list.length) localStorage.setItem(OUTBOX_KEY, JSON.stringify(list.slice(-100)));
      else localStorage.removeItem(OUTBOX_KEY);
    } catch (e) {}
  }
  function retryable(status) { return status === 0 || status === 408 || status === 429 || status >= 500; }
  function postHit(item) {
    try {
      return fetch(ENDPOINT, {
        method: 'POST',
        headers: item.h,
        body: JSON.stringify(item.b),
        keepalive: true,
        credentials: CREDENTIALS || 'omit',
        mode: 'cors',
      }).then(function (r) { return r.status; }, function () { return 0; });
    } catch (e) { return Promise.resolve(0); }
  }
  var flushing = false;
  function flushOutbox() {
    if (flushing) return;
    var pending = readOutbox();
    if (!pending.length) return;
    flushing = true;
    writeOutbox([]);
    var keep = [];
    var i = 0;
    (function next() {
      if (i >= pending.length) {
        if (keep.length) writeOutbox(keep.concat(readOutbox()));
        flushing = false;
        return;
      }
      var item = pending[i++];
      postHit(item).then(function (st) { if (retryable(st)) keep.push(item); next(); });
    })();
  }
  function newEventId() {
    try { if (window.crypto && crypto.randomUUID) return crypto.randomUUID(); } catch (e) {}
    return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
  }
  window.addEventListener('online', flushOutbox);
  setTimeout(flushOutbox, 5000);

  function send(eventName, extra) {
    var now = captureFromHref(location.href);
    var first = ensureFirstTouch({
      occurredAt: new Date().toISOString(),
      landingUrl: location.href,
      url: location.href,
      clickIds: now.clickIds,
      utm: now.utm,
    });
    var sid = sessionId();
    var ga = gaMetrics();
    var body = Object.assign(
      {
        event: eventName,
        timestamp: new Date().toISOString(),
        user_id: vid(),
        path: location.pathname + location.search,
        url: location.href,
        referrer: document.referrer || undefined,
        source: 'laravel_tracker',
        merchant_key: KEY,
        session_id: sid,
        sass_session_id: sid,
        sass_session_number: 1,
        click_ids: Object.keys(now.clickIds).length ? now.clickIds : undefined,
        utm: Object.keys(now.utm).length ? now.utm : undefined,
        first_touch: first || undefined,
      },
      deviceContext(),
      ga,
      extra || {},
    );
    if (typeof body.client_event_id !== 'string') body.client_event_id = newEventId();
    var headers = {
      'Content-Type': 'application/json',
      'x-merchant-key': KEY,
    };
    if (DEPLOY) headers['x-fc-deploy-env'] = DEPLOY;
    var item = { h: headers, b: body, at: Date.now() };
    postHit(item).then(function (st) {
      if (retryable(st)) writeOutbox(readOutbox().concat([item]));
      else if (st >= 200 && st < 300) flushOutbox();
    });
    return true;
  }
  window.esbTrack = send;
  // First-ever visit → landing_page_view only (once per visitor, never page_view on that hit).
  var firstVisit = false;
  try {
    firstVisit = !localStorage.getItem(FT_KEY);
  } catch (e) {}
  var initialEvent = firstVisit ? 'landing_page_view' : 'page_view';
  send(initialEvent);
  // gtag often writes `_ga` / `_ga_*` after first paint — re-hit the SAME event so ingest dedupe
  // merges GA ids into it (session_id_from=ga) instead of adding a second row
  setTimeout(function () {
    try {
      var ga = gaMetrics();
      if (ga.client_id || ga.ga_session_id || ga.fbp || ga.fbc) send(initialEvent);
    } catch (e) {}
  }, 2000);
})();
</script>
@include('ecomsolvebd::funnel-auto')
@include('ecomsolvebd::checkout-snapshot')
@endif

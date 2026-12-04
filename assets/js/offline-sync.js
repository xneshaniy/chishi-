/**
 * Complete Offline-First PWA Engine, Blob File Uploads, Per-User Caching & Multi-Device Sync
 * Chishti Tobacco Company — Private Limited Company
 */

(function () {
  'use strict';

  var deferredPrompt = null;
  var isOnline = navigator.onLine;
  var isSyncing = false;
  var currentLocation = null;
  var syncInterval = null;
  var cachedMaster = null;
  var activeUserId = null;
  var lastSyncTime = localStorage.getItem('ctc_last_sync_time') || null;

  // Resolve app-root assets correctly on clean URLs (e.g. /auth/login) and subfolder installs.
  function appAsset(path) {
    var script = document.querySelector('script[src*="offline-sync.js"]');
    var root = script
      ? new URL('../../', new URL(script.src, window.location.href)).href
      : new URL('./', window.location.href).href;
    return new URL(String(path).replace(/^\/+/, ''), root).href;
  }

  var DB_NAME = 'CTCOfflineDB';
  var DB_VERSION = 4;
  var STORE_ENTRIES = 'offline_entries';
  var STORE_MASTER = 'master_data';
  var STORE_AUTH = 'auth_profiles';
  var STORE_FILES = 'offline_files';

  // -------------------------------------------------------------
  // 1. Device ID & Persistent Storage
  // -------------------------------------------------------------
  function getDeviceId() {
    var id = localStorage.getItem('ctc_device_id');
    if (!id) {
      var rand = (window.crypto && crypto.randomUUID)
        ? crypto.randomUUID()
        : (Date.now().toString(36) + '-' + Math.random().toString(36).substr(2, 9));
      id = 'dev_' + rand;
      localStorage.setItem('ctc_device_id', id);
    }
    return id;
  }

  function requestPersistentStorage() {
    if (navigator.storage && navigator.storage.persist) {
      navigator.storage.persist().then(function (granted) {
        console.log('[PWA] Persistent storage:', granted ? 'GRANTED' : 'standard');
      }).catch(function () {});
    }
  }

  function notifySwUser(userId) {
    activeUserId = userId ? String(userId) : null;
    if (navigator.serviceWorker && navigator.serviceWorker.controller) {
      navigator.serviceWorker.controller.postMessage({ type: 'SET_USER', userId: activeUserId });
    }
  }

  function clearSwUserCache() {
    activeUserId = null;
    localStorage.removeItem('ctc_offline_session');
    localStorage.removeItem('ctc_master_cache');
    localStorage.removeItem('ctc_auth_profiles');
    sessionStorage.removeItem('ctc_prewarmed');
    sessionStorage.removeItem('ctc_pending_verifier');
    if (navigator.serviceWorker && navigator.serviceWorker.controller) {
      navigator.serviceWorker.controller.postMessage({ type: 'CLEAR_USER_CACHE' });
    }
    var cleared = new Promise(function (resolve) {
      openDB().then(function (db) {
        if (!db) { resolve(); return; }
        try {
          var tx = db.transaction([STORE_MASTER, STORE_AUTH], 'readwrite');
          tx.objectStore(STORE_MASTER).clear();
          tx.objectStore(STORE_AUTH).clear();
          tx.oncomplete = function () { resolve(); };
          tx.onerror = function () { resolve(); };
          tx.onabort = function () { resolve(); };
        } catch (e) { resolve(); }
      }).catch(function () { resolve(); });
    });
    // Never block logout if IndexedDB is slow or unavailable.
    return Promise.race([cleared, new Promise(function (resolve) { setTimeout(resolve, 800); })]);
  }

  // -------------------------------------------------------------
  // 2. IndexedDB Wrapper (v4: entries + master_data + auth_profiles + offline_files)
  // -------------------------------------------------------------
  function openDB() {
    return new Promise(function (resolve) {
      if (!window.indexedDB) { resolve(null); return; }
      var req = indexedDB.open(DB_NAME, DB_VERSION);
      req.onupgradeneeded = function (e) {
        var db = e.target.result;
        if (!db.objectStoreNames.contains(STORE_ENTRIES)) {
          db.createObjectStore(STORE_ENTRIES, { keyPath: 'uuid' });
        }
        if (!db.objectStoreNames.contains(STORE_MASTER)) {
          db.createObjectStore(STORE_MASTER, { keyPath: 'key' });
        }
        if (!db.objectStoreNames.contains(STORE_AUTH)) {
          db.createObjectStore(STORE_AUTH, { keyPath: 'username' });
        }
        if (!db.objectStoreNames.contains(STORE_FILES)) {
          var fStore = db.createObjectStore(STORE_FILES, { keyPath: 'att_uuid' });
          fStore.createIndex('by_entry', 'entry_uuid', { unique: false });
        }
      };
      req.onsuccess = function (e) { resolve(e.target.result); };
      req.onerror = function () { resolve(null); };
    });
  }

  function getLocalEntries() {
    try { return JSON.parse(localStorage.getItem('ctc_offline_queue') || '[]'); } catch (e) { return []; }
  }
  function setLocalEntries(arr) {
    try { localStorage.setItem('ctc_offline_queue', JSON.stringify(arr)); } catch (e) {}
  }

  function dbGetAll() {
    return new Promise(function (resolve) {
      openDB().then(function (db) {
        if (!db) { resolve(getLocalEntries()); return; }
        try {
          var tx = db.transaction(STORE_ENTRIES, 'readonly');
          var req = tx.objectStore(STORE_ENTRIES).getAll();
          req.onsuccess = function () { resolve(req.result || []); };
          req.onerror = function () { resolve(getLocalEntries()); };
        } catch (e) { resolve(getLocalEntries()); }
      });
    });
  }

  function dbPut(entry) {
    return new Promise(function (resolve) {
      openDB().then(function (db) {
        if (!db) {
          var list = getLocalEntries();
          var idx = list.findIndex(function (x) { return x.uuid === entry.uuid; });
          if (idx >= 0) list[idx] = entry; else list.push(entry);
          setLocalEntries(list);
          resolve(true);
          return;
        }
        try {
          var tx = db.transaction(STORE_ENTRIES, 'readwrite');
          tx.objectStore(STORE_ENTRIES).put(entry);
          tx.oncomplete = function () { resolve(true); };
          tx.onerror = function () { resolve(true); };
        } catch (e) { resolve(true); }
      });
    });
  }

  function dbDelete(uuid) {
    return new Promise(function (resolve) {
      openDB().then(function (db) {
        if (!db) {
          setLocalEntries(getLocalEntries().filter(function (x) { return x.uuid !== uuid; }));
          resolve(true);
          return;
        }
        try {
          var tx = db.transaction(STORE_ENTRIES, 'readwrite');
          tx.objectStore(STORE_ENTRIES).delete(uuid);
          tx.oncomplete = function () { resolve(true); };
          tx.onerror = function () { resolve(true); };
        } catch (e) { resolve(true); }
      });
    });
  }

  // IndexedDB Blob Storage for Offline Files & Photos
  // Auto-compresses images > 1.2 MB via canvas before storing (keeps photos under 1 MB)
  function compressImageBlob(file) {
    var MAX_SIDE = 1600;
    var TARGET_QUALITY = 0.80;
    var MAX_BYTES = 1.2 * 1024 * 1024;
    if (!file || file.size <= MAX_BYTES || !/^image\/(jpeg|jpg|png|webp)$/i.test(file.type)) {
      return Promise.resolve(file);
    }
    return new Promise(function (resolve) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        URL.revokeObjectURL(url);
        var w = img.naturalWidth, h = img.naturalHeight;
        if (w > MAX_SIDE || h > MAX_SIDE) {
          var ratio = Math.min(MAX_SIDE / w, MAX_SIDE / h);
          w = Math.round(w * ratio);
          h = Math.round(h * ratio);
        }
        var canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        canvas.getContext('2d').drawImage(img, 0, 0, w, h);
        canvas.toBlob(function (blob) {
          resolve(blob || file);
        }, 'image/jpeg', TARGET_QUALITY);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  function saveFileBlob(entryUuid, fieldName, file) {
    var attUuid = 'att_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6);
    return compressImageBlob(file).then(function (processedBlob) {
      var rec = {
        att_uuid: attUuid,
        entry_uuid: entryUuid,
        field_name: fieldName,
        filename: file.name || 'attachment',
        mime_type: processedBlob.type || file.type || 'application/octet-stream',
        size: processedBlob.size || 0,
        blob: processedBlob,
        created_at: new Date().toISOString()
      };
      return new Promise(function (resolve) {
        openDB().then(function (db) {
          if (!db) { resolve(null); return; }
          try {
            var tx = db.transaction(STORE_FILES, 'readwrite');
            tx.objectStore(STORE_FILES).put(rec);
            tx.oncomplete = function () {
              resolve({ att_uuid: attUuid, field_name: fieldName, filename: rec.filename, mime_type: rec.mime_type, size: rec.size });
            };
            tx.onerror = function () { resolve(null); };
          } catch (e) { resolve(null); }
        });
      });
    });
  }

  function getFilesForEntry(entryUuid) {
    return new Promise(function (resolve) {
      openDB().then(function (db) {
        if (!db) { resolve([]); return; }
        try {
          var tx = db.transaction(STORE_FILES, 'readonly');
          var idx = tx.objectStore(STORE_FILES).index('by_entry');
          var req = idx.getAll(entryUuid);
          req.onsuccess = function () { resolve(req.result || []); };
          req.onerror = function () { resolve([]); };
        } catch (e) { resolve([]); }
      });
    });
  }

  function deleteFilesForEntry(entryUuid) {
    return getFilesForEntry(entryUuid).then(function (files) {
      if (!files.length) return true;
      return new Promise(function (resolve) {
        openDB().then(function (db) {
          if (!db) { resolve(true); return; }
          try {
            var tx = db.transaction(STORE_FILES, 'readwrite');
            var store = tx.objectStore(STORE_FILES);
            files.forEach(function (f) { store.delete(f.att_uuid); });
            tx.oncomplete = function () { resolve(true); };
            tx.onerror = function () { resolve(true); };
          } catch (e) { resolve(true); }
        });
      });
    });
  }

  // -------------------------------------------------------------
  // 3. Offline Authentication (PBKDF2-SHA256, random per-profile salt)
  // -------------------------------------------------------------
  var PBKDF2_ITERATIONS = 120000;

  function bytesToHex(bytes) {
    return Array.from(bytes).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
  }

  function hexToBytes(hex) {
    var out = new Uint8Array(hex.length / 2);
    for (var i = 0; i < out.length; i++) out[i] = parseInt(hex.substr(i * 2, 2), 16);
    return out;
  }

  function cryptoAvailable() {
    return !!(window.crypto && window.crypto.subtle && window.crypto.getRandomValues && window.TextEncoder);
  }

  function randomSaltHex() {
    var bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    return bytesToHex(bytes);
  }

  // Legacy verifier — only used to upgrade profiles created by older versions.
  function legacyCredentialHash(username, password) {
    var text = String(username || '').trim().toLowerCase() + ':' + String(password || '') + ':CTC_OFFLINE_SALT_v1';
    if (!window.crypto || !window.crypto.subtle || !window.TextEncoder) return Promise.resolve(null);
    var enc = new TextEncoder().encode(text);
    return window.crypto.subtle.digest('SHA-256', enc).then(function (buf) {
      return bytesToHex(new Uint8Array(buf));
    });
  }

  function pbkdf2CredentialHash(username, password, saltHex, iterations) {
    if (!cryptoAvailable()) return Promise.reject(new Error('crypto_unavailable'));
    var text = String(username || '').trim().toLowerCase() + ':' + String(password || '');
    var enc = new TextEncoder();
    return window.crypto.subtle.importKey('raw', enc.encode(text), { name: 'PBKDF2' }, false, ['deriveBits'])
      .then(function (key) {
        return window.crypto.subtle.deriveBits(
          { name: 'PBKDF2', salt: hexToBytes(saltHex), iterations: iterations, hash: 'SHA-256' },
          key,
          256
        );
      })
      .then(function (buf) { return bytesToHex(new Uint8Array(buf)); });
  }

  /** Build a fresh verifier object. The plaintext password is never stored. */
  function hashCredential(username, password) {
    if (!cryptoAvailable()) return Promise.reject(new Error('crypto_unavailable'));
    var salt = randomSaltHex();
    var iterations = PBKDF2_ITERATIONS;
    return pbkdf2CredentialHash(username, password, salt, iterations).then(function (hash) {
      return { kdf: 'pbkdf2', salt: salt, iterations: iterations, verifier_hash: hash };
    });
  }

  function verifyCredential(profile, username, password) {
    if (!profile || !profile.verifier_hash) return Promise.resolve(false);
    if (profile.kdf === 'pbkdf2' && profile.salt) {
      return pbkdf2CredentialHash(username, password, profile.salt, parseInt(profile.iterations, 10) || PBKDF2_ITERATIONS)
        .then(function (hash) { return hash === profile.verifier_hash; })
        .catch(function () { return false; });
    }
    // Legacy profile: verify once, then upgrade to PBKDF2 after a successful offline login.
    return legacyCredentialHash(username, password)
      .then(function (hash) { return !!hash && hash === profile.verifier_hash; })
      .catch(function () { return false; });
  }

  function saveAuthProfile(profile) {
    return new Promise(function (resolve) {
      try {
        var map = JSON.parse(localStorage.getItem('ctc_auth_profiles') || '{}');
        map[profile.username.toLowerCase()] = profile;
        localStorage.setItem('ctc_auth_profiles', JSON.stringify(map));
      } catch (e) {}
      openDB().then(function (db) {
        if (!db) { resolve(true); return; }
        try {
          var tx = db.transaction(STORE_AUTH, 'readwrite');
          tx.objectStore(STORE_AUTH).put(profile);
          tx.oncomplete = function () { resolve(true); };
          tx.onerror = function () { resolve(true); };
        } catch (e) { resolve(true); }
      });
    });
  }

  function getAuthProfile(username) {
    var key = String(username || '').trim().toLowerCase();
    return new Promise(function (resolve) {
      openDB().then(function (db) {
        if (!db) {
          try {
            var map = JSON.parse(localStorage.getItem('ctc_auth_profiles') || '{}');
            resolve(map[key] || null);
          } catch (e) { resolve(null); }
          return;
        }
        try {
          var tx = db.transaction(STORE_AUTH, 'readonly');
          var req = tx.objectStore(STORE_AUTH).get(key);
          req.onsuccess = function () { resolve(req.result || null); };
          req.onerror = function () { resolve(null); };
        } catch (e) { resolve(null); }
      });
    });
  }

  /** url() encodes the slash in routes (auth%2Flogin), so match both forms. */
  function isLoginForm(form) {
    if (!form || form.tagName !== 'FORM') return false;
    var action = (form.getAttribute('action') || '') + ' ' + (form.action || '');
    return /(?:auth|admin|management)(?:%2[fF]|\/)login/i.test(action)
      && !!form.querySelector('[name="username"]')
      && !!form.querySelector('[name="password"]');
  }

  function initOfflineLogin() {
    // Clear user-scoped cache and offline credentials when clicking logout
    document.querySelectorAll('a[href*="logout"]').forEach(function (a) {
      var href = a.href || a.getAttribute('href') || '';
      if (!/auth(?:%2[fF]|\/)logout/i.test(href)) return;
      a.addEventListener('click', function (e) {
        e.preventDefault();
        var target = a.href;
        var done = false;
        var go = function () {
          if (done) return;
          done = true;
          window.location.href = target;
        };
        clearSwUserCache().then(go);
        setTimeout(go, 1200);
      });
    });

    var loginForm = null;
    document.querySelectorAll('form').forEach(function (f) {
      if (!loginForm && isLoginForm(f)) loginForm = f;
    });
    if (!loginForm) return;

    // A verifier left behind by a failed online login must never overwrite a good one.
    try { sessionStorage.removeItem('ctc_pending_verifier'); } catch (e) {}

    var submitting = false;
    loginForm.addEventListener('submit', function (e) {
      if (submitting) return;
      var uInp = loginForm.querySelector('[name="username"]');
      var pInp = loginForm.querySelector('[name="password"]');
      var username = uInp ? uInp.value.trim() : '';
      var password = pInp ? pInp.value : '';
      if (!username || !password) return;

      if (navigator.onLine) {
        // Wait for the verifier to be stored before the form navigates away.
        e.preventDefault();
        e.stopPropagation();
        hashCredential(username, password).then(function (cred) {
          sessionStorage.setItem('ctc_pending_verifier', JSON.stringify({
            username: username.toLowerCase(),
            kdf: cred.kdf,
            salt: cred.salt,
            iterations: cred.iterations,
            verifier_hash: cred.verifier_hash
          }));
        }).catch(function () {
          // Crypto unavailable: normal online login still works.
        }).then(function () {
          submitting = true;
          if (loginForm.requestSubmit) loginForm.requestSubmit();
          else loginForm.submit();
        });
        return;
      }

      e.preventDefault();
      e.stopPropagation();

      var action = loginForm.getAttribute('action') || '';
      var isAdminArea = action.includes('admin/login');
      var isMgmtArea = action.includes('management/login');

      if (!cryptoAvailable()) {
        alert('❌ یہ براؤزر محفوظ آف لائن لاگ ان کو سپورٹ نہیں کرتا۔ براہ کرم انٹرنیٹ سے آن لائن لاگ ان کریں۔');
        return;
      }

      getAuthProfile(username).then(function (profile) {
        if (!profile) {
          alert('❌ آف لائن لاگ ان ناکام: صارف نام یا پاس ورڈ غلط ہے، یا اس ڈیوائس پر پہلے آن لائن لاگ ان نہیں کیا گیا۔');
          return;
        }
        return verifyCredential(profile, username, password).then(function (ok) {
          if (!ok) {
            alert('❌ آف لائن لاگ ان ناکام: صارف نام یا پاس ورڈ غلط ہے، یا اس ڈیوائس پر پہلے آن لائن لاگ ان نہیں کیا گیا۔');
            return;
          }

          // Upgrade legacy SHA-256 profiles to PBKDF2 after the first successful offline login.
          var upgrade = Promise.resolve();
          if (profile.kdf !== 'pbkdf2') {
            upgrade = hashCredential(username, password).then(function (cred) {
              profile.kdf = cred.kdf;
              profile.salt = cred.salt;
              profile.iterations = cred.iterations;
              profile.verifier_hash = cred.verifier_hash;
              profile.updated_at = new Date().toISOString();
              return saveAuthProfile(profile);
            }).catch(function () {});
          }

          return upgrade.then(function () {
            var roles = profile.role_codes || [];
            if (isAdminArea && !roles.includes('owner') && !roles.includes('admin')) {
              alert('❌ رسائی مسترد: ایڈمن کنسول صرف Owner/Admin کے لیے ہے۔');
              return;
            }
            if (isMgmtArea && !roles.some(function (r) { return ['owner', 'admin', 'manager', 'accountant'].includes(r); })) {
              alert('❌ رسائی مسترد: مینجمنٹ کنسول تک اجازت نہیں ہے۔');
              return;
            }

            notifySwUser(profile.user_id);
            localStorage.setItem('ctc_offline_session', JSON.stringify({
              user_id: profile.user_id,
              username: profile.username,
              full_name: profile.full_name,
              role_codes: profile.role_codes,
              permissions: profile.permissions,
              needs_revalidation: true,
              logged_in_at: new Date().toISOString()
            }));

            showToast('✅ آف لائن لاگ ان کامیاب! خوش آمدید ' + (profile.full_name || profile.username));
            window.location.href = 'index.php?r=dashboard';
          });
        });
      }).catch(function () {
        alert('❌ آف لائن لاگ ان میں خرابی پیش آئی۔ براہ کرم دوبارہ کوشش کریں۔');
      });
    });
  }

  function revalidateOnlineSession(pingData) {
    if (!pingData) return;
    if (pingData.authenticated && pingData.username) {
      notifySwUser(pingData.user_id);
      var uname = pingData.username.toLowerCase();
      var pendingRaw = sessionStorage.getItem('ctc_pending_verifier');
      var pending = null;
      try { pending = pendingRaw ? JSON.parse(pendingRaw) : null; } catch (e) { pending = null; }
      if (pending) sessionStorage.removeItem('ctc_pending_verifier');
      if (pending && pending.username !== uname) pending = null;

      getAuthProfile(uname).then(function (existing) {
        var cred = pending || existing;
        if (!cred || !cred.verifier_hash) return;
        saveAuthProfile({
          username: uname,
          user_id: pingData.user_id,
          full_name: pingData.full_name,
          role_codes: pingData.role_codes || [],
          permissions: pingData.permissions || [],
          kdf: cred.kdf || 'legacy',
          salt: cred.salt || null,
          iterations: cred.iterations || null,
          verifier_hash: cred.verifier_hash,
          updated_at: new Date().toISOString()
        });
      });

      localStorage.removeItem('ctc_offline_session');
    }
  }

  // -------------------------------------------------------------
  // 4. Master Data & Per-User Module Pre-Caching
  // -------------------------------------------------------------
  function saveMasterData(data) {
    cachedMaster = data;
    try { localStorage.setItem('ctc_master_cache', JSON.stringify(data)); } catch (e) {}
    return new Promise(function (resolve) {
      openDB().then(function (db) {
        if (!db) { resolve(true); return; }
        try {
          var tx = db.transaction(STORE_MASTER, 'readwrite');
          tx.objectStore(STORE_MASTER).put({ key: 'catalog', data: data, updated_at: new Date().toISOString() });
          tx.oncomplete = function () { resolve(true); };
          tx.onerror = function () { resolve(true); };
        } catch (e) { resolve(true); }
      });
    });
  }

  function getMasterData() {
    if (cachedMaster) return Promise.resolve(cachedMaster);
    return new Promise(function (resolve) {
      openDB().then(function (db) {
        if (!db) {
          try { resolve(JSON.parse(localStorage.getItem('ctc_master_cache') || 'null')); } catch (e) { resolve(null); }
          return;
        }
        try {
          var tx = db.transaction(STORE_MASTER, 'readonly');
          var req = tx.objectStore(STORE_MASTER).get('catalog');
          req.onsuccess = function () { resolve((req.result && req.result.data) ? req.result.data : null); };
          req.onerror = function () { resolve(null); };
        } catch (e) { resolve(null); }
      });
    });
  }

  function isAuthenticatedPage() {
    return !!(document.body && document.body.getAttribute('data-authenticated') === '1');
  }

  function syncMasterData() {
    // Never fetch ERP master data on the login screen or any anonymous page.
    if (!navigator.onLine || !isAuthenticatedPage()) return;
    fetch('index.php?r=api/offline-bootstrap', { credentials: 'include' })
      .then(function (res) {
        if (!res.ok) throw new Error('bootstrap failed');
        return res.json();
      })
      .then(function (data) {
        if (data && data.status === 'ok') saveMasterData(data);
      })
      .catch(function () {});
  }

  function prewarmModules(userId) {
    if (!navigator.onLine || !('caches' in window) || !userId) return;
    var key = 'ctc_prewarmed_u' + userId;
    if (sessionStorage.getItem(key) === '1') return;
    sessionStorage.setItem(key, '1');

    var moduleRoutes = [
      'index.php',
      'index.php?r=dashboard',
      'index.php?r=purchase/raw',
      'index.php?r=purchase/raw-suppliers',
      'index.php?r=inventory/raw-usage',
      'index.php?r=warehouse',
      'index.php?r=stock/movements',
      'index.php?r=production/run',
      'index.php?r=production',
      'index.php?r=production/orders',
      'index.php?r=production/boms',
      'index.php?r=products',
      'index.php?r=production/report',
      'index.php?r=sales/invoices/new',
      'index.php?r=sales/invoices',
      'index.php?r=sales/returns',
      'index.php?r=salesmen',
      'index.php?r=employees',
      'index.php?r=attendance',
      'index.php?r=attendance/history',
      'index.php?r=salary',
      'index.php?r=payroll',
      'index.php?r=advances',
      'index.php?r=loans',
      'index.php?r=personal-loans',
      'index.php?r=cashbank/daily-position',
      'index.php?r=cashbank/accounts',
      'index.php?r=cashbank/receipts',
      'index.php?r=cashbank/payments',
      'index.php?r=cashbank/transfers',
      'index.php?r=capital',
      'index.php?r=accounting/ledger',
      'index.php?r=expenses',
      'index.php?r=company-expenses',
      'index.php?r=vehicles',
      'index.php?r=maintenance',
      'index.php?r=gifts',
      'index.php?r=reports',
      'index.php?r=reports/daily-sales',
      'index.php?r=reports/collections',
      'index.php?r=reports/company-stock',
      'index.php?r=reports/raw-daily',
      'index.php?r=reports/fg-daily',
      'index.php?r=reports/customer-aging',
      'index.php?r=reports/supplier-aging',
      'index.php?r=reports/expense-summary',
      'index.php?r=reports/day-book',
      'index.php?r=records',
      'index.php?r=users',
      'index.php?r=admin/offline-sync'
    ];

    var basePath = window.location.pathname
      .replace(/\/(admin|management)(\/.*)?$/, '/')
      .replace(/\/index\.php$/, '/');
    if (!basePath.endsWith('/')) basePath = basePath.replace(/[^/]*$/, '');
    var rootOrigin = window.location.origin + basePath;

    // Also pre-cache every active salesman's account & daily pages so "other salesmen" work offline
    getMasterData().then(function (master) {
      var allRoutes = moduleRoutes.slice();
      if (master && Array.isArray(master.salesmen)) {
        master.salesmen.forEach(function (s) {
          if (!s || !s.id) return;
          allRoutes.push('index.php?r=salesmen/' + s.id + '/account');
          allRoutes.push('index.php?r=salesmen/' + s.id + '/daily');
          allRoutes.push('index.php?r=salesmen/' + s.id + '/collections');
          allRoutes.push('index.php?r=salesmen/' + s.id + '/return');
          allRoutes.push('index.php?r=salesmen/' + s.id + '/issue');
          allRoutes.push('index.php?r=salesmen/' + s.id + '/ledger');
          allRoutes.push('index.php?r=salesmen/' + s.id + '/recovery');
        });
      }

      // Batched pre-caching: 2 URLs at a time, 300 ms gap — avoids server overload
      caches.open('ctc-pwa-pages-u' + userId).then(function (cache) {
        var BATCH = 2;
        var DELAY = 300;
        function fetchBatch(start) {
          if (start >= allRoutes.length) return;
          var slice = allRoutes.slice(start, start + BATCH);
          Promise.all(slice.map(function (relUrl) {
            var fullUrl = new URL(relUrl, rootOrigin).href;
            return fetch(fullUrl, { credentials: 'include' }).then(function (resp) {
              if (resp && resp.status === 200 && !resp.redirected) cache.put(fullUrl, resp);
            }).catch(function () {});
          })).then(function () {
            setTimeout(function () { fetchBatch(start + BATCH); }, DELAY);
          });
        }
        fetchBatch(0);
      }).catch(function () {});
    });
  }

  // -------------------------------------------------------------
  // 5. Geolocation Engine
  // -------------------------------------------------------------
  function getLiveLocation(timeoutMs) {
    timeoutMs = timeoutMs || 5000;
    return new Promise(function (resolve) {
      if (!navigator.geolocation) { resolve(null); return; }
      var timedOut = false;
      var timer = setTimeout(function () { timedOut = true; resolve(currentLocation); }, timeoutMs);
      navigator.geolocation.getCurrentPosition(
        function (pos) {
          if (timedOut) return;
          clearTimeout(timer);
          currentLocation = {
            latitude: pos.coords.latitude,
            longitude: pos.coords.longitude,
            accuracy: pos.coords.accuracy,
            timestamp: new Date().toISOString()
          };
          resolve(currentLocation);
        },
        function () {
          if (timedOut) return;
          clearTimeout(timer);
          resolve(currentLocation);
        },
        { enableHighAccuracy: true, timeout: timeoutMs, maximumAge: 60000 }
      );
    });
  }

  // -------------------------------------------------------------
  // 6. PWA Service Worker & Install Prompt
  // -------------------------------------------------------------
  function initServiceWorker() {
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', function () {
        navigator.serviceWorker.register('sw.js').then(function (reg) {
          console.log('[PWA] Service Worker active:', reg.scope);
          // Check for a new service worker on every load so cache-version fixes
          // reach existing installed apps without waiting for the 24h browser check.
          reg.update().catch(function () {});
          if (activeUserId) notifySwUser(activeUserId);
          if (reg.sync) {
            navigator.serviceWorker.ready.then(function (readyReg) {
              if (readyReg.sync) readyReg.sync.register('ctc-offline-sync').catch(function () {});
            });
          }
        }).catch(function (err) {
          console.warn('[PWA] SW failed:', err);
        });
      });
    }
  }

  function initInstallPrompt() {
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferredPrompt = e;
      var banner = document.getElementById('pwa-install-banner');
      if (banner) banner.style.display = 'flex';
    });
    window.addEventListener('appinstalled', function () {
      var banner = document.getElementById('pwa-install-banner');
      if (banner) banner.style.display = 'none';
      showToast('🎉 Chishti ERP ایپ کامیابی سے موبائل ہوم اسکرین پر انسٹال ہو گئی!');
    });
  }

  function triggerInstall() {
    if (deferredPrompt) {
      deferredPrompt.prompt();
      deferredPrompt.userChoice.then(function () {
        deferredPrompt = null;
        var banner = document.getElementById('pwa-install-banner');
        if (banner) banner.style.display = 'none';
      });
    } else {
      var isIos = /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
      if (isIos) {
        alert('📱 آئی فون میں شارٹ کٹ بنانے کے لیے:\n1. Share (⎋) دبائیں\n2. "Add to Home Screen" منتخب کریں\n3. "Add" پر کلک کریں');
      } else {
        alert('براؤزر مینیو (⋮) کھول کر "Install App" یا "Add to Home Screen" پر کلک کریں۔');
      }
    }
  }

  // -------------------------------------------------------------
  // 7. UI: Status Dashboard Pill & Modals
  // -------------------------------------------------------------
  function injectUI() {
    if (window.location.pathname.endsWith('offline.html')) return;

    var banner = document.createElement('div');
    banner.id = 'pwa-install-banner';
    banner.style.cssText = 'display:none;position:fixed;bottom:20px;left:20px;right:20px;max-width:440px;margin:0 auto;background:#0e5a34;color:#fff;padding:12px 16px;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,0.25);z-index:99999;align-items:center;justify-content:space-between;gap:12px;';
    banner.innerHTML =
      '<div style="display:flex;align-items:center;gap:12px;flex:1;">' +
      '  <img src="' + appAsset('assets/img/icon-192.png') + '" style="width:40px;height:40px;border-radius:8px;border:1px solid #e7c95a;">' +
      '  <div><div style="font-weight:bold;font-size:14px;color:#f8e08a;">موبائل شارٹ کٹ ایپ بنائیں</div><div style="font-size:12px;color:#d1ded5;">آف لائن بھی مکمل چلائیں</div></div>' +
      '</div>' +
      '<div style="display:flex;gap:6px;"><button id="pwa-install-btn" style="background:#f8e08a;color:#3a2c05;border:none;padding:7px 14px;border-radius:8px;font-weight:bold;font-size:12px;cursor:pointer;">انسٹال</button><button id="pwa-install-close" style="background:none;color:#fff;border:none;font-size:18px;cursor:pointer;">&times;</button></div>';
    document.body.appendChild(banner);
    document.getElementById('pwa-install-btn').addEventListener('click', triggerInstall);
    document.getElementById('pwa-install-close').addEventListener('click', function () { banner.style.display = 'none'; });

    var floatWrap = document.createElement('div');
    floatWrap.id = 'offline-floating-ui';
    floatWrap.style.cssText = 'position:fixed;bottom:20px;left:20px;z-index:99998;display:flex;flex-direction:column;gap:8px;align-items:flex-start;';
    floatWrap.innerHTML =
      '<div id="offline-status-pill" style="display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:30px;background:#ffffff;box-shadow:0 4px 15px rgba(0,0,0,0.14);font-size:12px;font-weight:600;border:1px solid #d1ded5;cursor:pointer;" onclick="OfflineSync.openManager()">' +
      '  <span id="offline-dot" style="width:9px;height:9px;border-radius:50%;background:#10b981;display:inline-block;"></span>' +
      '  <span id="offline-status-text" style="color:#1a2e22;">آن لائن (Online)</span>' +
      '  <span id="offline-queue-badge" style="display:none;background:#f59e0b;color:#fff;padding:2px 7px;border-radius:20px;font-size:11px;">0</span>' +
      '  <span id="offline-failed-badge" style="display:none;background:#ef4444;color:#fff;padding:2px 7px;border-radius:20px;font-size:11px;">0</span>' +
      '</div>';
    document.body.appendChild(floatWrap);

    injectModals();
    updateStatusUI();
  }

  function injectModals() {
    var modalContainer = document.createElement('div');
    modalContainer.id = 'offline-modals-wrap';
    modalContainer.innerHTML =
      '<div id="offline-manager-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:100000;align-items:center;justify-content:center;padding:16px;">' +
      '  <div style="background:#fff;border-radius:16px;max-width:560px;width:100%;max-height:88vh;display:flex;flex-direction:column;box-shadow:0 20px 40px rgba(0,0,0,0.25);overflow:hidden;">' +
      '    <div style="background:#0e5a34;color:#fff;padding:16px 20px;display:flex;justify-content:space-between;align-items:center;">' +
      '      <div><h3 style="margin:0;font-size:16px;">📊 آف لائن اسٹیٹس ڈیش بورڈ (Offline Status)</h3><div style="font-size:11px;color:#d1ded5;margin-top:2px;">Device ID: ' + getDeviceId() + '</div></div>' +
      '      <button onclick="OfflineSync.closeManager()" style="background:none;border:none;color:#fff;font-size:22px;cursor:pointer;">&times;</button>' +
      '    </div>' +
      '    <div id="offline-dashboard-stats" style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;padding:12px 16px;background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:center;"></div>' +
      '    <div id="offline-sync-progress" style="display:none;padding:8px 16px;background:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:600;border-bottom:1px solid #dbeafe;"></div>' +
      '    <div style="padding:16px;overflow-y:auto;flex:1;" id="offline-manager-list"></div>' +
      '    <div style="padding:12px 16px;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;background:#f8fafc;">' +
      '      <button onclick="OfflineSync.triggerSync()" id="btn-sync-now" style="background:#0e5a34;color:#fff;border:none;padding:9px 18px;border-radius:8px;font-weight:bold;cursor:pointer;">🔄 Sync Now (ابھی سنک کریں)</button>' +
      '      <button onclick="OfflineSync.closeManager()" style="background:#e2e8f0;color:#334155;border:none;padding:9px 14px;border-radius:8px;font-weight:600;cursor:pointer;">بند کریں</button>' +
      '    </div>' +
      '  </div>' +
      '</div>' +

      '<div id="offline-pad-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:100000;align-items:center;justify-content:center;padding:16px;">' +
      '  <div style="background:#fff;border-radius:16px;max-width:540px;width:100%;max-height:90vh;display:flex;flex-direction:column;box-shadow:0 20px 40px rgba(0,0,0,0.25);overflow:hidden;">' +
      '    <div style="background:#0e5a34;color:#fff;padding:16px 20px;display:flex;justify-content:space-between;align-items:center;">' +
      '      <div><h3 style="margin:0;font-size:16px;">⚡ آف لائن فیلڈ اینٹری پیڈ</h3><div style="font-size:12px;color:#d1ded5;margin-top:2px;">محفوظ شدہ ریکارڈز انٹرنیٹ آتے ہی خودکار سنک ہوں گے</div></div>' +
      '      <button onclick="OfflineSync.closePad()" style="background:none;border:none;color:#fff;font-size:22px;cursor:pointer;">&times;</button>' +
      '    </div>' +
      '    <div style="display:flex;border-bottom:1px solid #e2e8f0;background:#f8fafc;padding:6px 12px;gap:6px;overflow-x:auto;" id="pad-tabs">' +
      '      <button class="pad-tab active" data-tab="collection" onclick="OfflineSync.switchTab(\'collection\')">💵 وصولی</button>' +
      '      <button class="pad-tab" data-tab="sale" onclick="OfflineSync.switchTab(\'sale\')">🛒 سیل بل</button>' +
      '      <button class="pad-tab" data-tab="expense" onclick="OfflineSync.switchTab(\'expense\')">🧾 خرچہ</button>' +
      '      <button class="pad-tab" data-tab="attendance" onclick="OfflineSync.switchTab(\'attendance\')">📍 حاضری</button>' +
      '      <button class="pad-tab" data-tab="customer" onclick="OfflineSync.switchTab(\'customer\')">👥 نیا گاہک</button>' +
      '    </div>' +
      '    <div style="padding:18px;overflow-y:auto;flex:1;"><div id="pad-tab-content"></div></div>' +
      '  </div>' +
      '</div>';
    document.body.appendChild(modalContainer);

    var style = document.createElement('style');
    style.innerHTML =
      '.pad-tab { background:transparent; border:none; padding:8px 12px; border-radius:6px; font-size:13px; font-weight:600; color:#475569; cursor:pointer; white-space:nowrap; }' +
      '.pad-tab.active { background:#0e5a34; color:#fff; }' +
      '.pad-field { margin-bottom:12px; }' +
      '.pad-field label { display:block; font-size:12px; font-weight:600; margin-bottom:4px; color:#334155; }' +
      '.pad-field input, .pad-field select, .pad-field textarea { width:100%; padding:9px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:14px; box-sizing:border-box; }';
    document.head.appendChild(style);
  }

  // -------------------------------------------------------------
  // 8. Global Form + File/Photo Interception for ALL Existing ERP Modules
  // -------------------------------------------------------------
  function serializeFormWithFiles(form, entryUuid, submitter) {
    var fd = new FormData(form);
    if (submitter && submitter.name && !fd.has(submitter.name)) {
      fd.append(submitter.name, submitter.value || '');
    }
    var entries = [];
    var filePromises = [];

    fd.forEach(function (val, key) {
      if (val instanceof File) {
        if (val.size > 0 && val.name) {
          filePromises.push(saveFileBlob(entryUuid, key, val));
        }
      } else {
        entries.push([key, val]);
      }
    });

    return Promise.all(filePromises).then(function (savedFiles) {
      return {
        form_entries: entries,
        attachments: savedFiles.filter(Boolean)
      };
    });
  }

  function initFormInterception() {
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || form.tagName !== 'FORM') return;
      if (form.method.toLowerCase() === 'get') return;
      if (isLoginForm(form)) return;
      if (navigator.onLine && isOnline) return;

      e.preventDefault();
      e.stopPropagation();

      var action = form.getAttribute('action') || window.location.href;
      var title = (document.querySelector('.page-title, h1, h2')?.textContent?.trim() || 'ERP Entry') + ' (Offline)';
      var uuid = 'entry_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6);

      serializeFormWithFiles(form, uuid, e.submitter || null).then(function (res) {
        return saveOfflineEntry({
          uuid: uuid,
          type: 'form_replay',
          title: title,
          action: action,
          form_entries: res.form_entries,
          attachments: res.attachments
        }).then(function () {
          var attTxt = res.attachments.length ? (' (' + res.attachments.length + ' فائلز سمیت)') : '';
          showToast('✅ آف لائن محفوظ' + attTxt + '! انٹرنیٹ آتے ہی خودکار طور پر سنک ہو جائے گا۔');
          form.reset();
          try {
            var tbody = form.querySelector('#itemsBody');
            if (tbody) tbody.dispatchEvent(new Event('input', { bubbles: true }));
          } catch (err) {}
        });
      });
    }, true);
  }

  // -------------------------------------------------------------
  // 9. Save Entry & Two-Way Sync Engine
  // -------------------------------------------------------------
  function saveOfflineEntry(data) {
    var uuid = data.uuid || ('entry_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6));
    var sess = null;
    try { sess = JSON.parse(localStorage.getItem('ctc_offline_session') || 'null'); } catch (e) {}

    return getLiveLocation(1200).then(function (loc) {
      var entry = {
        uuid: uuid,
        device_id: getDeviceId(),
        user_id: sess ? sess.user_id : (activeUserId ? parseInt(activeUserId, 10) : null),
        type: data.type || 'generic',
        title: data.title || 'آف لائن ریکارڈ',
        action: data.action || '',
        form_entries: data.form_entries || null,
        attachments: data.attachments || [],
        payload: data.payload || {},
        created_at: new Date().toISOString(),
        location: loc || null,
        sync_status: 'pending',
        error_msg: null,
        retry_count: 0
      };

      return dbPut(entry).then(function () {
        updateStatusUI();
        return entry;
      });
    });
  }

  function updateStatusUI(stateOverride) {
    dbGetAll().then(function (entries) {
      var pending = entries.filter(function (x) { return x.sync_status === 'pending' || x.sync_status === 'syncing'; });
      var failed = entries.filter(function (x) { return x.sync_status === 'failed'; });

      var dot = document.getElementById('offline-dot');
      var text = document.getElementById('offline-status-text');
      var qBadge = document.getElementById('offline-queue-badge');
      var fBadge = document.getElementById('offline-failed-badge');

      if (dot && text) {
        if (stateOverride === 'syncing' || isSyncing) {
          dot.style.background = '#3b82f6';
          text.textContent = 'سنک ہو رہا ہے... (Syncing)';
        } else if (!navigator.onLine) {
          dot.style.background = '#ef4444';
          text.textContent = 'آف لائن (Offline)';
        } else if (pending.length > 0) {
          dot.style.background = '#f59e0b';
          text.textContent = 'پینڈنگ سنک (Pending)';
        } else if (failed.length > 0) {
          dot.style.background = '#ef4444';
          text.textContent = 'سنک فیلڈ (Sync Failed)';
        } else {
          dot.style.background = '#10b981';
          text.textContent = 'آن لائن / سنکڈ (Synced)';
        }
      }

      if (qBadge) {
        qBadge.style.display = pending.length > 0 ? 'inline-block' : 'none';
        qBadge.textContent = pending.length + ' پینڈنگ';
      }
      if (fBadge) {
        fBadge.style.display = failed.length > 0 ? 'inline-block' : 'none';
        fBadge.textContent = failed.length + ' فیلڈ';
      }
    });
  }

  function setSyncProgress(msg) {
    var el = document.getElementById('offline-sync-progress');
    if (!el) return;
    if (msg) { el.style.display = 'block'; el.textContent = msg; }
    else { el.style.display = 'none'; el.textContent = ''; }
  }

  function triggerSync() {
    if (isSyncing) return;
    if (!isAuthenticatedPage()) return;
    if (!navigator.onLine) {
      showToast('⚠️ انٹرنیٹ بند ہے۔ ڈیٹا موبائل میں محفوظ ہے۔');
      return;
    }

    isSyncing = true;
    updateStatusUI('syncing');
    var btn = document.getElementById('btn-sync-now');
    if (btn) btn.textContent = '⏳ سنک ہو رہا ہے...';

    fetch('index.php?r=api/ping')
      .then(function (r) { return r.json(); })
      .then(function (pingData) {
        revalidateOnlineSession(pingData);
        if (!pingData.authenticated) {
          // The browser is online but the PHP session has expired: do not mark queued entries as failed.
          setSyncProgress(null);
          isSyncing = false;
          updateStatusUI();
          if (btn) btn.textContent = '🔄 Sync Now (ابھی سنک کریں)';
          return;
        }
        if (pingData.user_id) {
          prewarmModules(pingData.user_id);
        }
        var freshCsrf = pingData.csrf || '';

        return getLiveLocation(3000).then(function (freshLoc) {
          if (freshLoc) currentLocation = freshLoc;
          return dbGetAll().then(function (allEntries) {
            var toSync = allEntries.filter(function (e) { return e.sync_status !== 'synced'; });
            if (toSync.length === 0) {
              finishSync(0, 0);
              return;
            }

            var formReplays = toSync.filter(function (e) { return e.type === 'form_replay' && e.action; });
            var apiEntries = toSync.filter(function (e) { return e.type !== 'form_replay'; });

            var replayPromise = replayFormQueue(formReplays, freshCsrf, pingData.authenticated);
            var apiPromise = syncApiBatch(apiEntries, freshCsrf);

            return Promise.all([replayPromise, apiPromise]).then(function (res) {
              var syncedCount = res[0].synced + res[1].synced;
              var failCount = res[0].failed + res[1].failed;
              if (syncedCount > 0) {
                lastSyncTime = new Date().toLocaleString();
                localStorage.setItem('ctc_last_sync_time', lastSyncTime);
              }
              finishSync(syncedCount, failCount);
            });
          });
        });
      })
      .catch(function (err) {
        console.warn('[Sync] Error:', err);
        setSyncProgress(null);
        isSyncing = false;
        updateStatusUI();
        if (btn) btn.textContent = '🔄 Sync Now (ابھی سنک کریں)';
      });
  }

  function replayFormQueue(items, freshCsrf, isAuthenticated) {
    if (!items.length) return Promise.resolve({ synced: 0, failed: 0 });
    if (!isAuthenticated) {
      return Promise.resolve({ synced: 0, failed: 0 });
    }

    var synced = 0, failed = 0, idx = 0;
    var chain = Promise.resolve();

    items.forEach(function (item) {
      chain = chain.then(function () {
        idx++;
        return getFilesForEntry(item.uuid).then(function (blobs) {
          var fileInfo = blobs.length ? (' (+ ' + blobs.length + ' files)') : '';
          setSyncProgress('🔄 Syncing ' + idx + ' / ' + items.length + ': ' + (item.title || '') + fileInfo);

          var fd = new FormData();
          (item.form_entries || []).forEach(function (pair) {
            if (pair[0] === '_csrf' || pair[0] === 'csrf') {
              fd.append(pair[0], freshCsrf);
            } else {
              fd.append(pair[0], pair[1]);
            }
          });
          if (!fd.has('_csrf') && !fd.has('csrf') && freshCsrf) fd.append('_csrf', freshCsrf);
          fd.append('offline_uuid', item.uuid);
          fd.append('device_id', item.device_id || getDeviceId());

          var attUuids = [];
          blobs.forEach(function (b) {
            fd.append(b.field_name, b.blob, b.filename);
            attUuids.push(b.att_uuid);
          });

          var loc = item.location || currentLocation;
          var headers = {
            'X-Offline-Sync': '1',
            'X-Offline-UUID': item.uuid,
            'X-Device-ID': item.device_id || getDeviceId(),
            'X-Offline-Time': item.created_at || ''
          };
          if (attUuids.length) headers['X-Attachment-UUIDs'] = attUuids.join(',');
          if (loc) {
            headers['X-Geo-Lat'] = String(loc.latitude);
            headers['X-Geo-Lng'] = String(loc.longitude);
          }

          return fetch(item.action, {
            method: 'POST',
            headers: headers,
            body: fd,
            credentials: 'include'
          })
          .then(function (r) {
            if (r.status === 401) throw new Error('Session expired - sign in required');
            if (r.status === 403) throw new Error('Permission denied for this module');
            return r.text().then(function (txt) {
              try { return JSON.parse(txt); } catch (e) { return { status: r.ok ? 'processed' : 'failed' }; }
            });
          })
          .then(function (res) {
            if (res.status === 'processed' || res.status === 'duplicate') {
              synced++;
              return deleteFilesForEntry(item.uuid).then(function () { return dbDelete(item.uuid); });
            } else {
              failed++;
              item.sync_status = 'failed';
              item.error_msg = res.message || 'Conflict detected';
              item.retry_count = (item.retry_count || 0) + 1;
              return dbPut(item);
            }
          })
          .catch(function (err) {
            failed++;
            item.sync_status = 'failed';
            item.error_msg = err.message;
            item.retry_count = (item.retry_count || 0) + 1;
            return dbPut(item);
          });
        });
      });
    });

    return chain.then(function () { return { synced: synced, failed: failed }; });
  }

  function syncApiBatch(items, csrf) {
    if (!items.length) return Promise.resolve({ synced: 0, failed: 0 });
    var prepared = items.map(function (item) {
      if (!item.location && currentLocation) item.location = currentLocation;
      return item;
    });

    return fetch('index.php?r=api/offline-sync', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-Offline-Sync': '1',
        'X-CSRF-Token': csrf || ''
      },
      body: JSON.stringify({
        device_id: getDeviceId(),
        device_name: (navigator.userAgent.substring(0, 100)),
        platform: navigator.platform || 'Web',
        entries: prepared
      }),
      credentials: 'include'
    })
    .then(function (r) { return r.json(); })
    .then(function (resData) {
      var synced = 0;
      if (resData && resData.synced_ids) {
        synced = resData.synced_ids.length;
        return Promise.all(resData.synced_ids.map(function (uuid) {
          return deleteFilesForEntry(uuid).then(function () { return dbDelete(uuid); });
        })).then(function () { return { synced: synced, failed: (resData.errors || []).length }; });
      }
      return { synced: 0, failed: items.length };
    })
    .catch(function () { return { synced: 0, failed: items.length }; });
  }

  function finishSync(syncedCount, failCount) {
    setSyncProgress(null);
    isSyncing = false;
    var btn = document.getElementById('btn-sync-now');
    if (btn) btn.textContent = '🔄 Sync Now (ابھی سنک کریں)';
    updateStatusUI();
    renderManagerList();
    if (syncedCount > 0) {
      showToast('🎉 ' + syncedCount + ' ریکارڈز سنک ہو گئے! صفحہ تازہ ہو رہا ہے…');
      syncMasterData();
      // Auto-refresh after 2.5 s so user sees fresh server data immediately
      setTimeout(function () {
        if (document.visibilityState === 'visible') {
          window.location.reload();
        }
      }, 2500);
    } else if (failCount > 0) {
      showToast('⚠️ ' + failCount + ' ریکارڈز میں کنفلکٹ یا ایرر ہے — آف لائن اسٹیٹس ڈیش بورڈ دیکھیں۔');
    }
  }

  // -------------------------------------------------------------
  // 10. Status Dashboard & Pad Modals
  // -------------------------------------------------------------
  function openManager() {
    var modal = document.getElementById('offline-manager-modal');
    if (modal) { modal.style.display = 'flex'; renderManagerList(); }
  }
  function closeManager() {
    var modal = document.getElementById('offline-manager-modal');
    if (modal) modal.style.display = 'none';
  }

  function renderManagerList() {
    var listEl = document.getElementById('offline-manager-list');
    var statsEl = document.getElementById('offline-dashboard-stats');
    if (!listEl) return;

    dbGetAll().then(function (entries) {
      var pending = entries.filter(function (x) { return x.sync_status !== 'failed' && x.sync_status !== 'synced'; });
      var failed = entries.filter(function (x) { return x.sync_status === 'failed'; });

      if (statsEl) {
        statsEl.innerHTML =
          '<div><div style="font-size:11px;color:#64748b;">Pending Sync</div><strong style="font-size:16px;color:#d97706;">' + pending.length + '</strong></div>' +
          '<div><div style="font-size:11px;color:#64748b;">Sync Failed</div><strong style="font-size:16px;color:#dc2626;">' + failed.length + '</strong></div>' +
          '<div><div style="font-size:11px;color:#64748b;">Last Sync</div><strong style="font-size:11px;color:#0e5a34;">' + (lastSyncTime || 'Never') + '</strong></div>';
      }

      if (entries.length === 0) {
        listEl.innerHTML = '<div style="text-align:center;padding:30px 10px;color:#64748b;"><div style="font-size:36px;margin-bottom:8px;">✅</div><div style="font-weight:600;color:#0e5a34;">تمام ڈیٹا آن لائن سنک ہے!</div></div>';
        return;
      }

      var html = '<div style="display:flex;flex-direction:column;gap:10px;">';
      entries.forEach(function (e) {
        var isFailed = e.sync_status === 'failed';
        var badgeBg = isFailed ? '#fee2e2' : '#fef3c7';
        var badgeCol = isFailed ? '#b91c1c' : '#b45309';
        var badgeTxt = isFailed ? 'Sync Failed' : 'Pending Sync';
        var attBadge = (e.attachments && e.attachments.length)
          ? '<span style="background:#e0f2fe;color:#0369a1;font-size:10px;padding:2px 6px;border-radius:4px;margin-left:6px;">📎 ' + e.attachments.length + ' file(s)</span>'
          : '';

        html +=
          '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:12px;background:#f8fafc;">' +
          '  <div style="display:flex;justify-content:space-between;align-items:flex-start;">' +
          '    <div><span style="background:' + badgeBg + ';color:' + badgeCol + ';font-size:10px;font-weight:bold;padding:2px 6px;border-radius:4px;">' + badgeTxt + '</span>' + attBadge +
          '    <strong style="display:block;font-size:13px;margin-top:4px;color:#1e293b;">' + escapeHtml(e.title) + '</strong></div>' +
          '    <button onclick="OfflineSync.deleteItem(\'' + e.uuid + '\')" style="background:none;border:none;color:#ef4444;font-size:18px;cursor:pointer;">&times;</button>' +
          '  </div>' +
          (e.error_msg ? '<div style="font-size:11px;color:#b91c1c;margin-top:4px;">⚠️ ' + escapeHtml(e.error_msg) + '</div>' : '') +
          '  <div style="display:flex;justify-content:space-between;margin-top:6px;font-size:11px;color:#64748b;">' +
          '    <span>🕒 ' + new Date(e.created_at).toLocaleTimeString() + '</span>' +
          '    <span>' + (e.location ? '📍 GPS Ready' : '⏳ GPS Pending') + '</span>' +
          '  </div>' +
          '</div>';
      });
      html += '</div>';
      listEl.innerHTML = html;
    });
  }

  function deleteItem(uuid) {
    if (confirm('کیا آپ واقعی اس غیر سنک شدہ ریکارڈ اور اس کی فائلز کو حذف کرنا چاہتے ہیں؟')) {
      deleteFilesForEntry(uuid).then(function () {
        return dbDelete(uuid);
      }).then(function () { updateStatusUI(); renderManagerList(); });
    }
  }

  function openPad() {
    var modal = document.getElementById('offline-pad-modal');
    if (modal) { modal.style.display = 'flex'; switchTab('collection'); }
  }
  function closePad() {
    var modal = document.getElementById('offline-pad-modal');
    if (modal) modal.style.display = 'none';
  }

  function switchTab(tabKey) {
    document.querySelectorAll('.pad-tab').forEach(function (t) {
      t.classList.toggle('active', t.getAttribute('data-tab') === tabKey);
    });
    var container = document.getElementById('pad-tab-content');
    if (!container) return;

    getMasterData().then(function (master) {
      master = master || { products: [], customers: [], salesmen: [] };
      var custOptions = '<option value="">-- گاہک منتخب کریں --</option>' +
        master.customers.map(function (c) { return '<option value="' + c.id + '">' + escapeHtml(c.name) + '</option>'; }).join('');
      var smOptions = '<option value="">-- سیلزمین منتخب کریں --</option>' +
        master.salesmen.map(function (s) { return '<option value="' + s.id + '">' + escapeHtml(s.name) + '</option>'; }).join('');
      var prodOptions = '<option value="">-- پراڈکٹ منتخب کریں --</option>' +
        master.products.filter(function (p) { return p.kind === 'finished'; }).map(function (p) {
          return '<option value="' + p.id + '" data-price="' + (p.sale_price || 0) + '">' + escapeHtml(p.name) + ' (Rs ' + p.sale_price + ')</option>';
        }).join('');

      if (tabKey === 'collection') {
        container.innerHTML = '<form onsubmit="OfflineSync.submitPadForm(event, \'collection\')">' +
          '<div class="pad-field"><label>گاہک *</label><select name="customer_id" required>' + custOptions + '</select></div>' +
          '<div class="pad-field"><label>رقم (روپے) *</label><input type="number" step="0.01" name="amount" required></div>' +
          '<div class="pad-field"><label>سیلزمین</label><select name="salesman_id">' + smOptions + '</select></div>' +
          '<div class="pad-field"><label>ریمارکس</label><textarea name="notes" rows="2"></textarea></div>' +
          '<button type="submit" style="width:100%;padding:12px;background:#0e5a34;color:#fff;border:none;border-radius:10px;font-weight:bold;cursor:pointer;">💾 آف لائن محفوظ کریں</button></form>';
      } else if (tabKey === 'sale') {
        container.innerHTML = '<form onsubmit="OfflineSync.submitPadForm(event, \'sales_invoice\')">' +
          '<div class="pad-field"><label>گاہک *</label><select name="customer_id" required>' + custOptions + '</select></div>' +
          '<div class="pad-field"><label>پراڈکٹ *</label><select name="product_id" onchange="OfflineSync.onPadProductChange(this)" required>' + prodOptions + '</select></div>' +
          '<div style="display:flex;gap:10px;"><div class="pad-field" style="flex:1;"><label>تعداد *</label><input type="number" name="qty" id="pad-qty" value="1" min="1" required oninput="OfflineSync.calcSale()"></div>' +
          '<div class="pad-field" style="flex:1;"><label>ریٹ *</label><input type="number" step="0.01" name="rate" id="pad-rate" required oninput="OfflineSync.calcSale()"></div></div>' +
          '<div class="pad-field"><label>کل رقم</label><input type="number" step="0.01" name="total" id="pad-total" readonly style="background:#f1f5f9;font-weight:bold;"></div>' +
          '<button type="submit" style="width:100%;padding:12px;background:#0e5a34;color:#fff;border:none;border-radius:10px;font-weight:bold;cursor:pointer;">💾 سیل محفوظ کریں</button></form>';
      } else if (tabKey === 'expense') {
        container.innerHTML = '<form onsubmit="OfflineSync.submitPadForm(event, \'expense\')">' +
          '<div class="pad-field"><label>کیٹیگری *</label><select name="category" required><option value="Fuel / Petrol">پٹرول / ڈیزل</option><option value="Food / Tea">کھانا / چائے</option><option value="Vehicle Repair">گاڑی مرمت</option><option value="Other">دیگر</option></select></div>' +
          '<div class="pad-field"><label>رقم *</label><input type="number" step="0.01" name="amount" required></div>' +
          '<div class="pad-field"><label>تفصیل</label><textarea name="description" rows="2"></textarea></div>' +
          '<button type="submit" style="width:100%;padding:12px;background:#0e5a34;color:#fff;border:none;border-radius:10px;font-weight:bold;cursor:pointer;">💾 خرچہ محفوظ کریں</button></form>';
      } else if (tabKey === 'attendance') {
        container.innerHTML = '<form onsubmit="OfflineSync.submitPadForm(event, \'attendance\')">' +
          '<div class="pad-field"><label>سیلزمین *</label><select name="salesman_id">' + smOptions + '</select></div>' +
          '<div class="pad-field"><label>مقام / دکان *</label><input name="location_name" required></div>' +
          '<button type="submit" style="width:100%;padding:12px;background:#0e5a34;color:#fff;border:none;border-radius:10px;font-weight:bold;cursor:pointer;">📍 حاضری محفوظ کریں</button></form>';
      } else if (tabKey === 'customer') {
        container.innerHTML = '<form onsubmit="OfflineSync.submitPadForm(event, \'customer\')">' +
          '<div class="pad-field"><label>نام *</label><input name="name" required></div>' +
          '<div class="pad-field"><label>فون</label><input type="tel" name="phone"></div>' +
          '<div class="pad-field"><label>پتہ</label><input name="address"></div>' +
          '<button type="submit" style="width:100%;padding:12px;background:#0e5a34;color:#fff;border:none;border-radius:10px;font-weight:bold;cursor:pointer;">👥 گاہک محفوظ کریں</button></form>';
      }
    });
  }

  function onPadProductChange(sel) {
    var opt = sel.selectedOptions[0];
    if (opt) {
      var rateInp = document.getElementById('pad-rate');
      if (rateInp) rateInp.value = opt.getAttribute('data-price') || 0;
      calcSale();
    }
  }
  function calcSale() {
    var q = parseFloat(document.getElementById('pad-qty')?.value) || 0;
    var r = parseFloat(document.getElementById('pad-rate')?.value) || 0;
    var t = document.getElementById('pad-total');
    if (t) t.value = (q * r).toFixed(2);
  }
  function submitPadForm(e, type) {
    e.preventDefault();
    var fd = new FormData(e.target);
    var payload = {};
    fd.forEach(function (v, k) { payload[k] = v; });
    saveOfflineEntry({ type: type, title: type + ' (Offline)', payload: payload }).then(function () {
      showToast('✅ اندراج محفوظ ہو گیا!');
      e.target.reset();
    });
  }

  function showToast(msg) {
    var toast = document.createElement('div');
    toast.style.cssText = 'position:fixed;top:20px;left:50%;transform:translateX(-50%);background:#0e5a34;color:#fff;padding:12px 20px;border-radius:30px;box-shadow:0 8px 25px rgba(0,0,0,0.3);z-index:100002;font-size:14px;font-weight:600;max-width:90%;border:1px solid #e7c95a;';
    toast.textContent = msg;
    document.body.appendChild(toast);
    setTimeout(function () { toast.remove(); }, 3800);
  }

  function escapeHtml(s) {
    var d = document.createElement('div');
    d.textContent = String(s || '');
    return d.innerHTML;
  }

  function startHeartbeat() {
    if (syncInterval) clearInterval(syncInterval);

    // Ping with 2.5 s timeout to detect Lie-Fi quickly
    function pingServer() {
      var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
      var timer = controller ? setTimeout(function () { controller.abort(); }, 2500) : null;
      var opts = controller ? { signal: controller.signal } : {};
      fetch('index.php?r=api/ping', opts)
        .then(function (r) { if (timer) clearTimeout(timer); return r.json(); })
        .then(function (d) {
          if (d && d.status === 'ok') {
            revalidateOnlineSession(d);
            if (!isOnline) { isOnline = true; triggerSync(); }
            else {
              dbGetAll().then(function (items) {
                var p = items.filter(function (x) { return x.sync_status === 'pending'; });
                if (p.length > 0 && !isSyncing) triggerSync();
              });
            }
          }
        })
        .catch(function () { if (timer) clearTimeout(timer); if (isOnline) { isOnline = false; updateStatusUI(); } });
    }

    syncInterval = setInterval(function () {
      if (navigator.onLine) {
        pingServer();
        // If we have pending records, schedule an extra fast check at 6 s
        dbGetAll().then(function (items) {
          var hasPending = items.some(function (x) { return x.sync_status === 'pending'; });
          if (hasPending && !isSyncing) {
            setTimeout(function () { if (navigator.onLine && !isSyncing) pingServer(); }, 6000);
          }
        });
      } else {
        if (isOnline) { isOnline = false; updateStatusUI(); }
      }
    }, 10000);
  }

  window.OfflineSync = {
    triggerInstall: triggerInstall,
    openManager: openManager,
    closeManager: closeManager,
    openPad: openPad,
    closePad: closePad,
    switchTab: switchTab,
    onPadProductChange: onPadProductChange,
    calcSale: calcSale,
    submitPadForm: submitPadForm,
    deleteItem: deleteItem,
    triggerSync: triggerSync,
    getLiveLocation: getLiveLocation,
    saveOfflineEntry: saveOfflineEntry,
    getPendingEntries: dbGetAll,
    saveMasterData: saveMasterData,
    getMasterData: getMasterData,
    getDeviceId: getDeviceId,
    saveFileBlob: saveFileBlob,
    getFilesForEntry: getFilesForEntry
  };

  window.addEventListener('online', function () { isOnline = true; updateStatusUI(); triggerSync(); syncMasterData(); });
  window.addEventListener('offline', function () { isOnline = false; updateStatusUI(); });
  window.addEventListener('focus', function () { if (navigator.onLine) triggerSync(); });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && navigator.onLine) triggerSync();
  });

  function start() {
    requestPersistentStorage();
    getDeviceId();
    initServiceWorker();
    initInstallPrompt();
    injectUI();
    initOfflineLogin();
    initFormInterception();
    startHeartbeat();
    if (navigator.onLine && isAuthenticatedPage()) {
      syncMasterData();
      triggerSync();
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();

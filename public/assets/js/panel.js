/**
 * Hotel Media — کامپوننت‌های رفتاری پنل (v1.6.0)
 *
 * یک‌جا، به‌جای تعریف هفت‌بارهٔ showToast در نماها و ~۳۰ تا confirm()
 * بومی. همه چیز روی window.HM منتشر می‌شود؛ نام‌های قدیمی
 * (window.showToast، window.confirmDialog) پوشش سازگاری دارند.
 *
 * بدون وابستگی، ES5، بدون درخواست شبکه.
 */
(function () {
  'use strict';

  var HM = window.HM = window.HM || {};

  /* ── ۱) تم ─────────────────────────────────────────────────────────
     مقدار اولیه را سرور از کوکی می‌خواند (head.php) تا فلشِ تم نباشد؛
     اینجا فقط تغییر و ماندگاری. */
  HM.theme = {
    current: function () {
      return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    },
    set: function (theme) {
      theme = theme === 'dark' ? 'dark' : 'light';
      var root = document.documentElement;
      root.setAttribute('data-theme', theme);
      root.classList.toggle('dark', theme === 'dark');
      document.body.classList.toggle('dark', theme === 'dark');
      try {
        document.cookie = 'hm_theme=' + theme + ';path=/;max-age=31536000;SameSite=Lax';
      } catch (e) {}
      document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
        var ic = btn.querySelector('i');
        if (ic) ic.className = theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
        btn.setAttribute('aria-label', theme === 'dark' ? 'تم روشن' : 'تم تیره');
      });
    },
    toggle: function () { HM.theme.set(HM.theme.current() === 'dark' ? 'light' : 'dark'); }
  };

  /* ── ۲) توست ───────────────────────────────────────────────────────
     استاندارد: ۴ ثانیه؛ ۶ ثانیه وقتی کنش دارد؛ خطا هرگز خودکار نمی‌رود. */
  function toastHost() {
    var host = document.querySelector('.hm-toasts');
    if (!host) {
      host = document.createElement('div');
      host.className = 'hm-toasts';
      host.setAttribute('role', 'status');
      host.setAttribute('aria-live', 'polite');
      document.body.appendChild(host);
    }
    return host;
  }

  var ICON = { success: 'check-circle', error: 'circle-xmark', warning: 'triangle-exclamation', info: 'circle-info' };

  HM.toast = function (type, msg, opts) {
    opts = opts || {};
    if (['success', 'error', 'warning', 'info'].indexOf(type) === -1) {
      var t = type; type = 'success'; msg = t;
    }
    var el = document.createElement('div');
    el.className = 'hm-toast ' + type;

    var icon = document.createElement('i');
    icon.className = 'fas fa-' + (ICON[type] || ICON.info);
    el.appendChild(icon);

    var text = document.createElement('span');
    text.textContent = msg == null ? '' : String(msg);
    el.appendChild(text);

    if (opts.action && opts.onAction) {
      var act = document.createElement('button');
      act.type = 'button';
      act.className = 'act';
      act.textContent = opts.action;
      act.addEventListener('click', function () { opts.onAction(); dismiss(); });
      el.appendChild(act);
    }

    var closed = false;
    function dismiss() {
      if (closed) return;
      closed = true;
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 200);
    }

    toastHost().appendChild(el);

    /* فقط یک خطا هم‌زمان؟ استاندارد می‌گوید حداکثر یکی؛ خطاها صف می‌شوند
       ولی ۴ ثانیه‌ای‌ها جای قبلی را می‌گیرند تا انبوه نشود. */
    var host = toastHost();
    while (host.children.length > 3) host.removeChild(host.firstChild);

    if (type !== 'error') {
      setTimeout(dismiss, opts.action ? 6000 : 4000);
    }
    return { close: dismiss };
  };

  /* پوشش سازگاری: نماهای قدیمی window.showToast با هر دو ترتیب صدا می‌زنند. */
  window.showToast = function (a, b) {
    var TYPES = ['success', 'error', 'warning', 'info'];
    if (TYPES.indexOf(a) !== -1) return HM.toast(a, b);
    return HM.toast(TYPES.indexOf(b) !== -1 ? b : 'success', a);
  };

  /* ── ۳) مودال با تلهٔ فوکوس ────────────────────────────────────────
     [data-modal="target-id"] روی لایهٔ ماسک؛ [data-modal-open="#id"] و
     [data-modal-close]. نماهای قدیمی که دستی .hidden را عوض می‌کنند
     همچنان کار می‌کنند — این فقط بهبود تدریجی است. */
  var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
  var openModal = null;
  var lastTrigger = null;

  function focusables(root) {
    return Array.prototype.filter.call(root.querySelectorAll(FOCUSABLE), function (el) {
      return el.offsetParent !== null;
    });
  }

  HM.modal = {
    open: function (target) {
      var el = typeof target === 'string' ? document.querySelector(target) : target;
      if (!el) return;
      lastTrigger = document.activeElement;
      el.hidden = false;
      el.classList.remove('hidden');
      el.setAttribute('aria-hidden', 'false');
      el.setAttribute('role', el.getAttribute('role') || 'dialog');
      el.setAttribute('aria-modal', 'true');
      openModal = el;
      var first = focusables(el)[0];
      if (first) first.focus();
    },
    close: function (target) {
      var el = typeof target === 'string' ? document.querySelector(target) : (target || openModal);
      if (!el) return;
      el.hidden = true;
      el.classList.add('hidden');
      el.setAttribute('aria-hidden', 'true');
      if (openModal === el) openModal = null;
      if (lastTrigger && lastTrigger.focus) { try { lastTrigger.focus(); } catch (e) {} }
      lastTrigger = null;
    }
  };

  /* ── ۴) دیالوگ تأیید ──────────────────────────────────────────────
     [data-confirm="متن"] [data-confirm-name="نام"] [data-confirm-ok="حذف"]
     دکمهٔ «انصراف» فوکوس پیش‌فرض دارد تا Enter تصادفی چیزی را پاک نکند. */
  HM.confirm = function (o) {
    o = o || {};
    return new Promise(function (resolve) {
      var ov = document.createElement('div');
      ov.className = 'confirm-ov';
      ov.setAttribute('role', 'alertdialog');
      ov.setAttribute('aria-modal', 'true');

      var box = document.createElement('div');
      box.className = 'confirm-box';
      var h = document.createElement('h3');
      h.textContent = o.title || 'مطمئن هستید؟';
      var p = document.createElement('p');
      p.textContent = o.text || '';
      var row = document.createElement('div');
      row.className = 'row';
      var ok = document.createElement('button');
      ok.type = 'button';
      ok.className = o.danger === false ? 'btn btn-primary' : 'btn btn-danger';
      ok.textContent = o.ok || 'حذف';
      var no = document.createElement('button');
      no.type = 'button';
      no.className = 'btn btn-ghost';
      no.textContent = o.cancel || 'انصراف';
      row.appendChild(ok); row.appendChild(no);
      box.appendChild(h); box.appendChild(p); box.appendChild(row);
      ov.appendChild(box);
      document.body.appendChild(ov);

      function done(v) {
        document.removeEventListener('keydown', key);
        ov.remove();
        resolve(v);
      }
      function key(e) {
        if (e.key === 'Escape') done(false);
        if (e.key === 'Tab') {
          var f = [ok, no];
          if (document.activeElement === ok) { e.preventDefault(); no.focus(); }
          else { e.preventDefault(); ok.focus(); }
        }
      }
      ok.addEventListener('click', function () { done(true); });
      no.addEventListener('click', function () { done(false); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', key);
      no.focus();
    });
  };
  window.confirmDialog = HM.confirm;

  /* ── ۵) بازرسی عمومی صفحه ───────────────────────────────────────── */
  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }

  ready(function () {
    /* تم */
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.addEventListener('click', HM.theme.toggle);
    });
    HM.theme.set(HM.theme.current());

    /* لینک فعال منو برای صفحه‌خوان‌ها مشخص شود (L2) */
    document.querySelectorAll('.sidebar-link.active').forEach(function (a) {
      a.setAttribute('aria-current', 'page');
    });

    /* مودال‌ها */
    document.addEventListener('click', function (e) {
      var t = e.target.closest && e.target.closest('[data-modal-open]');
      if (t) { e.preventDefault(); HM.modal.open(t.getAttribute('data-modal-open')); return; }
      var c = e.target.closest && e.target.closest('[data-modal-close]');
      if (c) { e.preventDefault(); HM.modal.close(c.closest('[data-modal]') || openModal); }
    });

    /* Esc: بالاترین لایه بسته شود */
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      if (openModal) { e.preventDefault(); HM.modal.close(openModal); return; }
      var dd = document.querySelector('.lang-menu.is-open');
      if (dd) dd.classList.remove('is-open');
    });

    /* تلهٔ فوکوس */
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Tab' || !openModal) return;
      var list = focusables(openModal);
      if (!list.length) return;
      var first = list[0], last = list[list.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });

    /* تأیید سراسری: capture تا پیش از handlerهای فرم اجرا شود */
    document.addEventListener('click', function (e) {
      var el = e.target.closest && e.target.closest('[data-confirm]');
      if (!el || el.dataset.confirmed === '1') return;
      e.preventDefault();
      e.stopPropagation();
      var name = el.dataset.confirmName;
      HM.confirm({
        title: name ? ('«' + name + '» ' + (el.dataset.confirmOk || 'حذف') + ' شود؟') : el.dataset.confirm,
        text: name ? el.dataset.confirm : '',
        ok: el.dataset.confirmOk || 'حذف'
      }).then(function (yes) {
        if (!yes) return;
        el.dataset.confirmed = '1';
        if (el.tagName === 'A' || el.type === 'submit' || el.tagName === 'BUTTON') el.click();
        else if (el.form) el.form.submit();
      });
    }, true);

    /* منوی موبایل */
    var btn = document.getElementById('menu-btn');
    var sb = document.getElementById('sidebar');
    var bd = document.getElementById('menu-backdrop');
    if (btn && sb) {
      var set = function (open) {
        sb.classList.toggle('open', open);
        if (bd) bd.classList.toggle('on', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      };
      btn.addEventListener('click', function () { set(!sb.classList.contains('open')); });
      if (bd) bd.addEventListener('click', function () { set(false); });
      sb.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('a')) set(false);
      });
    }

    /* منوی زبان */
    var langWrap = document.getElementById('lang-menu-wrap');
    var langDd = document.getElementById('lang-dropdown');
    if (langWrap && langDd) {
      langWrap.querySelector('button').addEventListener('click', function () {
        langDd.classList.toggle('is-open');
      });
      document.addEventListener('click', function (e) {
        if (!langWrap.contains(e.target)) langDd.classList.remove('is-open');
      });
    }

    /* پیام فلش پس از ۴ ثانیه */
    setTimeout(function () {
      var f = document.getElementById('flash-msg');
      if (f) f.remove();
    }, 4000);

    /* دابل‌کلیک فرم: دکمه‌های ثبت غیرفعال می‌شوند */
    document.addEventListener('submit', function (e) {
      var f = e.target;
      setTimeout(function () {
        if (e.defaultPrevented || !f || f.dataset.noLock) return;
        f.querySelectorAll('button[type=submit],button:not([type]),input[type=submit]').forEach(function (b) { b.disabled = true; });
        setTimeout(function () {
          f.querySelectorAll('button,input[type=submit]').forEach(function (b) { b.disabled = false; });
        }, 8000);
      }, 0);
    });
  });

  /* ── ۶) درخواست شبکه با خطای خوانا ──────────────────────────────── */
  HM.fetch = function (url, opts) {
    opts = opts || {};
    var headers = Object.assign({ 'Accept': 'application/json' }, opts.headers || {});
    var meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) headers['X-CSRF-Token'] = meta.getAttribute('content');
    var init = { method: opts.method || 'GET', headers: headers, credentials: 'same-origin' };
    if (opts.body !== undefined) {
      if (typeof opts.body === 'string') init.body = opts.body;
      else { headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opts.body); }
    }
    return fetch(url, init).then(function (r) {
      return r.text().then(function (txt) {
        var data = null;
        try { data = txt ? JSON.parse(txt) : null; } catch (e) {}
        if (!r.ok) {
          var msg = (data && (data.message || data.error)) || ('خطای سرور (' + r.status + ')');
          if (!opts.silent) HM.toast('error', msg);
          throw new Error(msg);
        }
        return data;
      });
    }).catch(function (err) {
      if (!opts.silent && err instanceof TypeError) HM.toast('error', 'ارتباط با سرور برقرار نشد.');
      throw err;
    });
  };

  /* ── ۷) ارقام فارسی ─────────────────────────────────────────────── */
  HM.fa = function (v) {
    return String(v).replace(/[0-9]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; });
  };
})();

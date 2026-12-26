/*! TrackFlow browser SDK. Source: resources/sdk/tracker.js — build with `npm run build:sdk`. */
(function (window, document) {
    'use strict';

    var script = document.currentScript || document.querySelector('script[data-site-id][src*="tracker.js"]');
    var siteId = script && script.getAttribute('data-site-id');
    if (!siteId || (window.TrackFlow && window.TrackFlow.version)) return;

    var VERSION = '1.1.0';
    var API = script.src.replace(/\/tracker\.js.*$/, '') + '/api/v1';
    var CLICK_IDS = ['fbp', 'fbc', 'ttp', 'ttclid', 'gclid', 'gbraid', 'wbraid', 'sc_click_id', 'sc_cookie1'];
    var CLICK_PARAMS = { fbclid: 1, gclid: 1, gbraid: 1, wbraid: 1, ttclid: 1, ScCid: 1 };
    var MAX_ATTEMPTS = 5;
    var MAX_HELD = 50;

    var config = null; // Settings from the dashboard; nothing is sent until they arrive.
    var local = {}; // setConfig() overrides
    var user = {};
    var outbox = []; // { event, attempts }
    var held = []; // waiting for settings or consent
    var flushTimer = null;
    var sending = false;
    var lastPage = null;
    var firedRules = {};
    var observer = null;
    var consent = readConsent();
    var preview = readPreview();
    var banner = null;

    // ---- helpers ----------------------------------------------------------

    function log() {
        if (local.debug && window.console) console.log.apply(console, ['[TrackFlow]'].concat([].slice.call(arguments)));
    }

    function safe(fn) {
        return function () {
            try {
                return fn.apply(this, arguments);
            } catch (e) {
                log('error', e); // Tracking must never break the page.
            }
        };
    }

    function uuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        var bytes = window.crypto ? crypto.getRandomValues(new Uint8Array(16)) : Array.from({ length: 16 }, function () { return (Math.random() * 256) | 0; });
        return Array.from(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    function cookie(name) {
        var match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.$?*|{}()[\]\\/+^]/g, '\\$&') + '=([^;]*)'));
        if (!match) return null;
        try { return decodeURIComponent(match[1]); } catch (e) { return match[1]; }
    }

    function setCookie(name, value, days) {
        var base = name + '=' + encodeURIComponent(value) + '; path=/; max-age=' + days * 86400 + '; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
        // Widest domain the browser accepts, so subdomains share it.
        var parts = location.hostname.split('.');
        for (var i = 2; i <= parts.length && !/^[\d.]+$/.test(location.hostname); i++) {
            document.cookie = base + '; domain=.' + parts.slice(-i).join('.');
            if (cookie(name) === value) return;
        }
        document.cookie = base;
    }

    function clearCookie(name) {
        var parts = location.hostname.split('.');
        document.cookie = name + '=; path=/; max-age=0';
        for (var i = 2; i <= parts.length; i++) document.cookie = name + '=; path=/; max-age=0; domain=.' + parts.slice(-i).join('.');
    }

    function compact(object) {
        var out = {};
        Object.keys(object).forEach(function (key) {
            var v = object[key];
            if (v !== null && v !== undefined && v !== '' && !(typeof v === 'object' && !Array.isArray(v) && !Object.keys(v).length)) out[key] = v;
        });
        return out;
    }

    function setting(name) {
        // Healthcare privacy mode cannot be loosened from the page.
        return local[name] !== undefined && !strict() ? local[name] : config && config.auto[name];
    }

    // ---- privacy ----------------------------------------------------------

    function strict() {
        return (config && config.privacy && config.privacy.strict) || null;
    }

    function decode(text) {
        try { text = decodeURIComponent(text); } catch (e) { /* keep as it is */ }
        return text.toLowerCase();
    }

    /** Same rules as PrivacyPolicy::urlMatches() on the server. */
    function matchesPattern(url, type, pattern) {
        pattern = decode(pattern.trim());
        if (!pattern) return false;
        var full = decode(url.split('#')[0]).replace(/^(https?:\/\/[^/?]+)(?=\?|$)/, '$1/');
        var query = full.replace(/^https?:\/\/[^/]+/, '');
        var all = [full, query, query.split('?')[0]];
        var slash = function (v) { return v.length > 1 ? v.replace(/\/+$/, '') : v; };
        if (type === 'exact') return all.map(slash).indexOf(slash(pattern)) !== -1;
        if (type === 'prefix') return query.indexOf(pattern) === 0 || full.indexOf(pattern) === 0;
        if (type === 'contains') return full.indexOf(pattern) !== -1;
        if (type !== 'wildcard') return false;
        var regex = new RegExp('^' + pattern.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '[\\s\\S]*') + '$');
        return all.some(function (v) { return regex.test(v); });
    }

    function excluded(url) {
        return !!url && ((config.privacy && config.privacy.exclude) || []).some(function (rule) { return matchesPattern(url, rule[0], rule[1]); });
    }

    /** Leaves out what healthcare mode forbids, so it never leaves the browser. */
    function restrict(item) {
        var rules = strict();
        var parts = item.event_source_url.match(/^(https?:\/\/[^/?]+)([^?]*)/) || ['', '', ''];
        var allowed = rules.paths.some(function (path) { return matchesPattern(item.event_source_url, path.indexOf('*') === -1 ? 'exact' : 'wildcard', path); });
        item.event_source_url = parts[1] + (allowed ? parts[2] || '/' : '/');
        item.custom_data = pick(item.custom_data, rules.keys);
        item.context = pick(item.context, ['rule_id', 'sdk_version']);
    }

    function pick(object, keys) {
        var out = {};
        (keys || []).forEach(function (key) { if (object[key] !== undefined) out[key] = object[key]; });
        return out;
    }

    // ---- consent ----------------------------------------------------------

    function readConsent() {
        var saved = null;
        try { saved = JSON.parse(cookie('_tf_consent')); } catch (e) { /* none */ }
        return saved && typeof saved === 'object' ? { marketing: saved.m, analytics: saved.a } : {};
    }

    /** 'send', 'hold' (no choice made yet) or 'drop'. */
    function consentState() {
        if (consent.marketing === false) return 'drop';
        if (consent.marketing === true || config.consent_mode !== 'opt_in') return 'send';
        return 'hold';
    }

    function mayStore() {
        return config && config.cookies && consentState() === 'send';
    }

    // ---- identity and attribution -----------------------------------------

    function identifier(name, days) {
        var id = cookie(name);
        if (!mayStore()) return id;
        id = id || uuid();
        setCookie(name, id, days);
        return id;
    }

    function currentTouch() {
        var query = new URLSearchParams(location.search);
        var touch = { utm: {}, ids: {}, t: Date.now() };
        query.forEach(function (value, key) {
            if (/^utm_(source|medium|campaign|term|content|id)$/.test(key) && config.attribution.capture_utm) touch.utm[key.slice(4)] = value.slice(0, 200);
            if (CLICK_PARAMS[key] && config.attribution.capture_click_ids) touch.ids[key] = value.slice(0, 500);
        });
        return Object.keys(touch.utm).length || Object.keys(touch.ids).length ? touch : null;
    }

    function attribution() {
        var days = config.attribution.window_days;
        var saved = null;
        try { saved = JSON.parse(cookie('_tf_attr')); } catch (e) { /* none */ }
        if (saved && Date.now() - saved.t > days * 86400000) saved = null;

        var now = currentTouch();
        if (!now) return saved;
        // Reloading the landing page is not a new touch.
        if (saved && JSON.stringify([saved.utm, saved.ids]) === JSON.stringify([now.utm, now.ids])) return saved;

        var keep = saved && config.attribution.model === 'first_touch'
            ? { utm: Object.keys(saved.utm).length ? saved.utm : now.utm, ids: Object.assign({}, now.ids, saved.ids), t: saved.t }
            : { utm: Object.keys(now.utm).length ? now.utm : (saved || {}).utm || {}, ids: Object.assign({}, (saved || {}).ids, now.ids), t: now.t };
        if (mayStore()) setCookie('_tf_attr', JSON.stringify(keep), days);
        return keep;
    }

    function userData(attr) {
        var ids = (attr && attr.ids) || {};
        return compact(Object.assign({
            fbp: cookie('_fbp'),
            fbc: cookie('_fbc') || (ids.fbclid ? 'fb.1.' + attr.t + '.' + ids.fbclid : null),
            ttp: cookie('_ttp'),
            ttclid: ids.ttclid || cookie('ttclid'),
            gclid: ids.gclid,
            gbraid: ids.gbraid,
            wbraid: ids.wbraid,
            sc_click_id: ids.ScCid,
            sc_cookie1: cookie('_scid')
        }, user));
    }

    // ---- sending ----------------------------------------------------------

    function track(name, data, options) {
        if (typeof name !== 'string' || !name.trim()) return null;
        options = options || {};
        // Captured now, because an SPA may navigate before the event is sent.
        var item = {
            event_name: name.trim(),
            event_id: String(options.event_id || uuid()),
            event_time: Math.floor(Date.now() / 1000),
            event_source_url: location.href.split('#')[0],
            custom_data: compact(Object.assign({}, data)),
            context: compact({
                referrer: document.referrer,
                title: document.title.slice(0, 200),
                language: navigator.language,
                screen: window.screen ? screen.width + 'x' + screen.height : null,
                rule_id: options.rule_id,
                sdk_version: VERSION
            })
        };
        if (item.custom_data.value !== undefined && !item.custom_data.currency && local.currency) item.custom_data.currency = local.currency;
        accept(item);
        return item.event_id;
    }

    /** Why the dashboard settings keep this event from being sent, or null. */
    function refusal(item) {
        if (config.disabled_events.indexOf(item.event_name) !== -1) return 'disabled in dashboard';
        if (strict() && strict().events.indexOf(item.event_name) === -1) return 'not allowed in healthcare privacy mode';
        return excluded(item.event_source_url) ? 'excluded page' : null;
    }

    function accept(item) {
        if (preview && config) return showPreview(item);
        var state = config ? consentState() : 'hold';
        if (state === 'drop') return log('not sent: consent denied', item.event_name);
        if (state === 'hold') {
            if (held.length < MAX_HELD) held.push(item);
            return;
        }
        var refused = refusal(item);
        if (refused) return log('not sent: ' + refused, item.event_name);

        // Identity is read only once consent allows it.
        if (strict()) {
            restrict(item);
            item.user_data = strict().click_ids ? pick(userData(currentTouch()), CLICK_IDS) : {};
        } else {
            var attr = attribution();
            item.user_data = userData(attr);
            if (excluded(item.context.referrer)) delete item.context.referrer;
            item.context = compact(Object.assign(item.context, {
                client_id: identifier('_tf_cid', 390),
                session_id: identifier('_tf_sid', 1 / 48),
                utm: attr && attr.utm
            }));
        }
        if (consent.marketing !== undefined || consent.analytics !== undefined) {
            item.consent = compact({ marketing: consent.marketing, analytics: consent.analytics });
        }

        bridge(item);
        outbox.push({ event: item, attempts: 0 });
        log('queued', item.event_name, item);
        schedule(outbox.length >= 10 ? 0 : 100);
    }

    /** Fires the page's own Meta Pixel with the same event ID, so Meta can deduplicate. */
    function bridge(item) {
        if (!config.meta_pixel_bridge || typeof window.fbq !== 'function') return;
        var standard = /^(PageView|ViewContent|Search|AddToCart|AddToWishlist|InitiateCheckout|AddPaymentInfo|Purchase|Lead|CompleteRegistration|Contact|Subscribe|StartTrial|SubmitApplication|Schedule|FindLocation|CustomizeProduct|Donate)$/;
        safe(window.fbq)(standard.test(item.event_name) ? 'track' : 'trackCustom', item.event_name, item.custom_data, { eventID: item.event_id });
    }

    function schedule(delay) {
        if (flushTimer) clearTimeout(flushTimer);
        flushTimer = setTimeout(flush, delay);
    }

    function flush() {
        flushTimer = null;
        if (sending || !outbox.length) return;
        var batch = outbox.splice(0, 10);
        sending = true;

        post(batch).then(function (response) {
            // 429 and 5xx are temporary. Any other refusal would be refused again.
            if (response.status === 429 || response.status >= 500) throw new Error('HTTP ' + response.status);
            if (!response.ok) response.text().then(function (text) { log('rejected', response.status, text); });
        }).catch(function (error) {
            batch.forEach(function (entry) { entry.attempts++; });
            // Consent may have been withdrawn while the request was running.
            batch = consentState() === 'drop' ? [] : batch.filter(function (entry) { return entry.attempts < MAX_ATTEMPTS; });
            outbox = batch.concat(outbox);
            log('will retry', error.message);
            return batch.length ? Math.min(60000, 1000 * Math.pow(3, batch[0].attempts - 1)) * (1 + Math.random() * 0.3) : 0;
        }).then(function (delay) {
            sending = false;
            if (outbox.length) schedule(delay || 0);
        });
    }

    function body(batch) {
        return JSON.stringify({ site_id: siteId, events: batch.map(function (entry) { return entry.event; }) });
    }

    function post(batch) {
        // text/plain avoids a CORS preflight; keepalive lets it outlive the page.
        return fetch(API + '/collect', { method: 'POST', body: body(batch), headers: { 'Content-Type': 'text/plain' }, credentials: 'omit', keepalive: true, mode: 'cors' });
    }

    function flushOnExit() {
        while (outbox.length && navigator.sendBeacon) {
            var batch = outbox.splice(0, 10);
            if (!navigator.sendBeacon(API + '/collect', new Blob([body(batch)], { type: 'text/plain' }))) {
                outbox = batch.concat(outbox);
                return;
            }
        }
    }

    // ---- automatic tracking -----------------------------------------------

    function onPage() {
        var page = location.pathname + location.search;
        if (page === lastPage) return;
        lastPage = page;
        firedRules = {};
        if (setting('page_view')) track('PageView');
        if (setting('product_view')) productView();
        runRules('page_view', null);
        observeVisible();
        refreshBanner();
    }

    function watchNavigation() {
        ['pushState', 'replaceState'].forEach(function (method) {
            var original = history[method];
            history[method] = function () {
                var result = original.apply(this, arguments);
                setTimeout(safe(function () { if (setting('spa')) onPage(); }), 0); // After the app updates the title.
                return result;
            };
        });
        window.addEventListener('popstate', safe(function () { setTimeout(safe(function () { if (setting('spa')) onPage(); }), 0); }));
    }

    /** Reads structured product data the page already publishes. */
    function productView() {
        var product = null;
        document.querySelectorAll('script[type="application/ld+json"]').forEach(function (node) {
            if (product) return;
            try {
                var json = JSON.parse(node.textContent);
                product = [].concat(json['@graph'] || json).filter(function (x) { return x && [].concat(x['@type']).indexOf('Product') !== -1; })[0] || null;
            } catch (e) { /* not ours to fix */ }
        });
        if (!product) return;
        var offer = [].concat(product.offers || {})[0] || {};
        var id = product.sku || product.productID || product['@id'];
        var price = parseFloat(offer.price || offer.lowPrice);
        track('ViewContent', compact({
            content_name: product.name, content_type: 'product', content_ids: id ? [String(id)] : null,
            value: isNaN(price) ? null : price, currency: offer.priceCurrency
        }));
    }

    function isSensitive(form) {
        return !!form.querySelector('input[type="password"], input[autocomplete^="cc-"], input[autocomplete="one-time-code"]');
    }

    function onSubmit(event) {
        var form = event.target;
        if (!form || form.nodeName !== 'FORM' || form.closest('[data-tf-ignore]')) return;
        runRules('form_submit', form);
        // Which form was sent, never what was typed into it.
        if (setting('forms') && !isSensitive(form)) {
            track('FormSubmit', compact({ form_id: form.id, form_name: form.getAttribute('name') }));
        }
    }

    function onClick(event) {
        var target = event.target && event.target.closest ? event.target : null;
        if (target && target.closest('[data-tf-consent]')) {
            event.preventDefault();
            return api.showConsent();
        }
        if (!target || target.closest('[data-tf-ignore]')) return;

        var tagged = target.closest('[data-tf-event]');
        if (tagged) {
            var data = {};
            [].forEach.call(tagged.attributes, function (attribute) {
                var match = attribute.name.match(/^data-tf-(?!event$|ignore$)(.+)$/);
                if (match) data[match[1].replace(/-/g, '_')] = attribute.value;
            });
            if (data.value !== undefined) data.value = parseFloat(data.value);
            track(tagged.getAttribute('data-tf-event'), data);
        }

        runRules('click', target);

        var button = target.closest('button, a[role="button"], [role="button"], input[type="submit"], input[type="button"]');
        if (button && !tagged && setting('clicks')) {
            track('ButtonClick', compact({ button_id: button.id, button_text: (button.textContent || button.value || '').trim().replace(/\s+/g, ' ').slice(0, 80) }));
        }
    }

    function urlMatches(rule) {
        return [{ operator: rule.url_operator, value: rule.url_value }].concat(rule.url_conditions || []).every(urlCondition);
    }

    function urlCondition(condition) {
        var url = location.href.split('#')[0];
        var path = location.pathname + location.search;
        var value = condition.value || '';
        switch (condition.operator) {
            case 'equals': return url === value || path === value || location.pathname === value;
            case 'contains': return url.indexOf(value) !== -1;
            case 'not_contains': return url.indexOf(value) === -1;
            case 'starts_with': return url.indexOf(value) === 0 || path.indexOf(value) === 0;
            case 'ends_with': return url.slice(-value.length) === value || location.pathname.slice(-value.length) === value;
            default: return true;
        }
    }

    function find(selector, scope) {
        try { return scope.closest ? scope.closest(selector) : scope.querySelector(selector); } catch (e) { log('invalid selector', selector); return null; }
    }

    function runRules(type, target) {
        if (!config) return;
        var stopped = false; // Rules arrive in priority order.
        config.rules.forEach(function (rule) {
            if (stopped || rule.trigger_type !== type || !urlMatches(rule)) return;
            var element = target;
            if (rule.selector) {
                element = target ? find(rule.selector, target) : find(rule.selector, document);
                if (!element) return;
            }
            stopped = !!rule.stop_others;
            fire(rule, element);
        });
    }

    function fire(rule, element) {
        if (rule.once_per_page && firedRules[rule.id]) return;
        firedRules[rule.id] = true;
        var data = {};
        (rule.parameters || []).forEach(function (parameter) {
            var value = read(parameter, element);
            if (value !== null) data[parameter.key] = value;
        });
        if (rule.value !== null && data.value === undefined) data.value = rule.value;
        if (data.value !== undefined) data.value = toNumber(data.value);
        if (data.value !== undefined && rule.currency && !data.currency) data.currency = rule.currency;
        track(rule.event_name, data, { rule_id: rule.id });
    }

    function read(parameter, element) {
        if (parameter.source === 'static') return parameter.value;
        if (parameter.source === 'query') return new URLSearchParams(location.search).get(parameter.value);
        if (parameter.source === 'attribute') {
            // "data-price" reads the matched element; "#product@data-price" reads another one.
            var at = parameter.value.lastIndexOf('@');
            var node = at > 0 ? find(parameter.value.slice(0, at), document) : element;
            var name = parameter.value.slice(at + 1);
            return node && !/^(value|on.*)$/i.test(name) ? node.getAttribute(name) : null;
        }
        var source = find(parameter.value, document);
        // Never read what a visitor typed.
        return source && !/^(INPUT|TEXTAREA|SELECT)$/.test(source.nodeName) && !source.isContentEditable
            ? source.textContent.trim().slice(0, 200) : null;
    }

    /** "$1,299.50" and "1.299,50 €" both become 1299.5. */
    function toNumber(value) {
        if (typeof value === 'number') return value;
        var text = String(value).replace(/[^\d.,-]/g, '');
        var comma = text.lastIndexOf(',');
        var dot = text.lastIndexOf('.');
        if (comma > dot) text = text.length - comma === 4 && dot === -1 ? text.replace(/,/g, '') : text.replace(/\./g, '').replace(',', '.');
        else text = text.replace(/,/g, '');
        var number = parseFloat(text);
        return isNaN(number) ? undefined : number;
    }

    function observeVisible() {
        if (observer) observer.disconnect();
        var rules = config.rules.filter(function (rule) { return rule.trigger_type === 'visible' && urlMatches(rule); });
        if (!rules.length || !window.IntersectionObserver) return;
        observer = new IntersectionObserver(safe(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                observer.unobserve(entry.target);
                var stopped = false;
                rules.forEach(function (rule) {
                    if (stopped || !entry.target.matches(rule.selector)) return;
                    stopped = !!rule.stop_others;
                    fire(rule, entry.target);
                });
            });
        }), { threshold: 0.5 });
        rules.forEach(function (rule) {
            try { document.querySelectorAll(rule.selector).forEach(function (node) { observer.observe(node); }); } catch (e) { log('invalid selector', rule.selector); }
        });
    }

    // ---- consent banner and rule preview ------------------------------------

    var TEXT = {
        en: {
            title: 'Privacy choices', accept: 'Accept', reject: 'Reject', policy: 'Privacy policy', change: 'Privacy choices',
            body: 'With your permission we measure how this website and its ads perform. If you reject, the website works just the same.',
            close: 'Close', granted: 'Your current choice: accepted.', denied: 'Your current choice: rejected.'
        },
        bn: {
            title: 'গোপনীয়তার পছন্দ', accept: 'সম্মতি দিন', reject: 'প্রত্যাখ্যান করুন', policy: 'গোপনীয়তা নীতি', change: 'গোপনীয়তার পছন্দ',
            body: 'আপনার অনুমতি পেলে আমরা এই ওয়েবসাইট ও এর বিজ্ঞাপনের ফলাফল মাপি। প্রত্যাখ্যান করলেও ওয়েবসাইট একইভাবে চলবে।',
            close: 'বন্ধ করুন', granted: 'আপনার বর্তমান পছন্দ: সম্মতি দেওয়া আছে।', denied: 'আপনার বর্তমান পছন্দ: প্রত্যাখ্যান করা আছে।'
        }
    };

    function element(tag, style, text) {
        var node = document.createElement(tag);
        // Set through the DOM, so a strict Content-Security-Policy does not block it.
        Object.keys(style || {}).forEach(function (key) { node.style[key] = style[key]; });
        if (text) node.textContent = text;
        return node;
    }

    // The page's own font is used, so the banner looks at home on any website.
    // Every other inherited property is set here, so the page cannot distort it.
    var CSS = [
        '.tf-box,.tf-change{box-sizing:border-box;pointer-events:auto;font-family:inherit;font-style:normal;font-weight:400;letter-spacing:normal;word-spacing:normal;text-transform:none;text-indent:0;text-shadow:none;white-space:normal;text-align:start;color:#1f2937;background:#fff;border:1px solid #e2e5ea;-webkit-font-smoothing:antialiased}',
        '.tf-box{position:relative;max-width:420px;max-height:calc(100vh - 32px);overflow:auto;padding:20px;border-radius:14px;box-shadow:0 12px 40px rgba(15,23,42,.18);font-size:14px;line-height:1.6;outline:none;animation:tf-in .28s ease-out}',
        '.tf-head{display:flex;align-items:center;gap:10px;margin:0 0 8px;font-size:16px;line-height:1.4;font-weight:600;color:#111827}',
        '.tf-head svg{flex:none;width:20px;height:20px}',
        '.tf-box.tf-closable .tf-head{padding-inline-end:36px}',
        '.tf-text{margin:0;color:#4b5563}',
        '.tf-text a{color:#111827;font-weight:500;text-decoration:underline;text-underline-offset:3px;white-space:nowrap}',
        '.tf-status{margin:10px 0 0;font-size:13px;color:#4b5563}',
        '.tf-row{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px}',
        '.tf-box button,.tf-change{margin:0;font-family:inherit;letter-spacing:normal;text-transform:none;cursor:pointer;-webkit-tap-highlight-color:transparent}',
        '.tf-choice{flex:1 1 120px;min-height:44px;padding:10px 16px;font-size:14px;line-height:1.4;font-weight:600;color:var(--tf-on,#fff);background:var(--tf-accent,#1f2937);border:1px solid rgba(15,23,42,.15);border-radius:10px;transition:filter .15s}',
        '.tf-choice:hover{filter:brightness(1.18)}',
        '.tf-close{position:absolute;top:12px;inset-inline-end:12px;display:flex;align-items:center;justify-content:center;width:36px;height:36px;padding:0;color:#4b5563;background:none;border:0;border-radius:8px}',
        '.tf-close:hover{color:#111827;background:#f3f4f6}',
        '.tf-close svg{width:18px;height:18px}',
        '.tf-change{display:flex;align-items:center;justify-content:center;min-width:40px;height:40px;padding:0 10px;font-size:13px;line-height:1;font-weight:500;border-radius:20px;box-shadow:0 3px 12px rgba(15,23,42,.14)}',
        '.tf-change svg{flex:none;width:18px;height:18px;color:#4b5563}',
        '.tf-label{max-width:0;overflow:hidden;white-space:nowrap;line-height:1.6;opacity:0;transition:max-width .25s ease,opacity .2s ease,margin .25s ease}',
        '.tf-change:focus-visible .tf-label{max-width:220px;margin-inline-start:8px;opacity:1}',
        '@media (hover:hover){.tf-change:hover .tf-label{max-width:220px;margin-inline-start:8px;opacity:1}}',
        '.tf-box button:focus-visible,.tf-text a:focus-visible,.tf-change:focus-visible{outline:2px solid #2563eb;outline-offset:2px}',
        '@keyframes tf-in{from{opacity:0;transform:translateY(12px)}}',
        '@media (max-width:480px){.tf-box{max-width:none;padding:18px}}',
        '@media (prefers-reduced-motion:reduce){.tf-box{animation:none}.tf-label,.tf-choice{transition:none}}',
        '@media print{.tf-box,.tf-change{display:none}}'
    ].join('');

    var ICONS = {
        shield: 'M12 3l7 3v5.5c0 4.4-2.9 7.9-7 9.5-4.1-1.6-7-5.1-7-9.5V6l7-3zM9 12l2.2 2.2L15.2 10',
        close: 'M6 6l12 12M18 6L6 18'
    };

    function icon(name) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        var attributes = { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '1.8', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' };
        Object.keys(attributes).forEach(function (key) { svg.setAttribute(key, attributes[key]); });
        path.setAttribute('d', ICONS[name]);
        svg.appendChild(path);
        return svg;
    }

    /** Constructed sheets work under a strict Content-Security-Policy; <style> is for older browsers. */
    function addStyles(root) {
        try {
            var sheet = new CSSStyleSheet();
            sheet.replaceSync(CSS);
            root.adoptedStyleSheets = [sheet];
        } catch (e) {
            root.appendChild(element('style', {}, CSS));
        }
    }

    /** Optional brand colour for the buttons: <script data-accent="#801b31">. */
    function applyAccent(node) {
        var accent = script.getAttribute('data-accent') || '';
        if (!/^#[\da-f]{6}$/i.test(accent)) return;
        var light = [1, 3, 5].map(function (at) {
            var c = parseInt(accent.substr(at, 2), 16) / 255;
            return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
        });
        var luminance = 0.2126 * light[0] + 0.7152 * light[1] + 0.0722 * light[2];
        node.style.setProperty('--tf-accent', accent);
        node.style.setProperty('--tf-on', luminance > 0.18 ? '#111827' : '#ffffff'); // Whichever is easier to read.
    }

    /** Keeps the banner above the page's own bottom bar, and the small button above any fixed widget. */
    function place() {
        if (!banner) return;
        var height = window.innerHeight;
        var width = document.documentElement.clientWidth;
        var own = banner.root.lastChild.getBoundingClientRect().width;
        var lift = 0;
        [24, 16 + own / 2, 8 + own].forEach(function (x) {
            [height - 3, height - 28, height - 52].forEach(function (y) {
                (document.elementsFromPoint ? document.elementsFromPoint(x, y) : []).forEach(function (node) {
                    for (; node && node !== document.body && node !== banner.host; node = node.parentElement) {
                        var style = getComputedStyle(node);
                        if (style.position !== 'fixed' && !(style.position === 'sticky' && style.bottom !== 'auto')) continue;
                        var box = node.getBoundingClientRect();
                        var bar = box.width >= width / 2 && box.bottom >= height - 2;
                        // Taller things are menus and overlays, not bars.
                        if (box.height < height * 0.4 && (bar || (!banner.dialog && box.width < width / 2))) lift = Math.max(lift, height - box.top);
                        return;
                    }
                });
            });
        });
        banner.host.style.bottom = lift ? Math.ceil(lift) + 12 + 'px' : '16px';
        if (!lift) banner.host.style.bottom = 'max(16px, env(safe-area-inset-bottom))';
    }

    /** Apps draw their bars, footers and language late, and change them while navigating. */
    function refreshBanner() {
        [0, 600, 2500].forEach(function (delay) {
            setTimeout(safe(function () {
                if (!config || !config.banner) return;
                var stale = banner && banner.host.lang !== language();
                if (banner && banner.dialog) {
                    if (stale) showBanner(banner.reopened);
                } else if (consent.marketing !== undefined && (stale || !banner === !document.querySelector('[data-tf-consent]'))) {
                    showChangeButton();
                }
                place();
            }), delay);
        });
    }

    /** A shadow root keeps the page's styles out and ours in. */
    function mount(style) {
        var host = element('div', Object.assign({ position: 'fixed', zIndex: '2147483000' }, style));
        host.setAttribute('data-tf-ignore', '');
        document.body.appendChild(host);
        return { host: host, root: host.attachShadow ? host.attachShadow({ mode: 'open' }) : host };
    }

    function unmountBanner() {
        if (banner && banner.host.parentNode) banner.host.parentNode.removeChild(banner.host);
        banner = null;
    }

    function language() {
        var chosen = config.banner.language;
        if (chosen === 'bn' || chosen === 'en') return chosen;
        return /^bn/i.test(document.documentElement.lang || navigator.language || '') ? 'bn' : 'en';
    }

    /** Opens when no choice is stored, or when the visitor asks to change it. */
    function showBanner(reopened) {
        if (!config || !config.banner || !document.body) return;
        unmountBanner();
        var text = TEXT[language()];
        var before = document.activeElement;
        banner = mount({ left: '16px', right: '16px', bottom: '16px', pointerEvents: 'none' });
        banner.dialog = true;
        banner.reopened = !!reopened;
        banner.host.lang = language();
        addStyles(banner.root);

        var close = function () {
            showChangeButton();
            if (before && before.isConnected && before !== document.body) before.focus();
        };
        // Closing without an answer is only offered when an answer is already stored.
        var closable = reopened && consent.marketing !== undefined;
        var box = element('section');
        box.className = 'tf-box' + (closable ? ' tf-closable' : '');
        applyAccent(box);
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', text.title);
        box.setAttribute('aria-describedby', 'tf-text');
        box.tabIndex = -1;

        var head = element('div');
        head.className = 'tf-head';
        head.appendChild(icon('shield'));
        head.appendChild(element('span', {}, text.title));
        box.appendChild(head);

        var body = element('p', {}, text.body);
        body.className = 'tf-text';
        body.id = 'tf-text';
        if (/^https?:\/\//i.test(config.banner.privacy_url || '')) {
            var link = element('a', {}, text.policy);
            link.href = config.banner.privacy_url;
            body.appendChild(document.createTextNode(' '));
            body.appendChild(link);
        }
        box.appendChild(body);

        if (closable) {
            var status = element('p', {}, consent.marketing ? text.granted : text.denied);
            status.className = 'tf-status';
            box.appendChild(status);
        }

        var row = element('div');
        row.className = 'tf-row';
        // Same size, colour and weight: neither answer is favoured.
        [['reject', 'denied'], ['accept', 'granted']].forEach(function (choice) {
            var button = element('button', {}, text[choice[0]]);
            button.className = 'tf-choice';
            button.type = 'button';
            button.setAttribute('data-choice', choice[1]);
            button.addEventListener('click', safe(function () {
                api.consent(choice[1]);
                if (reopened && before && before.focus) before.focus();
            }));
            row.appendChild(button);
        });
        box.appendChild(row);

        if (closable) {
            var x = element('button');
            x.className = 'tf-close';
            x.type = 'button';
            x.setAttribute('aria-label', text.close);
            x.appendChild(icon('close'));
            x.addEventListener('click', safe(close));
            box.appendChild(x);
            box.addEventListener('keydown', safe(function (event) { if (event.key === 'Escape') close(); }));
        }
        banner.root.appendChild(box);
        place();
        // The page keeps focus on arrival; a visitor who asked for the dialog is taken to it.
        if (reopened) box.focus();
    }

    /** A small button for changing the choice, unless the page has its own [data-tf-consent] control. */
    function showChangeButton() {
        if (!config || !config.banner || !document.body) return;
        unmountBanner();
        if (document.querySelector('[data-tf-consent]')) return;
        banner = mount({ left: '16px', bottom: '16px' });
        banner.host.lang = language();
        addStyles(banner.root);
        var label = TEXT[language()].change;
        var button = element('button');
        button.className = 'tf-change';
        button.type = 'button';
        button.setAttribute('aria-label', label);
        button.appendChild(icon('shield'));
        var caption = element('span', {}, label); // Slides open on hover and keyboard focus.
        caption.className = 'tf-label';
        button.appendChild(caption);
        button.addEventListener('click', safe(function () { showBanner(true); }));
        banner.root.appendChild(button);
        place();
    }

    /** The dashboard's "Preview on site" link puts a short-lived token in the URL fragment. */
    function readPreview() {
        try {
            var match = location.hash.match(/tf-preview=([\w.-]+)/);
            if (match) sessionStorage.setItem('_tf_preview', match[1]);
            if (/tf-preview-end/.test(location.hash)) sessionStorage.removeItem('_tf_preview');
            return sessionStorage.getItem('_tf_preview');
        } catch (e) {
            return null;
        }
    }

    var panel = null;

    /** Lists the event instead of sending it. */
    function showPreview(item) {
        if (!document.body) return;
        if (!panel) {
            panel = mount({ right: '12px', bottom: '12px', width: '320px', maxWidth: 'calc(100vw - 24px)' });
            panel.list = element('div', { boxSizing: 'border-box', maxHeight: '50vh', overflow: 'auto', padding: '12px', background: '#111827', color: '#ffffff', borderRadius: '10px', font: '13px/1.5 system-ui, sans-serif' });
            panel.list.appendChild(element('strong', {}, 'TrackFlow preview: nothing is sent'));
            var end = element('button', { float: 'right', font: 'inherit', cursor: 'pointer' }, 'End');
            end.type = 'button';
            end.addEventListener('click', safe(function () {
                sessionStorage.removeItem('_tf_preview');
                history.replaceState(null, '', location.href.split('#')[0]);
                location.reload();
            }));
            panel.list.appendChild(end);
            panel.root.appendChild(panel.list);
        }
        var rule = config.rules.filter(function (r) { return r.id === item.context.rule_id; })[0];
        var refused = refusal(item);
        if (strict() && !refused) restrict(item);
        var state = consentState();
        var status = refused ? 'Would not be sent: ' + refused : state === 'send' ? 'Would be sent' : state === 'hold' ? 'Would wait for consent' : 'Would not be sent: consent denied';
        var row = element('div', { marginTop: '8px', paddingTop: '8px', borderTop: '1px solid #4b5563', overflowWrap: 'anywhere' });
        row.appendChild(element('div', { fontWeight: '600' }, item.event_name + (rule ? ' (rule: ' + rule.name + ')' : '')));
        row.appendChild(element('div', {}, status));
        if (Object.keys(item.custom_data).length) row.appendChild(element('code', {}, JSON.stringify(item.custom_data)));
        panel.list.appendChild(row);
    }

    // ---- public API -------------------------------------------------------

    var api = {
        version: VERSION,
        /** Sends an event and returns its ID. options.event_id sets the ID yourself. */
        track: function (name, data, options) { return track(name, data, options); },
        pageView: function (data) { return track('PageView', data); },
        /** Attaches known identifiers to later events. Call with null to forget them. */
        identify: function (data) {
            user = data ? Object.assign({}, user, compact(data)) : {};
        },
        /** 'granted', 'denied', or { marketing: bool, analytics: bool }. */
        consent: function (status) {
            consent = typeof status === 'object' && status
                ? { marketing: status.marketing, analytics: status.analytics }
                : { marketing: status === 'granted' || status === true, analytics: status === 'granted' || status === true };
            setCookie('_tf_consent', JSON.stringify({ m: consent.marketing, a: consent.analytics }), 180);
            if (consent.marketing === false) {
                outbox = [];
                held = [];
                user = {};
                ['_tf_cid', '_tf_sid', '_tf_attr'].forEach(clearCookie);
            } else {
                release();
            }
            showChangeButton();
        },
        /** Opens the consent banner again, if it is turned on in the dashboard. */
        showConsent: function () { showBanner(true); },
        /** page_view, spa, forms, clicks, product_view, currency, debug. */
        setConfig: function (options) { Object.assign(local, options); },
        push: function (call) { return typeof api[call[0]] === 'function' ? api[call[0]].apply(api, call.slice(1)) : undefined; }
    };

    function release() {
        if (!config || (!preview && consentState() !== 'send')) return;
        held.splice(0).forEach(accept);
    }

    var early = Array.isArray(window.TrackFlow) ? window.TrackFlow : [];
    Object.keys(api).forEach(function (key) { if (typeof api[key] === 'function') api[key] = safe(api[key]); });
    window.TrackFlow = api;
    early.forEach(function (call) { api.push(call); });

    function load(attempt) {
        fetch(API + '/sites/' + encodeURIComponent(siteId) + '/config' + (preview ? '?preview=' + encodeURIComponent(preview) : ''), { credentials: 'omit' }).then(function (response) {
            if (response.status === 404) { log('unknown site ID'); held = []; return null; }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        }).then(function (settings) {
            if (!settings) return;
            config = settings;
            if (!settings.preview) preview = null; // Unknown or expired token.
            if (strict()) {
                user = {};
                if (!config.cookies) ['_tf_cid', '_tf_sid', '_tf_attr'].forEach(clearCookie);
            }
            if (!local.currency) local.currency = settings.currency;
            document.addEventListener('submit', safe(onSubmit), true);
            document.addEventListener('click', safe(onClick), true);
            document.addEventListener('visibilitychange', safe(function () { if (document.visibilityState === 'hidden') flushOnExit(); }));
            window.addEventListener('pagehide', safe(flushOnExit));
            window.addEventListener('resize', safe(place));
            watchNavigation();
            var start = safe(function () {
                if (consent.marketing === undefined) showBanner(false); else showChangeButton();
                release();
                onPage();
            });
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
        }).catch(function (error) {
            log('settings unavailable', error.message);
            if (attempt < MAX_ATTEMPTS) setTimeout(function () { load(attempt + 1); }, 1000 * Math.pow(3, attempt - 1));
        });
    }

    load(1);
})(window, document);

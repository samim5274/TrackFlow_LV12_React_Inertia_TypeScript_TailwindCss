/*! TrackFlow browser SDK. Source: resources/sdk/tracker.js — build with `npm run build:sdk`. */
(function (window, document) {
    'use strict';

    var script = document.currentScript || document.querySelector('script[data-site-id][src*="tracker.js"]');
    var siteId = script && script.getAttribute('data-site-id');
    if (!siteId || (window.TrackFlow && window.TrackFlow.version)) return;

    var VERSION = '1.0.0';
    var API = script.src.replace(/\/tracker\.js.*$/, '') + '/api/v1';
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
        return local[name] !== undefined ? local[name] : config && config.auto[name];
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

    function accept(item) {
        var state = config ? consentState() : 'hold';
        if (state === 'drop') return log('not sent: consent denied', item.event_name);
        if (state === 'hold') {
            if (held.length < MAX_HELD) held.push(item);
            return;
        }
        if (config.disabled_events.indexOf(item.event_name) !== -1) return log('disabled in dashboard', item.event_name);

        // Identity is read only once consent allows it.
        var attr = attribution();
        item.user_data = userData(attr);
        item.context = compact(Object.assign(item.context, {
            client_id: identifier('_tf_cid', 390),
            session_id: identifier('_tf_sid', 1 / 48),
            utm: attr && attr.utm
        }));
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
            batch = batch.filter(function (entry) { return entry.attempts < MAX_ATTEMPTS; });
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
        var url = location.href.split('#')[0];
        var path = location.pathname + location.search;
        var value = rule.url_value || '';
        switch (rule.url_operator) {
            case 'equals': return url === value || path === value || location.pathname === value;
            case 'contains': return url.indexOf(value) !== -1;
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
        config.rules.forEach(function (rule) {
            if (rule.trigger_type !== type || !urlMatches(rule)) return;
            var element = target;
            if (rule.selector) {
                element = target ? find(rule.selector, target) : find(rule.selector, document);
                if (!element) return;
            }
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
                rules.forEach(function (rule) { if (entry.target.matches(rule.selector)) fire(rule, entry.target); });
            });
        }), { threshold: 0.5 });
        rules.forEach(function (rule) {
            try { document.querySelectorAll(rule.selector).forEach(function (node) { observer.observe(node); }); } catch (e) { log('invalid selector', rule.selector); }
        });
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
        },
        /** page_view, spa, forms, clicks, product_view, currency, debug. */
        setConfig: function (options) { Object.assign(local, options); },
        push: function (call) { return typeof api[call[0]] === 'function' ? api[call[0]].apply(api, call.slice(1)) : undefined; }
    };

    function release() {
        if (!config || consentState() !== 'send') return;
        held.splice(0).forEach(accept);
    }

    var early = Array.isArray(window.TrackFlow) ? window.TrackFlow : [];
    Object.keys(api).forEach(function (key) { if (typeof api[key] === 'function') api[key] = safe(api[key]); });
    window.TrackFlow = api;
    early.forEach(function (call) { api.push(call); });

    function load(attempt) {
        fetch(API + '/sites/' + encodeURIComponent(siteId) + '/config', { credentials: 'omit' }).then(function (response) {
            if (response.status === 404) { log('unknown site ID'); held = []; return null; }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        }).then(function (settings) {
            if (!settings) return;
            config = settings;
            if (!local.currency) local.currency = settings.currency;
            document.addEventListener('submit', safe(onSubmit), true);
            document.addEventListener('click', safe(onClick), true);
            document.addEventListener('visibilitychange', safe(function () { if (document.visibilityState === 'hidden') flushOnExit(); }));
            window.addEventListener('pagehide', safe(flushOnExit));
            watchNavigation();
            var start = safe(function () { release(); onPage(); });
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
        }).catch(function (error) {
            log('settings unavailable', error.message);
            if (attempt < MAX_ATTEMPTS) setTimeout(function () { load(attempt + 1); }, 1000 * Math.pow(3, attempt - 1));
        });
    }

    load(1);
})(window, document);

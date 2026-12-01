/*
 * Element Flow browser script (local development only).
 *
 *   Alt + click        → trace the element: what it is, its code, and what Laravel did.
 *   Alt + Shift + click → open the element's source line in your editor.
 *
 * Plain JavaScript, no build step. Laravel adds it to your HTML pages automatically.
 * For a separate frontend (Nuxt, Vite, React...) add in development only:
 *   <script src="http://localhost:8000/element-flow/client.js" defer></script>
 */
(function () {
    'use strict';

    var settings = window.__ELEMENT_FLOW__ || {};
    if (window.__ELEMENT_FLOW_LOADED__ || !settings.base) return;
    window.__ELEMENT_FLOW_LOADED__ = true;

    var backendOrigin = new URL(settings.base, location.href).origin;
    var traceId = null;
    var armedUntil = 0;

    // ------------------------------------------------------------------
    // 1. Highlight the element under the mouse while Alt is held
    // ------------------------------------------------------------------

    var box = document.createElement('div');
    box.setAttribute('data-element-flow-ui', '');
    box.style.cssText = 'position:fixed;pointer-events:none;z-index:2147483647;border:2px solid #22d3ee;background:rgba(34,211,238,.12);border-radius:3px;display:none;';
    var label = document.createElement('div');
    label.style.cssText = 'position:absolute;left:0;top:-22px;font:12px/18px system-ui,sans-serif;background:#0e7490;color:#fff;padding:0 6px;border-radius:3px;white-space:nowrap;';
    box.appendChild(label);

    function showBox(el) {
        if (!document.body.contains(box)) document.body.appendChild(box);
        var r = el.getBoundingClientRect();
        box.style.display = 'block';
        box.style.left = r.left + 'px';
        box.style.top = r.top + 'px';
        box.style.width = r.width + 'px';
        box.style.height = r.height + 'px';
        label.style.top = r.top < 24 ? (r.height + 2) + 'px' : '-22px'; // keep the hint on screen
        label.textContent = describe(el) + '  ·  Alt+click: trace  ·  Alt+Shift+click: open code';
    }

    function hideBox() {
        box.style.display = 'none';
    }

    document.addEventListener('mousemove', function (e) {
        e.altKey ? showBox(pick(e.target)) : hideBox();
    }, true);
    document.addEventListener('keyup', function (e) {
        if (e.key === 'Alt') hideBox();
    }, true);
    window.addEventListener('blur', hideBox);

    // ------------------------------------------------------------------
    // 2. Alt+click
    // ------------------------------------------------------------------

    document.addEventListener('click', function (e) {
        if (!e.altKey || !(e.target instanceof Element) || e.target.closest('[data-element-flow-ui]')) return;

        var el = pick(e.target);
        var info = elementInfo(el);

        if (e.shiftKey) {
            // Open in editor only: the app's own click handler should NOT run.
            e.preventDefault();
            e.stopPropagation();
            openInEditor(info);
            return;
        }

        traceId = newId();
        clickedAt = Date.now();
        armedUntil = Date.now() + (settings.windowMs || 1500);
        hideBox();

        // New tab with the trace. It waits for the request(s) to arrive.
        window.open(settings.base + '/open?id=' + traceId + '&e=' + encodeURIComponent(toBase64(JSON.stringify(info))), '_blank');

        // Let the app handle the click normally (its requests get tagged below).
        // Plain links are special: Alt+click would download them, so we follow them ourselves.
        var link = el.closest('a[href]');
        if (link) {
            window.addEventListener('click', function followLink(ev) {
                window.removeEventListener('click', followLink, false);
                if (ev.defaultPrevented) return; // the app handles this link itself (e.g. a router)
                ev.preventDefault();
                var url = new URL(link.href, location.href);
                if (url.origin === location.origin || url.origin === backendOrigin) {
                    url.searchParams.set('_element_flow', traceId);
                }
                link.target === '_blank' ? window.open(url.toString(), '_blank') : (location.href = url.toString());
            }, false);
        }
    }, true);

    // ------------------------------------------------------------------
    // 3. Tag the requests the click causes (fetch, axios/XHR, form submit)
    // ------------------------------------------------------------------

    // Some pages send the same request again and again (polling, auto-preview, live search).
    // Those are not caused by the click, so we remember what was sent in the
    // seconds BEFORE the click and do not tag those again.
    var recent = []; // [{key: 'POST /api/x', at: 123}]
    var clickedAt = 0;

    function remember(method, url) {
        var key = requestKey(method, url);
        var now = Date.now();
        recent.push({ key: key, at: now });
        recent = recent.filter(function (r) { return now - r.at < 10000; });
        return key;
    }

    function requestKey(method, url) {
        try {
            return String(method || 'GET').toUpperCase() + ' ' + new URL(url, location.href).pathname;
        } catch (err) {
            return String(method) + ' ' + url;
        }
    }

    function isBackground(key) {
        return recent.some(function (r) { return r.key === key && r.at < clickedAt && clickedAt - r.at < 5000; });
    }

    function shouldTag(method, url) {
        var key = remember(method, url);
        return traceId && Date.now() < armedUntil && ours(url) && !isBackground(key);
    }

    function armed() {
        return traceId && Date.now() < armedUntil;
    }

    function ours(url) {
        try {
            var origin = new URL(url, location.href).origin;
            return origin === location.origin || origin === backendOrigin;
        } catch (err) {
            return false;
        }
    }

    var originalFetch = window.fetch;
    if (originalFetch) {
        window.fetch = function (input, init) {
            var url = typeof input === 'string' ? input : (input && input.url) || String(input);
            var method = (init && init.method) || (input && input.method) || 'GET';
            if (shouldTag(method, url)) {
                init = init || {};
                var headers = new Headers(init.headers || (input instanceof Request ? input.headers : undefined));
                headers.set('X-Element-Flow', traceId);
                init.headers = headers;
            }
            return originalFetch.call(this, input, init);
        };
    }

    var originalOpen = XMLHttpRequest.prototype.open;
    var originalSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url) {
        this.__elementFlowUrl = url;
        this.__elementFlowMethod = method;
        return originalOpen.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
        if (shouldTag(this.__elementFlowMethod, this.__elementFlowUrl)) {
            try { this.setRequestHeader('X-Element-Flow', traceId); } catch (err) { /* already sent */ }
        }
        return originalSend.apply(this, arguments);
    };

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!armed() || !(form instanceof HTMLFormElement) || !ours(form.action || location.href)) return;
        var field = form.querySelector('input[name="_element_flow"]') || document.createElement('input');
        field.type = 'hidden';
        field.name = '_element_flow';
        field.value = traceId;
        form.appendChild(field);
    }, true);

    // ------------------------------------------------------------------
    // 4. Alt+Shift+click: open the source line in the editor
    // ------------------------------------------------------------------

    function openInEditor(info) {
        if (info.src) {
            var m = info.src.match(/^(.*):(\d+)$/);
            if (m) {
                location.href = editorLink(m[1], m[2]);
                return;
            }
        }
        fetch(settings.base + '/locate?e=' + encodeURIComponent(toBase64(JSON.stringify(info))))
            .then(function (r) { return r.json(); })
            .then(function (found) {
                if (found.link) location.href = found.link;
                else alert('Element Flow: could not find this element in your files. Try Alt+click to see the full scan.');
            })
            .catch(function () { alert('Element Flow: the Laravel app did not answer.'); });
    }

    function editorLink(file, line) {
        var absolute = /^([A-Za-z]:)?[\\/]/.test(file);
        var path = (absolute ? file : String(settings.projectPath).replace(/\/$/, '') + '/' + file).replace(/\\/g, '/');
        var encoded = encodeURI(path);
        switch (settings.editor) {
            case 'cursor': return 'cursor://file/' + encoded + ':' + line;
            case 'phpstorm': return 'phpstorm://open?file=' + encoded + '&line=' + line;
            case 'idea': return 'idea://open?file=' + encoded + '&line=' + line;
            case 'sublime': return 'subl://open?url=file://' + encoded + '&line=' + line;
            default: return 'vscode://file/' + encoded + ':' + line;
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    // Clicking the icon inside a button should trace the button.
    function pick(target) {
        return target.closest('a, button, input, select, textarea, label, summary, [onclick], [role="button"], [data-ef-src]') || target;
    }

    function elementInfo(el) {
        var data = {};
        Object.keys(el.dataset || {}).slice(0, 10).forEach(function (k) {
            if (k !== 'efSrc') data[k.replace(/[A-Z]/g, function (c) { return '-' + c.toLowerCase(); })] = el.dataset[k];
        });
        // Only the element's OWN location is exact. A parent's location (for example the
        // <div id="app"> of a single-page app) is just context.
        var parentEl = el.parentElement && el.parentElement.closest('[data-ef-src]');
        return {
            tag: el.tagName.toLowerCase(),
            id: el.id || '',
            classes: Array.prototype.slice.call(el.classList || []),
            text: (el.innerText || el.value || el.getAttribute('aria-label') || el.title || '').trim().slice(0, 120),
            name: el.getAttribute('name') || '',
            type: el.getAttribute('type') || '',
            href: el.getAttribute('href') || '',
            action: (el.form && el.form.getAttribute('action')) || el.getAttribute('formaction') || '',
            src: el.getAttribute('data-ef-src') || '',
            inside: parentEl ? parentEl.getAttribute('data-ef-src') : '',
            data: data,
            page: location.pathname + location.search
        };
    }

    function describe(el) {
        var text = (el.innerText || el.value || '').trim().slice(0, 30);
        return '<' + el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + '>' + (text ? ' "' + text + '"' : '');
    }

    function newId() {
        var d = new Date();
        var p = function (n) { return String(n).padStart(2, '0'); };
        return d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds())
            + '-' + Math.random().toString(36).slice(2, 6);
    }

    function toBase64(text) {
        var bytes = new TextEncoder().encode(text);
        var binary = '';
        bytes.forEach(function (b) { binary += String.fromCharCode(b); });
        return btoa(binary);
    }
})();

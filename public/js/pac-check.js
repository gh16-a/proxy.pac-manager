// public/js/pac-check.js
'use strict';

const DICTIONARY_URL = document.currentScript?.dataset.dictionaryUrl || '/api/proxy-dictionary';
const messages = document.getElementById('pac-check-messages').dataset;
const expireProxiesTimeout = 3 * 60 * 1000; // если 0, то отлючен механизм обновление proxies

let proxies = [];
let dictionaryLoaded = false;

(function () {
    const PAC_URL = document.currentScript.dataset.pacUrl || '/proxy.pac';
    const form = document.getElementById('pac-check');
    const input = document.getElementById('pac-host');
    const button = document.getElementById('pac-check-btn');
    const resultBox = document.getElementById('pac-result');
    const verdict = document.getElementById('pac-verdict');
    let findProxyForUrl = null;

    async function loadDictionary() {
        if (expireProxiesTimeout > 0) {
            setExpiredDictionary(expireProxiesTimeout)
        }
        try {
            const res = await fetch(DICTIONARY_URL);
            if (!res.ok) throw new Error('dictionary_load_error');
            proxies = await res.json();
            dictionaryLoaded = true;
            return proxies;
        } catch (e) {
            console.warn('Не удалось загрузить словарь прокси:', e);
            proxies = [];
            dictionaryLoaded = true;
            return [];
        }
    }

    // Нормализация: из "https://sub.example.com:8443/path" делаем чистый хост
    function extractHost(raw) {
        const s = raw.trim();
        if (!s) return null;

        // Сначала пробуем как чистый IP (IPv4)
        const ipRegex = /^(\d{1,3}\.){3}\d{1,3}$/;
        if (ipRegex.test(s)) {
            // Простая проверка октетов (0–255)
            const parts = s.split('.').map(Number);
            if (parts.every(p => p >= 0 && p <= 255)) {
                return s;
            }
        }

        // Пытаемся распарсить как URL
        try {
            // Добавляем протокол, если его нет
            const urlStr = s.startsWith('http://') || s.startsWith('https://') ? s : 'http://' + s;
            const url = new URL(urlStr);

            // URL.hostname может вернуть пустую строку, если хост невалиден
            if (!url.hostname) return null;

            return url.hostname;
        } catch (e) {
            return null; // Невалидный ввод
        }
    }

    // PAC-хелперы, которые браузер обычно даёт движку PAC
    function generate_PAC_SHIMS() {
        return `
function isPlainHostName(h)        { return h.indexOf('.') === -1; }
function dnsDomainIs(host, domain) { 
        domain=domain.replace(/^\./,'')
        return (host.length >= domain.length &&
        host.substring(host.length - domain.length) == domain); 
}                                     
function localHostOrDomainIs(h, l) { return h === l || h.indexOf(l + '.', 0) === 0; }
function dnsDomainLevels(h)        { return h.split('.').length - 1; }

function shExpMatch(str, pattern)  { return globMatch(str, pattern); }
function globMatch(str, pattern) {
    // Линейный матчер без регэкспов: * — любые символы, ? — один символ
    const parts = pattern.split('*');
    if (str.indexOf(parts[0]) !== 0) return false;
    let pos = parts[0].length;
    for (let i = 1; i < parts.length; i++) {
        if (i === parts.length - 1) {
            // последний сегмент — суффикс
            if (str.length - parts[i].length < pos) return false;
        }
        const at = str.indexOf(parts[i], pos);
        if (at === -1) return false;
        pos = at + parts[i].length;
    }
    return true;
}

function convert_addr(s) {
    const p = s.split('.').map(Number);
    return ((p[0] << 24) + (p[1] << 16) + (p[2] << 8) + p[3]) >>> 0;
}
function isInNet(ip, net, mask) {
    const r = dnsResolve(ip);
    if (!r) return false;
    return (convert_addr(r) & convert_addr(mask)) === (convert_addr(net) & convert_addr(mask));
}
function dnsResolve(name)  { return null; }   // DNS из панели недоступен — см. примечание
function isResolvable(n)   { return false; }
function myIpAddress()     { return '127.0.0.1'; }
function isInRange(ip, cidr) { return false; }
`;
    }

    async function loadPac() {
        const response = await fetch(PAC_URL, { cache: 'no-store' });
        if (!response.ok) {
            throw new Error('PAC-файл недоступен: HTTP ' + response.status);
        }

        const source = await response.text();
        if (source.indexOf('FindProxyForURL') === -1) {
            throw new Error('Файл не похож на PAC: нет FindProxyForURL');
        }


        const PAC_SHIMS = generate_PAC_SHIMS()
        console.debug([
            'loaded',
            PAC_URL.slice(PAC_URL.lastIndexOf('/') + 1),
            'with own PAC helpers: ',
            Array.from(PAC_SHIMS.matchAll(/function\s+(\S+)\s*\(([^)+])/ig)).map(arr => arr[1]).join(', ')
        ].join(' '))

        const factory = new Function(PAC_SHIMS + source + '\nreturn FindProxyForURL;');
        const fn = factory();
        if (typeof fn !== 'function') {
            throw new Error('FindProxyForURL не является функцией');
        }
        return fn;
    }

    async function run() {
        const host = extractHost(String(input.value));
        resultBox.hidden = false;
        verdict.textContent = '';

        if (!host) {
            verdict.innerHTML = '<span class="error">' + escapeHtml(messages.msgInvalidHost) + '</span>';
            return;
        }

        button.disabled = true;
        try {
            // Загружаем PAC один раз, дальше переиспользуем
            if (!findProxyForUrl) {
                findProxyForUrl = await loadPac()
            }

            const verdict_ = String(findProxyForUrl('http://' + host + '/', host));
            renderChain(verdict_);

        } catch (err) {
            console.debug(err)
            let msg = err.message;
            if (err.message.includes('PAC-файл недоступен')) {
                msg = messages.msgPacUnavailable;
            } else if (err.message.includes('FindProxyForURL не является функцией')) {
                msg = messages.msgNoFunction;
            }
            verdict.innerHTML = '<span class="error">' + escapeHtml(msg) + '</span>';
        } finally {
            button.disabled = false;
        }
    }

    function escapeHtml(s) {
        const div = document.createElement('div');
        div.textContent = s;
        return div.innerHTML;
    }

    const modalEl = document.getElementById('pacCheckModal');

    function resetResult() {
        resultBox.hidden = true;
        verdict.textContent = '';
    }

    if (modalEl) {
        // перед показом: чистим состояние и, если домен передан триггером, подставляем и проверяем
        modalEl.addEventListener('show.bs.modal', (e) => {
            const host = e.relatedTarget?.dataset?.host || '';
            input.value = host;
            resetResult();
            dictionaryLoaded = false;
            if (host) {
                run();
            }
        });
        // после открытия — фокус в поле ввода (autofocus в модалке не работает)
        modalEl.addEventListener('shown.bs.modal', () => input.focus());
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        run();
    });

    function parseProxyEntry(entry) {
        let parsed = entry.trim().split(/\s+/)
        if (parsed.length < 2) {
            return null
        }
        const scheme = parsed[0].toUpperCase()
        const target = parsed[1].toLowerCase()
        return { scheme, target }
    }

    function matchProxy({ scheme, target }) {
        return proxies
            .find(
                proxy =>
                    scheme == proxy.scheme.toUpperCase() &&
                    target == (proxy.host.toLowerCase() + ':' + proxy.port)
            ) || null;
    }

    // --- рендер кнопок по цепочке ---
    async function renderChain(verdict_) {
        const entries = verdict_.split(';').map(s => s.trim()).filter(Boolean);

        // гарантируем, что словарь загружен до матчинга
        if (!dictionaryLoaded) {
            await loadDictionary();
        }

        // чистим контейнер результата
        verdict.innerHTML = '';

        entries.forEach((entry, i) => {
            const proxy = parseProxyEntry(entry);

            // сам вердикт показываем текстом, ссылки — отдельными кнопками ниже
            if (i > 0) {
                verdict.append(document.createTextNode(' → '));
            }

            if (!proxy) {
                verdict.append(document.createTextNode(entry));
                return; // DIRECT — ссылки нет
            }

            const found = matchProxy(proxy);
            const btn = document.createElement('a');
            btn.className = 'btn btn-sm btn-outline-primary ms-2';
            btn.textContent = entry

            if (found && found.url) {
                btn.href = found.url
            } else {
                // прокси из цепочки отсутствует в справочнике — некликабельная плашка
                //btn.className = 'btn btn-sm btn-outline-secondary ms-2 disabled';
                btn.classList.add("disabled")
            }
            verdict.append(btn);
        });
    }

    function setExpiredDictionary(timeout) {
        setTimeout(async function () {
            dictionaryLoaded = false
            console.debug('Proxies set expired')
        }, timeout)
    }

})();

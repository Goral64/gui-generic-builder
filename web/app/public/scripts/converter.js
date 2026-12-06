// Strona konwertera konfiguracji GUI-Generic → SuplaDeviceGUI (/converter).
// Plik .dat jest czytany i zamieniany w przeglądarce — na serwer trafia tylko zgłoszenie problemu (na żądanie
// użytkownika): opis i plik bez danych dostępowych.
// Moduł konwertera z tym samym parametrem co ten skrypt (?ts=…): po wdrożeniu przeglądarka nie weźmie starej wersji
// z pamięci podręcznej (stary moduł bez nowych eksportów zatrzymałby całą stronę)
const {
    CONVERTER_VERSION, ConversionError, SDG_MIN_VERSION, anonymizeDat, convert, defaultActionTrigger, parseDat,
    requiredOptions, setLanguage,
} = await import(`./gg-sdg-converter.js${new URL(import.meta.url).search}`);

const config = JSON.parse(document.getElementById('app-config').textContent);
const T = (key) => config.texts[key] ?? key;
setLanguage(config.lang);
document.getElementById('conv-version').textContent = T('CONV_VERSION')
    .replace('{version}', CONVERTER_VERSION).replace('{firmware}', SDG_MIN_VERSION);

const fileInput = document.getElementById('conv-file');
const atField = document.getElementById('conv-at-field');
const atNote = document.getElementById('conv-at-note');
const atCheckbox = document.getElementById('conv-at');
const errorBox = document.getElementById('conv-error');
const resultBox = document.getElementById('conv-result');
const downloadButton = document.getElementById('conv-download');

let fileBytes = null;
let tarBytes = null;
// Wynik ostatniej konwersji do zgłoszenia problemu (bez danych dostępowych)
let lastResult = null;

// Generacje układu pliku .dat (zob. GENERATIONS w gg-sdg-converter.js)
const GENERATIONS = {
    'gg-2': 'GUI-Generic < 07.2021',
    'gg-3': 'GUI-Generic 07–08.2021',
    'gg-4': 'GUI-Generic 08–12.2021',
    'gg-5': 'GUI-Generic ≥ 4.5.7 (12.2021)',
};

function show(element, visible) {
    element.classList.toggle('hidden', !visible);
}

function cell(row, tag, text, className) {
    const element = document.createElement(tag);
    element.textContent = text;
    if (className) {
        element.className = className;
    }
    row.appendChild(element);
    return element;
}

function fillSummary(summary) {
    const table = document.getElementById('conv-summary');
    table.replaceChildren();
    const rows = [
        [T('CONV_GENERATION'), summary.credentialsOnly ? T('CONV_CREDENTIALS_ONLY') : GENERATIONS[summary.generation] ?? '?'],
        [T('CONV_ARCH'), summary.arch ? summary.arch.toUpperCase() : '?'],
        [T('CONV_HOST_NAME'), summary.hostName],
        [T('CONV_SSID'), summary.ssid],
        [T('CONV_WIFI_PASS'), summary.wifiPassword ? T('CONV_SET') : T('CONV_NOT_SET')],
        [T('CONV_SERVER'), summary.server],
        [T('CONV_EMAIL'), summary.email],
        ['GUID', summary.guid],
        [T('CONV_LOGIN'), summary.login || T('CONV_NOT_SET')],
    ];
    for (const [label, value] of rows) {
        const row = table.insertRow();
        cell(row, 'th', label);
        cell(row, 'td', value);
    }
}

function fillChannels(plan) {
    const table = document.getElementById('conv-channels');
    table.replaceChildren();
    if (plan.channels.length === 0) {
        cell(table.insertRow(), 'td', T('CONV_NO_CHANNELS'));
        return;
    }
    const head = table.createTHead().insertRow();
    cell(head, 'th', T('CONV_CHANNEL'));
    cell(head, 'th', T('CONV_GG'));
    cell(head, 'th', T('CONV_SDG'));
    const body = table.createTBody();
    for (const channel of plan.channels) {
        const row = body.insertRow();
        cell(row, 'td', String(channel.number), 'converter-number');
        cell(row, 'td', channel.label);
        if (channel.added) {
            cell(row, 'td', T('CONV_NEW_CHANNEL'), 'converter-added');
        } else if (channel.movedTo !== undefined) {
            cell(row, 'td', T('CONV_MOVED_TO').replace('{number}', channel.movedTo), 'converter-added');
        } else if (channel.transferred) {
            cell(row, 'td', T('CONV_TRANSFERRED'), 'converter-ok');
        } else {
            cell(row, 'td', T('CONV_NOT_TRANSFERRED'), 'converter-lost');
        }
    }
}

// Opcje formularza buildera potrzebne przeniesionym kanałom — nazwa z formularza, symbol opcji w nawiasie
function fillOptions(options) {
    const list = document.getElementById('conv-options');
    list.replaceChildren();
    for (const option of options) {
        const item = document.createElement('li');
        const name = config.optionNames?.[option];
        item.textContent = name ? `${name} (${option})` : option;
        list.appendChild(item);
    }
    show(document.getElementById('conv-options-box'), options.length > 0);
}

function fillWarnings(plan) {
    const list = document.getElementById('conv-warnings');
    list.replaceChildren();
    for (const text of [...plan.uncertain, ...plan.warnings]) {
        const item = document.createElement('li');
        item.textContent = text;
        list.appendChild(item);
    }
    show(document.getElementById('conv-warnings-box'), list.children.length > 0);
}

function run() {
    tarBytes = null;
    lastResult = null;
    show(errorBox, false);
    show(resultBox, false);
    show(feedbackBox, fileBytes !== null);
    show(previewBox, false);
    if (!fileBytes) {
        return;
    }
    try {
        const result = convert(fileBytes, { actionTrigger: atCheckbox.checked });
        tarBytes = result.tar;
        const options = requiredOptions(result.plan);
        lastResult = {
            converterVersion: CONVERTER_VERSION,
            generation: result.summary.generation,
            arch: result.summary.arch,
            credentialsOnly: result.summary.credentialsOnly,
            actionTrigger: atCheckbox.checked,
            channels: result.plan.channels,
            entries: result.plan.entries,
            i2cSensors: result.plan.i2cSensors,
            oled: result.plan.oled ? { ...result.plan.oled, texts: undefined } : null,
            options,
            uncertain: result.plan.uncertain,
            warnings: result.plan.warnings,
        };
        fillSummary(result.summary);
        fillChannels(result.plan);
        fillOptions(options);
        fillWarnings(result.plan);
        show(atField, !result.summary.credentialsOnly);
        show(atNote, !result.summary.credentialsOnly);
        show(resultBox, true);
    } catch (error) {
        errorBox.textContent = error instanceof ConversionError ? error.message : `${T('CONV_READ_ERROR')} ${error.message}`;
        lastResult = { converterVersion: CONVERTER_VERSION, error: errorBox.textContent, size: fileBytes.length, actionTrigger: atCheckbox.checked };
        show(errorBox, true);
        show(atField, false);
        show(atNote, false);
    }
}

fileInput.addEventListener('change', async () => {
    const file = fileInput.files[0];
    fileBytes = file ? new Uint8Array(await file.arrayBuffer()) : null;
    if (fileBytes) {
        // Domyślne ustawienie Action Trigger zależy od wersji GG; błędy pokaże run()
        try {
            atCheckbox.checked = defaultActionTrigger(parseDat(fileBytes));
        } catch {
            atCheckbox.checked = true;
        }
    }
    run();
});

atCheckbox.addEventListener('change', run);

downloadButton.addEventListener('click', () => {
    if (tarBytes) {
        saveFile(tarBytes, 'SuplaDeviceGUI-backup.tar', 'application/x-tar');
    }
});

// ---------------------------------------------------------------------------------------------------------------------
// Zgłoszenie problemu z konwersją
// ---------------------------------------------------------------------------------------------------------------------

const feedbackBox = document.getElementById('conv-feedback');
const feedbackStatus = document.getElementById('conv-fb-status');
const feedbackSend = document.getElementById('conv-fb-send');

function feedbackMessage(text, error = false) {
    feedbackStatus.textContent = text;
    feedbackStatus.classList.toggle('converter-error', error);
    show(feedbackStatus, true);
}

function saveFile(bytes, name, type) {
    const url = URL.createObjectURL(new Blob([bytes], { type }));
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

// Podgląd danych dostępowych z pliku, który zostanie wysłany (po wyczyszczeniu) i jego pobranie
const previewBox = document.getElementById('conv-fb-preview-box');

document.getElementById('conv-fb-preview').addEventListener('click', (event) => {
    event.preventDefault();
    if (!fileBytes) {
        return;
    }
    const table = document.getElementById('conv-fb-preview-table');
    table.replaceChildren();
    const anonymous = anonymizeDat(fileBytes);
    let summary = null;
    try {
        summary = convert(anonymous, { actionTrigger: atCheckbox.checked }).summary;
    } catch {
        // Plik nierozpoznany — pokazujemy tylko rozmiar
    }
    const empty = (value) => (value === '' ? T('CONV_NOT_SET') : value);
    const rows = summary ? [
        [T('CONV_HOST_NAME'), summary.hostName],
        [T('CONV_SSID'), empty(summary.ssid)],
        [T('CONV_WIFI_PASS'), summary.wifiPassword ? T('CONV_SET') : T('CONV_NOT_SET')],
        [T('CONV_SERVER'), summary.server],
        [T('CONV_EMAIL'), empty(summary.email)],
        ['GUID', summary.guid],
        [T('CONV_LOGIN'), empty(summary.login)],
    ] : [];
    rows.push([T('CONV_FB_FILE_SIZE'), `${anonymous.length} B`]);
    for (const [label, value] of rows) {
        const row = table.insertRow();
        cell(row, 'th', label);
        cell(row, 'td', value);
    }
    show(previewBox, previewBox.classList.contains('hidden'));
});

document.getElementById('conv-fb-download').addEventListener('click', (event) => {
    event.preventDefault();
    if (fileBytes) {
        saveFile(anonymizeDat(fileBytes), 'config-zgloszenie.dat', 'application/octet-stream');
    }
});

// reCAPTCHA (niewidoczna) — skrypt Google ładowany dopiero przy pierwszym wysłaniu i tylko gdy ochrona jest włączona
let captchaReady = null;
let captchaWidget = null;
let captchaResolve = null;

function captchaToken() {
    if (!config.recaptchaSiteKey) {
        return Promise.resolve('');
    }
    if (!captchaReady) {
        captchaReady = new Promise((resolve) => {
            window.onConverterCaptchaLoad = resolve;
            const script = document.createElement('script');
            script.src = 'https://www.google.com/recaptcha/api.js?render=explicit&onload=onConverterCaptchaLoad';
            script.async = true;
            document.head.appendChild(script);
        });
    }
    return captchaReady.then(() => new Promise((resolve) => {
        captchaResolve = resolve;
        if (captchaWidget === null) {
            captchaWidget = window.grecaptcha.render('conv-fb-captcha', {
                sitekey: config.recaptchaSiteKey,
                size: 'invisible',
                callback: (token) => captchaResolve(token),
            });
        } else {
            window.grecaptcha.reset(captchaWidget);
        }
        window.grecaptcha.execute(captchaWidget);
    }));
}

function base64(bytes) {
    let text = '';
    for (const byte of bytes) {
        text += String.fromCharCode(byte);
    }
    return btoa(text);
}

feedbackSend.addEventListener('click', async () => {
    const description = document.getElementById('conv-fb-description').value.trim();
    if (description === '' || description.length > 4000) {
        feedbackMessage(T('CONV_FB_ERR_DESCRIPTION'), true);
        return;
    }
    if (!document.getElementById('conv-fb-consent').checked) {
        feedbackMessage(T('CONV_FB_ERR_CONSENT'), true);
        return;
    }
    if (!fileBytes) {
        return;
    }
    feedbackSend.disabled = true;
    feedbackMessage(T('CONV_FB_SENDING'));
    try {
        const response = await fetch(config.feedbackUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                description,
                forumNick: document.getElementById('conv-fb-nick').value.trim(),
                dat: base64(anonymizeDat(fileBytes)),
                generation: lastResult?.generation ?? null,
                arch: lastResult?.arch ?? null,
                actionTrigger: atCheckbox.checked,
                result: lastResult ?? {},
                lang: config.lang,
                captcha: await captchaToken(),
            }),
        });
        const answer = await response.json().catch(() => ({}));
        if (response.ok && answer.ok) {
            feedbackMessage(T('CONV_FB_SENT'));
            document.getElementById('conv-fb-description').value = '';
        } else {
            feedbackMessage(answer.error || T('CONV_FB_ERR_SEND'), true);
        }
    } catch {
        feedbackMessage(T('CONV_FB_ERR_SEND'), true);
    } finally {
        feedbackSend.disabled = false;
    }
});

document.addEventListener('click', (event) => {
    if (event.target.classList.contains('flag-icon')) {
        window.location = config.langUrl + event.target.dataset.lang;
    }
});

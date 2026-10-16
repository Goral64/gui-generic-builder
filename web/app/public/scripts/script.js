
if (window.top.location !== window.location) {
	window.top.location.href = window.location.href;
}

// Globalne zmienne konfiguracyjne — uzupełniane po załadowaniu dokumentu
var submitUrl = '';
var langUrl = '';
var appConfig = {};
var chkboxRules = {};

var readyForSubmit = true;
var recaptchaId;

// Inicjalizacja reCAPTCHA — wywoływana przez reCAPTCHA API onload callback.
// Gdy ochrona jest wyłączona (brak kluczy), skrypt Google w ogóle się nie ładuje.
window.onRecaptchaLoad = function() {
	const htmlEl = document.getElementById('gg-submit');
	if (htmlEl && window.grecaptcha) {
		const captchaOptions = {
			sitekey: appConfig.recaptchaSiteKey || '',
			size: 'invisible',
		};
		const inheritFromDataAttr = true;
		recaptchaId = window.grecaptcha.render(htmlEl, captchaOptions, inheritFromDataAttr);
	}
};

// Alert dialog przy użyciu SweetAlert2
function alertDialog(tekst) {
	Swal.fire({
		html: tekst,
		icon: 'info',
		confirmButtonText: 'OK',
		confirmButtonColor: '#00d151',
		didOpen: (modal) => {
			modal.classList.add('gg-alert-dialog');
		}
	});
}

// Serializacja formularza włącznie z polami wyłączonymi
function serializeIncludeDisabled(form) {
	const formData = new FormData(form);
	const params = new URLSearchParams();

	formData.forEach((value, key) => {
		params.append(key, value);
	});

	// Dodaj pola wyłączone (checkbox tylko zaznaczony — wyłączony i odznaczony to opcja niedostępna na układzie)
	const disabledInputs = form.querySelectorAll('input:disabled, textarea:disabled, select:disabled');
	disabledInputs.forEach(input => {
		if (input.name && (input.type !== 'checkbox' || input.checked)) {
			params.append(input.name, input.value);
		}
	});

	return params.toString();
}

function showDataSuccess(data) {
	const msgBoxContent = document.querySelector('.msgBoxContent');
	const msgBoxDonate = document.querySelector('.msgBoxDonate');
	const msgBox = document.getElementById('msgBox');

	if (msgBoxContent) msgBoxContent.innerHTML = data.success + data.details;
	if (msgBoxDonate) msgBoxDonate.style.display = 'block';
	if (msgBox) msgBox.style.display = 'block';
}

function showDataError(data) {
	const msgBoxContent = document.querySelector('.msgBoxContent');
	const msgBoxDonate = document.querySelector('.msgBoxDonate');
	const msgBox = document.getElementById('msgBox');

	if (msgBoxContent) msgBoxContent.innerHTML = data.error + data.details;
	if (msgBoxDonate) msgBoxDonate.style.display = 'none';
	if (msgBox) msgBox.style.display = 'block';
}
function setBoardIfAjaxSuccess(data, status, request) {
	// Resetuj checkboxes
	document.querySelectorAll('.control').forEach(el => {
		el.checked = false;
		el.disabled = false;
	});

	// Ukryj wiersze i wyczyść zawartość
	const rowFlash = document.getElementById('row_FLASH');
	const flashSize = document.getElementById('flash-size');
	const rowCpu = document.getElementById('row_CPU');
	const boardModel = document.getElementById('board-model');
	const rowFcpu160 = document.getElementById('row_FCPU160');

	if (rowFlash) rowFlash.style.display = 'none';
	if (flashSize) flashSize.innerHTML = '';
	if (rowCpu) rowCpu.style.display = 'none';
	if (boardModel) boardModel.innerHTML = '';
	if (rowFcpu160) rowFcpu160.style.display = 'none';

	if (data.success) {
		readyForSubmit = true;
		showDataSuccess(data);
		setCompilationOptions(data);
	}
	else if (data.error) {
		readyForSubmit = false;
		showDataError(data);
	}
}
function setCompilationOptions(data) {
	const rowFcpu160 = document.getElementById('row_FCPU160');
	const flashSize = document.getElementById('flash-size');
	const rowFlash = document.getElementById('row_FLASH');
	const boardModel = document.getElementById('board-model');
	const rowCpu = document.getElementById('row_CPU');

	// CPU Frequency
	if (data.cpuFreq && data.cpuFreq.length > 0 && rowFcpu160) {
		rowFcpu160.style.display = 'block';
	}

	// Flash Size
	if (data.flashSize && flashSize) {
		data.flashSize.forEach(fs => {
			const option = document.createElement('option');
			option.text = fs.name;
			option.value = fs.id;
			option.selected = (data.flashSizeSelected === fs.id);
			flashSize.appendChild(option);
		});
		if (rowFlash) rowFlash.style.display = 'block';
	}

	// CPU Models
	if (data.cpu && boardModel) {
		data.cpu.forEach(cpu => {
			const option = document.createElement('option');
			option.text = cpu.name;
			option.value = cpu.id;
			boardModel.appendChild(option);
		});
		if (rowCpu) rowCpu.style.display = 'block';
	}

	// Options
	if (data.options) {
		data.options.forEach(option => {
			const el = document.getElementById(option.name);
			if (el) {
				el.checked = option.checked;
				if (option.checked) {
					el.disabled = el.classList.contains('control');
				}
			}
		});
	}

	// Opcje niedostępne na układzie płytki
	applySoc(data.soc || '');
}

// Czy opcja jest dostępna na układzie (pole „soc” w builder.json); nieznany układ niczego nie blokuje
function socAllows(option, soc) {
	const rule = chkboxRules && chkboxRules.soc && chkboxRules.soc.rules ? chkboxRules.soc.rules[option] : null;
	if (!rule || !soc) return true;
	if (rule.only) return rule.only.includes(soc);
	return !(rule.exclude || []).includes(soc);
}

// Opcje niedostępne na układzie wybranej płytki: widoczne, ale wyszarzone, odznaczone i z powodem w podpowiedzi
function applySoc(soc) {
	const socRules = chkboxRules ? chkboxRules.soc : null;
	if (!socRules || !socRules.rules) return;
	const label = (socRules.labels && socRules.labels[soc]) || soc;
	Object.keys(socRules.rules).forEach(option => {
		const el = document.getElementById(option);
		if (!el) return;
		const row = document.getElementById('row_' + option);
		const title = row ? row.querySelector(':scope > label') : null;
		if (!socAllows(option, soc)) {
			el.checked = false;
			el.disabled = true;
			el.dataset.socBlocked = '1';
			if (row) row.classList.add('option-unsupported');
			if (title) {
				if (title.dataset.titleOrig === undefined) title.dataset.titleOrig = title.getAttribute('data-title') || '';
				title.setAttribute('data-title', (socRules.reasons[option] || '%s').replace('%s', label));
			}
		} else if (el.dataset.socBlocked) {
			el.disabled = false;
			delete el.dataset.socBlocked;
			if (row) row.classList.remove('option-unsupported');
			if (title && title.dataset.titleOrig !== undefined) {
				if (title.dataset.titleOrig) title.setAttribute('data-title', title.dataset.titleOrig);
				else title.removeAttribute('data-title');
				delete title.dataset.titleOrig;
			}
		}
	});
}

// Zaznaczenie opcji przez zależność — z pominięciem opcji zablokowanych dla układu
function checkUnlessBlocked(el) {
	if (el && !el.dataset.socBlocked) el.checked = true;
}

// Przygotowanie stanu checkboxów na podstawie reguł zależności
function prepareChkbox() {
	if (!chkboxRules) return;

	// Przetwórz reguły depOff (wyłącz, jeśli nic nie zaznaczone)
	if (chkboxRules.depOff) {
		Object.entries(chkboxRules.depOff).forEach(([optionValue, optionArray]) => {
			const anyChecked = optionArray.some(dep => {
				const el = document.getElementById(dep);
				return el && el.checked;
			});

			if (!anyChecked) {
				const el = document.getElementById(optionValue);
				if (el) el.checked = false;
			}
		});
	}

	// Przetwórz reguły depOn (włącz, jeśli któreś zaznaczone)
	if (chkboxRules.depOn) {
		Object.entries(chkboxRules.depOn).forEach(([optionValue, optionArray]) => {
			const anyChecked = optionArray.some(dep => {
				const el = document.getElementById(dep);
				return el && el.checked;
			});

			if (anyChecked) {
				checkUnlessBlocked(document.getElementById(optionValue));
			}
		});
	}
}

// Formularz bez reCAPTCHA — kliknięcie przycisku uruchamia generowanie wprost
function initSubmitWithoutRecaptcha() {
	const button = document.getElementById('gg-submit');
	if (!button) {
		return;
	}
	button.addEventListener('click', (event) => {
		event.preventDefault();
		onSubmit('');
	});
}

// Obsługa wysyłania formularza (token pusty, gdy reCAPTCHA jest wyłączona)
function onSubmit(token) {
	const labels = appConfig.labels || {};
	const GENERUJ = labels.generuj || '';
	const GENERUJE = labels.generuje || '';
	const ERROR = labels.error || '';

	const msgBox = document.getElementById('msgBox');
	const recaptcha = document.getElementById('gg-submit');
	const percent = document.getElementById('percent');

	if (msgBox) msgBox.style.display = 'none';
	if (!readyForSubmit) return false;

	let percentValue = 0;
	if (recaptcha) {
		recaptcha.innerHTML = GENERUJE + " <img class='ajax-loader' src='/img/ajax-loader.gif' alt='%' /> <goral id='percent'></goral>";
	}
	if (percent) percent.innerHTML = percentValue + '%';

	const percentInterval = setInterval(() => {
		percentValue++;
		if (percentValue > 100) percentValue = 100;
		const pEl = document.getElementById('percent');
		if (pEl) pEl.innerHTML = percentValue + '%';
	}, 1800);

	const form = document.getElementById('gg-form');
	const formData = new FormData(form);
	const params = new URLSearchParams(formData);

	// Znacznik żądania generowania — przy wyłączonej reCAPTCHA zastępuje token
	params.append('build', '1');

	// Dodaj wyłączone pola: opcje zablokowane przez szablon płytki są zaznaczone i wyłączone; checkbox wyłączony
	// i odznaczony to opcja niedostępna na układzie płytki (pole „soc”) — nie trafia do zamówienia
	form.querySelectorAll('input:disabled, textarea:disabled, select:disabled').forEach(input => {
		if (input.name && (input.type !== 'checkbox' || input.checked)) params.append(input.name, input.value);
	});

	fetch(submitUrl, {
		method: 'POST',
		body: params,
		headers: {
			'Accept': 'application/json',
			'X-Requested-With': 'XMLHttpRequest'
		}
	})
	.then(response => {
		if (!response.ok) {
			throw new Error('HTTP ' + response.status + ': ' + response.statusText);
		}
		return response.text().then(text => {
			try {
				return JSON.parse(text);
			} catch (e) {
				console.error('Response parsing error:', e.message);
				throw new Error('JSON.parse: ' + e.message);
			}
		});
	})
	.then(data => {
		clearInterval(percentInterval);
		const pEl = document.getElementById('percent');
		if (pEl) pEl.innerHTML = '100%';
		percentValue = 0;

		const recaptchaEl = document.getElementById('gg-submit');
		if (recaptchaEl) recaptchaEl.innerHTML = GENERUJ;

		const msgBoxContent = document.querySelector('.msgBoxContent');
		const msgBoxInstall = document.querySelector('.msgBoxInstall');
		const msgBoxDonate = document.querySelector('.msgBoxDonate');
		const msgBoxEl = document.getElementById('msgBox');
		const btnDownload = document.getElementById('btn_download');
		const urlDownloadOta = document.getElementById('url_download_ota');
		const espInstallBtn = document.querySelector('esp-web-install-button');

		if (data.firmware) {
			if (msgBoxContent) msgBoxContent.innerHTML = data.status + data.details;
			if (msgBoxInstall) msgBoxInstall.style.display = 'block';
			if (msgBoxDonate) msgBoxDonate.style.display = 'block';
			if (msgBoxEl) msgBoxEl.style.display = 'block';
			if (btnDownload) btnDownload.src = submitUrl + '?firmware=' + data.firmware;
			const otaUrl = 'http://' + data.host + submitUrl + '?firmware=' + data.firmware + '&type=' + data.otaext;
			if (urlDownloadOta) {
				urlDownloadOta.href = otaUrl;
				urlDownloadOta.innerHTML = otaUrl;
			}
			if (espInstallBtn) espInstallBtn.manifest = submitUrl + '?manifest=' + data.firmware;
		}
		else if (data.error) {
			if (msgBoxContent) msgBoxContent.innerHTML = data.error + data.details;
			if (espInstallBtn) espInstallBtn.manifest = '';
			if (btnDownload) btnDownload.src = '';
			if (urlDownloadOta) {
				urlDownloadOta.href = '';
				urlDownloadOta.innerHTML = '';
			}
			if (msgBoxInstall) msgBoxInstall.style.display = 'none';
			if (msgBoxDonate) msgBoxDonate.style.display = 'none';
			if (msgBoxEl) msgBoxEl.style.display = 'block';
		}
	})
	.catch(err => {
		clearInterval(percentInterval);
		const pEl = document.getElementById('percent');
		if (pEl) pEl.innerHTML = '';
		percentValue = 0;

		const recaptchaEl = document.getElementById('gg-submit');
		if (recaptchaEl) recaptchaEl.innerHTML = GENERUJ;

		const msgBoxContent = document.querySelector('.msgBoxContent');
		if (msgBoxContent) {
			const errorMsg = (err && err.message) ? err.message : 'Błąd niezidentyfikowany';
			msgBoxContent.innerHTML = ERROR + '<br>[' + errorMsg + ']';
		}

		const espInstallBtn = document.querySelector('esp-web-install-button');
		if (espInstallBtn) espInstallBtn.manifest = '';

		const btnDownload = document.getElementById('btn_download');
		if (btnDownload) btnDownload.src = '';

		const urlDownloadOta = document.getElementById('url_download_ota');
		if (urlDownloadOta) {
			urlDownloadOta.href = '';
			urlDownloadOta.innerHTML = '';
		}

		const msgBoxInstall = document.querySelector('.msgBoxInstall');
		const msgBoxDonate = document.querySelector('.msgBoxDonate');
		if (msgBoxInstall) msgBoxInstall.style.display = 'none';
		if (msgBoxDonate) msgBoxDonate.style.display = 'none';

		const msgBoxEl = document.getElementById('msgBox');
		if (msgBoxEl) msgBoxEl.style.display = 'block';
	});
}

// Kopiowanie linku OTA do schowka
function copyOtaUrl() {
	const labels = appConfig.labels || {};
	const urlDownloadOta = document.getElementById('url_download_ota');
	if (urlDownloadOta) {
		copyToClipboard(urlDownloadOta.href);
		Swal.fire({
			title: 'OK',
			text: labels.copyLinkOk || '',
			icon: 'success',
			confirmButtonText: 'OK',
			confirmButtonColor: '#00d151',
			didOpen: (modal) => {
				modal.classList.add('gg-alert-dialog');
			}
		});
	}
}

function copyToClipboard(textToCopy) {
	// navigator clipboard API wymaga bezpiecznego kontekstu (https)
	if (navigator.clipboard && window.isSecureContext) {
		return navigator.clipboard.writeText(textToCopy);
	} else {
		// Alternatywna metoda przez textarea
		let textArea = document.createElement("textarea");
		textArea.value = textToCopy;
		textArea.style.position = "fixed";
		textArea.style.left = "-999999px";
		textArea.style.top = "-999999px";
		document.body.appendChild(textArea);
		textArea.focus();
		textArea.select();
		return new Promise((res, rej) => {
			document.execCommand('copy') ? res() : rej();
			textArea.remove();
		});
	}
}

document.addEventListener('DOMContentLoaded', function() {
	// Odczyt konfiguracji z bloków danych JSON
	const configEl = document.getElementById('app-config');
	const rulesEl  = document.getElementById('checkbox-rules');

	if (configEl) {
		appConfig  = JSON.parse(configEl.textContent);
		submitUrl  = appConfig.submitUrl;
		langUrl    = appConfig.langUrl;
	}
	if (rulesEl) {
		chkboxRules = JSON.parse(rulesEl.textContent);
	}

	// Inicjalizacja checkboxów
	applySoc(chkboxRules && chkboxRules.soc ? chkboxRules.soc.current : '');
	prepareChkbox();

	// Bez reCAPTCHA przycisk „Generuj” obsługujemy sami (z nią robi to skrypt Google przez data-callback)
	if (!appConfig.recaptchaEnabled) {
		initSubmitWithoutRecaptcha();
	}

	// Obsługa zmiany stanu checkboxa opcji
	document.addEventListener('change', function(e) {
		if (e.target.classList.contains('onoff-chkbox')) {
			const val = e.target.value;
			const checked = e.target.checked;

			// Specjalny alert dla FCPU160
			if (val === 'FCPU160' && !checked && appConfig.labels) {
				alertDialog(appConfig.labels.suplaFcpu160Alert || '');
			}

			// Alerty przy wyłączeniu opcji
			if (chkboxRules.alertOff && chkboxRules.alertOff[val] && !checked) {
				alertDialog(chkboxRules.alertOff[val]);
			}
			// Alerty przy włączeniu opcji
			if (chkboxRules.alertOn && chkboxRules.alertOn[val] && checked) {
				alertDialog(chkboxRules.alertOn[val]);
			}
			// Wzajemne wykluczanie opcji
			if (chkboxRules.depRel && chkboxRules.depRel[val] && checked) {
				chkboxRules.depRel[val].forEach(dep => {
					const el = document.getElementById(dep);
					if (el) el.checked = false;
				});
			}
			// Automatyczne zaznaczanie zależnych opcji
			if (chkboxRules.depOpt && chkboxRules.depOpt[val] && checked) {
				chkboxRules.depOpt[val].forEach(dep => {
					checkUnlessBlocked(document.getElementById(dep));
				});
			}

			prepareChkbox();
		}

		// Obsługa zmiany płytki
		if (e.target.id === 'board') {
			const id = e.target.value;
			const rowFlash = document.getElementById('row_FLASH');
			const flashSize = document.getElementById('flash-size');
			const rowCpu = document.getElementById('row_CPU');
			const boardModel = document.getElementById('board-model');
			const rowFcpu160 = document.getElementById('row_FCPU160');
			const rowGuid = document.getElementById('row_GUID');
			const rowJson = document.getElementById('row_JSON');
			const jsonDef = document.getElementById('json_definition');
			const guidDef = document.getElementById('guid_definition');

			if (rowFlash) rowFlash.style.display = 'none';
			if (flashSize) flashSize.innerHTML = '';
			if (rowCpu) rowCpu.style.display = 'none';
			if (boardModel) boardModel.innerHTML = '';
			if (rowFcpu160) rowFcpu160.style.display = 'none';
			if (rowGuid) rowGuid.style.display = 'none';
			if (rowJson) rowJson.style.display = 'none';
			if (jsonDef) jsonDef.value = '';
			if (guidDef) guidDef.value = '';

			document.querySelectorAll('.control').forEach(el => {
				el.checked = false;
				el.disabled = false;
			});

			if (id === 'GUID_DEFINED' || id === 'JSON_DEFINED') {
				applySoc('');
			}
			if (id === 'GUID_DEFINED') {
				if (rowGuid) rowGuid.style.display = 'block';
				readyForSubmit = false;
			} else if (id === 'JSON_DEFINED') {
				if (rowJson) rowJson.style.display = 'block';
				readyForSubmit = false;
			} else {
				readyForSubmit = true;
				fetch(submitUrl, {
					method: 'POST',
					body: new URLSearchParams({ action: 'changeBoard', board: id }),
					headers: {
						'Accept': 'application/json',
						'X-Requested-With': 'XMLHttpRequest'
					}
				})
				.then(res => res.json())
				.then(boards => {
					setCompilationOptions(boards);
				});
			}
		}

		// Obsługa zmiany JSON definition
		if (e.target.id === 'json_definition') {
			const id = e.target.value;
			fetch(submitUrl, {
				method: 'POST',
				body: new URLSearchParams({ action: 'getFromJson', json_definition: id }),
				headers: {
				'Accept': 'application/json',
				'X-Requested-With': 'XMLHttpRequest'
			}
			})
			.then(res => res.json())
			.then(data => setBoardIfAjaxSuccess(data, null, null));
		}

		// Obsługa zmiany GUID definition
		if (e.target.id === 'guid_definition') {
			const id = e.target.value;
			fetch(submitUrl, {
				method: 'POST',
				body: new URLSearchParams({ action: 'getFromGuid', guid_definition: id }),
				headers: {
				'Accept': 'application/json',
				'X-Requested-With': 'XMLHttpRequest'
			}
			})
			.then(res => res.json())
			.then(data => {
				// Zamówienie z innego trybu (/, /test, /fork, /fork-test) — GUID zawiera tryb, więc ponowienie tylko
				// na stronie tamtego trybu; formularz przechodzi tam z GUID w adresie
				if (data.success && data.mode && appConfig.mode && data.mode !== appConfig.mode) {
					if (data.modeReady) {
						window.location = data.modeUrl + '?guid=' + encodeURIComponent(id);
					} else {
						readyForSubmit = false;
						showDataError({ error: data.modeError, details: '' });
					}
					return;
				}
				document.querySelectorAll('.guid').forEach(el => {
					el.checked = false;
					el.disabled = false;
				});
				setBoardIfAjaxSuccess(data, null, null);
				const boardGuid = document.getElementById('board_guid');
				if (boardGuid) boardGuid.value = data.boardGuid;
			});
		}
	});

	// Obsługa click — flagi, download, close
	document.addEventListener('click', function(e) {
		// Flagi językowe
		if (e.target.classList.contains('flag-icon')) {
			window.location = langUrl + e.target.dataset.lang;
		}

		// Przyciski pobierania firmware
		if (e.target.id === 'btn_download' || e.target.id === 'btn_download_gz') {
			window.location = e.target.src;
		}

		// Przycisk zamknięcia
		if (e.target.classList.contains('closebtn')) {
			const msgBox = document.getElementById('msgBox');
			if (msgBox) msgBox.style.display = 'none';
		}

		// Przycisk kopiowania OTA
		if (e.target.id === 'copy_ota_url') {
			copyOtaUrl();
		}
	});

	// Obsługa Enter w formularzu
	document.addEventListener('keydown', function(e) {
		if (e.key === 'Enter' && e.target.tagName === 'FORM') {
			e.preventDefault();
			return false;
		}
	});
});

// Strona otwarta z GUID w adresie (?guid=, np. po przejściu z innego trybu) — wczytanie płytki zamówienia
document.addEventListener('DOMContentLoaded', function() {
	const board = document.getElementById('board');
	const guid = document.getElementById('guid_definition');
	if (!appConfig.guid || !board || !guid) return;
	board.value = 'GUID_DEFINED';
	board.dispatchEvent(new Event('change', { bubbles: true }));
	guid.value = appConfig.guid;
	guid.dispatchEvent(new Event('change', { bubbles: true }));
});

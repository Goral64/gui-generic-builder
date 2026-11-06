// Panel administracyjny — potwierdzenia działań (bez kodu w atrybutach HTML, zgodnie z CSP)
document.addEventListener('click', function (event) {
    const trigger = event.target.closest('[data-confirm]');
    if (trigger && !window.confirm(trigger.dataset.confirm)) {
        event.preventDefault();
    }
});

// Kopiowanie do schowka (przyciski z atrybutem data-copy). Po HTTP z adresu IP przeglądarka nie udostępnia
// API schowka — wtedy kopiowanie przez tymczasowe pole tekstowe.
document.addEventListener('click', function (event) {
	const przycisk = event.target.closest('[data-copy]');
	if (!przycisk) {
		return;
	}
	const tekst = przycisk.dataset.copy;
	const potwierdz = function () {
		const poprzedni = przycisk.textContent;
		przycisk.textContent = '✓';
		setTimeout(function () { przycisk.textContent = poprzedni; }, 1200);
	};
	if (navigator.clipboard && window.isSecureContext) {
		navigator.clipboard.writeText(tekst).then(potwierdz);
		return;
	}
	const pole = document.createElement('textarea');
	pole.value = tekst;
	pole.setAttribute('readonly', '');
	pole.className = 'copy-helper';
	document.body.appendChild(pole);
	pole.select();
	try {
		if (document.execCommand('copy')) {
			potwierdz();
		}
	} finally {
		document.body.removeChild(pole);
	}
});

// Monitoring — odświeżanie danych bez przeładowania strony (co tyle sekund, ile podaje data-interval)
(function () {
	const root = document.getElementById('monitoring');
	if (!root) {
		return;
	}

	const STANY = { waiting: 'w kolejce', running: 'w toku', test: 'testowe' };

	function tekst(id, wartosc) {
		const el = document.getElementById(id);
		if (el) {
			el.textContent = wartosc;
		}
	}

	function czas(sekundy) {
		return sekundy ? new Date(sekundy * 1000).toLocaleTimeString('pl-PL') : '—';
	}

	function rozmiar(bajty) {
		if (!bajty) {
			return '0 MB';
		}
		const mb = bajty / 1048576;
		return mb >= 1024 ? (mb / 1024).toFixed(1) + ' GB' : mb.toFixed(1) + ' MB';
	}

	function wiersz(komorki, klasaWyniku) {
		const tr = document.createElement('tr');
		komorki.forEach(function (wartosc) {
			const td = document.createElement('td');
			td.textContent = wartosc;
			tr.appendChild(td);
		});
		if (klasaWyniku) {
			tr.lastChild.className = klasaWyniku;
		}
		return tr;
	}

	// Adres szczegółów kompilacji — wzór z samych zer podmieniany na hash
	function linkKompilacji(hash) {
		const a = document.createElement('a');
		a.href = (root.dataset.buildUrl || '').replace(/0{32}/, hash);
		a.title = hash;
		const code = document.createElement('code');
		code.textContent = hash.slice(0, 8);
		a.appendChild(code);
		return a;
	}

	function pusty(kolumny, tekstPusty) {
		const tr = document.createElement('tr');
		const td = document.createElement('td');
		td.colSpan = kolumny;
		td.textContent = tekstPusty;
		tr.appendChild(td);
		return tr;
	}

	function rysujKolejke(dane) {
		const tbody = document.getElementById('mon-queue');
		if (!tbody) {
			return;
		}
		tbody.textContent = '';
		if (!dane.queue.length) {
			tbody.appendChild(pusty(5, 'Kolejka jest pusta.'));
			return;
		}
		dane.queue.forEach(function (zadanie) {
			const tr = wiersz([
				STANY[zadanie.state] || zadanie.state,
				'',
				zadanie.guiVer,
				zadanie.lang,
				czas(zadanie.queuedAt)
			]);
			tr.children[1].appendChild(linkKompilacji(zadanie.hash));
			tbody.appendChild(tr);
		});
	}

	function rysujUslugi(dane) {
		const tbody = document.getElementById('mon-containers');
		if (!tbody) {
			return;
		}
		tbody.textContent = '';
		const kontenery = (dane.status && dane.status.containers) || [];
		if (!kontenery.length) {
			tbody.appendChild(pusty(4, 'Brak danych — sprawdź, czy działa usługa scheduler.'));
			return;
		}
		kontenery.forEach(function (kontener) {
			const od = kontener.startedAt ? new Date(kontener.startedAt).toLocaleString('pl-PL') : '—';
			const tr = wiersz([kontener.service, kontener.status, od, String(kontener.restarts)]);
			if (!kontener.healthy) {
				tr.className = 'mon-unhealthy';
			}
			tbody.appendChild(tr);
		});
	}

	function rysujZasoby(dane) {
		const status = dane.status || {};
		if (status.disk) {
			tekst('mon-disk', rozmiar(status.disk.free) + ' wolne z ' + rozmiar(status.disk.total) + ' (' + status.disk.usedPercent + '% zajęte)');
		}
		tekst('mon-db', rozmiar(status.databaseBytes || 0));
		const system = status.system;
		if (system) {
			tekst('mon-cpu', system.cpus + ' rdzeni, obciążenie ' + system.load.map(function (l) { return l.toFixed(2); }).join(' / '));
			tekst('mon-mem', rozmiar(system.memAvailable) + ' wolne z ' + rozmiar(system.memTotal));
			tekst('mon-procs', 'wątki na serwerze: ' + system.threads + (system.threadsMax ? ' z ' + system.threadsMax : '')
				+ ' · kompilator (cc1plus) w tym builderze: ' + system.compilers
				+ (system.zombies !== undefined ? ' · zombie: ' + system.zombies : ''));
		}
		const ostrzezenia = document.getElementById('mon-warnings');
		if (ostrzezenia) {
			ostrzezenia.textContent = '';
			(status.warnings || []).forEach(function (opis) {
				const li = document.createElement('li');
				li.textContent = opis;
				ostrzezenia.appendChild(li);
			});
			ostrzezenia.hidden = !(status.warnings || []).length;
		}
		const katalogi = status.dataDirSizes || {};
		const opis = Object.keys(katalogi).map(function (nazwa) {
			return nazwa + ': ' + rozmiar(katalogi[nazwa]);
		}).join(' · ');
		tekst('mon-dirs', opis || '—');
	}

	function rysuj(dane) {
		tekst('mon-running', dane.queueCounts.running);
		tekst('mon-waiting', dane.queueCounts.waiting);
		tekst('mon-test', dane.queueCounts.test);
		tekst('mon-day', dane.stats.day.total);
		tekst('mon-day-errors', dane.stats.day.error);
		tekst('mon-day-avg', dane.stats.day.avgSeconds ? dane.stats.day.avgSeconds + ' s' : '—');
		tekst('mon-updated', 'odświeżono ' + czas(dane.serverTime));
		rysujKolejke(dane);
		rysujUslugi(dane);
		rysujZasoby(dane);
	}

	function pobierz() {
		fetch(root.dataset.url, { headers: { Accept: 'application/json' } })
			.then(function (odpowiedz) {
				if (!odpowiedz.ok) {
					throw new Error('HTTP ' + odpowiedz.status);
				}
				return odpowiedz.json();
			})
			.then(rysuj)
			.catch(function () {
				tekst('mon-updated', 'brak połączenia z serwerem');
			});
	}

	pobierz();
	setInterval(pobierz, (parseInt(root.dataset.interval, 10) || 30) * 1000);
})();

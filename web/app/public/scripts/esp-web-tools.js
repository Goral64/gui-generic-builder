// Obsługa strony ESP Web Tools — wybór firmware i aktualizacja przycisku instalacji
document.addEventListener('DOMContentLoaded', function() {
	const selFirmware = document.getElementById('sel-firmware');
	const espInstallButtons = document.querySelectorAll('esp-web-install-button');

	// Ustaw początkowy manifest
	const firmwareUrl = selFirmware.value;
	espInstallButtons.forEach(button => {
		button.manifest = firmwareUrl;
	});

	// Aktualizuj manifest przy zmianie selecta
	selFirmware.addEventListener('change', function() {
		console.log(this);
		espInstallButtons.forEach(button => {
			button.manifest = this.value;
		});
	});
});

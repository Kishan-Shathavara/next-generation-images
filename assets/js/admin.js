(function () {
	'use strict';

	const startBtn = document.getElementById('ngi-start-bulk');
	const forceBox = document.getElementById('ngi-force-regenerate');
	const progressWrap = document.getElementById('ngi-progress-wrap');
	const progressBar = document.getElementById('ngi-progress-bar');
	const progressText = document.getElementById('ngi-progress-text');
	const errorsList = document.getElementById('ngi-errors');

	if (!startBtn || typeof window.ngiAdmin === 'undefined') {
		return;
	}

	async function apiFetch(path, options) {
		const res = await fetch(window.ngiAdmin.restUrl + path, {
			...options,
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': window.ngiAdmin.nonce,
				...(options && options.headers ? options.headers : {}),
			},
		});
		return res.json();
	}

	async function refreshStats() {
		const stats = await apiFetch('/stats', { method: 'GET' });
		document.getElementById('ngi-stat-total').textContent = stats.total ?? 0;
		document.getElementById('ngi-stat-remaining').textContent = stats.remaining ?? 0;
		document.getElementById('ngi-stat-webp').textContent = stats.converted?.webp ?? 0;
		document.getElementById('ngi-stat-avif').textContent = stats.converted?.avif ?? 0;
	}

	startBtn.addEventListener('click', async function () {
		startBtn.disabled = true;
		errorsList.innerHTML = '';
		progressWrap.hidden = false;
		progressBar.style.width = '0%';
		progressText.textContent = 'Scanning images...';

		try {
			const force = forceBox && forceBox.checked ? '1' : '0';
			const discovery = await apiFetch('/paths?force=' + force, { method: 'GET' });
			const chunks = discovery.chunks || [];

			if (chunks.length === 0) {
				progressBar.style.width = '100%';
				progressText.textContent = 'All images are already converted.';
				await refreshStats();
				startBtn.disabled = false;
				return;
			}

			let processed = 0;
			let convertedCount = 0;

			for (let i = 0; i < chunks.length; i++) {
				const res = await apiFetch('/regenerate', {
					method: 'POST',
					body: JSON.stringify({
						paths: chunks[i],
						force: force === '1',
					}),
				});

				processed += chunks[i].length;
				convertedCount += res.converted || 0;

				const pct = Math.round(((i + 1) / chunks.length) * 100);
				progressBar.style.width = pct + '%';
				progressText.textContent = `Processed ${processed} / ${discovery.total_paths} source files (${convertedCount} outputs created)...`;

				if (Array.isArray(res.errors)) {
					res.errors.forEach(function (err) {
						const li = document.createElement('li');
						li.textContent = err;
						errorsList.appendChild(li);
					});
				}
			}

			progressText.textContent = `Done! Created ${convertedCount} WebP/AVIF files.`;
			await refreshStats();
		} catch (e) {
			progressText.textContent = 'Bulk optimization failed: ' + e.message;
		} finally {
			startBtn.disabled = false;
		}
	});
})();

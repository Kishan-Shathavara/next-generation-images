import * as React from 'react';
import { createRoot } from 'react-dom/client';

window.wp = window.wp || {};
window.wp.element = {
	...React,
	createRoot,
};

window.ngiAdmin = {
	restUrl: 'demo://ngi',
	nonce: 'demo-nonce',
	iconUrl: './menu-icon.svg',
};

const SAMPLE_FILES = Array.from({ length: 18 }, (_, i) => `/wp-content/uploads/2026/11/sample-photo-${i + 1}.jpg`);

let state = {
	settings: {
		enabled: true,
		output_formats: ['webp', 'avif'],
		conversion_method: 'gd',
		quality: 80,
		quality_webp: 80,
		quality_avif: 65,
		max_width: 0,
		max_height: 0,
		loader_type: 'htaccess',
		enable_picture: false,
		supported_extensions: ['jpg', 'jpeg', 'png'],
		supported_directories: ['uploads'],
		excluded_directories: '',
		auto_conversion: true,
		only_smaller: true,
		keep_metadata: false,
		delete_on_uninstall: false,
	},
	convertedCount: 10,
	cron: { active: false, total: 0, processed: 0, converted: 0 },
};

function computeStats() {
	const total = SAMPLE_FILES.length;
	const done = Math.min(total, state.convertedCount);
	const remaining = Math.max(0, total - done);
	const origBytes = done * 420000;
	const optBytes = done * 68000;
	return {
		total,
		remaining,
		converted: {
			webp: state.settings.output_formats.includes('webp') ? done : 0,
			avif: state.settings.output_formats.includes('avif') ? done : 0,
		},
		savings: {
			original_bytes: origBytes,
			optimized_bytes: optBytes,
			saved_bytes: origBytes - optBytes,
			saved_percent: origBytes > 0 ? Math.round(((origBytes - optBytes) / origBytes) * 100) : 0,
		},
		cron: state.cron,
	};
}

function renderCanvasPreview(qualityAvif, qualityWebp) {
	const canvas = document.createElement('canvas');
	canvas.width = 320;
	canvas.height = 180;
	const ctx = canvas.getContext('2d');
	const grad = ctx.createLinearGradient(0, 0, 320, 180);
	grad.addColorStop(0, '#1e1b4b');
	grad.addColorStop(0.5, '#4f46e5');
	grad.addColorStop(1, '#10b981');
	ctx.fillStyle = grad;
	ctx.fillRect(0, 0, 320, 180);
	ctx.fillStyle = 'rgba(255,255,255,0.9)';
	ctx.beginPath();
	ctx.arc(160, 90, 42, 0, Math.PI * 2);
	ctx.fill();

	const origData = canvas.toDataURL('image/png');
	const webpData = canvas.toDataURL('image/webp', Math.max(0.1, Math.min(0.99, qualityWebp / 100)));
	const origBytes = Math.round((origData.length * 3) / 4);
	const webpBytes = Math.round((webpData.length * 3) / 4);
	const avifBytes = Math.max(1200, Math.round(webpBytes * (0.55 + (qualityAvif / 400))));

	return {
		original: { bytes: origBytes, data: origData },
		avif: { bytes: avifBytes, data: webpData },
		webp: { bytes: webpBytes, data: webpData },
	};
}

const nativeFetch = window.fetch.bind(window);
window.fetch = async (input, init = {}) => {
	const url = typeof input === 'string' ? input : input.url;
	if (!url.startsWith('demo://ngi')) {
		return nativeFetch(input, init);
	}

	const path = url.replace('demo://ngi', '').split('?')[0];
	const query = url.includes('?') ? new URLSearchParams(url.split('?')[1]) : new URLSearchParams();
	const body = init.body ? JSON.parse(init.body) : {};

	await new Promise((r) => setTimeout(r, path === '/regenerate' ? 350 : 180));

	const jsonResponse = (data, status = 200) =>
		new Response(JSON.stringify(data), {
			status,
			headers: { 'Content-Type': 'application/json' },
		});

	if (path === '/settings' && (!init.method || init.method === 'GET')) {
		return jsonResponse({
			settings: state.settings,
			stats: computeStats(),
			cron: state.cron,
			capabilities: {
				gd_webp: true,
				gd_avif: true,
				imagick_webp: true,
				imagick_avif: true,
			},
			environment: {
				is_nginx: false,
				htaccess_writable: true,
				server_software: 'Demo Static Runner',
				nginx_snippet: '# Add inside http { ... }:\nmap $http_accept $ngi_ext {\n    default "";\n    "~*image/avif" ".avif";\n    "~*image/webp" ".webp";\n}\n\n# Add inside server { ... }:\nlocation ~* ^(/wp-content/.+\\.(?:jpg|jpeg|png|gif))$ {\n    add_header Vary Accept;\n    try_files $1$ngi_ext $uri =404;\n}',
			},
		});
	}

	if (path === '/settings' && init.method === 'POST') {
		state.settings = { ...state.settings, ...body };
		return jsonResponse({
			settings: state.settings,
			stats: computeStats(),
			message: 'Settings saved, delivery rules updated, and caches purged.',
		});
	}

	if (path === '/stats') {
		return jsonResponse(computeStats());
	}

	if (path === '/paths') {
		const force = query.get('force') === '1';
		const pending = force ? SAMPLE_FILES : SAMPLE_FILES.slice(state.convertedCount);
		const chunks = [];
		for (let i = 0; i < pending.length; i += 3) {
			chunks.push(pending.slice(i, i + 3));
		}
		return jsonResponse({ total_paths: pending.length, chunks });
	}

	if (path === '/regenerate') {
		const paths = Array.isArray(body.paths) ? body.paths : [];
		state.convertedCount = Math.min(SAMPLE_FILES.length, state.convertedCount + paths.length);
		const fmtCount = Math.max(1, state.settings.output_formats.length);
		return jsonResponse({
			converted: paths.length * fmtCount,
			skipped: 0,
			errors: [],
			bytes_before: paths.length * 420000,
			bytes_after: paths.length * 68000,
			remaining_paths: [],
			files: paths.map((p) => p.split('/').pop()),
		});
	}

	if (path === '/cron/start') {
		state.cron = { active: true, total: SAMPLE_FILES.length - state.convertedCount, processed: 0, converted: 0 };
		return jsonResponse(state.cron);
	}

	if (path === '/cron/stop') {
		state.cron = { ...state.cron, active: false };
		return jsonResponse(state.cron);
	}

	if (path === '/test-delivery') {
		return jsonResponse({
			loader_type: state.settings.loader_type,
			avif: { ok: true, content_type: 'image/avif' },
			webp: { ok: true, content_type: 'image/webp' },
		});
	}

	if (path === '/preview') {
		return jsonResponse(renderCanvasPreview(body.quality_avif ?? 65, body.quality_webp ?? 80));
	}

	return jsonResponse({ error: 'Not found' }, 404);
};

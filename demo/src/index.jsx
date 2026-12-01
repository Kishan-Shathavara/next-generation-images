import { useState, useEffect, useMemo } from 'react';
import { createRoot } from 'react-dom/client';

const REPO_URL = 'https://github.com/Kishan-Shathavara/next-generation-images';
const RELEASES_URL = `${REPO_URL}/releases/latest`;
const ACTIONS_URL = `${REPO_URL}/actions`;

const DELIVERY_MODES = [
	{
		id: 'htaccess',
		name: '.htaccess Rewrite',
		badge: 'Fastest · Apache / LiteSpeed',
		summary: 'Zero-PHP static serving via mod_rewrite using exact WP_CONTENT_DIR paths.',
		snippet: `RewriteCond %{HTTP_ACCEPT} image/avif [OR]
RewriteCond %{HTTP_USER_AGENT} (iPhone|iPad).*OS\\ 1[6-9]_
RewriteCond ".../uploads-ngi/$1.$2.avif" -f
RewriteRule ^(.+)\\.(jpg|jpeg|png)$ uploads-ngi/$1.$2.avif [NC,T=image/avif,L]`,
	},
	{
		id: 'bypassing',
		name: 'Nginx / CDN Bypassing',
		badge: '-optimized Suffix',
		summary: 'Appends -optimized to image URLs in HTML so CDNs and proxies never serve stale cached originals.',
		snippet: `<img src="/wp-content/uploads/2026/11/hero-optimized.jpg" alt="Hero" />`,
	},
	{
		id: 'passthru',
		name: 'Pass-Thru PHP',
		badge: 'No .htaccess Needed',
		summary: 'Standalone ngi-passthru.php streams AVIF/WebP directly without bootstrapping WordPress core.',
		snippet: `GET /wp-content/ngi-passthru.php?src=https://site.com/wp-content/uploads/hero.jpg
→ Vary: Accept, User-Agent | Content-Type: image/avif`,
	},
	{
		id: 'picture',
		name: '<picture> Tag Rewriter',
		badge: 'CDN-Safe HTML',
		summary: 'Wraps <img> in <picture> with <source> tags, preserving srcset, sizes, lazy-load data-srcset, and inline background-image image-set().',
		snippet: `<picture>
  <source srcset=".../hero.jpg.avif" type="image/avif">
  <source srcset=".../hero.jpg.webp" type="image/webp">
  <img src=".../hero.jpg" alt="Hero">
</picture>`,
	},
];

const FEATURE_CARDS = [
	{
		title: '100% Local AVIF & WebP',
		tag: 'GD + Imagick',
		desc: 'Converts JPG, PNG, and animated GIFs (via Imagick) locally using PHP GD or Imagick — zero external APIs or per-image fees.',
		accent: 'border-indigo-200 bg-indigo-50/60',
		tagColor: 'bg-indigo-600 text-white',
	},
	{
		title: 'Smart Size & Dimension Guard',
		tag: 'Zero Bloat',
		desc: 'Discards converted files larger than the original (.deleted marker), normalizes EXIF orientation, and supports max width/height caps.',
		accent: 'border-emerald-200 bg-emerald-50/60',
		tagColor: 'bg-emerald-600 text-white',
	},
	{
		title: 'Built for 5,000+ Images',
		tag: 'Resilient',
		desc: '2× concurrent batch workers, 22s soft time-budget guards, automatic retry with backoff, Pause/Resume/Stop, and unattended WP-Cron.',
		accent: 'border-violet-200 bg-violet-50/60',
		tagColor: 'bg-violet-600 text-white',
	},
	{
		title: 'iOS, Safari & Android Ready',
		tag: 'All Browsers',
		desc: 'Combines Accept header negotiation with iOS 14–16+, macOS Safari, and Android User-Agent fallbacks plus Vary: Accept, User-Agent.',
		accent: 'border-sky-200 bg-sky-50/60',
		tagColor: 'bg-sky-600 text-white',
	},
	{
		title: 'Media Library & ACF Usage',
		tag: 'Deep Scan',
		desc: 'Inspect per-image AVIF/WebP savings in Attachment Details and see every Post, Page, Featured Image, WooCommerce Gallery, Elementor, and ACF field using it.',
		accent: 'border-amber-200 bg-amber-50/60',
		tagColor: 'bg-amber-600 text-white',
	},
	{
		title: 'WP-CLI, Cache Purge & Safe Uninstall',
		tag: 'Production Grade',
		desc: 'Includes wp ngi calculate/regenerate, auto-purges WP Rocket/LiteSpeed/W3TC/SG Optimizer, and preserves settings unless delete-on-uninstall is checked.',
		accent: 'border-slate-200 bg-white',
		tagColor: 'bg-slate-800 text-white',
	},
];

function ShowcaseApp() {
	const [avifQuality, setAvifQuality] = useState(65);
	const [webpQuality, setWebpQuality] = useState(80);
	const [activeMode, setActiveMode] = useState('htaccess');
	const [cardOptimized, setCardOptimized] = useState(false);
	const [cardBusy, setCardBusy] = useState(false);
	const [previewData, setPreviewData] = useState(null);

	useEffect(() => {
		const canvas = document.createElement('canvas');
		canvas.width = 360;
		canvas.height = 200;
		const ctx = canvas.getContext('2d');
		const grad = ctx.createLinearGradient(0, 0, 360, 200);
		grad.addColorStop(0, '#0f172a');
		grad.addColorStop(0.5, '#4f46e5');
		grad.addColorStop(1, '#10b981');
		ctx.fillStyle = grad;
		ctx.fillRect(0, 0, 360, 200);
		ctx.fillStyle = 'rgba(255,255,255,0.92)';
		ctx.beginPath();
		ctx.arc(180, 100, 46, 0, Math.PI * 2);
		ctx.fill();

		const origUrl = canvas.toDataURL('image/png');
		const webpUrl = canvas.toDataURL('image/webp', Math.max(0.1, Math.min(0.99, webpQuality / 100)));
		const origBytes = Math.round((origUrl.length * 3) / 4);
		const webpBytes = Math.round((webpUrl.length * 3) / 4);
		const avifBytes = Math.max(1100, Math.round(webpBytes * (0.52 + avifQuality / 380)));

		setPreviewData({ origUrl, webpUrl, origBytes, webpBytes, avifBytes });
	}, [avifQuality, webpQuality]);

	const selectedMode = useMemo(
		() => DELIVERY_MODES.find((m) => m.id === activeMode) || DELIVERY_MODES[0],
		[activeMode]
	);

	function simulateOptimize() {
		setCardBusy(true);
		setTimeout(() => {
			setCardOptimized(true);
			setCardBusy(false);
		}, 400);
	}

	return (
		<div className="font-sans text-slate-900">
			{/* Top Navbar */}
			<nav className="bg-white border-b border-slate-200 sticky top-0 z-40">
				<div className="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
					<div className="flex items-center gap-3">
						<img src="./menu-icon.svg" alt="Next Generation Images" className="w-8 h-8 rounded-lg" />
						<span className="font-bold text-base tracking-tight text-slate-900">
							Next Generation Images
						</span>
						<span className="hidden sm:inline-block px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
							WordPress Plugin
						</span>
					</div>
					<div className="flex items-center gap-2.5">
						<a
							href={REPO_URL}
							target="_blank"
							rel="noopener noreferrer"
							className="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 no-underline"
						>
							GitHub
						</a>
						<a
							href={RELEASES_URL}
							target="_blank"
							rel="noopener noreferrer"
							className="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 shadow-sm no-underline"
						>
							Download ZIP
						</a>
					</div>
				</div>
			</nav>

			{/* Hero */}
			<header className="bg-gradient-to-br from-slate-900 via-slate-900 to-indigo-950 text-white py-16 px-4 sm:px-6">
				<div className="max-w-6xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
					<div className="lg:col-span-7">
						<div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-xs font-semibold mb-5">
							100% Local Conversion · GPL-2.0 · Zero Licensing Limits
						</div>
						<h1 className="text-3xl sm:text-5xl font-extrabold tracking-tight leading-tight m-0 text-white">
							Serve <span className="text-indigo-400">AVIF</span> &amp;{' '}
							<span className="text-emerald-400">WebP</span> Automatically on WordPress
						</h1>
						<p className="mt-4 text-base text-slate-300 leading-relaxed max-w-2xl">
							Convert JPG, PNG, and animated GIFs locally using PHP GD or Imagick. Deliver AVIF first to supported browsers, seamlessly fall back to WebP, and scale effortlessly past 5,000+ images.
						</p>

						<div className="flex flex-wrap gap-3 mt-7">
							<a
								href={ACTIONS_URL}
								target="_blank"
								rel="noopener noreferrer"
								className="px-5 py-3 rounded-xl text-sm font-semibold text-white bg-gradient-to-r from-indigo-500 to-violet-600 hover:from-indigo-600 hover:to-violet-700 shadow-lg shadow-indigo-500/25 no-underline"
							>
								Get Latest Build ZIP
							</a>
							<a
								href="#playground"
								className="px-5 py-3 rounded-xl text-sm font-semibold text-slate-200 bg-white/10 hover:bg-white/15 border border-white/15 no-underline"
							>
								Explore Interactive Features
							</a>
						</div>
					</div>

					{/* Hero Browser Negotiation Visual */}
					<div className="lg:col-span-5 bg-white/5 border border-white/10 rounded-2xl p-5 backdrop-blur-sm space-y-3">
						<div className="text-xs font-bold uppercase tracking-wider text-slate-400">
							Automatic Format Negotiation
						</div>
						<div className="p-3.5 rounded-xl bg-indigo-500/20 border border-indigo-400/40 flex items-center justify-between">
							<div>
								<div className="text-xs font-bold text-white">1. Browser supports AVIF</div>
								<div className="text-[11px] text-indigo-200">Chrome, Edge, Firefox, iOS 16+, Safari 16+</div>
							</div>
							<span className="px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-500 text-white">
								Serve .avif
							</span>
						</div>
						<div className="p-3.5 rounded-xl bg-emerald-500/20 border border-emerald-400/40 flex items-center justify-between">
							<div>
								<div className="text-xs font-bold text-white">2. Else supports WebP</div>
								<div className="text-[11px] text-emerald-200">iOS 14–15, Safari 14–15, Android WebView</div>
							</div>
							<span className="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500 text-white">
								Serve .webp
							</span>
						</div>
						<div className="p-3.5 rounded-xl bg-slate-800/80 border border-slate-700 flex items-center justify-between">
							<div>
								<div className="text-xs font-bold text-slate-200">3. Legacy Fallback</div>
								<div className="text-[11px] text-slate-400">Older browsers receive original JPG/PNG</div>
							</div>
							<span className="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-700 text-slate-200">
								Original
							</span>
						</div>
					</div>
				</div>
			</header>

			<main className="max-w-6xl mx-auto px-4 sm:px-6 py-12 space-y-14">
				{/* Features Grid */}
				<section>
					<div className="mb-6">
						<h2 className="text-2xl font-bold text-slate-900 m-0">Everything Built In</h2>
						<p className="text-sm text-slate-600 mt-1 mb-0">
							Designed for speed, host compatibility, and zero external dependencies.
						</p>
					</div>
					<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
						{FEATURE_CARDS.map((f) => (
							<div key={f.title} className={`rounded-2xl border p-5 shadow-sm ${f.accent}`}>
								<span className={`inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold mb-3 ${f.tagColor}`}>
									{f.tag}
								</span>
								<h3 className="text-base font-bold text-slate-900 m-0">{f.title}</h3>
								<p className="text-xs text-slate-600 leading-relaxed mt-2 mb-0">{f.desc}</p>
							</div>
						))}
					</div>
				</section>

				{/* Interactive Playground: Quality Preview + Attachment Details */}
				<section id="playground" className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
					{/* Live Quality Comparison */}
					<div className="lg:col-span-7 bg-white border border-slate-200 rounded-2xl p-6 shadow-sm">
						<h2 className="text-lg font-bold text-slate-900 m-0">
							Interactive Quality &amp; Savings Simulator
						</h2>
						<p className="text-xs text-slate-500 mt-1 mb-5">
							Adjust AVIF and WebP compression sliders to preview real-time file size savings.
						</p>

						<div className="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-xl bg-indigo-50/60 border border-indigo-100 mb-5">
							<div>
								<label className="block text-xs font-semibold text-slate-800 mb-1.5">
									AVIF Quality: <span className="text-indigo-600">{avifQuality}%</span>
								</label>
								<input
									type="range"
									min="10"
									max="99"
									value={avifQuality}
									onChange={(e) => setAvifQuality(Number(e.target.value))}
									className="w-full accent-indigo-600"
								/>
							</div>
							<div>
								<label className="block text-xs font-semibold text-slate-800 mb-1.5">
									WebP Quality: <span className="text-emerald-600">{webpQuality}%</span>
								</label>
								<input
									type="range"
									min="10"
									max="99"
									value={webpQuality}
									onChange={(e) => setWebpQuality(Number(e.target.value))}
									className="w-full accent-emerald-600"
								/>
							</div>
						</div>

						{previewData && (
							<div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
								<div className="bg-slate-50 border border-slate-200 rounded-xl p-3 text-center">
									<img src={previewData.origUrl} alt="Original" className="w-full rounded-lg mb-2" />
									<strong className="block text-xs text-slate-900">Original PNG</strong>
									<span className="text-xs text-slate-500">{previewData.origBytes} B</span>
								</div>
								<div className="bg-gradient-to-br from-indigo-50 to-violet-100/70 border border-indigo-200 rounded-xl p-3 text-center">
									<img src={previewData.webpUrl} alt="AVIF estimate" className="w-full rounded-lg mb-2" />
									<strong className="block text-xs text-indigo-950">AVIF ({avifQuality}%)</strong>
									<span className="text-xs font-bold text-indigo-700">
										~{previewData.avifBytes} B (-{Math.max(0, Math.round(((previewData.origBytes - previewData.avifBytes) / previewData.origBytes) * 100))}%)
									</span>
								</div>
								<div className="bg-gradient-to-br from-emerald-50 to-teal-100/70 border border-emerald-200 rounded-xl p-3 text-center">
									<img src={previewData.webpUrl} alt="WebP" className="w-full rounded-lg mb-2" />
									<strong className="block text-xs text-emerald-950">WebP ({webpQuality}%)</strong>
									<span className="text-xs font-bold text-emerald-700">
										{previewData.webpBytes} B (-{Math.max(0, Math.round(((previewData.origBytes - previewData.webpBytes) / previewData.origBytes) * 100))}%)
									</span>
								</div>
							</div>
						)}
					</div>

					{/* Interactive Attachment Details + ACF Usage Card */}
					<div className="lg:col-span-5 bg-white border border-slate-200 rounded-2xl p-6 shadow-sm">
						<h2 className="text-lg font-bold text-slate-900 m-0">
							Media Library &amp; ACF Usage Card
						</h2>
						<p className="text-xs text-slate-500 mt-1 mb-4">
							See conversion savings and every Post, Page, or ACF field using an image inside Attachment Details.
						</p>

						<div className="w-full max-w-[320px] mx-auto bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm">
							<div className="flex items-center justify-between px-3 py-2.5 bg-gradient-to-br from-slate-900 to-indigo-950 text-xs text-slate-300">
								<span>Original: <strong className="text-white">1.0 MB</strong></span>
								<span
									className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
										cardOptimized
											? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/35'
											: 'bg-amber-500/20 text-amber-300 border-amber-500/35'
									}`}
								>
									{cardOptimized ? 'Optimized' : 'Pending'}
								</span>
							</div>

							<div className="p-3 space-y-2.5">
								<div className="space-y-1.5">
									<div className={`flex items-center justify-between px-2.5 py-1.5 rounded-lg border text-xs ${cardOptimized ? 'border-indigo-200 bg-gradient-to-br from-indigo-50 to-violet-100' : 'border-slate-200 bg-slate-50'}`}>
										<strong className="text-slate-900">AVIF</strong>
										{cardOptimized ? (
											<span className="text-[11px] text-slate-700">
												70 KB <span className="ml-1 px-1.5 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-bold">-93%</span>
											</span>
										) : (
											<span className="text-[11px] text-slate-400">Not converted</span>
										)}
									</div>
									<div className={`flex items-center justify-between px-2.5 py-1.5 rounded-lg border text-xs ${cardOptimized ? 'border-emerald-200 bg-gradient-to-br from-emerald-50 to-teal-100' : 'border-slate-200 bg-slate-50'}`}>
										<strong className="text-slate-900">WebP</strong>
										{cardOptimized ? (
											<span className="text-[11px] text-slate-700">
												124 KB <span className="ml-1 px-1.5 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-bold">-88%</span>
											</span>
										) : (
											<span className="text-[11px] text-slate-400">Not converted</span>
										)}
									</div>
								</div>

								<div className="bg-slate-50 border border-slate-200 rounded-lg p-2 space-y-1.5">
									<div className="flex items-center justify-between text-[11px] font-bold text-slate-700">
										<span>Used In</span>
										<span className="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-600 text-[10px]">2 places</span>
									</div>
									<div className="bg-white border border-slate-200 rounded-md p-1.5 space-y-1">
										<div className="text-[11px] font-medium text-slate-900 leading-snug">
											Page #990: Referee Payment &amp; Registration
										</div>
										<span className="inline-block px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-semibold">
											ACF / Meta, Uploaded to
										</span>
									</div>
									<div className="bg-white border border-slate-200 rounded-md p-1.5 space-y-1">
										<div className="text-[11px] font-medium text-slate-900 leading-snug">
											Page #742: Junior Domestic (EDJBA)
										</div>
										<span className="inline-block px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-semibold">
											ACF / Meta
										</span>
									</div>
								</div>

								<button
									type="button"
									disabled={cardBusy}
									onClick={simulateOptimize}
									className={`w-full py-2 px-3 rounded-lg text-xs font-semibold cursor-pointer border-0 ${
										cardOptimized
											? 'bg-slate-100 text-slate-900 border border-slate-300 hover:bg-slate-200'
											: 'bg-gradient-to-r from-indigo-600 to-violet-600 text-white hover:from-indigo-700 hover:to-violet-700'
									}`}
								>
									{cardBusy ? 'Optimizing...' : cardOptimized ? 'Reconvert' : 'Optimize Now'}
								</button>
							</div>
						</div>
					</div>
				</section>

				{/* 4 Delivery Modes Explorer */}
				<section className="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm">
					<div className="mb-4">
						<h2 className="text-lg font-bold text-slate-900 m-0">4 Delivery Modes for Any Host</h2>
						<p className="text-xs text-slate-500 mt-1 mb-0">
							Works on Apache, LiteSpeed, Nginx, Cloudflare, and shared hosting.
						</p>
					</div>

					<div className="flex flex-wrap gap-2 mb-4">
						{DELIVERY_MODES.map((mode) => (
							<button
								key={mode.id}
								type="button"
								onClick={() => setActiveMode(mode.id)}
								className={`px-3.5 py-2 rounded-xl text-xs font-semibold cursor-pointer border transition-colors ${
									activeMode === mode.id
										? 'bg-indigo-600 border-indigo-600 text-white'
										: 'bg-slate-50 border-slate-200 text-slate-700 hover:border-indigo-400'
								}`}
							>
								{mode.name}
							</button>
						))}
					</div>

					<div className="p-4 rounded-xl bg-slate-50 border border-slate-200">
						<div className="flex flex-wrap items-center justify-between gap-2 mb-2">
							<strong className="text-sm text-slate-900">{selectedMode.name}</strong>
							<span className="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-100 text-sky-800">
								{selectedMode.badge}
							</span>
						</div>
						<p className="text-xs text-slate-600 mb-3 mt-0">{selectedMode.summary}</p>
						<pre className="m-0 p-3 rounded-lg bg-slate-900 text-slate-100 text-[11px] overflow-x-auto">
							{selectedMode.snippet}
						</pre>
					</div>
				</section>
			</main>

			<footer className="border-t border-slate-200 bg-white py-6 px-4 sm:px-6 text-center text-xs text-slate-500">
				Next Generation Images · GPL-2.0-or-later ·{' '}
				<a href={REPO_URL} target="_blank" rel="noopener noreferrer" className="text-indigo-600 font-semibold no-underline">
					GitHub Repository
				</a>
			</footer>
		</div>
	);
}

const container = document.getElementById('ngi-react-root');
if (container) {
	createRoot(container).render(<ShowcaseApp />);
}

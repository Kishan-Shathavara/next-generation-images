import BulkOptimizer from './components/BulkOptimizer';
import SettingsForm from './components/SettingsForm';

const { useState, useEffect, useCallback } = wp.element;

function formatBytes(bytes) {
	if (!bytes || bytes <= 0) return '0 B';
	const units = ['B', 'KB', 'MB', 'GB'];
	const i = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
	return `${(bytes / Math.pow(1024, i)).toFixed(i === 0 ? 0 : 1)} ${units[i]}`;
}

export default function App() {
	const [loading, setLoading] = useState(true);
	const [saving, setSaving] = useState(false);
	const [settings, setSettings] = useState(null);
	const [savedSnapshot, setSavedSnapshot] = useState('');
	const [stats, setStats] = useState({ total: 0, remaining: 0, converted: { webp: 0, avif: 0 } });
	const [cron, setCron] = useState(null);
	const [capabilities, setCapabilities] = useState({});
	const [environment, setEnvironment] = useState({ is_nginx: false, htaccess_writable: true });
	const [toast, setToast] = useState(null);

	const apiFetch = useCallback(async (path, options = {}) => {
		const res = await fetch(`${window.ngiAdmin.restUrl}${path}`, {
			...options,
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': window.ngiAdmin.nonce,
				...(options.headers || {}),
			},
		});
		const data = await res.json();
		if (!res.ok) {
			throw new Error(data.message || data.error || 'Request failed');
		}
		return data;
	}, []);

	const showToast = useCallback((message, type = 'success') => {
		setToast({ message, type });
		setTimeout(() => setToast(null), 3500);
	}, []);

	const refreshStats = useCallback(async () => {
		const nextStats = await apiFetch('/stats', { method: 'GET' });
		setStats(nextStats);
	}, [apiFetch]);

	useEffect(() => {
		let active = true;
		apiFetch('/settings', { method: 'GET' })
			.then((data) => {
				if (!active) return;
				setSettings(data.settings);
				setSavedSnapshot(JSON.stringify(data.settings));
				setStats(data.stats);
				setCron(data.cron || null);
				setCapabilities(data.capabilities || {});
				setEnvironment(data.environment || { is_nginx: false, htaccess_writable: true });
				setLoading(false);
			})
			.catch((err) => {
				if (!active) return;
				showToast(err.message, 'error');
				setLoading(false);
			});
		return () => {
			active = false;
		};
	}, [apiFetch, showToast]);

	async function handleSave(overrideSettings = null) {
		const payload = overrideSettings || settings;
		setSaving(true);
		try {
			const res = await apiFetch('/settings', {
				method: 'POST',
				body: JSON.stringify(payload),
			});
			setSettings(res.settings);
			setSavedSnapshot(JSON.stringify(res.settings));
			setStats(res.stats);
			showToast(
				res.settings.enabled
					? (res.message || 'Settings saved.')
					: 'Plugin disabled — WordPress is serving original images normally.'
			);
		} catch (err) {
			showToast(err.message, 'error');
		} finally {
			setSaving(false);
		}
	}

	function togglePluginEnabled() {
		const next = { ...settings, enabled: !settings.enabled };
		setSettings(next);
		handleSave(next);
	}

	if (loading || !settings) {
		return (
			<div className="max-w-7xl my-5 mr-5 mb-12 font-sans animate-pulse" aria-busy="true" aria-label="Loading Next Generation Images">
				<div className="flex flex-wrap items-center justify-between gap-4 mb-5 p-6 rounded-2xl bg-slate-900">
					<div className="space-y-2.5">
						<div className="flex items-center gap-3">
							<div className="w-8 h-8 rounded-lg bg-slate-700" />
							<div className="h-6 w-56 rounded-lg bg-slate-700" />
						</div>
						<div className="h-3.5 w-80 max-w-full rounded bg-slate-800" />
					</div>
					<div className="flex flex-col items-end gap-2.5">
						<div className="h-6 w-24 rounded-full bg-slate-700" />
						<div className="flex gap-1.5">
							<div className="h-5 w-20 rounded-full bg-slate-800" />
							<div className="h-5 w-20 rounded-full bg-slate-800" />
							<div className="h-5 w-24 rounded-full bg-slate-800" />
						</div>
					</div>
				</div>

				<div className="h-10 rounded-xl bg-slate-200 mb-5" />

				<div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 mb-5">
					{[0, 1, 2, 3].map((idx) => (
						<div key={idx} className="bg-white border border-slate-200 rounded-xl p-4 space-y-2">
							<div className="h-3 w-28 rounded bg-slate-200" />
							<div className="h-7 w-16 rounded bg-slate-300" />
							<div className="h-3 w-24 rounded bg-slate-100" />
						</div>
					))}
				</div>

				<div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
					<div className="lg:col-span-7 bg-white border border-slate-200 rounded-2xl p-6 space-y-5">
						<div className="space-y-2 pb-4 border-b border-slate-100">
							<div className="h-5 w-48 rounded bg-slate-200" />
							<div className="h-3 w-64 rounded bg-slate-100" />
						</div>
						<div className="grid grid-cols-2 gap-3">
							<div className="h-20 rounded-xl bg-slate-100" />
							<div className="h-20 rounded-xl bg-slate-100" />
						</div>
						<div className="grid grid-cols-2 gap-4">
							<div className="h-10 rounded-lg bg-slate-100" />
							<div className="h-10 rounded-lg bg-slate-100" />
						</div>
						<div className="h-10 rounded-lg bg-slate-100" />
						<div className="h-10 w-36 rounded-xl bg-slate-200" />
					</div>

					<div className="lg:col-span-5 bg-white border border-slate-200 rounded-2xl p-6 space-y-4">
						<div className="space-y-2 pb-4 border-b border-slate-100">
							<div className="h-5 w-36 rounded bg-slate-200" />
							<div className="h-3 w-52 rounded bg-slate-100" />
						</div>
						<div className="grid grid-cols-2 gap-2.5">
							{[0, 1, 2, 3].map((idx) => (
								<div key={idx} className="h-16 rounded-xl bg-slate-100" />
							))}
						</div>
						<div className="h-10 rounded-xl bg-slate-200" />
						<div className="grid grid-cols-2 gap-2.5">
							<div className="h-9 rounded-xl bg-slate-100" />
							<div className="h-9 rounded-xl bg-slate-100" />
						</div>
					</div>
				</div>
			</div>
		);
	}

	const hasAnyEncoder = !!(
		capabilities.gd_webp ||
		capabilities.gd_avif ||
		capabilities.imagick_webp ||
		capabilities.imagick_avif
	);

	const coveragePct =
		stats.total > 0 ? Math.round(((stats.total - (stats.remaining ?? 0)) / stats.total) * 100) : 0;

	return (
		<div className="max-w-7xl my-5 mr-5 mb-12 font-sans text-slate-900 antialiased">
			{toast && (
				<div
					className={`fixed top-12 right-6 z-50 px-4 py-3 rounded-xl font-semibold text-xs text-white shadow-xl transition-all ${
						toast.type === 'error' ? 'bg-rose-600' : 'bg-emerald-700'
					}`}
				>
					{toast.message}
				</div>
			)}

			<header className="flex flex-wrap items-center justify-between gap-4 mb-5 p-6 rounded-2xl bg-gradient-to-br from-slate-900 via-slate-900 to-indigo-950 text-white shadow-lg">
				<div>
					<div className="flex items-center gap-3">
						{window.ngiAdmin?.iconUrl && (
							<img src={window.ngiAdmin.iconUrl} alt="" className="w-8 h-8 shrink-0 rounded-lg" />
						)}
						<h1 className="m-0 text-xl font-bold tracking-tight text-white">
							Next Generation Images
						</h1>
					</div>
					<p className="mt-1.5 mb-0 text-xs text-slate-300">
						Automatic AVIF-first delivery with seamless WebP and original format fallback.
					</p>
				</div>

				<div className="flex flex-col items-end gap-2.5">
					<button
						type="button"
						role="switch"
						aria-checked={!!settings.enabled}
						disabled={saving}
						onClick={togglePluginEnabled}
						className="inline-flex items-center gap-2.5 bg-transparent border-0 p-0 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
					>
						<span className="text-xs font-semibold text-slate-200">
							{settings.enabled ? 'Enabled' : 'Disabled'}
						</span>
						<span
							className={`relative w-11 h-6 rounded-full transition-colors shadow-inner ${
								settings.enabled ? 'bg-emerald-500' : 'bg-slate-600'
							}`}
						>
							<span
								className={`absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform ${
									settings.enabled ? 'translate-x-5' : 'translate-x-0'
								}`}
							/>
						</span>
					</button>

					<div className="flex flex-wrap gap-1.5">
						{[
							['GD WebP', capabilities.gd_webp],
							['GD AVIF', capabilities.gd_avif],
							['Imagick WebP', capabilities.imagick_webp],
							['Imagick AVIF', capabilities.imagick_avif],
						].map(([label, ok]) => (
							<span
								key={label}
								className={`px-2.5 py-0.5 rounded-full text-[11px] font-semibold border ${
									ok
										? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
										: 'bg-rose-500/15 text-rose-300 border-rose-500/30'
								}`}
							>
								{label}: {ok ? 'Ready' : 'No'}
							</span>
						))}
					</div>
				</div>
			</header>

			<div className="flex flex-wrap items-center gap-2.5 bg-gradient-to-r from-indigo-50 to-violet-50 border border-indigo-200 rounded-xl px-4 py-2.5 mb-5 text-xs text-slate-800">
				<span>
					1. Browser supports <code className="bg-white border border-indigo-200 text-indigo-700 px-1.5 py-0.5 rounded font-semibold">image/avif</code> → <strong>Serve AVIF</strong>
				</span>
				<span className="text-indigo-500 font-bold">→</span>
				<span>
					2. Else supports <code className="bg-white border border-indigo-200 text-indigo-700 px-1.5 py-0.5 rounded font-semibold">image/webp</code> → <strong>Serve WebP</strong>
				</span>
				<span className="text-indigo-500 font-bold">→</span>
				<span>
					3. Otherwise → <strong>Serve Original</strong>
				</span>
			</div>

			{!hasAnyEncoder && (
				<div className="bg-rose-50 border border-rose-200 text-rose-800 rounded-xl px-4 py-3 mb-5 text-xs">
					<strong>No Image Encoder Enabled:</strong> Neither PHP <code>GD</code> (with WebP/AVIF) nor <code>Imagick</code> is enabled on this server. Enable the <code>gd</code> or <code>imagick</code> extension in <code>php.ini</code> or your hosting panel to convert images.
				</div>
			)}

			{!settings.enabled && (
				<div className="bg-amber-50 border border-amber-300 text-amber-900 rounded-xl px-4 py-3 mb-5 text-xs">
					<strong>Plugin Disabled:</strong> Next Generation Images is paused. WordPress is serving and uploading original images normally. Toggle <strong>Disabled</strong> in the header to re-enable.
				</div>
			)}

			{settings.enabled &&
				settings.loader_type !== 'passthru' &&
				!settings.enable_picture &&
				settings.loader_type !== 'picture' &&
				(environment.is_nginx || !environment.htaccess_writable) && (
					<div className="bg-amber-50 border border-amber-300 text-amber-900 rounded-xl px-4 py-3 mb-5 text-xs">
						<strong>Delivery Notice:</strong>{' '}
						{environment.is_nginx
							? 'Nginx was detected — .htaccess rules are ignored by Nginx. Switch Delivery Mode to Pass-Thru PHP (ngi-passthru.php) or enable <picture> Tag Rewriter and save.'
							: 'wp-content/.htaccess is not writable on this host. Switch Delivery Mode to Pass-Thru PHP (ngi-passthru.php) or enable <picture> Tag Rewriter and save.'}
					</div>
				)}

			<section className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 mb-5">
				<div className="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
					<span className="block text-[11px] font-bold uppercase tracking-wider text-slate-500">
						Global Media Scanned
					</span>
					<strong className="block text-2xl font-bold text-slate-900 mt-1">{stats.total ?? 0}</strong>
					<span className="text-xs text-slate-500">{stats.remaining ?? 0} remaining</span>
				</div>

				<div className="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
					<span className="block text-[11px] font-bold uppercase tracking-wider text-slate-500">
						AVIF / WebP Coverage
					</span>
					<strong className="block text-2xl font-bold text-slate-900 mt-1">{coveragePct}%</strong>
					<span className="text-xs text-slate-500">
						{stats.converted?.avif ?? 0} AVIF · {stats.converted?.webp ?? 0} WebP
					</span>
				</div>

				<div className="bg-gradient-to-br from-emerald-50 to-green-50 border border-emerald-200 rounded-xl p-4 shadow-sm">
					<span className="block text-[11px] font-bold uppercase tracking-wider text-emerald-700">
						Total Bandwidth Saved
					</span>
					<strong className="block text-2xl font-bold text-emerald-800 mt-1">
						{formatBytes(stats.savings?.saved_bytes ?? 0)}
					</strong>
					<span className="text-xs text-emerald-700">
						{stats.savings?.saved_percent ?? 0}% average reduction
					</span>
				</div>

				<div className="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
					<span className="block text-[11px] font-bold uppercase tracking-wider text-slate-500">
						Optimized Footprint
					</span>
					<strong className="block text-2xl font-bold text-slate-900 mt-1">
						{formatBytes(stats.savings?.optimized_bytes ?? 0)}
					</strong>
					<span className="text-xs text-slate-500">
						from {formatBytes(stats.savings?.original_bytes ?? 0)} original
					</span>
				</div>
			</section>

			<div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
				<div className="lg:col-span-7">
					<SettingsForm
						settings={settings}
						capabilities={capabilities}
						saving={saving}
						isDirty={JSON.stringify(settings) !== savedSnapshot}
						apiFetch={apiFetch}
						onChange={setSettings}
						onSave={() => handleSave()}
					/>
				</div>
				<div className="lg:col-span-5">
					<BulkOptimizer
						stats={stats}
						cron={cron}
						environment={environment}
						canConvert={hasAnyEncoder && (settings.output_formats?.length ?? 0) > 0}
						apiFetch={apiFetch}
						onStatsUpdated={refreshStats}
					/>
				</div>
			</div>
		</div>
	);
}

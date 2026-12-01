const { useState, useRef, useEffect } = wp.element;

function formatBytes(bytes) {
	if (!bytes || bytes <= 0) return '0 B';
	const units = ['B', 'KB', 'MB', 'GB'];
	const i = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
	return `${(bytes / Math.pow(1024, i)).toFixed(i === 0 ? 0 : 1)} ${units[i]}`;
}

function formatDuration(seconds) {
	if (!Number.isFinite(seconds) || seconds < 0) return '0s';
	const mins = Math.floor(seconds / 60);
	const secs = Math.floor(seconds % 60);
	return mins > 0 ? `${mins}m ${secs}s` : `${secs}s`;
}

const STATUS_STYLES = {
	idle: 'bg-slate-100 text-slate-600',
	scanning: 'bg-indigo-100 text-indigo-700',
	running: 'bg-indigo-100 text-indigo-700',
	paused: 'bg-amber-100 text-amber-800',
	completed: 'bg-emerald-100 text-emerald-800',
	stopped: 'bg-rose-100 text-rose-800',
	error: 'bg-rose-100 text-rose-800',
};

export default function BulkOptimizer({ stats, cron, environment, canConvert = true, apiFetch, onStatsUpdated }) {
	const [status, setStatus] = useState('idle');
	const [force, setForce] = useState(false);
	const [totalPaths, setTotalPaths] = useState(0);
	const [processedPaths, setProcessedPaths] = useState(0);
	const [createdCount, setCreatedCount] = useState(0);
	const [skippedCount, setSkippedCount] = useState(0);
	const [bytesBefore, setBytesBefore] = useState(0);
	const [bytesAfter, setBytesAfter] = useState(0);
	const [elapsedSec, setElapsedSec] = useState(0);
	const [activityLog, setActivityLog] = useState([]);
	const [errors, setErrors] = useState([]);
	const [cronState, setCronState] = useState(cron || { active: false, total: 0, processed: 0, converted: 0 });
	const [diagResult, setDiagResult] = useState(null);
	const [diagLoading, setDiagLoading] = useState(false);
	const [copiedNginx, setCopiedNginx] = useState(false);

	const pausedRef = useRef(false);
	const stoppedRef = useRef(false);
	const abortRef = useRef(null);
	const timerRef = useRef(null);

	useEffect(() => {
		return () => {
			if (timerRef.current) clearInterval(timerRef.current);
			if (abortRef.current) abortRef.current.abort();
		};
	}, []);

	const progressPct = totalPaths > 0 ? Math.min(100, Math.round((processedPaths / totalPaths) * 100)) : 0;
	const bytesSaved = Math.max(0, bytesBefore - bytesAfter);
	const savedPct = bytesBefore > 0 ? Math.round((bytesSaved / bytesBefore) * 100) : 0;

	const etaSec =
		status === 'running' && processedPaths > 0 && elapsedSec > 0
			? ((totalPaths - processedPaths) / (processedPaths / elapsedSec))
			: null;

	function stopTimer() {
		if (timerRef.current) {
			clearInterval(timerRef.current);
			timerRef.current = null;
		}
	}

	async function startOptimization() {
		pausedRef.current = false;
		stoppedRef.current = false;
		setStatus('scanning');
		setTotalPaths(0);
		setProcessedPaths(0);
		setCreatedCount(0);
		setSkippedCount(0);
		setBytesBefore(0);
		setBytesAfter(0);
		setElapsedSec(0);
		setActivityLog([]);
		setErrors([]);

		const startTs = Date.now();
		stopTimer();
		timerRef.current = setInterval(() => {
			if (!pausedRef.current) {
				setElapsedSec(Math.floor((Date.now() - startTs) / 1000));
			}
		}, 1000);

		try {
			abortRef.current = new AbortController();
			const discovery = await apiFetch(`/paths?force=${force ? '1' : '0'}`, {
				method: 'GET',
				signal: abortRef.current.signal,
			});

			const chunks = discovery.chunks || [];
			const total = discovery.total_paths || 0;
			setTotalPaths(total);

			if (chunks.length === 0) {
				stopTimer();
				setStatus('completed');
				setActivityLog([{ id: Date.now(), text: 'All eligible images are already converted.', type: 'info' }]);
				await onStatsUpdated();
				return;
			}

			setStatus('running');

			const queue = [...chunks];
			const CONCURRENCY = 2;

			async function processChunkWithRetry(chunkPaths) {
				let attempt = 0;
				while (attempt < 3) {
					if (stoppedRef.current) return null;
					try {
						abortRef.current = new AbortController();
						return await apiFetch('/regenerate', {
							method: 'POST',
							signal: abortRef.current.signal,
							body: JSON.stringify({ paths: chunkPaths, force }),
						});
					} catch (err) {
						if (err.name === 'AbortError') throw err;
						attempt++;
						if (attempt >= 3) throw err;
						await new Promise((r) => setTimeout(r, 1000 * attempt));
					}
				}
				return null;
			}

			async function worker() {
				while (queue.length > 0 && !stoppedRef.current) {
					while (pausedRef.current && !stoppedRef.current) {
						await new Promise((r) => setTimeout(r, 250));
					}
					if (stoppedRef.current) break;

					const batch = queue.shift();
					if (!batch || batch.length === 0) continue;

					try {
						const res = await processChunkWithRetry(batch);
						if (!res) continue;

						const remaining = Array.isArray(res.remaining_paths) ? res.remaining_paths : [];
						if (remaining.length > 0) {
							queue.unshift(remaining);
						}

						const doneInBatch = batch.length - remaining.length;
						const batchConverted = res.converted || 0;
						const batchSkipped = res.skipped || 0;
						const batchBefore = res.bytes_before || 0;
						const batchAfter = res.bytes_after || 0;
						const batchFiles = Array.isArray(res.files) ? res.files : [];

						setProcessedPaths((prev) => prev + doneInBatch);
						setCreatedCount((prev) => prev + batchConverted);
						setSkippedCount((prev) => prev + batchSkipped);
						setBytesBefore((prev) => prev + batchBefore);
						setBytesAfter((prev) => prev + batchAfter);

						if (batchFiles.length > 0) {
							const savedBatch = Math.max(0, batchBefore - batchAfter);
							setActivityLog((prev) => [
								{
									id: `${Date.now()}-${Math.random()}`,
									text: `Batch (${doneInBatch} files): ${batchFiles.slice(0, 3).join(', ')}${batchFiles.length > 3 ? ` +${batchFiles.length - 3} more` : ''} — ${batchConverted} created${savedBatch > 0 ? ` (${formatBytes(savedBatch)} saved)` : ''}`,
									type: 'success',
								},
								...prev.slice(0, 24),
							]);
						}

						if (Array.isArray(res.errors) && res.errors.length > 0) {
							setErrors((prev) => [...prev, ...res.errors]);
						}
					} catch (batchErr) {
						if (batchErr.name === 'AbortError') throw batchErr;
						setProcessedPaths((prev) => prev + batch.length);
						setErrors((prev) => [...prev, `Batch error (${batch.length} files): ${batchErr.message}`]);
					}
				}
			}

			await Promise.all(Array.from({ length: Math.min(CONCURRENCY, queue.length) }, () => worker()));

			stopTimer();
			setStatus(stoppedRef.current ? 'stopped' : 'completed');
			await onStatsUpdated();
		} catch (err) {
			stopTimer();
			if (err.name === 'AbortError') {
				setStatus('stopped');
			} else {
				setStatus('error');
				setErrors((prev) => [...prev, err.message || 'Unknown error occurred.']);
			}
		}
	}

	function togglePause() {
		if (status === 'running') {
			pausedRef.current = true;
			setStatus('paused');
		} else if (status === 'paused') {
			pausedRef.current = false;
			setStatus('running');
		}
	}

	function stopOptimization() {
		stoppedRef.current = true;
		pausedRef.current = false;
		if (abortRef.current) abortRef.current.abort();
		stopTimer();
		setStatus('stopped');
	}

	async function toggleCronQueue() {
		if (cronState.active) {
			const next = await apiFetch('/cron/stop', { method: 'POST' });
			setCronState(next);
		} else {
			const next = await apiFetch('/cron/start', {
				method: 'POST',
				body: JSON.stringify({ force }),
			});
			setCronState(next);
		}
		await onStatsUpdated();
	}

	async function runDeliveryTest() {
		setDiagLoading(true);
		try {
			const res = await apiFetch('/test-delivery', { method: 'GET' });
			setDiagResult(res);
		} catch (err) {
			setDiagResult({ error: err.message });
		} finally {
			setDiagLoading(false);
		}
	}

	async function copyNginxSnippet() {
		if (!environment?.nginx_snippet || !navigator.clipboard) return;
		try {
			await navigator.clipboard.writeText(environment.nginx_snippet);
			setCopiedNginx(true);
			setTimeout(() => setCopiedNginx(false), 2000);
		} catch (_) {}
	}

	const isActive = status === 'scanning' || status === 'running' || status === 'paused';
	const ringRadius = 36;
	const ringCircumference = 2 * Math.PI * ringRadius;
	const ringOffset = ringCircumference - (progressPct / 100) * ringCircumference;

	return (
		<aside
			className={`bg-white rounded-2xl p-6 border transition-all ${
				isActive
					? 'border-indigo-500 shadow-lg shadow-indigo-500/10'
					: 'border-slate-200 shadow-sm'
			}`}
		>
			<div className="flex items-start justify-between gap-3 mb-4 pb-4 border-b border-slate-100">
				<div>
					<h2 className="m-0 text-base font-bold text-slate-900">Bulk Optimization</h2>
					<p className="mt-1 mb-0 text-xs text-slate-500">
						Convert existing library images to AVIF &amp; WebP
					</p>
				</div>
				<span
					className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold ${
						STATUS_STYLES[status] || STATUS_STYLES.idle
					}`}
				>
					{status === 'running' && (
						<span className="w-2 h-2 rounded-full bg-indigo-600 animate-ping" />
					)}
					{status.charAt(0).toUpperCase() + status.slice(1)}
				</span>
			</div>

			<div className="grid grid-cols-2 gap-2.5 mb-4">
				<div className="bg-slate-50 border border-slate-200 rounded-xl p-3">
					<span className="block text-[11px] font-semibold uppercase tracking-wider text-slate-500">
						Total Images
					</span>
					<strong className="block text-xl font-bold text-slate-900 mt-0.5">{stats.total ?? 0}</strong>
				</div>
				<div
					className={`border rounded-xl p-3 ${
						(stats.remaining ?? 0) > 0
							? 'bg-amber-50/80 border-amber-200'
							: 'bg-emerald-50/70 border-emerald-200'
					}`}
				>
					<span className="block text-[11px] font-semibold uppercase tracking-wider text-slate-600">
						Remaining
					</span>
					<strong className="block text-xl font-bold text-slate-900 mt-0.5">{stats.remaining ?? 0}</strong>
				</div>
				<div className="bg-gradient-to-br from-emerald-50 to-teal-50 border border-emerald-200 rounded-xl p-3">
					<span className="block text-[11px] font-semibold uppercase tracking-wider text-emerald-700">
						WebP Ready
					</span>
					<strong className="block text-xl font-bold text-emerald-900 mt-0.5">{stats.converted?.webp ?? 0}</strong>
				</div>
				<div className="bg-gradient-to-br from-indigo-50 to-violet-50 border border-indigo-200 rounded-xl p-3">
					<span className="block text-[11px] font-semibold uppercase tracking-wider text-indigo-700">
						AVIF Ready
					</span>
					<strong className="block text-xl font-bold text-indigo-900 mt-0.5">{stats.converted?.avif ?? 0}</strong>
				</div>
			</div>

			{(stats.total ?? 0) === 0 && status === 'idle' && (
				<div className="mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
					No eligible images found yet. Upload images to your Media Library or enable additional directories in Settings.
				</div>
			)}

			{status !== 'idle' && (
				<div className="bg-slate-50 border border-indigo-200 rounded-xl p-4 mb-4">
					<div className="flex items-center gap-4 mb-3">
						<div className="relative w-22 h-22 shrink-0">
							<svg width="88" height="88" viewBox="0 0 88 88">
								<circle
									cx="44"
									cy="44"
									r={ringRadius}
									fill="none"
									stroke="#e2e8f0"
									strokeWidth="8"
								/>
								<circle
									cx="44"
									cy="44"
									r={ringRadius}
									fill="none"
									stroke="#4f46e5"
									strokeWidth="8"
									strokeLinecap="round"
									strokeDasharray={ringCircumference}
									strokeDashoffset={ringOffset}
									style={{
										transform: 'rotate(-90deg)',
										transformOrigin: '44px 44px',
										transition: 'stroke-dashoffset 0.25s ease',
									}}
								/>
							</svg>
							<span className="absolute inset-0 flex items-center justify-center text-sm font-bold text-slate-900">
								{progressPct}%
							</span>
						</div>

						<div className="flex-1 flex flex-col gap-1.5 text-xs">
							<div className="flex justify-between">
								<span className="text-slate-600">Processed</span>
								<strong className="text-slate-900">{processedPaths} / {totalPaths}</strong>
							</div>
							<div className="flex justify-between">
								<span className="text-slate-600">Outputs Created</span>
								<strong className="text-slate-900">
									{createdCount} {skippedCount > 0 ? `(${skippedCount} skipped)` : ''}
								</strong>
							</div>
							<div className="flex justify-between">
								<span className="text-slate-600">Space Saved</span>
								<strong className="text-emerald-700">
									{formatBytes(bytesSaved)} {savedPct > 0 ? `(-${savedPct}%)` : ''}
								</strong>
							</div>
							<div className="flex justify-between">
								<span className="text-slate-600">Elapsed {etaSec !== null ? '· ETA' : ''}</span>
								<strong className="text-slate-900">
									{formatDuration(elapsedSec)}
									{etaSec !== null ? ` · ~${formatDuration(etaSec)}` : ''}
								</strong>
							</div>
						</div>
					</div>

					<div className="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
						<div
							className={`h-full transition-all duration-200 ${
								status === 'running'
									? 'ngi-progress-shimmer'
									: 'bg-gradient-to-r from-indigo-600 to-violet-600'
							}`}
							style={{ width: `${progressPct}%` }}
						/>
					</div>
				</div>
			)}

			<div>
				<label className="flex items-center gap-2 text-xs text-slate-800 cursor-pointer mb-3">
					<input
						type="checkbox"
						className="accent-indigo-600"
						checked={force}
						disabled={isActive}
						onChange={(e) => setForce(e.target.checked)}
					/>
					<span>Force reconvert all images</span>
				</label>

				<div className="flex gap-2.5">
					{!isActive ? (
						<button
							type="button"
							disabled={!canConvert}
							onClick={startOptimization}
							className="w-full px-4 py-2.5 rounded-xl text-xs font-semibold text-white border-0 cursor-pointer bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 shadow-md shadow-indigo-500/20 disabled:opacity-60 disabled:cursor-not-allowed"
						>
							{canConvert ? 'Start Bulk Optimization' : 'Enable an Encoder / Format to Start'}
						</button>
					) : (
						<>
							<button
								type="button"
								onClick={togglePause}
								className="flex-1 px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-800 bg-slate-100 hover:bg-slate-200 border border-slate-200 cursor-pointer"
							>
								{status === 'paused' ? 'Resume' : 'Pause'}
							</button>
							<button
								type="button"
								onClick={stopOptimization}
								className="flex-1 px-4 py-2.5 rounded-xl text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 border-0 cursor-pointer"
							>
								Stop
							</button>
						</>
					)}
				</div>

				<div className="flex gap-2.5 mt-2.5">
					<button
						type="button"
						disabled={isActive || !canConvert}
						onClick={toggleCronQueue}
						className="flex-1 px-3 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
					>
						{cronState.active
							? `Stop WP-Cron (${cronState.processed}/${cronState.total})`
							: 'Run in Background (WP-Cron)'}
					</button>
					<button
						type="button"
						disabled={diagLoading}
						onClick={runDeliveryTest}
						className="flex-1 px-3 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
					>
						{diagLoading ? 'Testing...' : 'Test Delivery'}
					</button>
				</div>
			</div>

			{diagResult && (
				<div className="mt-3.5 p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs">
					{diagResult.error ? (
						<span className="text-rose-700">Delivery test error: {diagResult.error}</span>
					) : (
						<>
							<div className="font-semibold text-slate-800">Self-Test ({diagResult.loader_type}):</div>
							<div className="flex flex-wrap gap-2 mt-1.5">
								<span
									className={`px-2.5 py-0.5 rounded-full text-[11px] font-semibold ${
										diagResult.avif?.ok ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'
									}`}
								>
									AVIF: {diagResult.avif?.content_type}
								</span>
								<span
									className={`px-2.5 py-0.5 rounded-full text-[11px] font-semibold ${
										diagResult.webp?.ok ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'
									}`}
								>
									WebP: {diagResult.webp?.content_type}
								</span>
							</div>
						</>
					)}
				</div>
			)}

			{activityLog.length > 0 && (
				<div className="mt-4 pt-3 border-t border-slate-100">
					<div className="text-xs font-bold text-slate-600 mb-2">Live Activity</div>
					<ul className="list-none m-0 p-0 max-h-44 overflow-y-auto flex flex-col gap-1.5">
						{activityLog.map((item) => (
							<li
								key={item.id}
								className={`text-[11px] px-2.5 py-1.5 rounded-lg bg-slate-50 border-l-4 ${
									item.type === 'info' ? 'border-indigo-500' : 'border-emerald-500'
								}`}
							>
								{item.text}
							</li>
						))}
					</ul>
				</div>
			)}

			{errors.length > 0 && (
				<details className="mt-3 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2 text-xs text-rose-800">
					<summary className="cursor-pointer font-semibold">{errors.length} conversion warning(s)</summary>
					<ul className="mt-2 pl-4 space-y-1">
						{errors.map((err, idx) => (
							<li key={idx}>{err}</li>
						))}
					</ul>
				</details>
			)}

			{environment && environment.nginx_snippet && (
				<details className="mt-3 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-700">
					<summary className="cursor-pointer font-semibold">Nginx Native Rewrite Snippet</summary>
					<div className="mt-2 flex justify-end">
						<button
							type="button"
							onClick={copyNginxSnippet}
							className="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-200 hover:bg-slate-300 text-slate-800 border-0 cursor-pointer"
						>
							{copiedNginx ? 'Copied!' : 'Copy Snippet'}
						</button>
					</div>
					<pre className="mt-1.5 p-2.5 bg-slate-900 text-slate-100 rounded-lg overflow-x-auto text-[11px]">
						{environment.nginx_snippet}
					</pre>
				</details>
			)}
		</aside>
	);
}

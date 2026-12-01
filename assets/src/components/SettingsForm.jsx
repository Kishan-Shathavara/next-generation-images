const { useState } = wp.element;

function clampInt(raw, min, max, fallback = min) {
	if (raw === '' || raw === null || raw === undefined) return min;
	const num = Number.parseInt(raw, 10);
	if (Number.isNaN(num)) return fallback;
	return Math.max(min, Math.min(max, num));
}

export default function SettingsForm({ settings, capabilities, saving, isDirty = false, apiFetch, onChange, onSave }) {
	const [preview, setPreview] = useState(null);
	const [previewLoading, setPreviewLoading] = useState(false);

	function toggleArrayValue(field, value) {
		const current = Array.isArray(settings[field]) ? settings[field] : [];
		const next = current.includes(value)
			? current.filter((item) => item !== value)
			: [...current, value];
		onChange({ ...settings, [field]: next });
	}

	function handleSubmit(e) {
		e.preventDefault();
		onSave();
	}

	async function runPreview() {
		setPreviewLoading(true);
		try {
			const res = await apiFetch('/preview', {
				method: 'POST',
				body: JSON.stringify({
					quality_avif: settings.quality_avif ?? 65,
					quality_webp: settings.quality_webp ?? 80,
				}),
			});
			setPreview(res);
		} catch (_) {
			setPreview(null);
		} finally {
			setPreviewLoading(false);
		}
	}

	const avifSupported = !!(capabilities.gd_avif || capabilities.imagick_avif);
	const webpSupported = !!(capabilities.gd_webp || capabilities.imagick_webp);
	const gdAvailable = !!(capabilities.gd_webp || capabilities.gd_avif);
	const imagickAvailable = !!(capabilities.imagick_webp || capabilities.imagick_avif);

	return (
		<form className="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm" onSubmit={handleSubmit}>
			<div className="mb-5 pb-4 border-b border-slate-100">
				<h2 className="m-0 text-base font-bold text-slate-900">Conversion &amp; Delivery Settings</h2>
				<p className="mt-1 mb-0 text-xs text-slate-500">
					Configure local encoders and automatic browser negotiation
				</p>
			</div>

			<div className="mb-5">
				<label className="block text-xs font-semibold text-slate-800 mb-2">Output Formats</label>
				<div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
					<label
						className={`flex items-start gap-2.5 p-3.5 rounded-xl border transition-all ${
							!avifSupported
								? 'opacity-50 cursor-not-allowed bg-slate-50 border-slate-200'
								: settings.output_formats.includes('avif')
									? 'cursor-pointer bg-gradient-to-br from-indigo-100 to-violet-200/80 border-indigo-600 ring-1 ring-indigo-600 shadow-sm'
									: 'cursor-pointer bg-indigo-50/80 border-indigo-200 hover:bg-indigo-100/60 hover:border-indigo-400'
						}`}
					>
						<input
							type="checkbox"
							className="mt-0.5 accent-indigo-600"
							disabled={!avifSupported}
							checked={avifSupported && settings.output_formats.includes('avif')}
							onChange={() => toggleArrayValue('output_formats', 'avif')}
						/>
						<div className="flex-1">
							<div className="flex items-center justify-between gap-2">
								<strong className="text-xs font-bold text-indigo-950">
									AVIF {!avifSupported && '(Unavailable)'}
								</strong>
								<span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-600 text-white">
									Priority 1
								</span>
							</div>
							<span className="block text-[11px] text-slate-700 leading-relaxed mt-1">
								{avifSupported
									? <>Smallest file size. Served first when browser sends <code>Accept: image/avif</code>.</>
									: 'Not supported by GD or Imagick on this server.'}
							</span>
						</div>
					</label>

					<label
						className={`flex items-start gap-2.5 p-3.5 rounded-xl border transition-all ${
							!webpSupported
								? 'opacity-50 cursor-not-allowed bg-slate-50 border-slate-200'
								: settings.output_formats.includes('webp')
									? 'cursor-pointer bg-gradient-to-br from-emerald-100 to-teal-200/80 border-emerald-600 ring-1 ring-emerald-600 shadow-sm'
									: 'cursor-pointer bg-emerald-50/80 border-emerald-200 hover:bg-emerald-100/60 hover:border-emerald-400'
						}`}
					>
						<input
							type="checkbox"
							className="mt-0.5 accent-emerald-600"
							disabled={!webpSupported}
							checked={webpSupported && settings.output_formats.includes('webp')}
							onChange={() => toggleArrayValue('output_formats', 'webp')}
						/>
						<div className="flex-1">
							<div className="flex items-center justify-between gap-2">
								<strong className="text-xs font-bold text-emerald-950">
									WebP {!webpSupported && '(Unavailable)'}
								</strong>
								<span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-600 text-white">
									Fallback
								</span>
							</div>
							<span className="block text-[11px] text-slate-700 leading-relaxed mt-1">
								{webpSupported
									? 'Served automatically when browser does not support AVIF but supports WebP.'
									: 'Not supported by GD or Imagick on this server.'}
							</span>
						</div>
					</label>
				</div>
			</div>

			<div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-5 p-3.5 rounded-xl bg-indigo-50/50 border border-indigo-100">
				<div>
					<label className="block text-xs font-semibold text-slate-800 mb-2" htmlFor="ngi-quality-avif">
						AVIF Quality: <span className="text-indigo-600">{settings.quality_avif ?? 65}%</span>
					</label>
					<div className="flex items-center gap-2.5">
						<input
							id="ngi-quality-avif"
							type="range"
							min="0"
							max="100"
							className="flex-1 accent-indigo-600"
							value={settings.quality_avif ?? 65}
							onChange={(e) => onChange({ ...settings, quality_avif: clampInt(e.target.value, 0, 100, 65) })}
						/>
						<input
							type="number"
							min="0"
							max="100"
							step="1"
							className="w-16 px-2 py-1.5 text-xs text-center border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
							value={settings.quality_avif ?? 65}
							onChange={(e) => onChange({ ...settings, quality_avif: clampInt(e.target.value, 0, 100, 65) })}
							onBlur={(e) => onChange({ ...settings, quality_avif: clampInt(e.target.value, 0, 100, 65) })}
						/>
					</div>
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-800 mb-2" htmlFor="ngi-quality-webp">
						WebP Quality: <span className="text-indigo-600">{settings.quality_webp ?? settings.quality ?? 80}%</span>
					</label>
					<div className="flex items-center gap-2.5">
						<input
							id="ngi-quality-webp"
							type="range"
							min="0"
							max="100"
							className="flex-1 accent-indigo-600"
							value={settings.quality_webp ?? settings.quality ?? 80}
							onChange={(e) => {
								const val = clampInt(e.target.value, 0, 100, 80);
								onChange({ ...settings, quality_webp: val, quality: val });
							}}
						/>
						<input
							type="number"
							min="0"
							max="100"
							step="1"
							className="w-16 px-2 py-1.5 text-xs text-center border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
							value={settings.quality_webp ?? settings.quality ?? 80}
							onChange={(e) => {
								const val = clampInt(e.target.value, 0, 100, 80);
								onChange({ ...settings, quality_webp: val, quality: val });
							}}
							onBlur={(e) => {
								const val = clampInt(e.target.value, 0, 100, 80);
								onChange({ ...settings, quality_webp: val, quality: val });
							}}
						/>
					</div>
				</div>
			</div>

			<div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-5">
				<div>
					<label className="block text-xs font-semibold text-slate-800 mb-2" htmlFor="ngi-method">
						Conversion Engine
					</label>
					<select
						id="ngi-method"
						className="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
						disabled={!gdAvailable && !imagickAvailable}
						value={settings.conversion_method}
						onChange={(e) => {
							const nextMethod = e.target.value;
							const nextExts = nextMethod === 'gd'
								? settings.supported_extensions.filter((ext) => ext !== 'gif')
								: settings.supported_extensions;
							onChange({ ...settings, conversion_method: nextMethod, supported_extensions: nextExts });
						}}
					>
						{gdAvailable && (
							<option value="gd">
								GD Library {capabilities.gd_avif ? '(WebP + AVIF) (No gif)' : '(WebP only) (No gif)'}
							</option>
						)}
						{imagickAvailable && (
							<option value="imagick">
								Imagick {capabilities.imagick_avif ? '(WebP + AVIF) (gif)' : '(WebP only) (gif)'}
							</option>
						)}
						{!gdAvailable && !imagickAvailable && (
							<option value="">No supported image library installed</option>
						)}
					</select>
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-800 mb-2">
						Max Dimensions (px, 0 = original, max 5000)
					</label>
					<div className="flex items-center gap-2">
						<input
							type="number"
							min="0"
							max="5000"
							step="1"
							placeholder="Max W"
							className="flex-1 w-full px-2.5 py-1.5 text-xs text-center border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
							value={settings.max_width ?? 0}
							onChange={(e) => onChange({ ...settings, max_width: clampInt(e.target.value, 0, 5000, 0) })}
							onBlur={(e) => onChange({ ...settings, max_width: clampInt(e.target.value, 0, 5000, 0) })}
						/>
						<span className="text-slate-400 text-xs font-bold">×</span>
						<input
							type="number"
							min="0"
							max="5000"
							step="1"
							placeholder="Max H"
							className="flex-1 w-full px-2.5 py-1.5 text-xs text-center border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
							value={settings.max_height ?? 0}
							onChange={(e) => onChange({ ...settings, max_height: clampInt(e.target.value, 0, 5000, 0) })}
							onBlur={(e) => onChange({ ...settings, max_height: clampInt(e.target.value, 0, 5000, 0) })}
						/>
					</div>
				</div>
			</div>

			<div className="mb-5 p-3.5 rounded-xl bg-sky-50/60 border border-sky-200/80">
				<label className="block text-xs font-semibold text-slate-800 mb-2" htmlFor="ngi-loader">
					Delivery Mode
				</label>
				<select
					id="ngi-loader"
					className="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
					value={settings.loader_type}
					onChange={(e) => onChange({ ...settings, loader_type: e.target.value })}
				>
					<option value="htaccess">.htaccess Rewrite (Apache / LiteSpeed — Fastest)</option>
					<option value="htaccess_bypassing">Bypassing Nginx / CDN (-optimized filename suffix)</option>
					<option value="passthru">Pass-Thru PHP (ngi-passthru.php — No .htaccess required)</option>
					<option value="picture">&lt;picture&gt; Tag Rewriter (CDN-Safe HTML &lt;source&gt; tags)</option>
				</select>
			</div>

			<div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-5">
				<div>
					<label className="block text-xs font-semibold text-slate-800 mb-2">Supported Extensions</label>
					<div className="flex flex-wrap gap-2">
						{(settings.conversion_method === 'imagick' ? ['jpg', 'jpeg', 'png', 'gif'] : ['jpg', 'jpeg', 'png']).map((ext) => (
							<label
								key={ext}
								className={`inline-flex items-center px-3 py-1.5 rounded-full text-xs font-semibold border cursor-pointer transition-colors ${
									settings.supported_extensions.includes(ext)
										? 'bg-indigo-600 border-indigo-600 text-white'
										: 'bg-slate-50 border-slate-300 text-slate-600 hover:border-indigo-400'
								}`}
							>
								<input
									type="checkbox"
									className="hidden"
									checked={settings.supported_extensions.includes(ext)}
									onChange={() => toggleArrayValue('supported_extensions', ext)}
								/>
								.{ext}
							</label>
						))}
					</div>
				</div>

				<div>
					<label className="block text-xs font-semibold text-slate-800 mb-2">Supported Directories</label>
					<div className="flex flex-wrap gap-2">
						{['uploads', 'themes', 'plugins'].map((dir) => (
							<label
								key={dir}
								className={`inline-flex items-center px-3 py-1.5 rounded-full text-xs font-semibold border cursor-pointer transition-colors ${
									settings.supported_directories.includes(dir)
										? 'bg-indigo-600 border-indigo-600 text-white'
										: 'bg-slate-50 border-slate-300 text-slate-600 hover:border-indigo-400'
								}`}
							>
								<input
									type="checkbox"
									className="hidden"
									checked={settings.supported_directories.includes(dir)}
									onChange={() => toggleArrayValue('supported_directories', dir)}
								/>
								{dir}
							</label>
						))}
					</div>
				</div>
			</div>

			<div className="mb-5">
				<label className="block text-xs font-semibold text-slate-800 mb-2" htmlFor="ngi-excluded">
					Excluded Path Fragments
				</label>
				<textarea
					id="ngi-excluded"
					rows="2"
					className="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
					placeholder="e.g. /cache/, /backups/"
					value={settings.excluded_directories}
					onChange={(e) => onChange({ ...settings, excluded_directories: e.target.value })}
				/>
			</div>

			<div className="flex flex-col gap-2.5 mb-5">
				<label className="flex items-center gap-2 text-xs text-slate-800 cursor-pointer">
					<input
						type="checkbox"
						className="accent-indigo-600"
						checked={!!settings.auto_conversion}
						onChange={(e) => onChange({ ...settings, auto_conversion: e.target.checked })}
					/>
					<span>Automatically convert new Media Library uploads</span>
				</label>
				<label className="flex items-center gap-2 text-xs text-slate-800 cursor-pointer">
					<input
						type="checkbox"
						className="accent-indigo-600"
						checked={!!settings.only_smaller}
						onChange={(e) => onChange({ ...settings, only_smaller: e.target.checked })}
					/>
					<span>Only keep converted files if smaller than the original</span>
				</label>
				<label className="flex items-center gap-2 text-xs text-slate-800 cursor-pointer">
					<input
						type="checkbox"
						className="accent-indigo-600"
						checked={!!settings.keep_metadata}
						onChange={(e) => onChange({ ...settings, keep_metadata: e.target.checked })}
					/>
					<span>Keep EXIF/image metadata (Imagick only)</span>
				</label>
				<label className="flex items-center gap-2 text-xs text-slate-800 cursor-pointer">
					<input
						type="checkbox"
						className="accent-indigo-600"
						checked={!!settings.delete_on_uninstall}
						onChange={(e) => onChange({ ...settings, delete_on_uninstall: e.target.checked })}
					/>
					<span>Remove <code>ngi_settings</code> and converted files (<code>uploads-ngi</code>) when plugin is deleted</span>
				</label>
				<label className="flex items-center gap-2 text-xs text-slate-800 cursor-pointer">
					<input
						type="checkbox"
						className="accent-indigo-600"
						checked={!!settings.enable_picture || settings.loader_type === 'picture'}
						onChange={(e) => onChange({ ...settings, enable_picture: e.target.checked })}
					/>
					<span>
						<strong>Enable &lt;picture&gt; Tag Rewriter</strong> — wrap <code>&lt;img&gt;</code> tags with AVIF &amp; WebP <code>&lt;source&gt;</code> tags
					</span>
				</label>
			</div>

			<div className="pt-4 border-t border-slate-100 flex flex-wrap items-center gap-2.5">
				<button
					type="submit"
					disabled={saving}
					className="px-5 py-2.5 rounded-xl text-xs font-semibold text-white border-0 cursor-pointer bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 shadow-md shadow-indigo-500/20 disabled:opacity-60 disabled:cursor-not-allowed"
				>
					{saving ? 'Saving...' : 'Save Settings'}
				</button>
				<button
					type="button"
					disabled={previewLoading}
					onClick={runPreview}
					className="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-800 bg-slate-100 hover:bg-slate-200 border border-slate-200 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
				>
					{previewLoading ? 'Rendering Preview...' : 'Preview Quality & Savings'}
				</button>
				{isDirty && (
					<span className="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800 border border-amber-200">
						Unsaved changes
					</span>
				)}
			</div>

			{preview && preview.original && (
				<div className="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4">
					<div className="bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-center text-xs">
						<img src={preview.original.data} alt="Original sample" className="w-full h-auto rounded-lg block mb-2" />
						<strong className="block text-slate-900">Original PNG</strong>
						<span className="text-slate-500">{preview.original.bytes} B</span>
					</div>
					{preview.avif && (
						<div className="bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-center text-xs">
							<img src={preview.avif.data} alt="AVIF sample" className="w-full h-auto rounded-lg block mb-2" />
							<strong className="block text-slate-900">AVIF ({settings.quality_avif ?? 65}%)</strong>
							<span className="text-emerald-700 font-semibold">
								{preview.avif.bytes} B (-{Math.max(0, Math.round(((preview.original.bytes - preview.avif.bytes) / preview.original.bytes) * 100))}%)
							</span>
						</div>
					)}
					{preview.webp && (
						<div className="bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-center text-xs">
							<img src={preview.webp.data} alt="WebP sample" className="w-full h-auto rounded-lg block mb-2" />
							<strong className="block text-slate-900">WebP ({settings.quality_webp ?? 80}%)</strong>
							<span className="text-emerald-700 font-semibold">
								{preview.webp.bytes} B (-{Math.max(0, Math.round(((preview.original.bytes - preview.webp.bytes) / preview.original.bytes) * 100))}%)
							</span>
						</div>
					)}
				</div>
			)}
		</form>
	);
}

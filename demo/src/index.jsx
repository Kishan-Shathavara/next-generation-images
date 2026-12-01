import './demo-bootstrap';
import { useState } from 'react';
import { createRoot } from 'react-dom/client';
import App from '../../assets/src/App';

function AttachmentDetailsShowcase() {
	const [optimized, setOptimized] = useState(false);
	const [busy, setBusy] = useState(false);

	function handleOptimize() {
		setBusy(true);
		setTimeout(() => {
			setOptimized(true);
			setBusy(false);
		}, 450);
	}

	return (
		<section className="max-w-7xl my-5 mr-5 mb-12 font-sans text-slate-900">
			<div className="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm">
				<div className="mb-4 pb-3 border-b border-slate-100">
					<h2 className="m-0 text-base font-bold text-slate-900">
						Media Library Attachment Details Preview
					</h2>
					<p className="mt-1 mb-0 text-xs text-slate-500">
						Interactive preview of the Next-Gen Images card shown inside WordPress Media Library &amp; Attachment Details (including ACF &amp; Page usage detection).
					</p>
				</div>

				<div className="w-full max-w-[300px] bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm">
					<div className="flex items-center justify-between px-3 py-2.5 bg-gradient-to-br from-slate-900 to-indigo-950 text-xs text-slate-300">
						<span>
							Original: <strong className="text-white">1.0 MB</strong>
						</span>
						<span
							className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
								optimized
									? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/35'
									: 'bg-amber-500/20 text-amber-300 border-amber-500/35'
							}`}
						>
							{optimized ? 'Optimized' : 'Pending'}
						</span>
					</div>

					<div className="p-3 space-y-2.5">
						<div className="space-y-1.5">
							<div
								className={`flex items-center justify-between px-2.5 py-1.5 rounded-lg border text-xs ${
									optimized
										? 'border-indigo-200 bg-gradient-to-br from-indigo-50 to-violet-100'
										: 'border-slate-200 bg-slate-50'
								}`}
							>
								<strong className="text-slate-900">AVIF</strong>
								{optimized ? (
									<span className="text-[11px] text-slate-700">
										70 KB <span className="ml-1 px-1.5 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-bold">-93%</span>
									</span>
								) : (
									<span className="text-[11px] text-slate-400">Not converted</span>
								)}
							</div>

							<div
								className={`flex items-center justify-between px-2.5 py-1.5 rounded-lg border text-xs ${
									optimized
										? 'border-emerald-200 bg-gradient-to-br from-emerald-50 to-teal-100'
										: 'border-slate-200 bg-slate-50'
								}`}
							>
								<strong className="text-slate-900">WebP</strong>
								{optimized ? (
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
								<span className="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-600 text-[10px]">
									2 places
								</span>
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
							disabled={busy}
							onClick={handleOptimize}
							className={`w-full py-2 px-3 rounded-lg text-xs font-semibold cursor-pointer border-0 ${
								optimized
									? 'bg-slate-100 text-slate-900 border border-slate-300 hover:bg-slate-200'
									: 'bg-gradient-to-r from-indigo-600 to-violet-600 text-white hover:from-indigo-700 hover:to-violet-700'
							}`}
						>
							{busy ? 'Optimizing...' : optimized ? 'Reconvert' : 'Optimize Now'}
						</button>
					</div>
				</div>
			</div>
		</section>
	);
}

const container = document.getElementById('ngi-react-root');
if (container) {
	createRoot(container).render(
		<>
			<App />
			<AttachmentDetailsShowcase />
		</>
	);
}

import App from './App';

const { createRoot, render } = wp.element;

const container = document.getElementById('ngi-react-root');
if (container) {
	if (typeof createRoot === 'function') {
		createRoot(container).render(<App />);
	} else {
		render(<App />, container);
	}
}

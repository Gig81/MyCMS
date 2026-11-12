import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App } from './site/App';
import './shared/global.css';

const root = document.getElementById('root');
if (root === null) {
  throw new Error('Elemento #root non trovato');
}

createRoot(root).render(
  <StrictMode>
    <App />
  </StrictMode>,
);

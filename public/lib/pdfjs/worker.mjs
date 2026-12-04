// The polyfills must be evaluated inside the worker before PDF.js starts there.
import './compat.mjs';
export {WorkerMessageHandler} from './pdf.worker.min.mjs?v=5.4.149';

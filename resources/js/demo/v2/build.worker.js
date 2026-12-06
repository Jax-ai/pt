/*
 * Meshes the 2.0 figure's anatomy off the main thread (see body.js loadFigure): returns the body's and the rigid
 * parts' vertex arrays, transferred rather than copied.
 */
import { bodyArrays, partArrays } from './body.js';

self.onmessage = ({ data }) => {
    const body = bodyArrays(data.build);
    const parts = partArrays();
    const buffers = [body, ...Object.values(parts)].flatMap((a) => Object.values(a).map((x) => x.buffer));
    self.postMessage({ body, parts }, buffers);
};

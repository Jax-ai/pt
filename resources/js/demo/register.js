/*
 * <pt-demo slug="…" primary="quads,glutes" secondary="…" [controls] [figure="female"]>: the animated form demo for
 * an exercise. Its children (photos or an icon) show until the 3D engine – loaded on first use – takes over, and stay
 * if the browser can't draw it.
 */
let engine = null;
const load = () => (engine ??= import('./player.js'));

class PtDemo extends HTMLElement {
    static observedAttributes = ['slug', 'primary', 'secondary', 'figure'];

    connectedCallback() {
        load().then((m) => this.isConnected && m.mount(this)).catch((e) => {
            console.error(e);
            this.removeAttribute('data-anim');
        });
    }

    disconnectedCallback() {
        this._demo?.unmount();
    }

    attributeChangedCallback() {
        this._demo?.refresh();
    }
}

if (!customElements.get('pt-demo')) customElements.define('pt-demo', PtDemo);

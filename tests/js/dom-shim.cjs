'use strict';

/*
 * A minimal DOM for running resources/views/player/player.cjs under node without dependencies. It models
 * only what the player script touches: attributes, a tree with isConnected/contains/closest, attribute
 * selectors, bubbling events, MutationObserver records (delivered in a microtask, like browsers do), and
 * iframes with a fake contentWindow that records postMessage calls.
 */

const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const SCRIPT_PATH = path.join(__dirname, '..', '..', 'resources', 'views', 'player', 'player.cjs');

/** Parses "tag[attr][attr=\"value\"]" into {tag, attrs: [{name, value}]}. */
function parseSelector(selector) {
    const match = /^([a-zA-Z0-9-]*)((?:\[[^\]]+\])*)$/.exec(selector.trim());
    if (!match) {
        throw new Error('Unsupported selector: ' + selector);
    }
    const attrs = [];
    const attrPattern = /\[([a-zA-Z0-9_:-]+)(?:="([^"]*)")?\]/g;
    let part;
    while ((part = attrPattern.exec(match[2])) !== null) {
        attrs.push({name: part[1], value: part[2]});
    }
    return {tag: match[1].toUpperCase(), attrs};
}

class FakeElement {
    constructor(document, tagName) {
        this.ownerDocument = document;
        this.tagName = tagName.toUpperCase();
        this.attributes = new Map();
        this.children = [];
        this.parentNode = null;
        this.listeners = {};
        this.textContent = '';
        this.hidden = false;
        this.disabled = false;
        if (this.tagName === 'IFRAME') {
            this.src = '';
            this.contentWindow = {posted: [], postMessage(data, targetOrigin) { this.posted.push({data: JSON.parse(JSON.stringify(data)), targetOrigin}); }};
        }
    }

    getAttribute(name) {
        return this.attributes.has(name) ? this.attributes.get(name) : null;
    }

    hasAttribute(name) {
        return this.attributes.has(name);
    }

    setAttribute(name, value) {
        this.attributes.set(name, String(value));
        this.ownerDocument._record({type: 'attributes', target: this, attributeName: name});
    }

    removeAttribute(name) {
        this.attributes.delete(name);
        this.ownerDocument._record({type: 'attributes', target: this, attributeName: name});
    }

    get isConnected() {
        for (let node = this; node; node = node.parentNode) {
            if (node === this.ownerDocument.documentElement) {
                return true;
            }
        }
        return false;
    }

    appendChild(child) {
        if (child.parentNode) {
            child.parentNode.removeChild(child);
        }
        child.parentNode = this;
        this.children.push(child);
        this.ownerDocument._record({type: 'childList', target: this});
        return child;
    }

    removeChild(child) {
        this.children = this.children.filter((other) => other !== child);
        child.parentNode = null;
        this.ownerDocument._record({type: 'childList', target: this});
        return child;
    }

    remove() {
        if (this.parentNode) {
            this.parentNode.removeChild(this);
        }
    }

    contains(node) {
        for (let current = node; current; current = current.parentNode) {
            if (current === this) {
                return true;
            }
        }
        return false;
    }

    matches(selector) {
        return selector.split(',').some((single) => {
            const parsed = parseSelector(single);
            if (parsed.tag !== '' && parsed.tag !== this.tagName) {
                return false;
            }
            return parsed.attrs.every((attr) => this.hasAttribute(attr.name)
                && (attr.value === undefined || this.getAttribute(attr.name) === attr.value));
        });
    }

    closest(selector) {
        for (let node = this; node instanceof FakeElement; node = node.parentNode) {
            if (node.matches(selector)) {
                return node;
            }
        }
        return null;
    }

    querySelectorAll(selector) {
        const found = [];
        const walk = (node) => {
            node.children.forEach((child) => {
                if (child.matches(selector)) {
                    found.push(child);
                }
                walk(child);
            });
        };
        walk(this);
        return found;
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] || null;
    }

    addEventListener(type, listener) {
        (this.listeners[type] = this.listeners[type] || []).push(listener);
    }

    /** Dispatches a bubbling event from this element up to the document. */
    dispatch(type, extra) {
        const event = Object.assign({type, target: this, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }}, extra || {});
        for (let node = this; node; node = node.parentNode) {
            (node.listeners[type] || []).forEach((listener) => listener.call(node, event));
        }
        (this.ownerDocument.listeners[type] || []).forEach((listener) => listener.call(this.ownerDocument, event));
        return event;
    }

    /** A user click: browsers fire nothing on a disabled button. */
    click() {
        if (this.disabled) {
            return null;
        }
        return this.dispatch('click');
    }
}

class FakeDocument {
    constructor() {
        this.listeners = {};
        this.observers = [];
        this.pending = [];
        this.readyState = 'complete';
        this.documentElement = new FakeElement(this, 'html');
        this.head = this.documentElement.appendChild(new FakeElement(this, 'head'));
        this.body = this.documentElement.appendChild(new FakeElement(this, 'body'));
        this.pending = [];
    }

    createElement(tagName) {
        return new FakeElement(this, tagName);
    }

    querySelector(selector) {
        return this.documentElement.matches(selector) ? this.documentElement : this.documentElement.querySelector(selector);
    }

    querySelectorAll(selector) {
        return this.documentElement.querySelectorAll(selector);
    }

    addEventListener(type, listener) {
        (this.listeners[type] = this.listeners[type] || []).push(listener);
    }

    _record(record) {
        if (this.observers.length === 0) {
            return;
        }
        if (this.pending.length === 0) {
            queueMicrotask(() => {
                const records = this.pending;
                this.pending = [];
                this.observers.forEach((observer) => observer.callback(records, observer));
            });
        }
        this.pending.push(record);
    }
}

/** Builds the markup the Blade component renders for a lesson placeholder. */
function placeholder(document, subject) {
    const box = document.createElement('div');
    box.setAttribute('data-videocore-player', '');
    box.setAttribute('wire:key', 'videocore-player-' + subject.type + '-' + subject.id);
    box.setAttribute('data-videocore-type', subject.type);
    box.setAttribute('data-videocore-id', String(subject.id));
    box.setAttribute('data-videocore-locale', subject.locale || 'en');
    box.setAttribute('data-videocore-title', 'Lesson');
    const stage = box.appendChild(document.createElement('div'));
    stage.setAttribute('data-videocore-stage', '');
    stage.setAttribute('wire:ignore', '');
    const button = stage.appendChild(document.createElement('button'));
    button.setAttribute('type', 'button');
    button.setAttribute('data-videocore-play', '');
    const notice = stage.appendChild(document.createElement('p'));
    notice.setAttribute('data-videocore-notice', '');
    notice.hidden = true;
    return {box, stage, button, notice};
}

/** A fetch whose answers the test hands out one by one. */
function controllableFetch() {
    const calls = [];
    function fetch(url, options) {
        return new Promise((resolve, reject) => {
            const call = {url, options, body: JSON.parse(options.body), aborted: false, resolve, reject};
            if (options.signal) {
                options.signal.addEventListener('abort', () => {
                    call.aborted = true;
                    reject(new Error('aborted'));
                });
            }
            calls.push(call);
        });
    }
    return {fetch, calls};
}

/** A response with a JSON body. */
function jsonResponse(status, body, headers) {
    const all = Object.assign({'Content-Type': 'application/json'}, headers || {});
    return {
        status,
        ok: status >= 200 && status < 300,
        headers: {get: (name) => (name in all ? all[name] : null)},
        json: () => Promise.resolve(body),
    };
}

/**
 * A browser-like global for one page: window (the vm context), document, fake timers that never fire on
 * their own, and the fetch above. options.mutationObserver = false leaves MutationObserver out.
 */
function createPage(options) {
    const opts = options || {};
    const document = new FakeDocument();
    const meta = document.head.appendChild(document.createElement('meta'));
    meta.setAttribute('name', 'csrf-token');
    meta.setAttribute('content', 'token-123');
    const network = controllableFetch();
    const timers = new Map();
    let nextTimer = 1;
    const windowListeners = {};
    const sandbox = {
        document,
        URL,
        AbortController,
        JSON,
        fetch: network.fetch,
        setTimeout: (fn, ms) => { const id = nextTimer++; timers.set(id, {fn, ms}); return id; },
        clearTimeout: (id) => { timers.delete(id); },
        addEventListener: (type, listener) => { (windowListeners[type] = windowListeners[type] || []).push(listener); },
        videoCorePlayerConfig: {endpoint: '/customer/videocore/sign', messages: {loading: 'Loading', unavailable: 'Unavailable', access_lost: 'Access lost', throttled: 'Too many attempts', reload: 'Reload'}},
    };
    if (opts.mutationObserver !== false) {
        sandbox.MutationObserver = class {
            constructor(callback) { this.callback = callback; }
            observe() { document.observers.push(this); }
        };
    }
    sandbox.window = sandbox;
    vm.createContext(sandbox);
    const source = fs.readFileSync(SCRIPT_PATH, 'utf8');
    return {
        window: sandbox,
        document,
        network,
        timers,
        windowListeners,
        load() { vm.runInContext(source, sandbox, {filename: SCRIPT_PATH}); },
        postMessage(event) { (windowListeners.message || []).forEach((listener) => listener(event)); },
    };
}

/** Lets pending promise callbacks and MutationObserver records run. */
function flush() {
    return new Promise((resolve) => setImmediate(resolve));
}

module.exports = {createPage, placeholder, jsonResponse, flush, SCRIPT_PATH};

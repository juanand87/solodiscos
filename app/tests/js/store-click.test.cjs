// Run with node --test tests/js/store-click.test.cjs from the Laravel directory.
const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

test('counts only visible intervals and restores the URL after a native store click', () => {
    let time = 0;
    const handlers = {};
    const timers = [];
    const document = {
        visibilityState: 'hidden',
        addEventListener: (name, callback) => { handlers[name] = callback; },
    };
    const location = {origin: 'https://example.test'};
    const original = location.origin + '/ir/7?source=ranking';
    const link = {
        href: original, dataset: {clickProof: 'receipt'},
        getAttribute: () => original,
        setAttribute(name, value) { this[name] = value; },
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../public/store-click.js'),'utf8'), {
        document, window:document, location, URL, navigator:{}, performance:{now:()=>time},
        setTimeout:callback=>timers.push(callback),
    });

    function visibility(at, state) {
        time = at;
        document.visibilityState = state;
        handlers.visibilitychange();
    }
    function click(at, expected, type='click', trusted=true) {
        time = at;
        handlers[type]({target:{closest:()=>link},type,isTrusted:trusted,button:type==='auxclick'?1:0});
        const params = new URL(link.href).searchParams;
        assert.equal(params.get('visible_ms'),String(expected));
        assert.equal(params.get('gesture'),trusted?'1':'0');
        assert.equal(params.get('proof'),'receipt');
        assert.equal(params.get('source'),'ranking');
        timers.shift()();
        assert.equal(link.href,original);
    }
    visibility(9000,'visible');
    visibility(10000,'hidden');
    visibility(50000,'visible');
    assert.equal(timers.length,0);
    click(51999,2999);
    click(52000,3000,'auxclick');
    time=53000;
    handlers.pagehide();
    time=85000;
    handlers.pageshow();
    click(86000,5000,'click',false);
});

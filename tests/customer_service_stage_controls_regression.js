'use strict';
// Exercise the production change handler without sending requests or changing customer data.
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(require('path').join(__dirname, '../js/customer-service-flow.js'), 'utf8');
const handlerStart = source.indexOf("        $(document).on('change', '.flow-current-stage'");
const handlerEnd = source.indexOf("        $(document).on('change', '.flow-milestone", handlerStart);
const helperStart = source.indexOf('        function updateCardStage(');
const helperEnd = source.indexOf('        function refreshSections(', helperStart);
assert(handlerStart >= 0 && handlerEnd > handlerStart && helperStart >= 0 && helperEnd > helperStart);

function field(attrs = {}) {
    return {
        attrs, value: '', label: '',
        attr(key, value) { if (arguments.length === 1) return this.attrs[key]; this.attrs[key] = value; return this; },
        prop(key, value) { this[key] = value; return this; },
        data(key, value) { this[key] = value; return this; },
        val(value) { if (!arguments.length) return this.value; this.value = value; return this; },
        text(value) { this.label = value; return this; },
        find() { return { filter() { return { length: 3 }; } }; }
    };
}
const requests = [];
const fields = {};
const card = field({'data-flow-name': 'ISO 9001', 'data-flow-stage': 'CA'});
card.find = selector => fields[selector] || (fields[selector] = field());
const select = field({'data-id': '12', 'data-current-stage': 'CA', 'data-stage-action': 'update_stage'});
select.closest = () => card;
fields['.flow-current-stage'] = select;
let handler, failRequest = false, failRefresh = false;
const context = {
    document: {}, busy: false, $root: field({'data-readonly': '0'}),
    $(value) { return value === context.document ? { on(event, selector, fn) { handler = fn; } } : value; },
    notify() {}, decorate() {}, updateAddControls() {},
    unlock() { context.busy = false; },
    request(data) {
        requests.push(data);
        return {
            done(fn) { if (!failRequest) fn({status: 'success', stage: data.stage}); return this; },
            fail(fn) { if (failRequest) fn({responseJSON: {error: 'Save failed'}}); return this; }
        };
    },
    refreshSections() {
        return {
            done(fn) { if (!failRefresh) fn(); return this; },
            fail(fn) { if (failRefresh) fn(); return this; },
            always(fn) { fn(); return this; }
        };
    }
};
vm.runInNewContext(source.slice(helperStart, helperEnd) + source.slice(handlerStart, handlerEnd), context);
select.val('SA-1');
handler.call(select);
assert.equal(requests[0].action, 'update_stage');
assert.equal(requests[0].id, '12');
assert.equal(select.val(), 'SA-1', 'Successful card edit must retain its new selection');
assert.equal(card.attr('data-flow-stage'), 'SA-1');
assert.equal(fields['.serviceStatus, .inv-service-badge, .payment-service-stage'].label, 'SA-1');
assert.equal(fields['.service-type'].val(), 'SA-1', 'Subsequent payment saves must use the new stage');
handler.call(select);
assert.equal(requests.length, 1, 'An unchanged card must not send an add request');
failRequest = true;
select.val('RC');
handler.call(select);
assert.equal(select.val(), 'SA-1', 'Failed update must restore the saved stage');
assert.equal(card.attr('data-flow-stage'), 'SA-1');
assert.equal(select.disabled, false);
failRequest = false;
failRefresh = true;
select.val('SA-2');
handler.call(select);
assert.equal(select.val(), 'SA-2', 'Refresh failure must not undo a successful save in the UI');
failRefresh = false;
const add = field({'data-id': '12', 'data-stage-action': 'add_stage'});
add.closest = () => card;
for (let i = 0; i < 2; i++) {
    add.val('CA');
    handler.call(add);
    assert.equal(requests[requests.length - 1].action, 'add_stage');
    assert.equal(requests[requests.length - 1].stage, 'CA');
    assert.equal(add.val(), '', 'Overview must reset so the same stage can be added again');
    assert.equal(context.busy, false);
}
assert.equal(requests.length, 5, 'Both intentional CA additions must be submitted');
assert.equal(card.attr('data-flow-stage'), 'SA-2', 'Overview additions must not rename the existing card');
console.log('PASS: separate add/update actions, repeated CA additions, updated card labels and payment stage, failure recovery');

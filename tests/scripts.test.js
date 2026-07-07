/**
 * Unit tests for markup/scripts/scripts.js
 *
 * @jest-environment jsdom
 */

// scripts.js is an IIFE that expects jQuery on the global scope and calls
// `$(document).ready(...)` at load time. Provide jQuery and stub the
// third-party inputmask plugin before requiring the module.
const $ = require('jquery');
global.jQuery = $;
global.$ = $;
$.fn.inputmask = function () { return this; };

// Prevent real network calls from any ready handlers.
$.ajax = jest.fn();
global.alert = jest.fn();

const scripts = require('../markup/scripts/scripts.js');

const fullData = {
    first_name: 'John',
    last_name: 'Doe',
    email: 'john@example.com',
    phone: '+380-99-99-99-999',
    message: 'hello',
    for_bot: ''
};

function setBody() {
    document.body.innerHTML = `
        <div class="error-msg" style="display:none">error</div>
        <div class="form"><form>
            <input id="first_name" />
        </form></div>
    `;
}

beforeEach(() => {
    setBody();
    $.ajax.mockClear();
    global.alert.mockClear();
});

describe('validate', () => {
    test('returns false when the honeypot (for_bot) is filled', () => {
        const data = Object.assign({}, fullData, { for_bot: 'i am a bot' });
        expect(scripts.validate(data)).toBe(false);
    });

    test('returns true when honeypot empty and all fields are filled', () => {
        expect(scripts.validate(Object.assign({}, fullData))).toBe(true);
    });

    test('shows the error message when a required field is empty', () => {
        const data = Object.assign({}, fullData, { email: '' });
        scripts.validate(data);
        expect($('.error-msg')[0].style.display).not.toBe('none');
    });

    test('does not show the error message when all fields are valid', () => {
        scripts.validate(Object.assign({}, fullData));
        expect($('.error-msg')[0].style.display).toBe('none');
    });

    test('does not touch the honeypot key when checking for empty fields', () => {
        // for_bot is empty but that must not by itself trigger the error message
        const data = {
            first_name: 'a', last_name: 'b', email: 'c',
            phone: 'd', message: 'e', for_bot: ''
        };
        scripts.validate(data);
        expect($('.error-msg')[0].style.display).toBe('none');
    });
});

describe('setSalesdriveData', () => {
    test('requests the Salesdrive api key from the local php endpoint', () => {
        scripts.setSalesdriveData(fullData);
        expect($.ajax).toHaveBeenCalledTimes(1);
        const call = $.ajax.mock.calls[0][0];
        expect(call.url).toBe('/scripts/api_keys.php');
        expect(call.type).toBe('post');
        expect(call.data).toEqual({ type: 'Salesdrive' });
    });

    test('maps form data onto the Salesdrive request payload on success', () => {
        scripts.setSalesdriveData(fullData);
        const keyCall = $.ajax.mock.calls[0][0];

        // Simulate the php endpoint returning an api key.
        $.ajax.mockClear();
        keyCall.success('SECRET_KEY');

        const salesCall = $.ajax.mock.calls[0][0];
        expect(salesCall.url).toBe('https://test-work.salesdrive.me/handler/');
        expect(salesCall.headers).toEqual({ 'X-Api-Key': 'SECRET_KEY' });
        expect(salesCall.data).toMatchObject({
            lName: 'Doe',
            fName: 'John',
            phone: '+380-99-99-99-999',
            email: 'john@example.com',
            comment: 'hello'
        });
    });

    test('chains into the dilovod client and alerts on a successful response', () => {
        scripts.setSalesdriveData(fullData);
        $.ajax.mock.calls[0][0].success('SECRET_KEY');
        const salesCall = $.ajax.mock.calls[1][0];

        $.ajax.mockClear();
        salesCall.success({ success: true, data: { orderId: 'ORD-42' } });

        expect(global.alert).toHaveBeenCalledWith('Done');
        // The dilovod request carries the order id returned by Salesdrive.
        const dilovodCall = $.ajax.mock.calls[0][0];
        expect(dilovodCall.data.type).toBe('dilovod');
        expect(dilovodCall.data.request_data.salesdrive).toBe('Salesdrive ID - ORD-42');
    });

    test('reports to telegram when Salesdrive responds without success', () => {
        scripts.setSalesdriveData(fullData);
        $.ajax.mock.calls[0][0].success('SECRET_KEY');
        const salesCall = $.ajax.mock.calls[1][0];

        $.ajax.mockClear();
        salesCall.success({ success: false });

        const tgCall = $.ajax.mock.calls[0][0];
        expect(tgCall.url).toContain('https://api.telegram.org/bot');
        expect(tgCall.url).toContain('salesdrive');
    });
});

describe('setDilovodClient', () => {
    test('defaults order_id to 111 when it is missing', () => {
        scripts.setDilovodClient({ fName: 'John', lName: 'Doe' });
        const call = $.ajax.mock.calls[0][0];
        expect(call.data.request_data.salesdrive).toBe('Salesdrive ID - 111');
    });

    test('builds the dilovod payload from the client data', () => {
        scripts.setDilovodClient({
            fName: 'John', lName: 'Doe', comment: 'note',
            email: 'j@e.com', phone: '+380', order_id: '999'
        });
        const call = $.ajax.mock.calls[0][0];
        expect(call.url).toBe('/scripts/api_keys.php');
        expect(call.data.type).toBe('dilovod');
        expect(call.data.request_data).toEqual({
            name: 'John Doe',
            remark: 'note',
            email: 'j@e.com',
            phone: '+380',
            salesdrive: 'Salesdrive ID - 999'
        });
    });

    test('reports to telegram when the dilovod endpoint does not return "ok"', () => {
        scripts.setDilovodClient({ fName: 'John', lName: 'Doe' });
        const call = $.ajax.mock.calls[0][0];

        $.ajax.mockClear();
        call.success('fail');

        const tgCall = $.ajax.mock.calls[0][0];
        expect(tgCall.url).toContain('https://api.telegram.org/bot');
        expect(tgCall.url).toContain('dilovod');
    });

    test('does not report to telegram when the dilovod endpoint returns "ok"', () => {
        scripts.setDilovodClient({ fName: 'John', lName: 'Doe' });
        const call = $.ajax.mock.calls[0][0];

        $.ajax.mockClear();
        call.success('ok');

        expect($.ajax).not.toHaveBeenCalled();
    });
});

describe('telegramError', () => {
    test('builds a sendMessage url containing the source and field values', () => {
        scripts.telegramError('salesdrive', {
            fName: 'John', lName: 'Doe', for_bot: 'skip-me'
        });
        expect($.ajax).toHaveBeenCalledTimes(1);
        const call = $.ajax.mock.calls[0][0];
        expect(call.method).toBe('POST');
        expect(call.url).toContain('/sendMessage?');
        expect(decodeURIComponent(call.url)).toContain('error salesdrive');
        expect(decodeURIComponent(call.url)).toContain('John');
        expect(decodeURIComponent(call.url)).toContain('Doe');
    });

    test('excludes the honeypot value from the message body', () => {
        scripts.telegramError('dilovod', { name: 'Jane', for_bot: 'skip-me' });
        const call = $.ajax.mock.calls[0][0];
        expect(call.data.text).toContain('Jane');
        expect(call.data.text).not.toContain('skip-me');
    });
});

// Stands in for geckox.net in the browser tests: signs in whoever the test names, with calls signed like the real ones.
import { createHash, createHmac } from 'node:crypto';
import { createServer } from 'node:http';

const SECRET = 'e2e-secret';
const port = Number(process.argv[2] ?? 8123);
const host = process.argv[3] ?? '127.0.0.1';
const TOOL = `http://${host}:${port}/sitelog`;
const accounts = new Map();
let current = null;

const signed = (path, request, body) => {
    const time = request.headers['x-gx-timestamp'];
    const text = ['tool-to-site', path, time, createHash('sha256').update(body).digest('hex')].join('\n');

    return request.headers['x-gx-signature'] === createHmac('sha256', SECRET).update(text).digest('hex');
};

createServer(async (request, response) => {
    let body = '';
    for await (const part of request) {
        body += part;
    }
    const url = new URL(request.url, TOOL);
    const json = (data, status = 200) => response.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify(data));
    if (url.pathname === '/test/account') {
        current = JSON.parse(body);
        accounts.set(current.user.id, current);

        return json({});
    }
    if (url.pathname.endsWith('/open')) {
        // Tests that run side by side say with a cookie who is at this browser. The code carries it on, as the real one does.
        const who = /test_person=(\d+)/.exec(request.headers.cookie ?? '')?.[1] ?? current.user.id;

        return response.writeHead(302, { Location: `${TOOL}/sso?code=abc${who}&state=${url.searchParams.get('state')}` }).end();
    }
    if (url.pathname.startsWith('/api/')) {
        if (!signed(url.pathname, request, body)) {
            return json({}, 401);
        }
        const question = JSON.parse(body || '{}');
        const asked = accounts.get(question.user ?? Number(question.code?.slice(3)));
        // A test may name an answer of its own, such as {"devices": [422, {...}]} or {"releases": [200, {...}]}.
        const own = (asked ?? current)?.answers?.[url.pathname.split('/').pop()];
        if (own) {
            return json(own[1], own[0]);
        }

        return json({ ok: true, exists: true, ...(asked ?? current) });
    }
    response
        .writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
        .end(`<title>geckox.net</title><h1>geckox.net ${url.pathname}</h1>`);
}).listen(port + 1, host === '127.0.0.1' ? host : '0.0.0.0');

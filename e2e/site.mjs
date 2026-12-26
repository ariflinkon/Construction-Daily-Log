// Stands in for geckox.net in the browser tests: signs in whoever the test names, with calls signed like the real ones.
import { createHash, createHmac } from 'node:crypto';
import { createServer } from 'node:http';

const SECRET = 'e2e-secret';
const port = Number(process.argv[2] ?? 8123);
const host = process.argv[3] ?? '127.0.0.1';
const TOOL = `http://${host}:${port}/construction-management`;
const accounts = new Map();
let current = null;

const signed = (path, request, body) => {
    const time = request.headers['x-gx-timestamp'];
    const text = ['tool-to-site', path, time, createHash('sha256').update(body).digest('hex')].join('\n');

    return request.headers['x-gx-signature'] === createHmac('sha256', SECRET).update(text).digest('hex');
};

/** A signed call to the tool, as geckox.net makes it. */
const ask = async (path, data) => {
    const body = JSON.stringify(data);
    const time = String(Math.floor(Date.now() / 1000));
    const text = ['site-to-tool', path, time, createHash('sha256').update(body).digest('hex')].join('\n');
    const answer = await fetch(TOOL + path, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-GX-Timestamp': time,
            'X-GX-Signature': createHmac('sha256', SECRET).update(text).digest('hex'),
        },
        body,
    });

    return answer.json();
};
/** The first setup, as plain as it can be. The real page and its look are tested in the Business Hub. */
const setup = async ({ user, access }, body) => {
    const person = { user, access, locale: user.locale };
    const answers = {};
    for (const [key, value] of new URLSearchParams(body)) {
        const [, name, many] = /^answers\[(\w+)](\[])?$/.exec(key);
        answers[name] = many ? [...(answers[name] ?? []), value] : value;
    }
    const { errors } = body ? await ask('/site/setup/save', { ...person, answers }) : {};
    const { ready, fields } = await ask('/site/setup', person);
    if (ready) {
        return null;
    }
    if (access === null) {
        return '<h1>আগে একটি প্যাকেজ নিন</h1>';
    }
    const input = ({ name, type, label, value, options }) =>
        type === 'text'
            ? `<p><label for="${name}">${label}</label><br><input id="${name}" name="answers[${name}]"></p>`
            : `<fieldset><legend>${label}</legend>${options
                  .map(
                      (option) =>
                          `<label><input type="${type === 'choice' ? 'radio' : 'checkbox'}" name="answers[${name}]${type === 'choice' ? '' : '[]'}" value="${option.value}"${option.value === value ? ' checked' : ''}> ${option.label}</label> `,
                  )
                  .join('')}</fieldset>`;

    return `<h1>চালু করুন</h1><p>${Object.values(errors ?? {})
        .flat()
        .join(
            ' ',
        )}</p><form method="post">${[{ name: 'company', type: 'text', label: 'কোম্পানির নাম' }, ...fields].map(input).join('')}<button>সেভ করে শুরু করুন</button></form>`;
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
    // Tests that run side by side say with a cookie who is at this browser.
    const here = accounts.get(Number(/test_person=(\d+)/.exec(request.headers.cookie ?? '')?.[1])) ?? current;
    if (url.pathname.endsWith('/open')) {
        // The code carries the person on, as the real one does.
        return response.writeHead(302, { Location: `${TOOL}/sso?code=abc${here.user.id}&state=${url.searchParams.get('state')}` }).end();
    }
    if (url.pathname.endsWith('/start')) {
        const page = await setup(here, body);

        return page === null
            ? response.writeHead(302, { Location: `${TOOL}/login?as=${here.user.id}` }).end()
            : response
                  .writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
                  .end(
                      `<!doctype html><html lang="bn"><meta name="viewport" content="width=device-width"><title>geckox.net</title>${page}</html>`,
                  );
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

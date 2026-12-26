// One record of every kind in the test backend, the same as in the browser tests, for somebody who signed in with an app.
//   node clients/tool/fill.mjs <port> <access token> <project id> <user id>     prints the ids: {"expense": "…", …}
import { fill } from '../../e2e/works.data.ts';

const [port, token, site, me] = process.argv.slice(2);
const page = {
    evaluate: async (_, [path, body]) => {
        const answer = await fetch(`http://127.0.0.1:${port}/construction-management/api/v1/${path}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${token}`,
                'Content-Type': 'application/json',
                'Idempotency-Key': crypto.randomUUID(),
            },
            body,
        });
        const json = await answer.json();
        if (!json.ok) {
            throw new Error(`${path} ${body}: ${JSON.stringify(json)}`);
        }
        return json.data;
    },
};
const made = await fill(page, site, me);
console.log(JSON.stringify(Object.fromEntries(Object.entries(made).map(([name, one]) => [name, one.id]))));

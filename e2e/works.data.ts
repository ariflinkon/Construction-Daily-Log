import type { Page } from '@playwright/test';

/** What works() of tests/Pest.php makes, sent through the API of a signed-in browser: one record of every kind. */
export async function fill(page: Page, site: string, me: number): Promise<Record<string, any>> {
    const later = (days: number) => new Date(Date.now() + 6 * 3_600_000 + days * 86_400_000).toISOString().slice(0, 10);
    const day = later(0);
    const send = (path: string, body: object) =>
        page.evaluate(
            async ([address, data]) => {
                const token = decodeURIComponent(/(?:^|; )XSRF-TOKEN=([^;]*)/.exec(document.cookie)![1]);
                const answer = await fetch(`/construction-management/api/v1/${address}`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': token,
                        'Idempotency-Key': crypto.randomUUID(),
                    },
                    body: data as string,
                });
                const body = await answer.json();
                if (!body.ok) {
                    throw new Error(`${address} ${data}: ${JSON.stringify(body)}`);
                }

                return body.data;
            },
            [path, JSON.stringify(body)],
        );
    const record = (kind: string, project: string | null, data: object, lines: object = {}) =>
        send('records', { kind, project_id: project, data, lines });
    const move = async (it: any, ...steps: string[]) => {
        for (const status of steps) {
            it = await send(`records/${it.id}/move`, { status, lock_version: it.lock_version });
        }

        return it;
    };
    const r: Record<string, any> = {};
    r.client = await record('party', null, { name: 'গণপূর্ত বিভাগ-২', type: 'client', address: 'ঢাকা' });
    r.supplier = await record('party', null, { name: 'রহমান ট্রেডার্স', type: 'supplier' });
    r.sub = await record('party', null, { name: 'করিম কন্ট্রাক্টর', type: 'subcontractor' });
    r.partner = await record('party', null, { name: 'হাসান সাহেব', type: 'partner', share: 40 });
    r.bank = await record('account', null, { name: 'সোনালী ব্যাংক', type: 'bank', opening: 500000 });
    r.petty = await record('account', site, { name: 'সাইটের টাকা', type: 'petty' });
    r.contract = await record('contract', site, {
        party: r.client.id,
        number: 'WO/2026/77',
        date: '2026-09-20',
        amount: 5000000,
        starts: '2026-10-01',
        days: 365,
        retention: 10,
        advance: 10,
        advance_cut: 10,
        tds: 5,
        vds: 7.5,
        defect_months: 12,
    });
    r.phase = await record('phase', site, { name: 'নিচতলা', type: 'floor', place: 1, deadline: '2027-01-31', weight: 2 });
    r.boq = await record('boq', site, {
        item_no: '3.1',
        group: 'আরসিসি',
        about: 'কলাম ঢালাই ১:২:৪',
        unit: 'cft',
        qty: 1000,
        rate: 350,
        phase: r.phase.id,
    });
    r.boq2 = await record('boq', site, { item_no: '5.2', about: 'ইটের গাঁথুনি ৫ ইঞ্চি', unit: 'sft', qty: 4000, rate: 60 });
    r.transfer = await record('transfer', null, { date: day, account: r.bank.id, to_account: r.petty.id, amount: 50000 });
    r.expense = await record('expense', site, {
        date: day,
        category: 'transport',
        amount: 1500,
        about: 'বালু আনার ভাড়া',
        pay: 'paid',
        account: r.petty.id,
    });
    r.collection = await record('collection', site, {
        date: day,
        party: r.client.id,
        purpose: 'advance',
        amount: 500000,
        account: r.bank.id,
    });
    r.cheque = await record('cheque', site, {
        way: 'issued',
        party: r.supplier.id,
        amount: 40000,
        account: r.bank.id,
        number: '0042',
        date: day,
        cash_on: day,
    });
    r.budget = await record('budget', site, { category: 'material', amount: 100000 });
    r.invoice = await record(
        'invoice',
        site,
        { date: day, party: r.client.id, about: 'ড্রয়িং তৈরি', vat: 15, discount: 1000 },
        { work: [{ about: 'ড্রয়িং', qty: 1, rate: 21000 }], plan: [{ title: '১ম কিস্তি', due: day, amount: 23000 }] },
    );
    r.tax_paper = await record('tax_paper', site, {
        type: 'tds_deposit',
        number: 'A-Chalan 5',
        date: day,
        amount: 100,
        account: r.bank.id,
    });
    r.partner_entry = await record('partner_entry', null, {
        date: day,
        party: r.partner.id,
        type: 'invest',
        amount: 200000,
        account: r.bank.id,
    });
    r.worker = await record('worker', site, { name: 'আব্দুল মালেক', trade: 'রাজমিস্ত্রি', wage: 800, overtime: 120, active: true });
    r.worker2 = await record('worker', null, { name: 'সালাম', trade: 'হেলপার', wage: 600, active: true });
    r.attendance = await record(
        'attendance',
        site,
        { date: day },
        {
            workers: [
                { worker: r.worker.id, day: 'full', overtime: 2 },
                { worker: r.worker2.id, day: 'half' },
            ],
        },
    );
    r.advance = await record('advance', site, { date: day, party: r.worker.id, type: 'khoraki', amount: 200, account: r.petty.id });
    r.staff = await record('staff', null, { name: 'ইঞ্জিনিয়ার তানভীর', post: 'সাইট ইঞ্জিনিয়ার', salary: 45000, allowance: 5000, active: true });
    r.checkin = await record('checkin', site, { latitude: 23.79, longitude: 90.41, accuracy: 12 });
    r.leave = await record('leave', null, { party: r.staff.id, type: 'unpaid', date: day, until: day, days: 1 });
    r.payroll = await record(
        'payroll',
        null,
        { month: day.slice(0, 7), date: day },
        { people: [{ staff: r.staff.id, project: site, basic: 45000, allowance: 5000, deduct: 1500, absent: 1 }] },
    );
    r.item = await record('item', null, { name: 'সিমেন্ট', unit: 'bag', low: 20, rate: 520 });
    r.requisition = await record(
        'requisition',
        site,
        { date: day, needed: day, about: 'ছাদ ঢালাইয়ের সিমেন্ট' },
        { items: [{ item: r.item.id, qty: 200 }] },
    );
    r.quote = await record(
        'quote',
        site,
        { requisition: r.requisition.id, party: r.supplier.id, date: day, transport: 1000 },
        { items: [{ item: r.item.id, qty: 200, rate: 510 }] },
    );
    r.order = await move(
        await record(
            'order',
            site,
            { date: day, party: r.supplier.id, requisition: r.requisition.id, delivery_on: day },
            { items: [{ item: r.item.id, qty: 200, rate: 510 }] },
        ),
        'approved',
    );
    r.grn = await record(
        'grn',
        site,
        { date: day, party: r.supplier.id, order: r.order.id, challan: 'C-12', transport: 500 },
        { items: [{ item: r.item.id, sent: 100, qty: 98, bad: 2 }] },
    );
    r.stock_move = await record(
        'stock_move',
        site,
        { date: day, type: 'issue', boq: r.boq.id, receiver: 'মালেক' },
        { items: [{ item: r.item.id, qty: 60 }] },
    );
    r.norm = await record('norm', site, { boq: r.boq.id, item: r.item.id, per_unit: 0.18, waste: 5 });
    r.subcontract = await move(
        await record(
            'subcontract',
            site,
            { date: day, party: r.sub.id, about: 'ইটের গাঁথুনি', retention: 5 },
            { work: [{ about: '৫ ইঞ্চি গাঁথুনি', boq: r.boq2.id, unit: 'sft', qty: 4000, rate: 25 }] },
        ),
        'approved',
    );
    r.subbill = await move(
        await record(
            'subbill',
            site,
            { date: day, subcontract: r.subcontract.id, tds: 5 },
            { work: [{ about: '৫ ইঞ্চি গাঁথুনি', source: r.subcontract.lines.work[0].id, unit: 'sft', qty: 1000, rate: 25 }] },
        ),
        'approved',
    );
    r.payment = await move(
        await record('payment', site, {
            date: day,
            party: r.sub.id,
            purpose: 'for_bill',
            amount: 20000,
            account: r.bank.id,
            against: r.subbill.id,
        }),
        'approved',
        'paid',
    );
    r.score = await record('score', site, { date: day, party: r.sub.id, quality: 4, speed: 3, safety: 5, manners: 4 });
    r.equipment = await record('equipment', null, {
        name: 'মিক্সার',
        number: 'MX-1',
        own: 'rented',
        party: r.supplier.id,
        rent: 300,
        rent_per: 'hour',
        fuel_per_hour: 2,
        service_every: 100,
    });
    r.equipment_use = await record('equipment_use', site, { date: day, equipment: r.equipment.id, hours: 8, idle: 1 });
    r.fuel = await record('fuel', site, { date: day, equipment: r.equipment.id, litres: 24, rate: 105, pay: 'paid', account: r.petty.id });
    r.service = await record('service', site, {
        date: day,
        equipment: r.equipment.id,
        about: 'তেল বদল',
        amount: 800,
        account: r.petty.id,
        next_on: day,
    });
    r.security = await record('security', site, {
        type: 'performance_security',
        number: 'BG-9',
        issuer: 'জনতা ব্যাংক',
        party: r.client.id,
        amount: 500000,
        date: '2026-09-20',
        expires: later(7),
    });
    r.variation = await move(
        await record(
            'variation',
            site,
            { date: day, about: 'বাড়তি দেয়াল', days: 5 },
            { work: [{ about: 'দেয়াল', unit: 'sft', qty: 100, rate: 60 }] },
        ),
        'approved',
    );
    r.eot = await record('eot', site, { date: day, about: 'বৃষ্টির কারণে সময় বৃদ্ধি', from: '2026-10-01', to: day, days: 12 });
    r.rate_analysis = await record(
        'rate_analysis',
        site,
        { about: 'কলাম ঢালাই', boq: r.boq.id, output: 100, unit: 'cft', overhead: 5, profit: 10 },
        {
            parts: [
                { type: 'material', about: 'সিমেন্ট', unit: 'bag', qty: 18, rate: 520 },
                { type: 'labour', about: 'শ্রমিক', qty: 1, rate: 9000 },
            ],
        },
    );
    r.measurement = await move(
        await record(
            'measurement',
            site,
            { date: day, boq: r.boq.id, place: 'কলাম C1 থেকে C8' },
            {
                rows: [
                    { about: 'কলাম', number: 8, length: 1.5, width: 1, height: 10 },
                    { about: 'বাদ', minus: true, number: 1, length: 20 },
                ],
            },
        ),
        'approved',
    );
    r.rebar = await record(
        'rebar',
        site,
        { date: day, about: 'কলামের রড', waste: 5 },
        { bars: [{ mark: 'C1-a', dia: 16, members: 8, bars: 8, length: 3.6 }] },
    );
    r.quotation = await record(
        'quotation',
        null,
        { date: day, party: r.client.id, about: 'নতুন ভবন', valid: day, vat: 7.5 },
        { work: [{ about: 'কাঠামো', unit: 'sft', qty: 1000, rate: 1200 }] },
    );
    r.bill = await move(
        await record(
            'bill',
            site,
            { date: day, party: r.client.id, retention: 10, tds: 5, vds: 7.5, advance_cut: 3500, due_on: day },
            { work: [{ boq: r.boq.id, about: 'কলাম ঢালাই', qty: 100, rate: 350 }] },
        ),
        'submitted',
        'certified',
    );
    r.price_adjustment = await record(
        'price_adjustment',
        site,
        { date: day, party: r.client.id, bill: r.bill.id, base: 35000, fixed: 0.2 },
        {
            parts: [
                { about: 'সিমেন্ট', weight: 0.5, index_then: 100, index_now: 110 },
                { about: 'রড', weight: 0.3, index_then: 100, index_now: 100 },
            ],
        },
    );
    r.activity = await record('activity', site, {
        name: 'কলাম ঢালাই',
        phase: r.phase.id,
        boq: r.boq.id,
        starts: '2026-12-01',
        days: 20,
        weight: 3,
    });
    r.activity2 = await record('activity', site, { name: 'গাঁথুনি', starts: '2026-12-10', days: 30, after: [r.activity.id], progress: 10 });
    r.milestone = await record('milestone', site, { name: 'নিচতলা শেষ', date: '2027-01-31' });
    r.task = await record('task', site, { name: 'রডের অর্ডার দিন', person: me, due_on: day, urgency: 'high' });
    r.progress = await move(
        await record('progress', site, { date: day, about: 'কলাম ঢালাই', boq: r.boq.id, phase: r.phase.id, qty: 250 }),
        'approved',
    );
    r.checklist_form = await record(
        'checklist_form',
        null,
        { name: 'ঢালাইয়ের আগে' },
        { points: [{ about: 'শাটার শক্ত' }, { about: 'কভার ব্লক আছে' }] },
    );
    r.checklist = await record(
        'checklist',
        site,
        { date: day, form: r.checklist_form.id, name: 'ঢালাইয়ের আগে', place: 'নিচতলা', signed_by: 'তানভীর' },
        {
            points: [
                { about: 'শাটার শক্ত', answer: 'yes' },
                { about: 'কভার ব্লক আছে', answer: 'no', note: 'দুই জায়গায় নেই' },
            ],
        },
    );
    r.lab_test = await record(
        'lab_test',
        site,
        { type: 'cylinder', sample: 'S-1', date: day, place: 'কলাম', required: 21, unit: 'MPa' },
        { tests: [{ age: 7 }, { age: 28 }] },
    );
    r.drawing = await record('drawing', site, { number: 'S-101', name: 'কলাম লেআউট', part: 'structure', revision: 'R0', date: day });
    r.snag = await record('snag', site, {
        type: 'snag',
        about: 'দেয়ালে ফাটল',
        date: day,
        due_on: day,
        party: r.sub.id,
        drawing: r.drawing.id,
        x: 0.25,
        y: 0.4,
    });
    r.defect = await record('defect', site, { date: day, about: 'ছাদ চুঁইয়ে পানি', told_by: 'বাসিন্দা' });
    r.safety = await record('safety', site, { date: day, type: 'toolbox', about: 'উঁচু জায়গার কাজ', people: 22 });
    r.issue = await record('issue', site, { date: day, about: 'বিদ্যুৎ নেই', urgency: 'high' });
    r.rfi = await record('rfi', site, { type: 'rfi', subject: 'বিমের গভীরতা', question: 'ড্রয়িংয়ে দুই রকম মাপ আছে।', date: day, days: 5 });
    r.letter = await record('letter', site, {
        template: 'blank',
        language: 'bn',
        date: day,
        to: 'নির্বাহী প্রকৌশলী\nগণপূর্ত বিভাগ',
        subject: 'কাজের অগ্রগতি',
        body: 'মহোদয়,\n\nকাজ চলছে।',
        signer: 'হাসান',
    });
    r.document = await record('document', null, { name: 'ট্রেড লাইসেন্স ২০২৬-২৭', type: 'trade_licence', expires: later(30) });
    r.client_request = await record('client_request', site, { name: 'টাইলসের নমুনা', date: day, question: 'এই টাইলস লাগানো যাবে?' });
    r.unit = await record('unit', site, { name: 'A-3', floor: '৩য়', size: 1450, holder: 'company_share', price: 9000000 });
    r.buyer = await record('party', null, { name: 'সেলিনা আক্তার', type: 'buyer' });
    r.sale = await record(
        'sale',
        site,
        { unit: r.unit.id, party: r.buyer.id, date: day, amount: 8800000, booking: 500000 },
        {
            plan: [
                { title: 'বুকিং', due: day, amount: 800000 },
                { title: 'বাকি', due: '2027-06-30', amount: 8000000 },
            ],
        },
    );
    r.saved_report = await record('saved_report', site, {
        name: 'খরচের তালিকা',
        source: 'expense',
        columns: ['date', 'category', 'amount'],
        group: 'category',
    });

    return r;
}

<?php

/* Who is paid, where the money is, and what came and went. The words of a field: see App\Modules\Records\Field. */
return [
    'party' => ['area' => 'money', 'plan' => 'starter', 'scope' => 'company', 'see' => 'read', 'write' => 'party.write', 'code' => 'PTY', 'title' => ['name'],
        'fields' => ['name' => 'text:160!', 'type' => 'pick:party!', 'phone' => 'text:40', 'email' => 'text:160', 'address' => 'text:300', 'trade' => 'text:120', 'tin' => 'text:40', 'bin' => 'text:40', 'bank' => 'text:200', 'share' => 'percent', 'opening' => 'money', 'note' => 'area']],
    'account' => ['area' => 'money', 'plan' => 'starter', 'scope' => 'either', 'see' => 'site.write', 'write' => 'money.see', 'code' => 'ACC', 'title' => ['name'],
        'fields' => ['name' => 'text:120!', 'type' => 'pick:account!', 'number' => 'text:60', 'branch' => 'text:120', 'opening' => 'money', 'date' => 'date', 'note' => 'area']],
    'expense' => ['area' => 'money', 'plan' => 'starter', 'scope' => 'either', 'write' => 'site.write', 'flow' => 'check', 'code' => 'EXP', 'title' => ['about', 'category'], 'files' => true, 'pdf' => 'voucher',
        'fields' => ['date' => 'date!', 'category' => 'pick:cost!', 'amount' => 'money!', 'about' => 'text:200', 'pay' => 'pick:pay!', 'account' => 'ref:account', 'party' => 'ref:party', 'phase' => 'ref:phase', 'voucher' => 'text:60', 'note' => 'area']],
    'transfer' => ['area' => 'money', 'plan' => 'starter', 'scope' => 'company', 'write' => 'money.see', 'code' => 'TRF', 'title' => ['account', 'to_account'], 'files' => true, 'pdf' => 'voucher',
        'fields' => ['date' => 'date!', 'account' => 'ref:account!', 'to_account' => 'ref:account!', 'amount' => 'money!', 'note' => 'area']],
    'collection' => ['area' => 'money', 'plan' => 'starter', 'scope' => 'either', 'write' => 'money.see', 'code' => 'RCV', 'title' => ['party', 'purpose'], 'files' => true, 'pdf' => 'voucher', 'ref' => 'against',
        'fields' => ['date' => 'date!', 'party' => 'ref:party!', 'purpose' => 'pick:collection!', 'amount' => 'money!', 'account' => 'ref:account!', 'against' => 'ref:bill|invoice|sale', 'tds' => 'money', 'vds' => 'money', 'reference' => 'text:80', 'note' => 'area']],
    'payment' => ['area' => 'money', 'plan' => 'pro', 'scope' => 'either', 'write' => 'money.see', 'approve' => 'money.approve', 'flow' => 'pay', 'code' => 'PAY', 'title' => ['party', 'purpose'], 'files' => true, 'pdf' => 'voucher', 'ref' => 'against',
        'fields' => ['date' => 'date!', 'party' => 'ref:party|worker|staff!', 'purpose' => 'pick:payment!', 'amount' => 'money!', 'account' => 'ref:account!', 'against' => 'ref:subbill|grn|order', 'reference' => 'text:80', 'note' => 'area']],
    'cheque' => ['area' => 'money', 'plan' => 'pro', 'scope' => 'either', 'write' => 'money.see', 'flow' => 'cheque', 'code' => 'CHQ', 'title' => ['party', 'number'], 'files' => true, 'due' => 'cash_on',
        'fields' => ['way' => 'pick:cheque!', 'party' => 'ref:party|worker|staff!', 'amount' => 'money!', 'account' => 'ref:account!', 'number' => 'text:40!', 'bank' => 'text:120', 'date' => 'date!', 'cash_on' => 'date!', 'cleared_on' => 'date', 'note' => 'area']],
    'budget' => ['area' => 'money', 'plan' => 'business', 'write' => 'money.see', 'code' => 'BDG', 'title' => ['category', 'phase'],
        'fields' => ['category' => 'pick:cost!', 'phase' => 'ref:phase', 'amount' => 'money!', 'note' => 'area']],
    'invoice' => ['area' => 'money', 'plan' => 'business', 'scope' => 'either', 'write' => 'money.see', 'flow' => 'issue', 'code' => 'INV', 'title' => ['party', 'about'], 'files' => true, 'pdf' => 'paper', 'due' => 'due_on',
        'fields' => ['date' => 'date!', 'party' => 'ref:party!', 'about' => 'text:200', 'due_on' => 'date', 'vat' => 'percent', 'discount' => 'money', 'subtotal' => '=money', 'vat_amount' => '=money', 'amount' => '=money', 'terms' => 'area'],
        'lines' => [
            'work' => ['about' => 'text:300!', 'qty' => 'qty!', 'unit' => 'unit', 'rate' => 'rate!', 'amount' => '=money'],
            'plan' => ['title' => 'text:120!', 'due' => 'date!', 'amount' => 'money!'],
        ]],
    'tax_paper' => ['area' => 'money', 'plan' => 'business', 'scope' => 'either', 'write' => 'money.see', 'code' => 'TAX', 'title' => ['type', 'number'], 'files' => true, 'ref' => 'against',
        'fields' => ['type' => 'pick:tax_paper!', 'number' => 'text:80!', 'date' => 'date!', 'party' => 'ref:party', 'amount' => 'money!', 'base' => 'money', 'against' => 'ref:bill|invoice|subbill|grn', 'account' => 'ref:account', 'note' => 'area']],
    'partner_entry' => ['area' => 'money', 'plan' => 'business', 'scope' => 'either', 'write' => 'money.see', 'code' => 'PRT', 'title' => ['party', 'type'], 'files' => true, 'pdf' => 'voucher',
        'fields' => ['date' => 'date!', 'party' => 'ref:party!', 'type' => 'pick:partner!', 'amount' => 'money!', 'account' => 'ref:account!', 'note' => 'area']],
];

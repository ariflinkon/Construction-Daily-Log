<?php

/* Buying and the store. A project is a store of its own; without a project it is the central store. */
return [
    'item' => ['area' => 'store', 'plan' => 'pro', 'scope' => 'company', 'see' => 'read', 'write' => 'store.write', 'code' => 'ITM', 'title' => ['name'],
        'fields' => ['name' => 'text:160!', 'unit' => 'unit!', 'group' => 'text:80', 'low' => 'qty', 'rate' => 'rate', 'note' => 'area']],
    'requisition' => ['area' => 'store', 'plan' => 'business', 'see' => 'store.see', 'write' => 'store.write', 'approve' => 'records.approve', 'flow' => 'approval', 'code' => 'REQ', 'title' => ['about', 'date'], 'files' => true, 'pdf' => 'paper', 'due' => 'needed',
        'fields' => ['date' => 'date!', 'needed' => 'date', 'about' => 'text:200', 'note' => 'area'],
        'lines' => ['items' => ['item' => 'ref:item!', 'qty' => 'qty!', 'unit' => '=unit', 'note' => 'text:160']]],
    'quote' => ['area' => 'store', 'plan' => 'business', 'scope' => 'either', 'write' => 'money.see', 'flow' => 'quote', 'approve' => 'money.approve', 'code' => 'QTE', 'title' => ['party'], 'files' => true, 'ref' => 'requisition',
        'fields' => ['requisition' => 'ref:requisition', 'party' => 'ref:party!', 'date' => 'date!', 'valid' => 'date', 'delivery' => 'text:120', 'transport' => 'money', 'amount' => '=money', 'reason' => 'area'],
        'lines' => ['items' => ['item' => 'ref:item!', 'qty' => 'qty!', 'unit' => '=unit', 'rate' => 'rate!', 'amount' => '=money']]],
    'order' => ['area' => 'store', 'plan' => 'business', 'scope' => 'either', 'see' => 'store.see', 'write' => 'money.see', 'approve' => 'money.approve', 'flow' => 'order', 'code' => 'PO', 'title' => ['party'], 'files' => true, 'pdf' => 'paper', 'due' => 'delivery_on', 'ref' => 'requisition',
        'fields' => ['date' => 'date!', 'party' => 'ref:party!', 'requisition' => 'ref:requisition', 'delivery_on' => 'date', 'delivery_to' => 'text:200', 'transport' => 'money', 'amount' => '=money', 'terms' => 'area'],
        'lines' => ['items' => ['item' => 'ref:item!', 'qty' => 'qty!', 'unit' => '=unit', 'rate' => 'rate!', 'amount' => '=money']]],
    'grn' => ['area' => 'store', 'plan' => 'pro', 'scope' => 'either', 'see' => 'store.see', 'write' => 'store.write', 'code' => 'GRN', 'title' => ['party', 'challan'], 'files' => true, 'pdf' => 'paper', 'ref' => 'order',
        'fields' => ['date' => 'date!', 'party' => 'ref:party!', 'order' => 'ref:order', 'challan' => 'text:80', 'truck' => 'text:60', 'driver' => 'text:80', 'transport' => 'money', 'amount' => '=money', 'note' => 'area'],
        'lines' => ['items' => ['item' => 'ref:item!', 'sent' => 'qty', 'qty' => 'qty!', 'bad' => 'qty', 'unit' => '=unit', 'rate' => 'rate', 'amount' => '=money', 'note' => 'text:160']]],
    'stock_move' => ['area' => 'store', 'plan' => 'pro', 'scope' => 'either', 'see' => 'store.see', 'write' => 'store.write', 'code' => 'STK', 'title' => ['type', 'date'], 'files' => true, 'pdf' => 'paper',
        'fields' => ['date' => 'date!', 'type' => 'pick:stock!', 'to_project' => 'project', 'phase' => 'ref:phase', 'boq' => 'ref:boq', 'receiver' => 'text:120', 'note' => 'area'],
        'lines' => ['items' => ['item' => 'ref:item!', 'qty' => 'qty!', 'unit' => '=unit', 'rate' => 'rate', 'amount' => '=money', 'note' => 'text:160']]],
    'norm' => ['area' => 'store', 'plan' => 'business', 'see' => 'store.see', 'write' => 'plan.write', 'code' => 'STD', 'title' => ['item', 'boq'], 'ref' => 'boq',
        'fields' => ['boq' => 'ref:boq!', 'item' => 'ref:item!', 'per_unit' => 'qty!', 'waste' => 'percent', 'note' => 'area']],
];

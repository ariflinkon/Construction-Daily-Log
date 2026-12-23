<?php

/* Drawings, letters, documents, and what the client and the buyers see. */
return [
    'drawing' => ['area' => 'papers', 'plan' => 'pro', 'see' => 'read', 'write' => 'plan.write', 'flow' => 'drawing', 'code' => 'DRG', 'title' => ['number', 'name', 'revision'], 'files' => true, 'big' => true,
        'fields' => ['number' => 'text:60!', 'name' => 'text:200!', 'part' => 'pick:drawing!', 'revision' => 'text:12!', 'date' => 'date!', 'drawn_by' => 'text:160', 'note' => 'area']],
    'rfi' => ['area' => 'papers', 'plan' => 'pro', 'see' => 'read', 'write' => 'site.write', 'flow' => 'answer', 'code' => 'RFI', 'title' => ['subject'], 'files' => true, 'pdf' => 'paper', 'due' => 'due_on', 'ref' => 'drawing',
        'fields' => ['type' => 'pick:rfi!', 'subject' => 'text:200!', 'party' => 'ref:party', 'to' => 'text:160', 'question' => 'area!', 'date' => 'date!', 'days' => 'int:0,365', 'due_on' => 'date', 'drawing' => 'ref:drawing', 'answer' => 'area', 'answered_on' => 'date', 'late' => '=number']],
    'letter' => ['area' => 'papers', 'plan' => 'pro', 'scope' => 'either', 'see' => 'plan.write', 'write' => 'plan.write', 'flow' => 'send', 'code' => 'LTR', 'title' => ['subject'], 'files' => true, 'pdf' => 'letter',
        'fields' => ['template' => 'pick:letter!', 'language' => 'pick:language!', 'date' => 'date!', 'party' => 'ref:party', 'to' => 'text:400!', 'subject' => 'text:240!', 'body' => 'area:8000!', 'signer' => 'text:160']],
    'document' => ['area' => 'papers', 'plan' => 'starter', 'scope' => 'either', 'see' => 'plan.write', 'write' => 'plan.write', 'code' => 'DOC', 'title' => ['name'], 'files' => true, 'due' => 'expires', 'big' => true,
        'fields' => ['name' => 'text:200!', 'type' => 'pick:document!', 'number' => 'text:120', 'date' => 'date', 'expires' => 'date', 'note' => 'area']],
    'client_request' => ['area' => 'client', 'plan' => 'business', 'see' => 'plan.write', 'write' => 'plan.write', 'flow' => 'client', 'code' => 'CLR', 'title' => ['name'], 'files' => true, 'pdf' => 'paper', 'due' => 'due_on',
        'fields' => ['name' => 'text:200!', 'date' => 'date!', 'due_on' => 'date', 'question' => 'area!', 'answered_by' => '=text', 'answered_on' => '=text', 'answer' => '=area']],
    'unit' => ['area' => 'client', 'plan' => 'business', 'see' => 'plan.write', 'write' => 'plan.write', 'flow' => 'flat', 'code' => 'FLT', 'title' => ['name'],
        'fields' => ['name' => 'text:80!', 'floor' => 'text:40', 'size' => 'qty', 'holder' => 'pick:holder!', 'price' => 'money', 'parking' => 'check', 'note' => 'area']],
    'sale' => ['area' => 'client', 'plan' => 'business', 'write' => 'money.see', 'flow' => 'sale', 'code' => 'SLE', 'title' => ['unit', 'party'], 'files' => true, 'pdf' => 'paper', 'ref' => 'unit',
        'fields' => ['unit' => 'ref:unit!', 'party' => 'ref:party!', 'date' => 'date!', 'amount' => 'money!', 'booking' => 'money', 'terms' => 'area'],
        'lines' => ['plan' => ['title' => 'text:120!', 'due' => 'date!', 'amount' => 'money!']]],
    'saved_report' => ['area' => 'client', 'plan' => 'business', 'scope' => 'either', 'see' => 'plan.write', 'write' => 'plan.write', 'code' => 'RPT', 'title' => ['name'],
        'fields' => ['name' => 'text:120!', 'source' => 'text:24!', 'columns' => 'words!', 'group' => 'text:40', 'status' => 'text:16', 'from' => 'date', 'to' => 'date']],
];

<?php

/* Subcontractors and machines. */
return [
    'subcontract' => ['area' => 'sub', 'plan' => 'business', 'write' => 'money.see', 'approve' => 'money.approve', 'flow' => 'order', 'code' => 'SUB', 'title' => ['party', 'about'], 'files' => true, 'pdf' => 'paper', 'due' => 'ends',
        'fields' => ['date' => 'date!', 'party' => 'ref:party!', 'about' => 'text:200!', 'starts' => 'date', 'ends' => 'date', 'retention' => 'percent', 'advance' => 'money', 'amount' => '=money', 'terms' => 'area'],
        'lines' => ['work' => ['about' => 'text:300!', 'boq' => 'ref:boq', 'unit' => 'unit!', 'qty' => 'qty!', 'rate' => 'rate!', 'amount' => '=money']]],
    'subbill' => ['area' => 'sub', 'plan' => 'business', 'write' => 'money.see', 'approve' => 'money.approve', 'flow' => 'approval', 'code' => 'SBL', 'title' => ['party', 'date'], 'files' => true, 'pdf' => 'bill', 'ref' => 'subcontract',
        'fields' => ['date' => 'date!', 'subcontract' => 'ref:subcontract!', 'party' => '=ref:party', 'gross' => '=money', 'retention' => 'percent', 'retention_amount' => '=money', 'advance_cut' => 'money', 'tds' => 'percent', 'tds_amount' => '=money', 'vds' => 'percent', 'vds_amount' => '=money', 'other_cut' => 'money', 'amount' => '=money', 'note' => 'area'],
        'lines' => ['work' => ['about' => 'text:300!', 'source' => 'uuid', 'unit' => 'unit', 'before' => '=qty', 'qty' => 'qty!', 'total' => '=qty', 'rate' => 'rate!', 'amount' => '=money']]],
    'score' => ['area' => 'sub', 'plan' => 'business', 'see' => 'plan.write', 'write' => 'plan.write', 'code' => 'SCR', 'title' => ['party', 'date'],
        'fields' => ['date' => 'date!', 'party' => 'ref:party!', 'quality' => 'int:1,5!', 'speed' => 'int:1,5!', 'safety' => 'int:1,5!', 'manners' => 'int:1,5!', 'average' => '=number', 'note' => 'area']],
    'equipment' => ['area' => 'sub', 'plan' => 'pro', 'scope' => 'company', 'see' => 'read', 'write' => 'plan.write', 'code' => 'EQP', 'title' => ['name', 'number'], 'files' => true,
        'fields' => ['name' => 'text:160!', 'number' => 'text:60', 'own' => 'pick:own!', 'party' => 'ref:party', 'rent' => 'rate', 'rent_per' => 'pick:rent', 'fuel_per_hour' => 'qty', 'service_every' => 'number', 'note' => 'area']],
    'equipment_use' => ['area' => 'sub', 'plan' => 'pro', 'see' => 'site.write', 'write' => 'site.write', 'code' => 'USE', 'title' => ['equipment', 'date'], 'ref' => 'equipment',
        'fields' => ['date' => 'date!', 'equipment' => 'ref:equipment!', 'hours' => 'qty!', 'idle' => 'qty', 'operator' => 'text:120', 'work' => 'text:200', 'units' => 'qty', 'rent' => 'rate', 'amount' => '=money', 'note' => 'area']],
    'fuel' => ['area' => 'sub', 'plan' => 'pro', 'see' => 'site.write', 'write' => 'site.write', 'code' => 'FUL', 'title' => ['equipment', 'date'], 'files' => true, 'ref' => 'equipment',
        'fields' => ['date' => 'date!', 'equipment' => 'ref:equipment!', 'litres' => 'qty!', 'rate' => 'rate!', 'amount' => '=money', 'pay' => 'pick:pay!', 'account' => 'ref:account', 'party' => 'ref:party', 'note' => 'area']],
    'service' => ['area' => 'sub', 'plan' => 'pro', 'scope' => 'either', 'see' => 'site.write', 'write' => 'site.write', 'code' => 'SRV', 'title' => ['equipment', 'about'], 'files' => true, 'due' => 'next_on', 'ref' => 'equipment',
        'fields' => ['date' => 'date!', 'equipment' => 'ref:equipment!', 'about' => 'text:200!', 'amount' => 'money', 'pay' => 'pick:pay', 'account' => 'ref:account', 'party' => 'ref:party', 'days_off' => 'number', 'next_on' => 'date', 'note' => 'area']],
];

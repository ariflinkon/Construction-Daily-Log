<?php

/* Quality and safety on the site. The app keeps what people found. It never says that work is safe or right. */
return [
    'checklist_form' => ['area' => 'quality', 'plan' => 'business', 'scope' => 'company', 'see' => 'read', 'write' => 'plan.write', 'code' => 'FRM', 'title' => ['name'],
        'fields' => ['name' => 'text:160!', 'note' => 'area'],
        'lines' => ['points' => ['about' => 'text:300!']]],
    'checklist' => ['area' => 'quality', 'plan' => 'business', 'see' => 'read', 'write' => 'site.write', 'approve' => 'records.approve', 'flow' => 'approval', 'code' => 'CL', 'title' => ['name', 'place'], 'files' => true, 'pdf' => 'paper', 'signature' => true, 'ref' => 'form',
        'fields' => ['date' => 'date!', 'form' => 'ref:checklist_form', 'name' => 'text:160!', 'place' => 'text:200', 'phase' => 'ref:phase', 'signed_by' => 'text:120', 'not_right' => '=number', 'note' => 'area'],
        'lines' => ['points' => ['about' => 'text:300!', 'answer' => 'pick:answer', 'note' => 'text:200']]],
    'lab_test' => ['area' => 'quality', 'plan' => 'pro', 'see' => 'read', 'write' => 'site.write', 'code' => 'LAB', 'title' => ['type', 'sample'], 'files' => true, 'due' => 'next_on', 'pdf' => 'paper',
        'fields' => ['type' => 'pick:lab!', 'sample' => 'text:80!', 'date' => 'date!', 'place' => 'text:200', 'lab' => 'text:160', 'required' => 'number', 'unit' => 'text:20', 'next_on' => '=date', 'result' => '=pick:result', 'note' => 'area'],
        'lines' => ['tests' => ['age' => 'int:0,365!', 'due' => '=date', 'done_on' => 'date', 'value' => 'number', 'note' => 'text:160']]],
    'snag' => ['area' => 'quality', 'plan' => 'pro', 'see' => 'read', 'write' => 'site.write', 'approve' => 'records.approve', 'flow' => 'fix', 'code' => 'SNG', 'title' => ['about'], 'files' => true, 'pdf' => 'paper', 'due' => 'due_on', 'ref' => 'drawing',
        'fields' => ['type' => 'pick:snag!', 'about' => 'text:300!', 'place' => 'text:200', 'phase' => 'ref:phase', 'party' => 'ref:party', 'person' => 'person', 'date' => 'date!', 'due_on' => 'date', 'drawing' => 'ref:drawing', 'x' => 'share', 'y' => 'share', 'fixed_how' => 'area']],
    'defect' => ['area' => 'quality', 'plan' => 'pro', 'see' => 'read', 'write' => 'site.write', 'approve' => 'records.approve', 'flow' => 'fix', 'code' => 'DEF', 'title' => ['about'], 'files' => true, 'pdf' => 'paper', 'due' => 'due_on',
        'fields' => ['date' => 'date!', 'about' => 'text:300!', 'place' => 'text:200', 'told_by' => 'text:160', 'party' => 'ref:party', 'person' => 'person', 'due_on' => 'date', 'in_time' => '=pick:in_time', 'fixed_how' => 'area']],
    'safety' => ['area' => 'quality', 'plan' => 'pro', 'see' => 'read', 'write' => 'site.write', 'flow' => 'todo', 'code' => 'SAF', 'title' => ['type', 'about'], 'files' => true, 'pdf' => 'paper',
        'fields' => ['date' => 'date!', 'type' => 'pick:safety!', 'about' => 'text:300!', 'place' => 'text:200', 'people' => 'int:0,5000', 'days_lost' => 'number', 'action' => 'area', 'person' => 'person']],
    'issue' => ['area' => 'quality', 'plan' => 'pro', 'see' => 'read', 'write' => 'site.write', 'flow' => 'todo', 'code' => 'ISS', 'title' => ['about'], 'files' => true, 'due' => 'due_on',
        'fields' => ['date' => 'date!', 'about' => 'text:500!', 'urgency' => 'pick:urgency!', 'person' => 'person', 'due_on' => 'date', 'log' => '=uuid', 'answer' => 'area']],
];

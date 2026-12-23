<?php

/* The people on the site and in the office, their days and their pay. */
return [
    'worker' => ['area' => 'people', 'plan' => 'starter', 'scope' => 'either', 'see' => 'people.write', 'write' => 'people.write', 'code' => 'WRK', 'title' => ['name'], 'files' => true,
        'fields' => ['name' => 'text:120!', 'trade' => 'text:80!', 'wage' => 'rate', 'overtime' => 'rate', 'phone' => 'text:40', 'leader' => 'ref:party', 'nid' => 'text:40', 'opening' => 'money', 'active' => 'check', 'note' => 'area']],
    'attendance' => ['area' => 'people', 'plan' => 'starter', 'see' => 'people.write', 'write' => 'people.write', 'approve' => 'records.approve', 'flow' => 'count', 'code' => 'ATT', 'title' => ['date'], 'pdf' => 'paper',
        'fields' => ['date' => 'date!', 'phase' => 'ref:phase', 'days' => '=qty', 'hours' => '=qty', 'amount' => '=money', 'note' => 'area'],
        'lines' => ['workers' => ['worker' => 'ref:worker!', 'day' => 'pick:day!', 'overtime' => 'qty', 'wage' => 'rate', 'overtime_rate' => 'rate', 'amount' => '=money', 'note' => 'text:120']]],
    'advance' => ['area' => 'people', 'plan' => 'starter', 'scope' => 'either', 'write' => 'site.write', 'flow' => 'check', 'code' => 'ADV', 'title' => ['party', 'type'], 'files' => true, 'pdf' => 'voucher',
        'fields' => ['date' => 'date!', 'party' => 'ref:worker|staff!', 'type' => 'pick:advance!', 'amount' => 'money!', 'account' => 'ref:account!', 'note' => 'area']],
    'staff' => ['area' => 'people', 'plan' => 'business', 'scope' => 'company', 'see' => 'money.see', 'write' => 'money.see', 'code' => 'STF', 'title' => ['name'], 'files' => true,
        'fields' => ['name' => 'text:120!', 'post' => 'text:120', 'person' => 'person', 'salary' => 'money!', 'allowance' => 'money', 'joined' => 'date', 'phone' => 'text:40', 'leave_days' => 'number', 'opening' => 'money', 'active' => 'check', 'note' => 'area']],
    'checkin' => ['area' => 'people', 'plan' => 'business', 'see' => 'projects.write', 'write' => 'read', 'code' => 'CHK', 'title' => ['date'], 'flow' => 'once', 'date' => 'date',
        'fields' => ['date' => '=date', 'person' => '=person', 'in_at' => '=text', 'out_at' => '=text', 'latitude' => 'coord', 'longitude' => 'coord', 'accuracy' => 'number', 'distance' => '=number', 'out_distance' => '=number', 'note' => 'text:200']],
    'leave' => ['area' => 'people', 'plan' => 'business', 'scope' => 'company', 'see' => 'money.see', 'write' => 'money.see', 'approve' => 'money.approve', 'flow' => 'ask', 'code' => 'LEV', 'title' => ['party', 'type'], 'files' => true,
        'fields' => ['party' => 'ref:staff!', 'type' => 'pick:leave!', 'date' => 'date!', 'until' => 'date!', 'days' => 'number!', 'reason' => 'area']],
    'payroll' => ['area' => 'people', 'plan' => 'business', 'scope' => 'company', 'see' => 'money.see', 'write' => 'money.see', 'approve' => 'money.approve', 'flow' => 'approval', 'code' => 'SAL', 'title' => ['month'], 'pdf' => 'payslips',
        'fields' => ['month' => 'month!', 'date' => 'date!', 'amount' => '=money', 'note' => 'area'],
        'lines' => ['people' => ['staff' => 'ref:staff!', 'project' => 'project', 'basic' => 'money!', 'allowance' => 'money', 'bonus' => 'money', 'absent' => 'number', 'deduct' => 'money', 'amount' => '=money', 'note' => 'text:120']]],
];

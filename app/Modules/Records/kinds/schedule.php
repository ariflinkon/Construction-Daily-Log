<?php

/* The work in time: parts of the building, activities, milestones, tasks and what was done. */
return [
    'phase' => ['area' => 'schedule', 'plan' => 'pro', 'see' => 'read', 'write' => 'plan.write', 'code' => 'PHS', 'title' => ['name'], 'due' => 'deadline', 'order' => 'place',
        'fields' => ['name' => 'text:160!', 'type' => 'pick:phase!', 'parent' => 'ref:phase', 'place' => 'int:0,9999', 'starts' => 'date', 'deadline' => 'date', 'weight' => 'number', 'progress' => 'percent', 'note' => 'area']],
    'activity' => ['area' => 'schedule', 'plan' => 'pro', 'see' => 'read', 'write' => 'plan.write', 'code' => 'ACT', 'title' => ['name'], 'date' => 'starts', 'due' => 'ends', 'ref' => 'boq', 'order' => 'on_date',
        'fields' => ['name' => 'text:200!', 'phase' => 'ref:phase', 'boq' => 'ref:boq', 'starts' => 'date!', 'days' => 'int:1,3000!', 'ends' => '=date', 'after' => 'refs:activity', 'lag' => 'int:-365,365', 'weight' => 'number', 'progress' => 'percent', 'people' => 'int:0,5000', 'needs' => 'text:300', 'base_starts' => '=date', 'base_ends' => '=date', 'history' => '=list', 'note' => 'area']],
    'milestone' => ['area' => 'schedule', 'plan' => 'starter', 'see' => 'read', 'write' => 'plan.write', 'flow' => 'reach', 'code' => 'MS', 'title' => ['name'], 'due' => 'date', 'order' => 'on_date',
        'fields' => ['name' => 'text:200!', 'date' => 'date!', 'reached_on' => 'date', 'note' => 'area']],
    'task' => ['area' => 'schedule', 'plan' => 'starter', 'scope' => 'either', 'see' => 'read', 'write' => 'site.write', 'flow' => 'todo', 'code' => 'TSK', 'title' => ['name'], 'files' => true, 'due' => 'due_on',
        'fields' => ['name' => 'text:200!', 'person' => 'person', 'due_on' => 'date', 'urgency' => 'pick:urgency!', 'phase' => 'ref:phase', 'note' => 'area']],
    'progress' => ['area' => 'schedule', 'plan' => 'business', 'see' => 'read', 'write' => 'site.write', 'approve' => 'records.approve', 'flow' => 'approval', 'code' => 'PRG', 'title' => ['about'], 'files' => true, 'ref' => 'boq',
        'fields' => ['date' => 'date!', 'about' => 'text:300!', 'boq' => 'ref:boq', 'phase' => 'ref:phase', 'qty' => 'qty!', 'unit' => 'unit', 'log' => '=uuid', 'note' => 'area']],
];
